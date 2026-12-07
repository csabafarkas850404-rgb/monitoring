<?php

namespace App\Domain\Monitoring\Checks;

use App\Domain\Monitoring\Exceptions\UnsafeTargetException;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Support\SafeHttpClient;
use App\Domain\Monitoring\Support\SecurityHeaderEvaluator;
use Illuminate\Http\Client\ConnectionException;

/**
 * Biztonsági válaszfejlécek ellenőrzése. A details.missing a hiányzó fejlécek
 * stabil kódjai (pl. "strict_transport_security"), ebből készülnek az audit
 * problémái. A HSTS csak https-nél követelmény, a clickjacking-védelmet az
 * X-Frame-Options vagy a CSP frame-ancestors is teljesíti.
 */
class SecurityHeadersCheck implements Check
{
    public function __construct(
        private readonly SafeHttpClient $client,
        private readonly SecurityHeaderEvaluator $evaluator,
    ) {}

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
        $missing = $this->evaluator->missing($response, str_starts_with($result->finalUrl, 'https://'));

        $details = ['missing' => $missing];

        return $missing === []
            ? CheckOutcome::passed($response->status(), $result->elapsedMs, $details)
            : CheckOutcome::failed('security_headers_missing', $response->status(), $result->elapsedMs, $details);
    }
}
