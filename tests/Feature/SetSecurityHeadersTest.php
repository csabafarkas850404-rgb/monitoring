<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Lásd App\Http\Middleware\SetSecurityHeaders.
 */
class SetSecurityHeadersTest extends TestCase
{
    public function test_pages_send_the_browser_security_headers(): void
    {
        $response = $this->get('/login');

        $response->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'geolocation=(self), camera=(), microphone=()');
        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_secure_requests_in_production_get_hsts(): void
    {
        $this->app['env'] = 'production';

        try {
            $response = $this->get('https://localhost/login');
        } finally {
            $this->app['env'] = 'testing';
        }

        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_plain_http_requests_in_production_get_no_hsts(): void
    {
        $this->app['env'] = 'production';

        try {
            $response = $this->get('http://localhost/login');
        } finally {
            $this->app['env'] = 'testing';
        }

        $response->assertHeaderMissing('Strict-Transport-Security');
    }
}
