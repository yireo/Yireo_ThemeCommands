<?php declare(strict_types=1);

namespace Yireo\ThemeCommands\Test\Integration\Console\Command;

use Magento\Framework\App\Config\ConfigResource\ConfigInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Console\CommandListInterface;
use Magento\Indexer\Model\IndexerFactory;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ThemeCommands\Console\Command\ThemeChangeCommand;
use Yireo\ThemeCommands\Console\Command\ThemeDesignConfigCommand;

/**
 * @magentoDbIsolation disabled
 * @magentoAppIsolation enabled
 */
class ThemeChangeCommandTest extends TestCase
{
    private int $websiteId;
    private int $storeId;
    private ?string $originalDefaultThemeId;

    public function testCommandsAreRegistered(): void
    {
        $commandList = Bootstrap::getObjectManager()->get(CommandListInterface::class);
        $commands = $commandList->getCommands();

        $this->assertArrayHasKey('yireo_themecommands_theme_change_command', $commands);
        $this->assertInstanceOf(ThemeChangeCommand::class, $commands['yireo_themecommands_theme_change_command']);
        $this->assertArrayHasKey('yireo_themecommands_theme_design_config_command', $commands);
        $this->assertInstanceOf(
            ThemeDesignConfigCommand::class,
            $commands['yireo_themecommands_theme_design_config_command']
        );
    }

    public function testThemeChangeSavesThemeForWebsitesScopeById(): void
    {
        $tester = $this->executeThemeChange((string)$this->websiteId);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame([$this->getLumaThemeId()], $this->getSavedThemeIds('websites', $this->websiteId));
    }

    public function testThemeChangeSavesThemeForWebsitesScopeByCode(): void
    {
        $tester = $this->executeThemeChange('base');

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame([$this->getLumaThemeId()], $this->getSavedThemeIds('websites', $this->websiteId));
    }

    public function testThemeChangeRejectsSingularWebsiteScope(): void
    {
        $tester = new CommandTester(Bootstrap::getObjectManager()->create(ThemeChangeCommand::class));
        $tester->execute(['theme_name' => 'Magento/luma', 'scope' => 'website', 'scope_id' => (string)$this->websiteId]);

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertSame([], $this->getSavedThemeIds('website', $this->websiteId));
    }

    public function testThemeChangeRejectsAdminhtmlTheme(): void
    {
        $tester = new CommandTester(Bootstrap::getObjectManager()->create(ThemeChangeCommand::class));
        $tester->execute(['theme_name' => 'Magento/backend', 'scope' => 'websites', 'scope_id' => (string)$this->websiteId]);

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('Not a valid theme', $tester->getDisplay());
        $this->assertSame([], $this->getSavedThemeIds('websites', $this->websiteId));
    }

    public function testThemeChangeRejectsUnknownWebsiteId(): void
    {
        $tester = $this->executeThemeChange('99999');

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('Not a valid scope_id', $tester->getDisplay());
        $this->assertSame([], $this->getSavedThemeIds('websites', 99999));
    }

    public function testThemeChangeRejectsResetForWebsitesScope(): void
    {
        $tester = new CommandTester(Bootstrap::getObjectManager()->create(ThemeChangeCommand::class));
        $tester->execute([
            'theme_name' => 'Magento/luma',
            'scope' => 'websites',
            'scope_id' => (string)$this->websiteId,
            '--reset' => true,
        ]);

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertSame([], $this->getSavedThemeIds('websites', $this->websiteId));
    }

    public function testDesignConfigShowsNameBeforeId(): void
    {
        $website = Bootstrap::getObjectManager()->get(StoreManagerInterface::class)->getWebsite($this->websiteId);

        $tester = new CommandTester(Bootstrap::getObjectManager()->create(ThemeDesignConfigCommand::class));
        $tester->execute([]);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertMatchesRegularExpression(
            '/\|\s*' . preg_quote((string)$website->getName(), '/') . '\s*\|\s*' . $this->websiteId . '\s*\|/',
            $tester->getDisplay()
        );
    }

    public function testThemeChangeSavesThemeForStoresScopeByCode(): void
    {
        $tester = $this->executeCommand(['theme_name' => 'Magento/blank', 'scope' => 'stores', 'scope_id' => 'default']);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame([$this->getThemeId('Magento/blank')], $this->getSavedThemeIds('stores', $this->storeId));
    }

    public function testThemeChangeSavesThemeForStoresScopeById(): void
    {
        $tester = $this->executeCommand(['theme_name' => 'Magento/blank', 'scope_id' => (string)$this->storeId]);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame([$this->getThemeId('Magento/blank')], $this->getSavedThemeIds('stores', $this->storeId));
    }

