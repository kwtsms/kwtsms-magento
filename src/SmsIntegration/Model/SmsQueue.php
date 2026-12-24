<?php
/**
 * SMS queue: keeps the messages of the shopper's request in kwtsms_sms_log (status "queued") until the
 * store's cron sends them, so a checkout never waits for the SMS gateway.
 *
 * send() is called by the observers, run() by the kwtsms_send_queue cron job. When that cron job did not run
 * lately, send() sends at once with a short time limit.
 *
 * @see \KwtSms\SmsIntegration\Cron\SendQueue
 * @see \KwtSms\SmsIntegration\Model\SmsSender
 */
declare(strict_types=1);

namespace KwtSms\SmsIntegration\Model;

use KwtSms\SmsIntegration\Api\Data\SmsLogInterface;
use KwtSms\SmsIntegration\Model\Phone\Normalizer;
use KwtSms\SmsIntegration\Model\ResourceModel\SmsLog as SmsLogResource;

class SmsQueue
{
    public const JOB_CODE = 'kwtsms_send_queue';

    /** The cron job runs every minute; no finished run for this long means the store's cron is not running. */
    private const CRON_ALIVE_SECONDS = 600;

    /** An order SMS that waited longer than this is not sent any more. */
    private const MAX_AGE_SECONDS = 3600;

    private const BATCH = 50;

    /** Time limit of one API call, in seconds, when the shopper waits for it. */
    private const REQUEST_LIMIT = 5;

    /** After a call without an answer, the next call in the shopper's request waits this long. */
    private const SILENT_SECONDS = 60;

    /** One customer number gets at most this many SMS in one hour. Admin alerts are not counted. */
    private const MAX_PER_NUMBER = 10;

    /**
     * @var SmsSender
     */
    private SmsSender $smsSender;

    /**
     * @var SmsLogResource
     */
    private SmsLogResource $smsLogResource;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var Normalizer
     */
    private Normalizer $normalizer;

    /**
     * @var int
     */
    private int $silentSince = 0;

    /**
     * @param SmsSender $smsSender
     * @param SmsLogResource $smsLogResource
     * @param Config $config
     * @param Normalizer $normalizer
     */
    public function __construct(
        SmsSender $smsSender,
        SmsLogResource $smsLogResource,
        Config $config,
        Normalizer $normalizer
    ) {
        $this->smsSender = $smsSender;
        $this->smsLogResource = $smsLogResource;
        $this->config = $config;
        $this->normalizer = $normalizer;
    }

    /**
     * Queue one message for the cron job, or send it now when the store's cron is not running.
     *
     * The row is written in the transaction of the order: an order that is rolled back sends no SMS.
     *
     * @param string $recipient
     * @param string $message
     * @param string $eventType
     * @param string|null $relatedEntityId
     * @param string|null $relatedEntityType
     * @param int|null $storeId
     * @return void
     */
    public function send(
        string $recipient,
        string $message,
        string $eventType,
        ?string $relatedEntityId = null,
        ?string $relatedEntityType = null,
        ?int $storeId = null
    ): void {
        $config = $this->config->forStore($storeId);
        if (!$config->isEnabled()) {
            return;
        }
        $reason = null;
        if (!str_starts_with($eventType, 'admin_')
            && $this->countLastHour($recipient, $config->getDefaultCountryCode()) >= self::MAX_PER_NUMBER
        ) {
            $reason = 'Not sent: this number got ' . self::MAX_PER_NUMBER . ' SMS in the last hour.';
        }
        $cronAlive = $this->isCronAlive();
        if (!$cronAlive && time() - $this->silentSince < self::SILENT_SECONDS) {
            $reason = $reason ?? 'Not sent: kwtSMS did not answer the call before.';
        }
        if ($cronAlive || $reason !== null) {
            $this->smsLogResource->getConnection()->insert($this->smsLogResource->getMainTable(), [
                SmsLogInterface::RECIPIENT => $recipient,
                SmsLogInterface::MESSAGE => $message,
                SmsLogInterface::EVENT_TYPE => $eventType,
                SmsLogInterface::STATUS => $reason === null
                    ? SmsLogInterface::STATUS_QUEUED
                    : SmsLogInterface::STATUS_SKIPPED,
                SmsLogInterface::ERROR_CODE => $reason,
                SmsLogInterface::RELATED_ENTITY_ID => $relatedEntityId,
                SmsLogInterface::RELATED_ENTITY_TYPE => $relatedEntityType,
                SmsLogInterface::TEST_MODE => $config->isTestMode() ? 1 : 0,
                SmsLogInterface::STORE_ID => $storeId,
            ]);
            return;
        }
        $result = $this->smsSender->send(
            $recipient,
            $message,
            $eventType,
            $relatedEntityId,
            $relatedEntityType,
            $storeId,
            self::REQUEST_LIMIT
        );
        $this->silentSince = empty($result['no_answer']) ? 0 : time();
    }

