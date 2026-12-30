<?php
/**
 * FILE:      .github/ci/slow-gateway.php
 * AUTHOR:    M Alhassoun
 * WHAT:      Places one guest order and prints how long placeOrder() takes and what the SMS log holds.
 * WHY:       Shows how long a checkout waits when the SMS gateway does not answer.
 * USAGE:     php .github/ci/slow-gateway.php LABEL MODULE_ON(0|1)   (from the Magento root)
 * DEPENDS:   Installed Magento with KwtSms_SmsIntegration; www.kwtsms.com mapped to a host that does not answer.
 *            Sends nothing: stops when the name still points to a public address; dummy login, test mode on.
 */
declare(strict_types=1);

use Magento\Framework\App\Bootstrap;

require getcwd() . '/app/bootstrap.php';

$ip = gethostbyname('www.kwtsms.com');
if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
    fwrite(STDERR, "ABORT: the gateway name is not blocked\n");
    exit(2);
}
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(\Magento\Framework\App\State::class)->setAreaCode('adminhtml');
$writer = $om->get(\Magento\Framework\App\Config\Storage\WriterInterface::class);
$writer->save('kwtsms/general/enabled', $argv[2]);
$writer->save('kwtsms/general/test_mode', '1');
$writer->save('kwtsms/admin_alerts/phone_numbers', '50000001');
$om->get(\Magento\Framework\App\Config\ReinitableConfigInterface::class)->reinit();

$repo = $om->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);
$sku = 'slow-' . uniqid();
$product = $om->create(\Magento\Catalog\Api\Data\ProductInterface::class);
$product->setSku($sku)->setName('Test product ' . $sku)->setAttributeSetId(4)
    ->setTypeId('simple')->setPrice(5)->setStatus(1)->setVisibility(4)->setWebsiteIds([1])
    ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 0, 'qty' => 100, 'is_in_stock' => 1]);
$repo->save($product);

$carts = $om->get(\Magento\Quote\Api\CartManagementInterface::class);
$quotes = $om->get(\Magento\Quote\Api\CartRepositoryInterface::class);
$quote = $quotes->get($carts->createEmptyCart());
$quote->setStoreId(1)->setCustomerEmail('ci@example.com')->setCustomerIsGuest(true);
$quote->addProduct($repo->get($sku), 1);
$address = ['firstname' => 'CI', 'lastname' => 'Buyer', 'street' => 'Street 1', 'city' => 'Kuwait City',
    'country_id' => 'KW', 'postcode' => '13001', 'telephone' => '50000000'];
$quote->getBillingAddress()->addData($address);
$quote->getShippingAddress()->addData($address)->setCollectShippingRates(true)->collectShippingRates()
    ->setShippingMethod('flatrate_flatrate');
$quote->setPaymentMethod('checkmo');
$quote->getPayment()->importData(['method' => 'checkmo']);
$quote->collectTotals();
$quotes->save($quote);

$db = $om->get(\Magento\Framework\App\ResourceConnection::class)->getConnection();
$table = $db->getTableName('kwtsms_sms_log');
$last = (int) $db->fetchOne("SELECT MAX(entity_id) FROM $table");
$start = microtime(true);
$orderId = $carts->placeOrder($quote->getId());
printf("RESULT %s: order %s placed in %.1f s\n", $argv[1], $orderId, microtime(true) - $start);
foreach ($db->fetchAll("SELECT * FROM $table WHERE entity_id > $last") as $row) {
    echo '  log: ' . json_encode(array_diff_key($row, array_flip(['message']))) . "\n";
}