    public function testResetRemovesThemeOfOtherScopes(): void
    {
        $config = Bootstrap::getObjectManager()->get(ConfigInterface::class);
        $config->saveConfig('design/theme/theme_id', $this->getThemeId('Magento/blank'), 'websites', $this->websiteId);
        $config->saveConfig('design/theme/theme_id', $this->getThemeId('Magento/blank'), 'stores', $this->storeId);

        $tester = new CommandTester(Bootstrap::getObjectManager()->create(ThemeChangeCommand::class));
        $tester->execute(['theme_name' => 'Magento/luma', '--reset' => true], ['interactive' => false]);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame([$this->getLumaThemeId()], $this->getSavedThemeIds('default', 0));
        $this->assertSame([], $this->getSavedThemeIds('websites', $this->websiteId));
        $this->assertSame([], $this->getSavedThemeIds('stores', $this->storeId));
    }

    public function testThemeChangeUpdatesDesignConfigGrid(): void
    {
        Bootstrap::getObjectManager()->get(ReinitableConfigInterface::class)->reinit();
        $tester = $this->executeCommand(['theme_name' => 'Magento/blank', 'scope' => 'stores', 'scope_id' => 'default']);
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());

        $indexer = Bootstrap::getObjectManager()->create(IndexerFactory::class)->create()->load('design_config_grid');
        $this->assertTrue($indexer->isValid());

        $resourceConnection = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resourceConnection->getConnection();
        $select = $connection->select()
            ->from($resourceConnection->getTableName('design_config_grid_flat'), ['theme_theme_id'])
            ->where('store_id = ?', $this->storeId);
        $this->assertSame($this->getThemeId('Magento/blank'), (int)$connection->fetchOne($select));
    }

    protected function setUp(): void
    {
        $storeManager = Bootstrap::getObjectManager()->get(StoreManagerInterface::class);
        $this->websiteId = (int)$storeManager->getWebsite('base')->getId();
        $this->storeId = (int)$storeManager->getStore('default')->getId();
        $originalDefaultThemeIds = $this->getSavedThemeIds('default', 0);
        $this->originalDefaultThemeId = $originalDefaultThemeIds ? (string)$originalDefaultThemeIds[0] : null;
        $this->deleteThemeConfig();
    }

    protected function tearDown(): void
    {
        $this->deleteThemeConfig();
        $config = Bootstrap::getObjectManager()->get(ConfigInterface::class);
        if ($this->originalDefaultThemeId === null) {
            $config->deleteConfig('design/theme/theme_id', 'default', 0);
            return;
        }

        $config->saveConfig('design/theme/theme_id', $this->originalDefaultThemeId, 'default', 0);
    }

    private function executeCommand(array $arguments): CommandTester
    {
        $tester = new CommandTester(Bootstrap::getObjectManager()->create(ThemeChangeCommand::class));
        $tester->execute($arguments);

        return $tester;
    }

    private function executeThemeChange(string $scopeId): CommandTester
    {
        $tester = new CommandTester(Bootstrap::getObjectManager()->create(ThemeChangeCommand::class));
        $tester->execute(['theme_name' => 'Magento/luma', 'scope' => 'websites', 'scope_id' => $scopeId]);

        return $tester;
    }

    private function getSavedThemeIds(string $scope, int $scopeId): array
    {
        $resourceConnection = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resourceConnection->getConnection();
        $select = $connection->select()
            ->from($resourceConnection->getTableName('core_config_data'), ['value'])
            ->where('path = ?', 'design/theme/theme_id')
            ->where('scope = ?', $scope)
            ->where('scope_id = ?', $scopeId);

        return array_map('intval', $connection->fetchCol($select));
    }

    private function getLumaThemeId(): int
    {
        return $this->getThemeId('Magento/luma');
    }

    private function getThemeId(string $themePath): int
    {
        $resourceConnection = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resourceConnection->getConnection();
        $select = $connection->select()
            ->from($resourceConnection->getTableName('theme'), ['theme_id'])
            ->where('theme_path = ?', $themePath)
            ->where('area = ?', 'frontend');

        return (int)$connection->fetchOne($select);
    }

    private function deleteThemeConfig(): void
    {
        $config = Bootstrap::getObjectManager()->get(ConfigInterface::class);
        $config->deleteConfig('design/theme/theme_id', 'websites', $this->websiteId);
        $config->deleteConfig('design/theme/theme_id', 'website', $this->websiteId);
        $config->deleteConfig('design/theme/theme_id', 'stores', $this->storeId);
    }
}
