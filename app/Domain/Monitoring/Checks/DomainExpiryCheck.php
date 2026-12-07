<?php

namespace App\Domain\Monitoring\Checks;

use App\Domain\Monitoring\Exceptions\UnsafeTargetException;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Support\SafeHttpClient;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;

/**
 * Domain lejárat RDAP-pal (IANA bootstrap: TLD -> RDAP szerver). Ahol nincs
 * nyilvános RDAP (pl. .hu), vagy az RDAP nem elérhető, az eredmény sikeres
 * "nem elérhető" (details.available = false): ez nem a felhasználó hibája, ezért
 * nem riasztunk rá. A regisztrálható domaint az utolsó 2, majd 3 címkéből
 * próbáljuk (a nyilvános suffix lista nélküli közelítés, pl. example.co.uk).
 * Naponta egyszer fusson.
 */
class DomainExpiryCheck implements Check
{
    private const string BOOTSTRAP_URL = 'https://data.iana.org/rdap/dns.json';

    private const int BOOTSTRAP_TTL_HOURS = 24;

    public function __construct(private readonly SafeHttpClient $client) {}

    public function appliesTo(Monitor $monitor): bool
    {
        $host = $monitor->targetHost();

        return $host !== null && filter_var($host, FILTER_VALIDATE_IP) === false && substr_count($host, '.') >= 1;
    }

    public function run(Monitor $monitor): CheckOutcome
    {
        $labels = explode('.', (string) $monitor->targetHost());
        $tld = end($labels);

        $rdapBase = $this->rdapBaseUrl($tld);
        if ($rdapBase === null) {
            return $this->unavailable('rdap_not_supported');
        }

        foreach ($this->candidateDomains($labels) as $domain) {
            try {
                $result = $this->client->send('GET', "{$rdapBase}domain/{$domain}", 10, ['Accept' => 'application/rdap+json']);
            } catch (UnsafeTargetException|ConnectionException) {
                return $this->unavailable('rdap_unavailable');
            }

            $status = $result->response->status();

            if ($status === 404) {
                continue;
            }

            if ($status !== 200) {
                return $this->unavailable('rdap_unavailable');
            }

            return $this->outcomeFromRdap($result->response->json() ?? []);
        }

        return $this->unavailable('domain_not_found_in_rdap');
    }

    /**
     * @param  array<string, mixed>  $rdap
     */
    private function outcomeFromRdap(array $rdap): CheckOutcome
    {
        foreach ($rdap['events'] ?? [] as $event) {
            if (($event['eventAction'] ?? null) !== 'expiration' || ! isset($event['eventDate'])) {
                continue;
            }

            $expiresAt = CarbonImmutable::parse($event['eventDate']);
            $details = [
                'available' => true,
                'expires_at' => $expiresAt->toIso8601String(),
                'days_left' => (int) CarbonImmutable::now()->diffInDays($expiresAt, false),
            ];

            return $expiresAt->isPast()
                ? CheckOutcome::failed('domain_expired', null, null, $details)
                : CheckOutcome::passed(null, null, $details);
        }

        return $this->unavailable('no_expiry_in_rdap');
    }

    private function unavailable(string $reason): CheckOutcome
    {
        return CheckOutcome::passed(null, null, ['available' => false, 'reason' => $reason]);
    }

    /**
     * @param  list<string>  $labels
     * @return list<string>
     */
    private function candidateDomains(array $labels): array
    {
        $domains = [implode('.', array_slice($labels, -2))];

        if (count($labels) >= 3) {
            $domains[] = implode('.', array_slice($labels, -3));
        }

        return $domains;
    }

    /**
     * A TLD RDAP szerverének alap URL-je (záró perjellel), ha van.
     */
    private function rdapBaseUrl(string $tld): ?string
    {
        $bootstrap = Cache::remember('monitoring:rdap-bootstrap', now()->addHours(self::BOOTSTRAP_TTL_HOURS), function (): ?array {
            try {
                $response = $this->client->send('GET', self::BOOTSTRAP_URL)->response;
            } catch (UnsafeTargetException|ConnectionException) {
                return null;
            }

            return $response->successful() ? ($response->json('services') ?? null) : null;
        });

        foreach ($bootstrap ?? [] as $service) {
            if (in_array($tld, $service[0] ?? [], true) && isset($service[1][0])) {
                return rtrim($service[1][0], '/').'/';
            }
        }

        return null;
    }
}
