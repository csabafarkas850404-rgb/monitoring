<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\LoginLinkNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A kliens-IP és a generált URL-ek nem függhetnek a kliens által küldött
 * fejlécektől - lásd config/trustedproxy.php és AppServiceProvider::boot()
 * (URL::forceRootUrl). A tesztkérések REMOTE_ADDR-je 127.0.0.1, ez játssza
 * az ALB szerepét.
 */
class TrustedProxiesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_spoofed_forwarded_host_does_not_leak_into_the_emailed_login_link(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->withHeader('X-Forwarded-Host', 'attacker.example')
            ->post('/login/link', ['email' => $user->email]);

        Notification::assertSentTo($user, LoginLinkNotification::class, function (LoginLinkNotification $notification) {
            return parse_url($notification->url, PHP_URL_HOST) === parse_url(config('app.url'), PHP_URL_HOST);
        });
    }

    public function test_a_spoofed_host_header_does_not_leak_into_the_emailed_login_link(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('http://attacker.example/login/link', ['email' => $user->email]);

        Notification::assertSentTo($user, LoginLinkNotification::class, function (LoginLinkNotification $notification) {
            return parse_url($notification->url, PHP_URL_HOST) === parse_url(config('app.url'), PHP_URL_HOST);
        });
    }

    public function test_the_client_ip_is_the_one_the_load_balancer_appended_not_a_spoofed_one(): void
    {
        $this->registerClientIpRoute();

        // A kliens saját X-Forwarded-For-t küld, az ALB hozzáfűzi a valódit.
        $this->withHeader('X-Forwarded-For', '6.6.6.6, 203.0.113.7')
            ->get('/_test/client-ip')
            ->assertSee('203.0.113.7');
    }

    public function test_behind_cloudflare_the_client_ip_is_the_one_cloudflare_appended(): void
    {
        config(['trustedproxy.proxies' => ['REMOTE_ADDR', '173.245.48.0/20']]);
        $this->registerClientIpRoute();

        // Kliens által hamisított érték, a Cloudflare által hozzáfűzött
        // valódi kliens-IP, majd az ALB által hozzáfűzött Cloudflare-edge IP.
        $this->withHeader('X-Forwarded-For', '6.6.6.6, 203.0.113.7, 173.245.48.10')
            ->get('/_test/client-ip')
            ->assertSee('203.0.113.7');
    }

    private function registerClientIpRoute(): void
    {
        Route::get('/_test/client-ip', fn () => request()->ip());
    }
}
