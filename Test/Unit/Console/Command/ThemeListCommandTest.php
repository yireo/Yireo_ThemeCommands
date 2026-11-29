<?php declare(strict_types=1);

namespace Yireo\ThemeCommands\Test\Unit\Console\Command;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Theme\Model\ResourceModel\Theme\Collection as ThemeCollection;
use Magento\Theme\Model\ResourceModel\Theme\CollectionFactory as ThemeCollectionFactory;
use Magento\Theme\Model\Theme;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ThemeCommands\Console\Command\ThemeListCommand;

class ThemeListCommandTest extends TestCase
{
    public function testCircularParentThemesDoNotRecurseEndlessly(): void
    {
        $themeA = $this->createTheme(1, 'Yireo/a', 'Theme A');
        $themeB = $this->createTheme(2, 'Yireo/b', 'Theme B');
        $themeA->method('getParentTheme')->willReturn($themeB);
        $themeB->method('getParentTheme')->willReturn($themeA);

        $tester = $this->execute([$themeA, $themeB], ['--json' => true]);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $data = json_decode($tester->getDisplay(), true);
        $this->assertSame(['unknown', 'unknown'], array_column($data, 'type'));
    }

    public function testThemeTypeIsInheritedFromParent(): void
    {
        $parent = $this->createTheme(1, 'Hyva/default', 'Hyva');
        $child = $this->createTheme(2, 'Yireo/child', 'Child');
        $child->method('getParentTheme')->willReturn($parent);

        $tester = $this->execute([$child], ['--type' => 'hyva']);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('Yireo/child', $tester->getDisplay());
    }

    public function testThemeTitleIsEscapedInTable(): void
    {
        $theme = $this->createTheme(1, 'Magento/luma', "<fg=red>Evil\e[2J</>");

        $tester = $this->execute([$theme], []);

        $this->assertStringContainsString("<fg=red>Evil[2J</>", $tester->getDisplay());
        $this->assertStringNotContainsString("\e", $tester->getDisplay());
    }

    public function testJsonFlagWithoutValueOutputsJson(): void
    {
        $theme = $this->createTheme(3, 'Magento/luma', 'Magento Luma', 'frontend', 2);
        $command = $this->createCommand([$theme]);
        $output = new BufferedOutput();

        $statusCode = $command->run(new ArgvInput(['bin/magento', '--json']), $output);

        $this->assertSame(Command::SUCCESS, $statusCode);
        $this->assertSame([
            [
                'id' => 3,
                'name' => 'Magento Luma',
                'path' => 'Magento/luma',
                'area' => 'frontend',
                'type' => 'luma',
                'parentId' => 2,
                'active' => false,
            ],
        ], json_decode($output->fetch(), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testTableIsRenderedWithoutJsonFlag(): void
    {
        $theme = $this->createTheme(3, 'Magento/luma', 'Magento Luma');

        $tester = $this->execute([$theme], []);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertMatchesRegularExpression(
            '/\|\s*ID\s*\|\s*Theme\s*\|\s*Path\s*\|\s*Area\s*\|\s*Parent ID\s*\|\s*Type\s*\|\s*Active\s*\|/',
            $tester->getDisplay()
        );
        $this->assertMatchesRegularExpression(
            '/\|\s*3\s*\|\s*Magento Luma\s*\|\s*Magento\/luma\s*\|\s*frontend\s*\|\s*\|\s*luma\s*\|\s*No\s*\|/',
            $tester->getDisplay()
        );
    }

    #[DataProvider('getThemeTypes')]
    public function testThemesAreFilteredByType(string $type, array $expectedPaths): void
    {
        $themes = [
            $this->createTheme(1, 'Magento/luma', 'Luma'),
            $this->createTheme(2, 'Hyva/default', 'Hyva'),
            $this->createTheme(3, 'Yireo/orphan', 'Orphan'),
        ];

        $tester = $this->execute($themes, ['--json' => true, '--type' => $type]);

        $data = json_decode($tester->getDisplay(), true);
        $this->assertSame($expectedPaths, array_column($data, 'path'));
    }

    public static function getThemeTypes(): array
    {
        return [
            ['luma', ['Magento/luma']],
            ['hyva', ['Hyva/default']],
            ['unknown', ['Yireo/orphan']],
        ];
    }

    public function testThemeIsActiveWhenUsedByStore(): void
    {
        $themes = [
            $this->createTheme(3, 'Magento/luma', 'Luma'),
            $this->createTheme(4, 'Hyva/default', 'Hyva'),
        ];

        $store = $this->createMock(Store::class);
        $store->method('getCode')->willReturn('default');
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')
            ->with('design/theme/theme_id', ScopeInterface::SCOPE_STORE, 'default')
            ->willReturn('4');

        $tester = $this->execute($themes, ['--json' => true], [$store], $scopeConfig);

        $data = json_decode($tester->getDisplay(), true);
        $this->assertSame([false, true], array_column($data, 'active'));
    }

    public function testTooDeepParentChainIsUnknown(): void
    {
        $theme = $this->createTheme(100, 'Magento/luma', 'Luma');
        for ($id = 99; $id >= 88; $id--) {
            $child = $this->createTheme($id, 'Yireo/child' . $id, 'Child ' . $id);
            $child->method('getParentTheme')->willReturn($theme);
            $theme = $child;
        }

        $tester = $this->execute([$theme], ['--json' => true]);

        $data = json_decode($tester->getDisplay(), true);
        $this->assertSame(['unknown'], array_column($data, 'type'));
    }

    private function createTheme(
        int $id,
        string $path,
        string $title,
        string $area = 'frontend',
        ?int $parentId = null
    ): Theme&MockObject {
        $theme = $this->createMock(Theme::class);
        $theme->method('getId')->willReturn($id);
        $theme->method('getThemePath')->willReturn($path);
        $theme->method('getArea')->willReturn($area);
        $theme->method('__call')->willReturnCallback(
            fn(string $method) => match ($method) {
                'getThemeTitle' => $title,
                'getParentId' => $parentId,
                default => null,
            }
        );

        return $theme;
    }

    private function createCommand(
        array $themes,
        array $stores = [],
        ?ScopeConfigInterface $scopeConfig = null
    ): ThemeListCommand {
        $collection = $this->createMock(ThemeCollection::class);
        $collection->method('getItems')->willReturn($themes);
        $collectionFactory = $this->createMock(ThemeCollectionFactory::class);
        $collectionFactory->method('create')->willReturn($collection);

        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($stores);

        return new ThemeListCommand(
            $collectionFactory,
            $scopeConfig ?? $this->createMock(ScopeConfigInterface::class),
            $storeManager
        );
    }

    private function execute(
        array $themes,
        array $options,
        array $stores = [],
        ?ScopeConfigInterface $scopeConfig = null
    ): CommandTester {
        $tester = new CommandTester($this->createCommand($themes, $stores, $scopeConfig));
        $tester->execute($options);

        return $tester;
    }
}
