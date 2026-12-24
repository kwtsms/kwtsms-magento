<?php
/**
 * Invoice Save After Observer.
 *
 * Sends an SMS notification when an invoice is created for an order.
 * Uses standard order template variables for message rendering.
 *
 * @see \KwtSms\SmsIntegration\Model\SmsQueue
 * @see \KwtSms\SmsIntegration\Model\TemplateProcessor
 */
declare(strict_types=1);

namespace KwtSms\SmsIntegration\Observer;

use KwtSms\SmsIntegration\Model\Config;
use KwtSms\SmsIntegration\Model\SmsQueue;
use KwtSms\SmsIntegration\Model\TemplateProcessor;
use KwtSms\SmsIntegration\Model\TemplateVariables\OrderVariables;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;

class InvoiceSaveAfter implements ObserverInterface
{
    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var SmsQueue
     */
    private SmsQueue $smsQueue;

    /**
     * @var TemplateProcessor
     */
    private TemplateProcessor $templateProcessor;

    /**
     * @var OrderVariables
     */
    private OrderVariables $orderVariables;

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * @param Config $config
     * @param SmsQueue $smsQueue
     * @param TemplateProcessor $templateProcessor
     * @param OrderVariables $orderVariables
     * @param LoggerInterface $logger
     */
    public function __construct(
        Config $config,
        SmsQueue $smsQueue,
        TemplateProcessor $templateProcessor,
        OrderVariables $orderVariables,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->smsQueue = $smsQueue;
        $this->templateProcessor = $templateProcessor;
        $this->orderVariables = $orderVariables;
        $this->logger = $logger;
    }

    /**
     * Execute observer for invoice save.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        try {
            $invoice = $observer->getEvent()->getInvoice();
            if ($invoice === null) {
                return;
            }

            $order = $invoice->getOrder();
            $storeId = (int) $order->getStoreId();
            $config = $this->config->forStore($storeId);
            if (!$config->isEnabled() || !$config->isIntegrationEnabled('order_invoiced')) {
                return;
            }

            $phone = $order->getBillingAddress()?->getTelephone();
            if (!$phone) {
                return;
            }

            $variables = $this->orderVariables->resolve($order);
            $storeLocale = $this->getStoreLocale($order);
            $message = $this->templateProcessor->render('order_invoiced', $variables, $storeLocale);

            if ($message !== null) {
                $this->smsQueue->send(
                    $phone,
                    $message,
                    'order_invoiced',
                    $order->getIncrementId(),
                    'order',
                    $storeId
                );
            }
        } catch (\Throwable $e) {
            $this->logger->error('kwtSMS: InvoiceSaveAfter observer failed', [
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Get the store locale from the order's store.
     *
     * @param \Magento\Sales\Model\Order $order
     * @return string|null
     */
    private function getStoreLocale(\Magento\Sales\Model\Order $order): ?string
    {
        try {
            return $order->getStore()->getConfig('general/locale/code');
        } catch (\Throwable $e) {
            return null;
        }
    }
}
