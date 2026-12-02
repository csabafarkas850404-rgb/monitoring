<?php

namespace Tests\Feature;

use App\Services\RealtimeAuthService;
use App\Support\RealtimeClient;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\TestCase;

class RealtimeAuthServiceTest extends TestCase
{
    public function test_it_throws_when_the_secret_is_not_configured(): void
    {
        config(['chat.realtime_token_secret' => '']);

        $this->expectException(RuntimeException::class);

        (new RealtimeAuthService)->issueToken(1);
    }

    public function test_it_issues_a_correctly_signed_token(): void
    {
        config([
            'chat.realtime_token_secret' => 'test-secret',
            'chat.realtime_token_ttl_seconds' => 300,
            'chat.realtime_ws_url' => 'ws://booker-node.test/ws',
        ]);

        $result = (new RealtimeAuthService)->issueToken(42);

        $this->assertArrayHasKey('token', $result);
        $this->assertArrayHasKey('expires_at', $result);
        $this->assertSame('ws://booker-node.test/ws', $result['ws_url']);

        [$payloadPart, $signaturePart] = explode('.', $result['token']);

        $decodedPayload = json_decode($this->base64UrlDecode($payloadPart), true);
        $this->assertSame(42, $decodedPayload['user_id']);
        $this->assertArrayHasKey('exp', $decodedPayload);

        $expectedSignature = $this->base64UrlEncode(hash_hmac('sha256', $payloadPart, 'test-secret', true));
        $this->assertSame($expectedSignature, $signaturePart);
    }

    public function test_the_signed_token_carries_the_client_class(): void
    {
        config(['chat.realtime_token_secret' => 'test-secret', 'chat.realtime_token_ttl_seconds' => 300]);

        $web = (new RealtimeAuthService)->issueToken(42);
        $app = (new RealtimeAuthService)->issueToken(42, RealtimeClient::App);

        $this->assertSame('web', $this->payloadOf($web['token'])['client']);
        $this->assertSame('app', $this->payloadOf($app['token'])['client']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadOf(string $token): array
    {
        return json_decode($this->base64UrlDecode(explode('.', $token)[0]), true);
    }

    public function test_the_token_expiry_reflects_the_configured_ttl(): void
    {
        config([
            'chat.realtime_token_secret' => 'test-secret',
            'chat.realtime_token_ttl_seconds' => 60,
        ]);

        $before = now();
        $result = (new RealtimeAuthService)->issueToken(1);
        $expiresAt = Carbon::parse($result['expires_at']);

        $this->assertTrue($expiresAt->greaterThanOrEqualTo($before->copy()->addSeconds(59)));
        $this->assertTrue($expiresAt->lessThanOrEqualTo($before->copy()->addSeconds(61)));
    }

    public function test_two_different_users_get_different_tokens(): void
    {
        config(['chat.realtime_token_secret' => 'test-secret']);

        $service = new RealtimeAuthService;

        $tokenA = $service->issueToken(1)['token'];
        $tokenB = $service->issueToken(2)['token'];

        $this->assertNotSame($tokenA, $tokenB);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/'));
    }
}
