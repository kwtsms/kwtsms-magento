<?php
/**
 * FILE:      Test/Unit/Cron/LowStockAlertTest.php
 * AUTHOR:    M Alhassoun
 * WHAT:      Unit tests for the low stock cron: one SMS per product until it is restocked.
 * WHY:       The cron runs every day; a product that stays low must not send every day.
 * USAGE:     vendor/bin/phpunit app/code/KwtSms/SmsIntegration/Test/Unit/
 * DEPENDS:   PHPUnit, magento/framework, module-catalog, module-catalog-inventory (mocked).
 */
declare(strict_types=1);

namespace KwtSms\SmsIntegration\Test\Unit\Cron;

use KwtSms\SmsIntegration\Cron\LowStockAlert;
use KwtSms\SmsIntegration\Model\Config;
use KwtSms\SmsIntegration\Model\SmsSender;
use KwtSms\SmsIntegration\Model\TemplateProcessor;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\CatalogInventory\Model\ResourceModel\Stock\Item as StockItemResource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\FlagManager;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class LowStockAlertTest extends TestCase
{
    /**
     * Saved flag data, kept between runs.
     *
     * @var mixed
     */
    private $flag = null;

    /**
     * Product ids sent, in order.
     *
     * @var array
     */
    private array $sent = [];

    /**
     * Answer of the sender.
     *
     * @var array
     */
    private array $answer = ['sent' => 1, 'failed' => 0, 'error' => null];

    private function runCron(array $lowIds, bool $stopAtSend = false): void
    {
        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn(true);
        $config->method('isIntegrationEnabled')->willReturn(true);
        $config->method('getAdminPhones')->willReturn(['96550000000']);

        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchPairs')->willReturn(array_fill_keys($lowIds, '2.0000'));
        $stock = $this->createMock(StockItemResource::class);
        $stock->method('getConnection')->willReturn($connection);

        $product = $this->createMock(ProductInterface::class);
        $product->method('getName')->willReturn('Tea');
        $product->method('getSku')->willReturn('T1');
        $products = $this->createMock(ProductRepositoryInterface::class);
        $products->method('getById')->willReturn($product);

        $templates = $this->createMock(TemplateProcessor::class);
        $templates->method('render')->willReturnCallback(static function (string $event, array $variables): string {
            self::assertSame('Demo Store', $variables['store_name']);
            return 'Low stock';
        });

        $store = $this->createMock(StoreInterface::class);
        $store->method('getName')->willReturn('Demo Store');
        $stores = $this->createMock(StoreManagerInterface::class);
        $stores->method('getDefaultStoreView')->willReturn($store);

        $sender = $this->createMock(SmsSender::class);
        $sender->method('send')->willReturnCallback(function ($phone, $text, $event, $id) use ($stopAtSend) {
            $this->sent[] = (int) $id;
            if ($stopAtSend) {
                throw new \RuntimeException('stopped');
            }
            return $this->answer;
        });

        $flags = $this->createMock(FlagManager::class);
        $flags->method('getFlagData')->willReturnCallback(function () {
            return $this->flag;
        });
        $flags->method('saveFlag')->willReturnCallback(function ($code, $value) {
            $this->flag = $value;
            return true;
        });

        $cron = new LowStockAlert(
            $config,
            $sender,
            $templates,
            $stock,
            $products,
            $this->createMock(ScopeConfigInterface::class),
            new NullLogger(),
            $flags,
            $stores
        );
        $cron->execute();
    }

    public function testOneSmsUntilTheProductIsRestocked(): void
    {
        $this->runCron([1, 2]);
        $this->runCron([1, 2]);
        $this->assertSame([1, 2], $this->sent);

        $this->runCron([2, 3]);
        $this->assertSame([1, 2, 3], $this->sent);

        $this->runCron([1, 2, 3]);
        $this->assertSame([1, 2, 3, 1], $this->sent);
    }

    public function testAlertsAgainWhenNothingWasSent(): void
    {
        $this->answer = ['sent' => 0, 'failed' => 0, 'error' => 'Account balance is zero.'];
        $this->runCron([1]);
        $this->answer = ['sent' => 0, 'failed' => 1, 'error' => 'ERR010: No balance'];
        $this->runCron([1]);
        $this->answer = ['sent' => 0, 'failed' => 1, 'error' => 'System error: timeout'];
        $this->runCron([1]);
        $this->runCron([1]);
        $this->assertSame([1, 1, 1], $this->sent);
    }

    public function testAtMostTwentyProductsPerRun(): void
    {
        $this->runCron(range(1, 25));
        $this->assertSame(range(1, 20), $this->sent);
        $this->runCron(range(1, 25));
        $this->assertSame(range(1, 25), $this->sent);
    }

    public function testAStoppedRunDoesNotSendTheSameProductAgain(): void
    {
        $this->runCron([1, 2], true);
        $this->runCron([1, 2]);
        $this->assertSame([1, 2], $this->sent);
    }
}
