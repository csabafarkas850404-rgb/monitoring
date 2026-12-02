<?php

namespace Tests\Unit\Middleware;

use App\Http\Middleware\BlockKnownBots;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BlockKnownBotsTest extends TestCase
{
    private function handleWithUserAgent(?string $userAgent): mixed
    {
        $request = Request::create('/register', 'POST');
        // A Request::create() (Symfony teszt-helper) alapból "Symfony"
        // User-Agent-et állít be, ha nem adunk meg sajátot - a hiányzó UA
        // szimulálásához a fejlécet expliciten el kell távolítani, üres
        // stringre állítás nem elég (az is felülírná a "Symfony" defaultot,
        // de itt a null ág pont ezt az esetet reprezentálja).
        if ($userAgent === null) {
            $request->headers->remove('User-Agent');
        } else {
            $request->headers->set('User-Agent', $userAgent);
        }

        return (new BlockKnownBots)->handle($request, fn ($req) => new Response('ok'));
    }

    public function test_it_allows_a_real_browser_user_agent(): void
    {
        $response = $this->handleWithUserAgent(
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36'
        );

        $this->assertSame('ok', $response->getContent());
    }

    public function test_it_blocks_a_missing_user_agent(): void
    {
        $this->expectException(HttpException::class);
        $this->handleWithUserAgent(null);
    }

    #[DataProvider('blockedUserAgentProvider')]
    public function test_it_blocks_known_non_browser_clients(string $userAgent): void
    {
        $this->expectException(HttpException::class);
        $this->handleWithUserAgent($userAgent);
    }

    public static function blockedUserAgentProvider(): array
    {
        return [
            ['curl/7.68.0'],
            ['Wget/1.20.3'],
            ['python-requests/2.31.0'],
            ['Go-http-client/1.1'],
            ['Scrapy/2.11.0 (+https://scrapy.org)'],
            ['PostmanRuntime/7.32.3'],
        ];
    }
}
