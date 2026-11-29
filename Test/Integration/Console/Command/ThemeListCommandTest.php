<?php declare(strict_types=1);

namespace Yireo\ThemeCommands\Test\Integration\Console\Command;

use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\Console\CommandListInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ThemeCommands\Console\Command\ThemeListCommand;

/**
 * @magentoAppIsolation enabled
 */
class ThemeListCommandTest extends TestCase
{
    public function testCommandIsRegistered(): void
    {
        $commands = Bootstrap::getObjectManager()->get(CommandListInterface::class)->getCommands();

        $this->assertArrayHasKey('yireo_themecommands_theme_list_command', $commands);
        $this->assertInstanceOf(ThemeListCommand::class, $commands['yireo_themecommands_theme_list_command']);
    }

    public function testJsonContainsCoreThemes(): void
    {
        $themes = $this->getThemesByPath(['--json' => true]);

        $this->assertArrayHasKey('Magento/luma', $themes);
        $this->assertArrayHasKey('Magento/blank', $themes);
        $this->assertSame('luma', $themes['Magento/luma']['type']);
        $this->assertSame('frontend', $themes['Magento/luma']['area']);
        $this->assertSame((int)$themes['Magento/blank']['id'], (int)$themes['Magento/luma']['parentId']);
        foreach ($themes as $theme) {
            $this->assertContains($theme['area'], ['frontend', 'adminhtml']);
        }
    }

    public function testTypeFilterOnlyReturnsMatchingThemes(): void
    {
        $themes = $this->getThemesByPath(['--json' => true, '--type' => 'luma']);

        $this->assertArrayHasKey('Magento/luma', $themes);
        $this->assertSame(['luma'], array_values(array_unique(array_column($themes, 'type'))));
    }

    public function testThemeOfStoreViewIsActive(): void
    {
        $blankThemeId = (int)$this->getThemesByPath(['--json' => true])['Magento/blank']['id'];
        Bootstrap::getObjectManager()->get(MutableScopeConfigInterface::class)
            ->setValue('design/theme/theme_id', $blankThemeId, ScopeInterface::SCOPE_STORE, 'default');

        $themes = $this->getThemesByPath(['--json' => true]);

        $this->assertTrue($themes['Magento/blank']['active']);
        $this->assertFalse($themes['Magento/backend']['active']);
    }

    private function getThemesByPath(array $options): array
    {
        $tester = new CommandTester(Bootstrap::getObjectManager()->create(ThemeListCommand::class));
        $tester->execute($options);
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());

        return array_column(json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR), null, 'path');
    }
}
