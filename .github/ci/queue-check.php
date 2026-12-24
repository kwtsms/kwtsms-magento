<?php
/**
 * FILE:      .github/ci/queue-check.php
 * AUTHOR:    M Alhassoun
 * WHAT:      Checks the SMS queue on an installed Magento: two runs at once send each message one time, a message
 *            older than one hour is not sent, and after a call without an answer the rest stays queued.
 * WHY:       A message sent twice costs the merchant credits and annoys the customer.
 * USAGE:     php .github/ci/queue-check.php   (from the Magento root). Exit 1 on a mismatch.
 * DEPENDS:   Installed Magento with KwtSms_SmsIntegration. Sends nothing: SmsSender is replaced by a recorder.
 */
declare(strict_types=1);

use KwtSms\SmsIntegration\Model\SmsQueue;
use KwtSms\SmsIntegration\Model\SmsSender;
use Magento\Framework\App\Bootstrap;

require getcwd() . '/app/bootstrap.php';

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(\Magento\Framework\App\State::class)->setAreaCode('crontab');
$db = $om->get(\Magento\Framework\App\ResourceConnection::class)->getConnection();
$table = $db->getTableName('kwtsms_sms_log');
$file = sys_get_temp_dir() . '/queue-check.txt';

$recorder = new class($file) extends SmsSender {
    /** @var string */
    public string $file;

    /** @var bool */
    public bool $silent = false;

    public function __construct(string $file)
    {
        $this->file = $file;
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
        usleep(20000);
        file_put_contents($this->file, $message . "\n", FILE_APPEND | LOCK_EX);
        return ['success' => !$this->silent, 'error' => $this->silent ? 'No answer' : null, 'no_answer' => $this->silent];
    }

    public function wasLogged(): bool
    {
        return !$this->silent;
    }
};
$queue = $om->create(SmsQueue::class, ['smsSender' => $recorder]);

if (($argv[1] ?? '') === 'run') {
    $queue->run();
    exit(0);
}

$fill = static function (int $count, string $prefix, int $age = 0) use ($db, $table): void {
    for ($i = 1; $i <= $count; $i++) {
        $db->insert($table, ['recipient' => '50000000', 'message' => "$prefix-$i", 'event_type' => 'order_new',
            'status' => 'queued', 'created_at' => new \Zend_Db_Expr("NOW() - INTERVAL $age SECOND")]);
    }
};
$sent = static fn (): array => is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [];
$count = static fn (string $status): int =>
    (int) $db->fetchOne("SELECT COUNT(*) FROM $table WHERE status = ?", [$status]);
$failures = 0;
$check = static function (string $name, bool $ok) use (&$failures): void {
    $failures += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n";
};

$db->delete($table);
file_put_contents($file, '');
$fill(40, 'two');
$jobs = [];
foreach ([1, 2] as $n) {
    $jobs[] = proc_open([PHP_BINARY, __FILE__, 'run'], [1 => STDOUT, 2 => STDERR], $pipes);
}
$codes = array_map('proc_close', $jobs);
$check('two runs at once end without an error', $codes === [0, 0]);
$check('each of 40 messages sent one time', count($sent()) === 40 && count(array_unique($sent())) === 40);
$check('nothing left in the queue', $count('queued') === 0 && $count('pending') === 0);

file_put_contents($file, '');
$fill(1, 'old', 3700);
$queue->run();
$check('a message older than one hour is not sent', $sent() === [] && $count('skipped') === 1);

$fill(3, 'silent');
$recorder->silent = true;
$queue->run();
$check('no answer: one try, the rest stays queued', count($sent()) === 1 && $count('failed') === 1 && $count('queued') === 2);
$db->delete($table);

$writer = $om->get(\Magento\Framework\App\Config\Storage\WriterInterface::class);
$writer->save('kwtsms/general/enabled', '1');
$om->get(\Magento\Framework\App\Config\ReinitableConfigInterface::class)->reinit();
$jobs = $db->getTableName('cron_schedule');
$now = new \Zend_Db_Expr('NOW()');
$db->delete($jobs, ['job_code = ?' => SmsQueue::JOB_CODE]);

file_put_contents($file, '');
$queue->send('50000000', 'first', 'order_new');
$queue->send('50000001', 'second', 'order_new');
$check('no cron and no answer: the next SMS makes no call', $sent() === ['first'] && $count('skipped') === 1);
\Closure::bind(function (): void {
    $this->silentSince = time() - 61;
}, $queue, SmsQueue::class)();
$queue->send('50000002', 'third', 'order_new');
$check('one minute later it calls again', $sent() === ['first', 'third']);

$db->delete($table);
$db->insert($jobs, ['job_code' => SmsQueue::JOB_CODE, 'status' => 'success', 'created_at' => $now,
    'scheduled_at' => $now, 'finished_at' => $now]);
$db->insert($table, ['recipient' => '96550000000', 'message' => 'sent', 'event_type' => 'order_new', 'status' => 'sent']);
for ($i = 1; $i <= 12; $i++) {
    $queue->send(['50000000', '+965 5000 0000', '0096550000000'][$i % 3], "cap-$i", 'order_new');
    $queue->send('50000009', "admin-$i", 'admin_new_order');
}
$queue->send('50000003', 'other', 'order_new');
$check('one number, written in 3 ways, gets 10 SMS in one hour, admin alerts all go', $count('queued') === 9 + 12 + 1 && $count('skipped') === 3);
$db->delete($table);
$db->delete($jobs, ['job_code = ?' => SmsQueue::JOB_CODE]);
exit($failures === 0 ? 0 : 1);
