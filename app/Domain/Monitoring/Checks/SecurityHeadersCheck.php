<?php

namespace App\Domain\Monitoring\Checks;

use App\Domain\Monitoring\Exceptions\UnsafeTargetException;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Support\SafeHttpClient;
use Illuminate\Http\Client\ConnectionException;

/**
 * Biztonsági válaszfejlécek ellenőrzése. A details.missing a hiányzó fejlécek
 * stabil kódjai (pl. "strict_transport_security"), ebből készülnek az audit
 * problémái. A HSTS csak https-nél követelmény, a clickjacking-védelmet az
 * X-Frame-Options vagy a CSP frame-ancestors is teljesíti.
 */
class SecurityHeadersCheck implements Check
{
    public function __construct(private readonly SafeHttpClient $client) {}

    public function appliesTo(Monitor $monitor): bool
    {
        return $monitor->type->usesUrl() && $monitor->url !== null;
    }

    public function run(Monitor $monitor): CheckOutcome
    {
        try {
            $result = $this->client->send('GET', (string) $monitor->url, $monitor->timeout_seconds);
        } catch (UnsafeTargetException $exception) {
            return CheckOutcome::failed("unsafe_target: {$exception->reason}");
        } catch (ConnectionException) {
            return CheckOutcome::failed('connection_failed');
        }

        $response = $result->response;
        $csp = strtolower($response->header('Content-Security-Policy'));
        $missing = [];

        if (str_starts_with($result->finalUrl, 'https://') && $response->header('Strict-Transport-Security') === '') {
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

        $details = ['missing' => $missing];

        return $missing === []
            ? CheckOutcome::passed($response->status(), $result->elapsedMs, $details)
            : CheckOutcome::failed('security_headers_missing', $response->status(), $result->elapsedMs, $details);
    }
}
