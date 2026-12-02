<?php

namespace App\Services\CookieConsent;

use Illuminate\Contracts\Cookie\QueueingFactory;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

class ConsentCookieFactory
{
    public function __construct(private readonly QueueingFactory $cookie) {}

    public function make(string $value): SymfonyCookie
    {
        $config = config('cookie-consent.cookie', []);

        return $this->cookie->make(
            $config['name'] ?? 'cookie_consent',
            $value,
            $config['duration_minutes'] ?? 525600,
            $config['path'] ?? '/',
            $config['domain'] ?? null,
            $config['secure'] ?? null,
            $config['http_only'] ?? false,
            $config['raw'] ?? false,
            $config['same_site'] ?? 'lax',
        );
    }
}
