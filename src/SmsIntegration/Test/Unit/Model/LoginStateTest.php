<?php

declare(strict_types=1);

namespace KwtSms\SmsIntegration\Test\Unit\Model;

use KwtSms\SmsIntegration\Model\LoginState;
use Magento\Framework\FlagManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class LoginStateTest extends TestCase
{
    /** @var mixed */
    private $stored = null;

    private function state(): LoginState
    {
        $flags = $this->createMock(FlagManager::class);
        $flags->method('getFlagData')->willReturnCallback(fn () => $this->stored);
        $flags->method('saveFlag')->willReturnCallback(function ($code, $value) {
            $this->stored = $value;
            return true;
        });
        $flags->method('deleteFlag')->willReturnCallback(function () {
            $this->stored = null;
            return true;
        });

        return new LoginState($flags, new NullLogger());
    }

    public function testRefusalIsKeptUntilAGoodAnswer(): void
    {
        $state = $this->state();
        $state->note('a', ['result' => 'ERROR', 'code' => 'ERR003']);
        $this->assertTrue($state->isRefused());
        $state->note('a', ['result' => 'ERROR', 'code' => 'ERR010']);
        $this->assertTrue($state->isRefused());
        $state->note('a', ['result' => 'OK']);
        $this->assertFalse($state->isRefused());
    }

    public function testAGoodAnswerForOneAccountKeepsTheRefusalOfAnother(): void
    {
        $state = $this->state();
        $state->note('a', ['result' => 'ERROR', 'code' => 'ERR003']);
        $state->note('b', ['result' => 'OK']);
        $this->assertTrue($state->isRefused());
    }

    public function testADatabaseErrorDoesNotReachTheSender(): void
    {
        $flags = $this->createMock(FlagManager::class);
        $flags->method('getFlagData')->willThrowException(new \RuntimeException('db'));
        (new LoginState($flags, new NullLogger()))->note('a', ['result' => 'OK']);
        $this->addToAssertionCount(1);
    }
}