    /**
     * Send the queued messages, oldest first. Each message is taken by one run only and is tried once.
     *
     * @return void
     */
    public function run(): void
    {
        $db = $this->smsLogResource->getConnection();
        $table = $this->smsLogResource->getMainTable();
        $rows = $db->fetchAll(
            $db->select()
                ->from($table, ['*', 'age' => new \Zend_Db_Expr('TIMESTAMPDIFF(SECOND, created_at, NOW())')])
                ->where('status = ?', SmsLogInterface::STATUS_QUEUED)
                ->order('entity_id ASC')
                ->limit(self::BATCH)
        );
        foreach ($rows as $row) {
            $mine = ['entity_id = ?' => (int) $row['entity_id'], 'status = ?' => SmsLogInterface::STATUS_QUEUED];
            if ((int) $row['age'] > self::MAX_AGE_SECONDS) {
                $db->update($table, [
                    SmsLogInterface::STATUS => SmsLogInterface::STATUS_SKIPPED,
                    SmsLogInterface::ERROR_CODE => 'Not sent: it waited more than one hour in the queue.',
                ], $mine);
                continue;
            }
            // taken: a second cron run gets 0 rows here, and a run that stops half-way never sends it again
            if ($db->update($table, [SmsLogInterface::STATUS => SmsLogInterface::STATUS_PENDING], $mine) !== 1) {
                continue;
            }
            $storeId = $row[SmsLogInterface::STORE_ID];
            $result = $this->smsSender->send(
                (string) $row[SmsLogInterface::RECIPIENT],
                (string) $row[SmsLogInterface::MESSAGE],
                (string) $row[SmsLogInterface::EVENT_TYPE],
                $row[SmsLogInterface::RELATED_ENTITY_ID],
                $row[SmsLogInterface::RELATED_ENTITY_TYPE],
                $storeId === null ? null : (int) $storeId
            );
            if ($this->smsSender->wasLogged()) {
                // SmsSender wrote its own log row with the result
                $db->delete($table, ['entity_id = ?' => (int) $row['entity_id']]);
            } else {
                $db->update($table, [
                    // sent, but SmsSender could not save its log row: keep this one, never as "failed"
                    SmsLogInterface::STATUS => empty($result['success'])
                        ? SmsLogInterface::STATUS_FAILED
                        : SmsLogInterface::STATUS_SENT,
                    SmsLogInterface::ERROR_CODE => mb_substr((string) ($result['error'] ?? ''), 0, 255),
                ], ['entity_id = ?' => (int) $row['entity_id']]);
            }
            if (!empty($result['no_answer'])) {
                // the gateway does not answer: the rest stays queued for the next minute
                break;
            }
        }
    }

    /**
     * Count the SMS of one number in the last hour, queued ones too, without the ones that were not sent.
     *
     * @param string $recipient
     * @param string $countryCode
     * @return int
     */
    private function countLastHour(string $recipient, string $countryCode): int
    {
        // a queued row has the number as typed, a sent row has it with the country code
        $phone = $this->normalizer->normalize(trim($recipient), $countryCode);
        $numbers = array_unique(array_filter([$recipient, $phone->isValid() ? $phone->getNormalized() : null]));
        $db = $this->smsLogResource->getConnection();

        return (int) $db->fetchOne(
            $db->select()
                ->from($this->smsLogResource->getMainTable(), [new \Zend_Db_Expr('COUNT(*)')])
                ->where('created_at > NOW() - INTERVAL 1 HOUR')
                ->where('recipient IN (?)', $numbers)
                ->where('status <> ?', SmsLogInterface::STATUS_SKIPPED)
                ->where("event_type NOT LIKE 'admin%'")
        );
    }

    /**
     * Did the cron job finish a run lately?
     *
     * @return bool
     */
    private function isCronAlive(): bool
    {
        $db = $this->smsLogResource->getConnection();

        return (bool) $db->fetchOne(
            $db->select()
                ->from($this->smsLogResource->getTable('cron_schedule'), ['schedule_id'])
                ->where('job_code = ?', self::JOB_CODE)
                ->where('status = ?', 'success')
                ->where('finished_at > ?', gmdate('Y-m-d H:i:s', time() - self::CRON_ALIVE_SECONDS))
                ->limit(1)
        );
    }
}
