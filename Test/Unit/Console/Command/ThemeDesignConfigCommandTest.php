<?php declare(strict_types=1);

namespace Yireo\ThemeCommands\Test\Unit\Console\Command;

use ArrayIterator;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreRepository;
use Magento\Store\Model\Website;
use Magento\Store\Model\WebsiteRepository;
use Magento\Theme\Model\ResourceModel\Design\Config\Scope\Collection;
use Magento\Theme\Model\ResourceModel\Design\Config\Scope\CollectionFactory;
use Magento\Theme\Model\Theme;
use Magento\Theme\Model\Theme\ThemeProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ThemeCommands\Console\Command\ThemeDesignConfigCommand;

class ThemeDesignConfigCommandTest extends TestCase
{
    private const HEADER_PATTERN =
        '/\|\s*Website\s*\|\s*Website ID\s*\|\s*Store View\s*\|\s*Store View ID\s*\|\s*Theme\s*\|\s*Theme ID\s*\|\s*Override\s*\|/';

    private array $whereConditions = [];

    public function testRowValuesMatchHeaderOrder(): void
    {
        $tester = $this->execute(['9']);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertSame([
            ['path = ?', 'design/theme/theme_id'],
            ['scope = ?', 'websites'],
            ['scope_id = ?', 7],
            ['path = ?', 'design/theme/theme_id'],
            ['scope = ?', 'stores'],
            ['scope_id = ?', 8],
        ], $this->whereConditions);
        $display = $tester->getDisplay();
        $this->assertMatchesRegularExpression(self::HEADER_PATTERN, $display);
        $this->assertMatchesRegularExpression(
            '/\|\s*Example Website\s*\|\s*7\s*\|\s*Example Store View\s*\|\s*8\s*\|\s*Example\/theme\s*\|\s*9\s*\|\s*x\s*\|/',
            $display
        );
    }

    public function testOverrideIsEmptyWithoutScopeSpecificConfig(): void
    {
        $tester = $this->execute([]);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertMatchesRegularExpression(
            '/\|\s*Example Website\s*\|\s*7\s*\|\s*Example Store View\s*\|\s*8\s*\|\s*Example\/theme\s*\|\s*9\s*\|\s*\|/',
            $tester->getDisplay()
        );
    }

    public function testMissingWebsiteAndStoreAreShownEmpty(): void
    {
        $tester = $this->execute(['9'], false);

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertSame([], $this->whereConditions);
        $this->assertMatchesRegularExpression(self::HEADER_PATTERN, $tester->getDisplay());
        $this->assertMatchesRegularExpression(
            '/\|\s*\|\s*\|\s*\|\s*\|\s*Example\/theme\s*\|\s*9\s*\|\s*\|/',
            $tester->getDisplay()
        );
    }

    private function execute(array $configValues, bool $scopesExist = true): CommandTester
    {
        $designConfig = new DataObject([
            'store_website_id' => 7,
            'store_id' => 8,
            'theme_theme_id' => 9,
        ]);

        $collection = $this->createMock(Collection::class);
        $collection->method('getIterator')->willReturn(new ArrayIterator([$designConfig]));
        $collectionFactory = $this->createMock(CollectionFactory::class);
        $collectionFactory->method('create')->willReturn($collection);

        $websiteRepository = $this->createMock(WebsiteRepository::class);
        $storeRepository = $this->createMock(StoreRepository::class);
        if ($scopesExist) {
            $website = $this->createMock(Website::class);
            $website->method('getId')->willReturn(7);
            $website->method('getName')->willReturn('Example Website');
            $websiteRepository->method('get')->with(7)->willReturn($website);

            $store = $this->createMock(Store::class);
            $store->method('getId')->willReturn(8);
            $store->method('getName')->willReturn('Example Store View');
            $storeRepository->method('getById')->with(8)->willReturn($store);
        } else {
            $websiteRepository->method('get')->willThrowException(new NoSuchEntityException());
            $storeRepository->method('getById')->willThrowException(new NoSuchEntityException());
        }

        $theme = $this->createMock(Theme::class);
        $theme->method('getId')->willReturn(9);
        $theme->method('getCode')->willReturn('Example/theme');
        $themeProvider = $this->createMock(ThemeProvider::class);
        $themeProvider->method('getThemeById')->with(9)->willReturn($theme);

        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnCallback(
            function (string $condition, mixed $value) use ($select) {
                $this->whereConditions[] = [$condition, $value];
                return $select;
            }
        );
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchCol')->with($select)->willReturn($configValues);
        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($connection);
        $resourceConnection->method('getTableName')->willReturn('core_config_data');

        $command = new ThemeDesignConfigCommand(
            $collectionFactory,
            $websiteRepository,
            $storeRepository,
            $themeProvider,
            $resourceConnection
        );

        $tester = new CommandTester($command);
        $tester->execute([]);

        return $tester;
    }
}
