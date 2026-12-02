<?php

namespace Tests\Feature;

use App\Services\Sms\SnsSmsSender;
use Aws\Command;
use Aws\Exception\AwsException;
use Aws\MockHandler;
use Aws\Sns\SnsClient;
use RuntimeException;
use Tests\TestCase;

class SnsSmsSenderTest extends TestCase
{
    public function test_a_failed_send_does_not_leak_the_phone_number_or_the_message(): void
    {
        $mockHandler = new MockHandler([
            new AwsException('Invalid parameter: PhoneNumber +36301234567, Message: 123456', new Command('Publish'), ['code' => 'InvalidParameter']),
        ]);
        $sender = new SnsSmsSender(new SnsClient([
            'version' => 'latest',
            'region' => 'eu-central-1',
            'credentials' => false,
            'handler' => $mockHandler,
        ]));

        try {
            $sender->send('+36301234567', 'Your code: 123456');
            $this->fail('A RuntimeException elmaradt.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString('301234567', $e->getMessage());
            $this->assertStringNotContainsString('123456', $e->getMessage());
            $this->assertStringContainsString('InvalidParameter', $e->getMessage());
        }
    }
}
