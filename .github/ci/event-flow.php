<?php
/**
 * FILE:      .github/ci/event-flow.php
 * AUTHOR:    M Alhassoun
 * WHAT:      Places real orders on a fresh Magento install and runs the real invoice, shipment, hold and cancel
 *            services, with SmsQueue replaced by a recorder. Checks which SMS events the module asks to send for
 *            each step: exactly one per customer-visible change, never a second status SMS.
 * WHY:       Unit tests cannot see which observers Magento fires together; 1.1.x sent two SMS on cancel and ship.
 * USAGE:     php .github/ci/event-flow.php   (from the Magento root; run by magento-install.yml). Exit 1 on mismatch.
 * DEPENDS:   Installed Magento with KwtSms_SmsIntegration, flat rate shipping and check/money order (both default on).
 *            Sends nothing: the recorder never calls the gateway. The phone is the unassigned 999 test number.
 */
declare(strict_types=1);

use KwtSms\SmsIntegration\Model\SmsQueue;
use KwtSms\SmsIntegration\Model\SmsSender;
use Magento\Framework\App\Bootstrap;

require getcwd() . '/app/bootstrap.php';

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(\Magento\Framework\App\State::class)->setAreaCode('adminhtml');

$writer = $om->get(\Magento\Framework\App\Config\Storage\WriterInterface::class);
$writer->save('kwtsms/general/enabled', '1');
$om->get(\Magento\Framework\App\Config\ReinitableConfigInterface::class)->reinit();

// Recorder: same type as SmsQueue, so every observer gets it; it never reaches the gateway.
$recorder = new class extends SmsQueue {
    /** @var string[] */
    public array $events = [];

    /** @var array<int|null> */
    public array $stores = [];

    public function __construct()
    {
    }

    public function send(
        string $recipient,
        string $message,
        string $eventType,
        ?string $relatedEntityId = null,
        ?string $relatedEntityType = null,
        ?int $storeId = null
    ): void {
        $this->stores[] = $storeId;
        $this->events[] = $eventType;
    }
};
// The low stock job is a cron job and sends without the queue: its sender writes to the same recorder.
$sender = new class($recorder) extends SmsSender {
    /** @var SmsQueue */
    private SmsQueue $recorder;

    public function __construct(SmsQueue $recorder)
    {
        $this->recorder = $recorder;
    }

    public function send(
        string|array $recipients,
        string $message,
        string $eventType,
        ?string $relatedEntityId = null,
        ?string $relatedEntityType = null,
        ?int $storeId = null,
        ?int $timeout = null
    ): array {
        $this->recorder->send(implode(',', (array) $recipients), $message, $eventType, null, null, $storeId);
        return ['success' => true, 'sent' => 1, 'failed' => 0, 'error' => null];
    }
};
// the production ObjectManager has no addSharedInstance(); put the recorder into its shared
// instance list directly, so observers built after this line receive it.
\Closure::bind(function () use ($recorder, $sender) {
    $this->_sharedInstances[SmsQueue::class] = $recorder;
    $this->_sharedInstances[SmsSender::class] = $sender;
}, $om, get_class($om))();

function setFlag($om, string $path, string $value): void
{
    $om->get(\Magento\Framework\App\Config\Storage\WriterInterface::class)->save($path, $value);
    $om->get(\Magento\Framework\App\Config\ReinitableConfigInterface::class)->reinit();
}

$product = $om->create(\Magento\Catalog\Api\Data\ProductInterface::class);
$product->setSku('kwtsms-ci-' . gmdate('YmdHis'))->setName('kwtSMS CI product')->setAttributeSetId(4)
    ->setTypeId('simple')->setPrice(5)->setStatus(1)->setVisibility(4)->setWebsiteIds([1])
    ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 0, 'qty' => 100, 'is_in_stock' => 1]);
$product = $om->get(\Magento\Catalog\Api\ProductRepositoryInterface::class)->save($product);

