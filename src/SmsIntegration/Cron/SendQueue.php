<?php
/**
 * Cron job kwtsms_send_queue (every minute): sends the queued SMS.
 *
 * @see \KwtSms\SmsIntegration\Model\SmsQueue
 */
declare(strict_types=1);

namespace KwtSms\SmsIntegration\Cron;

use KwtSms\SmsIntegration\Model\SmsQueue;

class SendQueue
{
    /**
     * @var SmsQueue
     */
    private SmsQueue $smsQueue;

    /**
     * @param SmsQueue $smsQueue
     */
    public function __construct(SmsQueue $smsQueue)
    {
        $this->smsQueue = $smsQueue;
    }

    /**
     * Send the queued SMS.
     *
     * @return void
     */
    public function execute(): void
    {
        $this->smsQueue->run();
    }
}
