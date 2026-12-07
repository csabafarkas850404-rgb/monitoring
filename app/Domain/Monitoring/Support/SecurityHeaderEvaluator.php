<?php

namespace App\Domain\Monitoring\Support;

use Illuminate\Http\Client\Response;

/**
 * Megállapítja, mely biztonsági válaszfejlécek hiányoznak. A HSTS csak
 * https-nél követelmény, a clickjacking-védelmet az X-Frame-Options vagy a
 * CSP frame-ancestors is teljesíti. A SecurityHeadersCheck és a weboldal-audit
 * közös szabálya.
 */
class SecurityHeaderEvaluator
{
    /**
     * @return list<string> a hiányzó fejlécek stabil kódjai
     */
    public function missing(Response $response, bool $https): array
    {
        $csp = strtolower($response->header('Content-Security-Policy'));
        $missing = [];

        if ($https && $response->header('Strict-Transport-Security') === '') {
            $missing[] = 'strict_transport_security';
        }

        if ($csp === '') {
            $missing[] = 'content_security_policy';
        }

        if (strtolower($response->header('X-Content-Type-Options')) !== 'nosniff') {
            $missing[] = 'x_content_type_options';
        }

        if ($response->header('X-Frame-Options') === '' && ! str_contains($csp, 'frame-ancestors')) {
            $missing[] = 'clickjacking_protection';
        }

        if ($response->header('Referrer-Policy') === '') {
            $missing[] = 'referrer_policy';
        }

        return $missing;
    }
}