function placeOrder($om, $product): \Magento\Sales\Model\Order
{
    $cartManagement = $om->get(\Magento\Quote\Api\CartManagementInterface::class);
    $cartRepository = $om->get(\Magento\Quote\Api\CartRepositoryInterface::class);
    $quote = $cartRepository->get($cartManagement->createEmptyCart());
    $quote->setStoreId(1)->setCustomerEmail('ci@example.com')->setCustomerIsGuest(true);
    $quote->addProduct($om->get(\Magento\Catalog\Api\ProductRepositoryInterface::class)->get($product->getSku()), 1);
    $address = [
        'firstname' => 'CI', 'lastname' => 'Buyer', 'street' => 'Street 1', 'city' => 'Kuwait City',
        'country_id' => 'KW', 'postcode' => '13001', 'telephone' => '99912345678',
    ];
    $quote->getBillingAddress()->addData($address);
    $quote->getShippingAddress()->addData($address)->setCollectShippingRates(true)->collectShippingRates()
        ->setShippingMethod('flatrate_flatrate');
    $quote->setPaymentMethod('checkmo');
    $quote->getPayment()->importData(['method' => 'checkmo']);
    $quote->collectTotals();
    $cartRepository->save($quote);
    $orderId = $cartManagement->placeOrder($quote->getId());
    return $om->create(\Magento\Sales\Model\Order::class)->load($orderId);
}

$failures = 0;
function step(string $name, callable $action, array $expected, $recorder): void
{
    global $failures;
    $recorder->events = [];
    $action();
    $got = $recorder->events;
    $ok = $got === $expected;
    $failures += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ': expected ' . json_encode($expected) . ' got ' . json_encode($got) . "\n";
}

$invoiceOrder = $om->get(\Magento\Sales\Api\InvoiceOrderInterface::class);
$shipOrder = $om->get(\Magento\Sales\Api\ShipOrderInterface::class);
$orderManagement = $om->get(\Magento\Sales\Api\OrderManagementInterface::class);

// Defaults: status change on, shipped on, cancelled on, invoiced off, refunded off.
$o1 = null;
step('new order', function () use (&$o1, $om, $product) { $o1 = placeOrder($om, $product); }, ['order_new'], $recorder);
step('invoice (invoice SMS off)', function () use (&$o1, $invoiceOrder) { $invoiceOrder->execute((int) $o1->getId()); },
    ['order_status_change'], $recorder);
step('ship', function () use (&$o1, $shipOrder) { $shipOrder->execute((int) $o1->getId()); }, ['order_shipped'], $recorder);

$o2 = placeOrder($om, $product);
step('cancel', function () use ($o2, $orderManagement) { $orderManagement->cancel((int) $o2->getId()); },
    ['order_cancelled'], $recorder);

$o3 = placeOrder($om, $product);
step('hold (manual status change)', function () use ($o3, $orderManagement) { $orderManagement->hold((int) $o3->getId()); },
    ['order_status_change'], $recorder);

setFlag($om, 'kwtsms/integrations/order_invoiced', '1');
$o4 = placeOrder($om, $product);
step('invoice (invoice SMS on)', function () use ($o4, $invoiceOrder) { $invoiceOrder->execute((int) $o4->getId()); },
    ['order_invoiced'], $recorder);

// Settings of the order's store view are used, also when the change is made in the admin area.
$writer->save('kwtsms/integrations/order_cancelled', '0', 'stores', 1);
$writer->save('kwtsms/integrations/order_status_change', '0', 'stores', 1);
$om->get(\Magento\Framework\App\Config\ReinitableConfigInterface::class)->reinit();
$o5 = placeOrder($om, $product);
step('cancel (cancel SMS off for this store)', function () use ($o5, $orderManagement) {
    $orderManagement->cancel((int) $o5->getId());
}, [], $recorder);
if (array_unique($recorder->stores) !== [1]) {
    $failures++;
    echo 'FAIL store id: ' . json_encode($recorder->stores) . "\n";
}

// Search box of the log page: rows are found through the fulltext index.
$resource = $om->get(\Magento\Framework\App\ResourceConnection::class);
$table = $resource->getTableName('kwtsms_sms_log');
$resource->getConnection()->insert($table, ['recipient' => '99912345678', 'message' => 'Searchword test', 'event_type' => 'ci']);
$grid = $om->create('KwtSms\SmsIntegration\Model\ResourceModel\SmsLog\Grid\Collection');
$filter = $om->create(\Magento\Framework\Api\Filter::class)->setField('fulltext')->setValue('Searchword');
$om->get(\Magento\Framework\View\Element\UiComponent\DataProvider\FulltextFilter::class)->apply($grid, $filter);
$found = $grid->getSize();
$failures += $found === 1 ? 0 : 1;
echo ($found === 1 ? 'PASS' : 'FAIL') . " log search: $found row(s)\n";

