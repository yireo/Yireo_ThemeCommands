<?php declare(strict_types=1);

namespace Yireo\ThemeCommands\Test\Integration\Console\Command;

use Magento\Framework\App\Config\ConfigResource\ConfigInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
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
class ThemeDesignConfigCommandTest extends TestCase
{
    private int $storeId;

    public function testStoreViewOverrideIsShown(): void
    {
        $changeTester = new CommandTester(Bootstrap::getObjectManager()->create(ThemeChangeCommand::class));
        $changeTester->execute(['theme_name' => 'Magento/blank', 'scope' => 'stores', 'scope_id' => 'default']);
        $this->assertSame(Command::SUCCESS, $changeTester->getStatusCode(), $changeTester->getDisplay());
        $this->reinitConfig();

        $this->assertMatchesRegularExpression(
            '/\|\s*' . $this->storeId . '\s*\|\s*Magento\/blank\s*\|\s*\d+\s*\|\s*x\s*\|/',
            $this->executeDesignConfig()
        );
    }

    public function testStoreViewWithoutOverrideIsNotMarked(): void
    {
        $this->assertMatchesRegularExpression(
            '/\|\s*' . $this->storeId . '\s*\|\s*[^|]*\|\s*\d+\s*\|\s*\|/',
            $this->executeDesignConfig()
        );
    }

    protected function setUp(): void
    {
        $this->storeId = (int)Bootstrap::getObjectManager()->get(StoreManagerInterface::class)
            ->getStore('default')->getId();
        $this->deleteThemeConfig();
    }

    protected function tearDown(): void
    {
        $this->deleteThemeConfig();
    }

    private function executeDesignConfig(): string
    {
        $tester = new CommandTester(Bootstrap::getObjectManager()->create(ThemeDesignConfigCommand::class));
        $tester->execute([]);
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());

        return $tester->getDisplay();
    }

    private function deleteThemeConfig(): void
    {
        Bootstrap::getObjectManager()->get(ConfigInterface::class)
            ->deleteConfig('design/theme/theme_id', 'stores', $this->storeId);
        $this->reinitConfig();
    }

    private function reinitConfig(): void
    {
        Bootstrap::getObjectManager()->get(ReinitableConfigInterface::class)->reinit();
    }
}
