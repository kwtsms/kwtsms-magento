<?php
/**
 * System message on all admin pages after kwtSMS refused the saved login.
 */
declare(strict_types=1);

namespace KwtSms\SmsIntegration\Model\Notification;

use KwtSms\SmsIntegration\Model\LoginState;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Notification\MessageInterface;
use Magento\Framework\UrlInterface;

class LoginRefused implements MessageInterface
{
    private const ADMIN_RESOURCE = 'KwtSms_SmsIntegration::config_kwtsms';

    /**
     * @var LoginState
     */
    private LoginState $loginState;

    /**
     * @var AuthorizationInterface
     */
    private AuthorizationInterface $authorization;

    /**
     * @var UrlInterface
     */
    private UrlInterface $urlBuilder;

    /**
     * @var Escaper
     */
    private Escaper $escaper;

    /**
     * @param LoginState $loginState
     * @param AuthorizationInterface $authorization
     * @param UrlInterface $urlBuilder
     * @param Escaper $escaper
     */
    public function __construct(
        LoginState $loginState,
        AuthorizationInterface $authorization,
        UrlInterface $urlBuilder,
        Escaper $escaper
    ) {
        $this->loginState = $loginState;
        $this->authorization = $authorization;
        $this->urlBuilder = $urlBuilder;
        $this->escaper = $escaper;
    }

    /**
     * @inheritdoc
     */
    public function getIdentity()
    {
        return 'kwtsms_login_refused';
    }

    /**
     * @inheritdoc
     */
    public function isDisplayed()
    {
        return $this->authorization->isAllowed(self::ADMIN_RESOURCE) && $this->loginState->isRefused();
    }

    /**
     * @inheritdoc
     */
    public function getText()
    {
        $url = $this->urlBuilder->getUrl('adminhtml/system_config/edit', ['section' => 'kwtsms']);

        // dir: Arabic text in the left-to-right Magento admin
        return '<span dir="auto">' . $this->escaper->escapeHtml(__(
            'kwtSMS refused the saved API username or API password. No SMS is sent.'
            . ' Enter them again in the settings, click Login, then Save Config.'
        )) . ' <a href="' . $this->escaper->escapeUrl($url) . '">'
            . $this->escaper->escapeHtml(__('kwtSMS settings')) . '</a></span>';
    }

    /**
     * @inheritdoc
     */
    public function getSeverity()
    {
        return self::SEVERITY_CRITICAL;
    }
}