// Old log entries are deleted after the days in the settings.
$resource->getConnection()->update($table, ['created_at' => gmdate('Y-m-d H:i:s', time() - 10 * 86400)]);
$om->get(\KwtSms\SmsIntegration\Cron\CleanOldLogs::class)->execute();
$kept = (int) $resource->getConnection()->fetchOne("SELECT COUNT(*) FROM $table");
setFlag($om, 'kwtsms/general/log_retention_days', '7');
$om->get(\KwtSms\SmsIntegration\Cron\CleanOldLogs::class)->execute();
$left = (int) $resource->getConnection()->fetchOne("SELECT COUNT(*) FROM $table");
$ok = $kept > 0 && $left === 0;
$failures += $ok ? 0 : 1;
echo ($ok ? 'PASS' : 'FAIL') . " log retention: $kept row(s) at 90 days, $left at 7 days\n";

// The template edit page draws its form.
$om->get(\Magento\Framework\App\RequestInterface::class)->setParam('id', 1);
$om->get(\Magento\Framework\View\DesignInterface::class)->setDesignTheme('Magento/backend', 'adminhtml');
try {
    $html = $om->create(\KwtSms\SmsIntegration\Block\Adminhtml\Template\Edit::class)
        ->setTemplate('KwtSms_SmsIntegration::template/edit.phtml')
        ->toHtml();
} catch (\Throwable $e) {
    $html = '';
    echo get_class($e) . ': ' . $e->getMessage() . "\n";
}
$ok = strpos($html, 'name="message_en"') !== false;
$failures += $ok ? 0 : 1;
echo ($ok ? 'PASS' : 'FAIL') . " template edit page\n";

// Low stock: one SMS, then none until the product is restocked.
$writer->save('kwtsms/integrations/admin_low_stock', '1');
$writer->save('kwtsms/admin_alerts/phone_numbers', '96550000000');
$om->get(\Magento\Framework\App\Config\ReinitableConfigInterface::class)->reinit();
$stockRegistry = $om->get(\Magento\CatalogInventory\Api\StockRegistryInterface::class);
$stockItem = $stockRegistry->getStockItemBySku($product->getSku());
$stockItem->setQty(2)->setIsInStock(true);
$stockRegistry->updateStockItemBySku($product->getSku(), $stockItem);
$lowStock = $om->create(\KwtSms\SmsIntegration\Cron\LowStockAlert::class);
step('low stock', [$lowStock, 'execute'], ['admin_low_stock'], $recorder);
step('low stock, second run', [$lowStock, 'execute'], [], $recorder);

// Uninstall (last step): settings and tables are gone.
$om->create(\KwtSms\SmsIntegration\Setup\Uninstall::class)->uninstall(
    $om->create(\Magento\Setup\Module\Setup::class),
    $om->create(\Magento\Setup\Model\ModuleContext::class, ['version' => '1.0.0'])
);
$rows = (int) $resource->getConnection()->fetchOne(
    'SELECT COUNT(*) FROM ' . $resource->getTableName('core_config_data') . " WHERE path LIKE 'kwtsms/%'"
);
$tables = count($resource->getConnection()->getTables('%kwtsms%'));
$patches = (int) $resource->getConnection()->fetchOne(
    'SELECT COUNT(*) FROM ' . $resource->getTableName('patch_list') . " WHERE patch_name LIKE 'KwtSms%'"
);
$ok = $rows === 0 && $tables === 0 && $patches === 0;
$failures += $ok ? 0 : 1;
echo ($ok ? 'PASS' : 'FAIL') . " uninstall: $rows setting(s), $tables table(s), $patches patch(es) left\n";

echo $failures === 0 ? "event flow: all steps pass\n" : "event flow: $failures step(s) failed\n";
exit($failures === 0 ? 0 : 1);
