<?php

declare(strict_types=1);

namespace KwtSms\SmsIntegration\Test\Unit\Model;

use KwtSms\SmsIntegration\Api\Data\SmsTemplateInterface;
use KwtSms\SmsIntegration\Api\SmsTemplateRepositoryInterface;
use KwtSms\SmsIntegration\Model\MessageCleaner;
use KwtSms\SmsIntegration\Model\TemplateProcessor;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class TemplateProcessorTest extends TestCase
{
    public function testTypedNamesAreCleanedAndOtherValuesAreNot(): void
    {
        $template = $this->createMock(SmsTemplateInterface::class);
        $template->method('getIsActive')->willReturn(1);
        $template->method('getMessageEn')->willReturn(
            '{{customer_name}}|{{product_name}}|{{order_id}}|{{total}}|{{order_url}}|{{store_name}}'
        );
        $repository = $this->createMock(SmsTemplateRepositoryInterface::class);
        $repository->method('getByEventType')->willReturn($template);
        $processor = new TemplateProcessor(
            $repository,
            $this->createMock(MessageCleaner::class),
            $this->createMock(LoggerInterface::class)
        );

        $message = $processor->render('order_new', [
            'customer_name' => 'evil.com Ali',
            'product_name' => 'Cup evil.com',
            'order_id' => '000.A/1',
            'total' => '1,250.500',
            'order_url' => 'https://shop.example.com/o/1',
            'store_name' => 'Shop.com',
        ]);

        $this->assertSame(
            'evil com Ali|Cup evil com|000.A/1|1,250.500|https://shop.example.com/o/1|Shop.com',
            $message
        );
    }
}
