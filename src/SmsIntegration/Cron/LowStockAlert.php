<?php
/**
 * Low Stock Alert Cron Job.
 *
 * Checks product inventory levels and sends SMS alerts to admin phone numbers
 * when stock falls below the configured threshold.
 *
 * @see \KwtSms\SmsIntegration\Model\SmsSender
 * @see \KwtSms\SmsIntegration\Model\TemplateProcessor
 */
declare(strict_types=1);

namespace KwtSms\SmsIntegration\Cron;

use KwtSms\SmsIntegration\Model\Config;
use KwtSms\SmsIntegration\Model\SmsSender;
use KwtSms\SmsIntegration\Model\TemplateProcessor;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\CatalogInventory\Model\ResourceModel\Stock\Item as StockItemResource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\FlagManager;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class LowStockAlert
{
    private const FLAG_ALERTED = 'kwtsms_low_stock_alerted';

    /** Products per run, so a store with many low products does not use up its balance at once. */
    private const MAX_PER_RUN = 20;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var SmsSender
     */
    private SmsSender $smsSender;

    /**
     * @var TemplateProcessor
     */
    private TemplateProcessor $templateProcessor;

    /**
     * @var StockItemResource
     */
    private StockItemResource $stockItemResource;

    /**
     * @var ProductRepositoryInterface
     */
    private ProductRepositoryInterface $productRepository;

    /**
     * @var ScopeConfigInterface
     */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * @var FlagManager
     */
    private FlagManager $flagManager;

    /**
     * @var StoreManagerInterface
     */
    private StoreManagerInterface $storeManager;

    /**
     * @param Config $config
     * @param SmsSender $smsSender
     * @param TemplateProcessor $templateProcessor
     * @param StockItemResource $stockItemResource
     * @param ProductRepositoryInterface $productRepository
     * @param ScopeConfigInterface $scopeConfig
     * @param LoggerInterface $logger
     * @param FlagManager $flagManager
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        Config $config,
        SmsSender $smsSender,
        TemplateProcessor $templateProcessor,
        StockItemResource $stockItemResource,
        ProductRepositoryInterface $productRepository,
        ScopeConfigInterface $scopeConfig,
        LoggerInterface $logger,
        FlagManager $flagManager,
        StoreManagerInterface $storeManager
    ) {
        $this->config = $config;
        $this->smsSender = $smsSender;
        $this->templateProcessor = $templateProcessor;
        $this->stockItemResource = $stockItemResource;
        $this->productRepository = $productRepository;
        $this->scopeConfig = $scopeConfig;
        $this->logger = $logger;
        $this->flagManager = $flagManager;
        $this->storeManager = $storeManager;
    }

    /**
     * Check for low-stock products and send admin SMS alerts.
     *
     * Queries stock items that are still in stock but have a quantity at or
     * below the configured threshold. For each matching product, an SMS
     * alert is sent to every configured admin phone number, once until the
     * product is no longer in the low-stock list.
     *
     * @return void
     */
    public function execute(): void
    {
        if (!$this->config->isEnabled()) {
            return;
        }

        if (!$this->config->isIntegrationEnabled('admin_low_stock')) {
            return;
        }

        $adminPhones = $this->config->getAdminPhones();
        if (empty($adminPhones)) {
            return;
        }

        $threshold = $this->getLowStockThreshold();
        $alertCount = 0;

        try {
            $lowStock = $this->getLowStock($threshold);

            // Products leave the list when they are restocked, so the next drop alerts again.
            $lowIds = array_keys($lowStock);
            $alerted = array_values(array_intersect((array) $this->flagManager->getFlagData(self::FLAG_ALERTED), $lowIds));
            $this->flagManager->saveFlag(self::FLAG_ALERTED, $alerted);

            $defaultStore = $this->storeManager->getDefaultStoreView();
            $storeName = $defaultStore ? (string) $defaultStore->getName() : '';

            foreach ($lowStock as $productId => $qty) {
                if ($alertCount >= self::MAX_PER_RUN) {
                    // The next run sends the rest
                    break;
                }
                if (in_array($productId, $alerted, true)) {
                    continue;
                }
                $productName = $this->getProductName($productId);
                $productSku = $this->getProductSku($productId);

                if ($productName === null) {
                    continue;
                }

                $variables = [
                    'product_name' => $productName,
                    'product_sku'  => $productSku ?? '',
                    'stock_qty'    => (int) $qty,
                    'store_name'   => $storeName,
                ];

                $message = $this->templateProcessor->render('admin_low_stock', $variables);
                if ($message === null) {
                    continue;
                }

                // Saved before the send, so a stopped run does not send again.
                $alerted[] = $productId;
                $this->flagManager->saveFlag(self::FLAG_ALERTED, $alerted);

                $mayHaveSent = false;
                foreach ($adminPhones as $adminPhone) {
                    $result = $this->smsSender->send(
                        $adminPhone,
                        $message,
                        'admin_low_stock',
                        (string) $productId,
                        'product'
                    );
                    // No attempt, or an ERR answer: kwtSMS did not take the message.
                    $mayHaveSent = $mayHaveSent || $result['sent'] > 0
                        || ($result['failed'] > 0 && !str_starts_with((string) $result['error'], 'ERR'));
                }

                if (!$mayHaveSent) {
                    // Nothing went out, so the next run tries again.
                    array_pop($alerted);
                    $this->flagManager->saveFlag(self::FLAG_ALERTED, $alerted);
                    continue;
                }

                $alertCount++;
            }
        } catch (\Exception $e) {
            $this->logger->error('kwtSMS: Low stock alert cron failed', [
                'message' => $e->getMessage(),
            ]);
        }

        $this->logger->info('kwtSMS: Low stock check completed', [
            'products_below_threshold' => $alertCount,
        ]);
    }

    /**
     * Products in stock with a quantity at or below the threshold: product ID => quantity.
     *
     * Read from the table: the stock item collection of Magento has no filters.
     *
     * @param int $threshold
     * @return array
     */
    private function getLowStock(int $threshold): array
    {
        $connection = $this->stockItemResource->getConnection();
        $select = $connection->select()
            ->from($this->stockItemResource->getMainTable(), ['product_id', 'qty'])
            ->where('qty > 0')
            ->where('qty <= ?', $threshold)
            ->where('is_in_stock = 1');

        return $connection->fetchPairs($select);
    }

    /**
     * Get the configured low stock threshold.
     *
     * Falls back to 5 if no value is configured.
     *
     * @return int
     */
    private function getLowStockThreshold(): int
    {
        $value = $this->scopeConfig->getValue(
            'kwtsms/admin_alerts/low_stock_threshold',
            ScopeInterface::SCOPE_STORE
        );
        return $value !== null && $value !== '' ? (int) $value : 5;
    }

    /**
     * Load a product name by its ID.
     *
     * @param int $productId
     * @return string|null
     */
    private function getProductName(int $productId): ?string
    {
        try {
            $product = $this->productRepository->getById($productId);
            return $product->getName();
        } catch (\Exception $e) {
            $this->logger->debug('kwtSMS: Could not load product for low stock alert', [
                'product_id' => $productId,
                'message'    => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Load a product SKU by its ID.
     *
     * @param int $productId
     * @return string|null
     */
    private function getProductSku(int $productId): ?string
    {
        try {
            $product = $this->productRepository->getById($productId);
            return $product->getSku();
        } catch (\Exception $e) {
            return null;
        }
    }
}
