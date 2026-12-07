<?php

namespace App\Domain\Monitoring\Checks;

use App\Domain\Monitoring\Contracts\TlsCertificateFetcher;
use App\Domain\Monitoring\Exceptions\UnsafeTargetException;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Support\PublicTargetGuard;
use App\Domain\Monitoring\Support\TargetUrl;
use Carbon\CarbonImmutable;

/**
 * SSL/TLS tanúsítvány ellenőrzése https monitornál: lejárat, hostnév-egyezés,
 * megbízható lánc. A details mindig tartalmazza a lejáratot és a hátralévő
 * napokat, ha a tanúsítvány kiolvasható volt - ebből készül a lejárati
 * előrejelzés (30/14/7 nap).
 */
class SslCheck implements Check
{
    public function __construct(
        private readonly PublicTargetGuard $guard,
        private readonly TlsCertificateFetcher $fetcher,
    ) {}

    public function appliesTo(Monitor $monitor): bool
    {
        return $monitor->usesHttps();
    }

    public function run(Monitor $monitor): CheckOutcome
    {
        try {
            $target = TargetUrl::parse((string) $monitor->url, config('monitoring.http_allowed_ports'));
            $addresses = $this->guard->resolvePublicAddresses($target->host);
        } catch (UnsafeTargetException $exception) {
            return CheckOutcome::failed("unsafe_target: {$exception->reason}");
        }

        $handshake = $this->fetcher->fetch($addresses[0], $target->port, $target->host, $monitor->timeout_seconds);

        if (! $handshake->connected || $handshake->certificate === null) {
            return CheckOutcome::failed('ssl_connection_failed');
        }

        $certificate = $handshake->certificate;
        $expiresAt = CarbonImmutable::createFromTimestamp((int) ($certificate['validTo_time_t'] ?? 0));
        $details = [
            'expires_at' => $expiresAt->toIso8601String(),
            'days_left' => (int) CarbonImmutable::now()->diffInDays($expiresAt, false),
            'issuer' => $certificate['issuer']['O'] ?? $certificate['issuer']['CN'] ?? null,
            'subject' => $certificate['subject']['CN'] ?? null,
        ];

        if ($expiresAt->isPast()) {
            return CheckOutcome::failed('ssl_expired', null, null, $details);
        }

        if (! $this->certificateMatchesHost($certificate, $target->host)) {
            return CheckOutcome::failed('ssl_hostname_mismatch', null, null, $details);
        }

        if (! $handshake->verified) {
            return CheckOutcome::failed('ssl_untrusted', null, null, $details);
        }

        return CheckOutcome::passed(null, null, $details);
    }

    /**
     * A tanúsítvány subjectAltName (DNS) vagy CN neve egyezik-e a hosttal.
     * A wildcard csak a bal szélső címkét helyettesíti (*.example.com nem
     * egyezik az example.com-mal és az a.b.example.com-mal sem).
     *
     * @param  array<string, mixed>  $certificate
     */
    private function certificateMatchesHost(array $certificate, string $host): bool
    {
        $names = [];

        foreach (explode(',', (string) ($certificate['extensions']['subjectAltName'] ?? '')) as $entry) {
            $entry = trim($entry);
            if (str_starts_with($entry, 'DNS:')) {
                $names[] = strtolower(substr($entry, 4));
            }
        }

        if ($names === [] && isset($certificate['subject']['CN']) && is_string($certificate['subject']['CN'])) {
            $names[] = strtolower($certificate['subject']['CN']);
        }

        foreach ($names as $name) {
            if ($name === $host) {
                return true;
            }

            if (str_starts_with($name, '*.') && substr_count($name, '.') === substr_count($host, '.')
                && str_ends_with($host, substr($name, 1))) {
                return true;
            }
        }

        return false;
    }
}
