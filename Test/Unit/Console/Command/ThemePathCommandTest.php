<?php declare(strict_types=1);

namespace Yireo\ThemeCommands\Test\Unit\Console\Command;

use Magento\Framework\Component\ComponentRegistrar;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ThemeCommands\Console\Command\ThemePathCommand;

class ThemePathCommandTest extends TestCase
{
    public function testKnownThemePrintsPath(): void
    {
        $componentRegistrar = $this->createMock(ComponentRegistrar::class);
        $componentRegistrar->expects($this->once())
            ->method('getPath')
            ->with(ComponentRegistrar::THEME, 'frontend/Magento/luma')
            ->willReturn('/var/www/html/vendor/magento/theme-frontend-luma');

        $tester = $this->execute($componentRegistrar, 'Magento/luma');

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertSame('/var/www/html/vendor/magento/theme-frontend-luma', trim($tester->getDisplay(), " \f\n\r\t\v\x00"));
    }

    public function testUnknownThemeIsRejected(): void
    {
        $componentRegistrar = $this->createMock(ComponentRegistrar::class);
        $componentRegistrar->method('getPath')->willReturn(null);

        $tester = $this->execute($componentRegistrar, 'Foo/unknown');

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('Unknown theme: Foo/unknown', $tester->getDisplay());
    }

    public function testUnknownThemeNameIsEscapedInOutput(): void
    {
        $componentRegistrar = $this->createMock(ComponentRegistrar::class);
        $componentRegistrar->method('getPath')->willReturn(null);

        $tester = $this->execute($componentRegistrar, "<fg=red>Evil\e[2J</>");

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('<fg=red>Evil[2J</>', $tester->getDisplay());
        $this->assertStringNotContainsString("\e", $tester->getDisplay());
    }

    private function execute(ComponentRegistrar $componentRegistrar, string $theme): CommandTester
    {
        $tester = new CommandTester(new ThemePathCommand($componentRegistrar));
        $tester->execute(['theme' => $theme]);

        return $tester;
    }
}
