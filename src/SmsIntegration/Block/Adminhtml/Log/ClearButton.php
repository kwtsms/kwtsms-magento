<?php
/**
 * "Clear All Logs" button of the SMS log page.
 *
 * A page button, not a grid action: a grid action needs selected rows, but this deletes every row.
 *
 * @see \KwtSms\SmsIntegration\Controller\Adminhtml\Log\Clear
 */
declare(strict_types=1);

namespace KwtSms\SmsIntegration\Block\Adminhtml\Log;

use KwtSms\SmsIntegration\Controller\Adminhtml\Log\Clear;
use Magento\Backend\Block\Widget\Context;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

class ClearButton implements ButtonProviderInterface
{
    /**
     * @var Context
     */
    private Context $context;

    /**
     * @param Context $context
     */
    public function __construct(Context $context)
    {
        $this->context = $context;
    }

    /**
     * Button settings; empty when the admin user may not clear the log.
     *
     * @return array
     */
    public function getButtonData(): array
    {
        if (!$this->context->getAuthorization()->isAllowed(Clear::ADMIN_RESOURCE)) {
            return [];
        }

        $question = __('Are you sure you want to clear all SMS logs? This action cannot be undone.');
        $url = $this->context->getUrlBuilder()->getUrl('kwtsms/log/clear');

        return [
            'label' => __('Clear All Logs'),
            'class' => 'secondary',
            // the third argument makes it a POST request with the form key
            'on_click' => sprintf(
                'deleteConfirm(%s, %s, {data: {}})',
                json_encode((string) $question, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP),
                json_encode($url, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)
            ),
        ];
    }
}
