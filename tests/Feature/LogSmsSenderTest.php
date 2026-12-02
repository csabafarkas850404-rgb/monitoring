<?php

namespace Tests\Feature;

use App\Services\Sms\LogSmsSender;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class LogSmsSenderTest extends TestCase
{
    public function test_it_logs_the_message_outside_production(): void
    {
        Log::spy();

        (new LogSmsSender)->send('+36301234567', 'Kod: 123456');

        Log::shouldHaveReceived('info')->once();
        $this->assertSame('Kod: 123456', cache()->get(LogSmsSender::lastMessageKey('+36301234567')));
    }

    public function test_it_refuses_to_log_a_code_in_production(): void
    {
        Log::spy();
        $this->app['env'] = 'production';

        try {
            (new LogSmsSender)->send('+36301234567', 'Kod: 123456');
            $this->fail('A RuntimeException elmaradt.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString('123456', $e->getMessage());
        }

        Log::shouldNotHaveReceived('info');
        $this->assertNull(cache()->get(LogSmsSender::lastMessageKey('+36301234567')));
    }
}
