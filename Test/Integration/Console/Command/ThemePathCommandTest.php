<?php declare(strict_types=1);

namespace Yireo\ThemeCommands\Test\Integration\Console\Command;

use Magento\Framework\Console\CommandListInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ThemeCommands\Console\Command\ThemePathCommand;

/**
 * @magentoAppIsolation enabled
 */
class ThemePathCommandTest extends TestCase
{
    public function testCommandIsRegistered(): void
    {
        $commands = Bootstrap::getObjectManager()->get(CommandListInterface::class)->getCommands();

        $this->assertArrayHasKey('yireo_themecommands_theme_path_command', $commands);
        $this->assertInstanceOf(ThemePathCommand::class, $commands['yireo_themecommands_theme_path_command']);
    }

    public function testExistingThemeReturnsThemeFolder(): void
    {
        $tester = $this->execute('Magento/luma');

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        $path = trim($tester->getDisplay(), " \f\n\r\t\v\x00");
        $this->assertDirectoryExists($path);
        $this->assertFileExists($path . '/theme.xml');
    }

    public function testUnknownThemeIsRejected(): void
    {
        $tester = $this->execute('Foo/unknown');

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('Unknown theme: Foo/unknown', $tester->getDisplay());
    }

    private function execute(string $theme): CommandTester
    {
        $tester = new CommandTester(Bootstrap::getObjectManager()->create(ThemePathCommand::class));
        $tester->execute(['theme' => $theme]);

        return $tester;
    }
}
