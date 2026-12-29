<?php
/**
 * kwtSMS Integration for Magento 2
 * Test Connection button for system configuration
 */

declare(strict_types=1);

namespace KwtSms\SmsIntegration\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\View\Helper\SecureHtmlRenderer;

class TestConnection extends Field
{
    /**
     * @var SecureHtmlRenderer
     */
    private SecureHtmlRenderer $tagRenderer;

    /**
     * @param Context $context
     * @param SecureHtmlRenderer $tagRenderer
     * @param array $data
     */
    public function __construct(
        Context $context,
        SecureHtmlRenderer $tagRenderer,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->tagRenderer = $tagRenderer;
    }

    /**
     * Remove scope label
     *
     * @param AbstractElement $element
     * @return string
     */
    public function render(AbstractElement $element): string
    {
        $element->unsScope()->unsCanUseWebsiteValue()->unsCanUseDefaultValue();
        return parent::render($element);
    }

    /**
     * Return AJAX URL for test connection controller
     *
     * @return string
     */
    public function getAjaxUrl(): string
    {
        return $this->getUrl('kwtsms/gateway/testconnection');
    }

    /**
     * Generate button HTML with inline AJAX handler
     *
     * @param AbstractElement $element
     * @return string
     */
    protected function _getElementHtml(AbstractElement $element): string
    {
        // result colours use --kwtsms-* variables with the old literals as fallback.
        $ajaxUrl = $this->escapeJs($this->escapeUrl($this->getAjaxUrl()));

        $login = $this->escapeHtml(__('Login'));
        $textLoggingIn = $this->escapeJs(__('Logging in...'));
        $textLoggedIn = $this->escapeJs(__('Logged in! Balance:'));
        $textFailed = $this->escapeJs(__('Login failed.'));
        $textNetwork = $this->escapeJs(__('Request failed. Check your network and try again.'));

        $html = <<<HTML
<button id="kwtsms_test_connection_button" type="button" class="action-default scalable">
    <span>{$login}</span>
</button>
<span id="kwtsms_test_connection_result" style="margin-left: 10px;"></span>
HTML;

        $script = <<<SCRIPT
require(['jquery'], function($) {
    $('#kwtsms_test_connection_button').on('click', function() {
        var button = $(this);
        var resultSpan = $('#kwtsms_test_connection_result');
        var password = $('#kwtsms_gateway_password').val() || '';

        button.prop('disabled', true);
        resultSpan.text('{$textLoggingIn}').css('color', 'var(--kwtsms-text, #333)');

        $.ajax({
            url: '{$ajaxUrl}',
            type: 'POST',
            dataType: 'json',
            data: {
                form_key: window.FORM_KEY,
                username: $('#kwtsms_gateway_username').val() || '',
                // A saved password is shown as stars: leave it out, the saved one is used.
                password: /^\\*+$/.test(password) ? '' : password
            },
            success: function(response) {
                if (response.success) {
                    resultSpan.text('{$textLoggedIn} ' + response.balance).css('color', 'var(--kwtsms-ok, green)');
                } else {
                    resultSpan.text(response.message || '{$textFailed}').css('color', 'var(--kwtsms-danger, red)');
                }
            },
            error: function() {
                resultSpan.text('{$textNetwork}').css('color', 'var(--kwtsms-danger, red)');
            },
            complete: function() {
                button.prop('disabled', false);
            }
        });
    });
});
SCRIPT;

        return $html . $this->tagRenderer->renderTag('script', [], $script, false);
    }
}
