<?php
/**
 * Clears the refused-login notice when the kwtSMS settings are saved. The next call sets it again if needed.
 */
declare(strict_types=1);

namespace KwtSms\SmsIntegration\Observer;

use KwtSms\SmsIntegration\Model\LoginState;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class ConfigSaveAfter implements ObserverInterface
{
    /**
     * @var LoginState
     */
    private LoginState $loginState;

    /**
     * @param LoginState $loginState
     */
    public function __construct(LoginState $loginState)
    {
        $this->loginState = $loginState;
    }

    /**
     * Clear the notice. Magento lists the hidden password as changed on every save, so there is nothing to compare.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $this->loginState->clear();
    }
}
