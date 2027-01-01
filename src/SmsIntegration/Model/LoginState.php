<?php
/**
 * Remembers which saved kwtSMS login the gateway refused.
 *
 * One entry per API username, because each store view can have its own account.
 */
declare(strict_types=1);

namespace KwtSms\SmsIntegration\Model;

use Magento\Framework\FlagManager;
use Psr\Log\LoggerInterface;

class LoginState
{
    public const FLAG = 'kwtsms_login_refused';

    private const WRONG_LOGIN = 'ERR003';

    /**
     * @var FlagManager
     */
    private FlagManager $flagManager;

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * @param FlagManager $flagManager
     * @param LoggerInterface $logger
     */
    public function __construct(FlagManager $flagManager, LoggerInterface $logger)
    {
        $this->flagManager = $flagManager;
        $this->logger = $logger;
    }

    /**
     * Note the gateway's answer to a call made with a saved login.
     *
     * @param string $username
     * @param array $response
     * @return void
     */
    public function note(string $username, array $response): void
    {
        $refused = ($response['code'] ?? '') === self::WRONG_LOGIN;
        if (!$refused && ($response['result'] ?? '') !== 'OK') {
            return;
        }

        // A failure here must never turn a sent SMS into an error
        try {
            $list = $this->getRefused();
            if ($refused === in_array($username, $list, true)) {
                return;
            }
            $list = $refused ? array_merge($list, [$username]) : array_values(array_diff($list, [$username]));
            if ($list) {
                $this->flagManager->saveFlag(self::FLAG, $list);
            } else {
                $this->clear();
            }
        } catch (\Exception $e) {
            $this->logger->error('kwtSMS: Failed to save the login state', ['message' => $e->getMessage()]);
        }
    }

    /**
     * Whether kwtSMS refused a saved login on its last use.
     *
     * @return bool
     */
    public function isRefused(): bool
    {
        return $this->getRefused() !== [];
    }

    /**
     * Forget all refusals, for example after the settings are saved.
     *
     * @return void
     */
    public function clear(): void
    {
        $this->flagManager->deleteFlag(self::FLAG);
    }

    /**
     * API usernames that kwtSMS refused.
     *
     * @return string[]
     */
    private function getRefused(): array
    {
        $list = $this->flagManager->getFlagData(self::FLAG);

        return is_array($list) ? $list : [];
    }
}
