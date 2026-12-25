<?php

declare(strict_types=1);

namespace KwtSms\SmsIntegration\Test\Unit\Model\Api;

use KwtSms\SmsIntegration\Model\Api\ErrorCodes;
use PHPUnit\Framework\TestCase;

class ErrorCodesTest extends TestCase
{
    public function testNewCodesAreMapped(): void
    {
        foreach (['ERR034', 'ERR035', 'ERR036', 'ERR037'] as $code) {
            $this->assertNotSame('Unknown error code', ErrorCodes::getDescription($code), $code);
        }
    }
}
