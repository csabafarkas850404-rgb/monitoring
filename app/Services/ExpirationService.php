<?php

namespace App\Services;

use App\Enums\ExpirationCategory;
use App\Models\Expiration;
use App\Support\TlsCertificateInspector;
use Illuminate\Support\Collection;

/**
 * Az admin "Lejáratok" oldal automatikus tételei és az esedékes
 * emlékeztetők kiválasztása - lásd App\Console\Commands\CheckExpirationsCommand
 * és config/expirations.php.
 */
class ExpirationService
{
    public function __construct(private TlsCertificateInspector $tlsInspector) {}

    /**
     * A config('expirations.tls_hosts') tanúsítványainak lejáratát
     * felveszi/frissíti. A ki nem olvasható hostokat adja vissza.
     *
     * @return list<string>
     */
    public function refreshTlsCertificates(): array
    {
        $unreachableHosts = [];

        foreach (config('expirations.tls_hosts', []) as $host) {
            $expiresAt = $this->tlsInspector->expiresAt($host);

            if ($expiresAt === null) {
                $unreachableHosts[] = $host;

                continue;
            }

            // Az auto_key nem tömegesen kitölthető, ezért firstOrNew() helyett külön keresünk.
            $expiration = Expiration::query()->where('auto_key', "tls:{$host}")->first() ?? new Expiration;
            $expiration->fill([
                // Nyelvfüggetlen név - a tétel a parancs futásakor jön létre,
                // az admin felületet viszont bármelyik nyelven nézhetik.
                'name' => "HTTPS (TLS): {$host}",
                'category' => ExpirationCategory::Certificate,
                'expires_on' => $expiresAt->toDateString(),
            ]);
            $expiration->forceFill(['auto_key' => "tls:{$host}"]);
            $expiration->save();
        }

        return $unreachableHosts;
    }

    /**
     * Azok a tételek, amelyeknél legalább egy még ki nem küldött
     * "N nappal lejárat előtt" emlékeztető esedékes, az esedékes
     * napszámokkal együtt.
     *
     * @return Collection<int, array{expiration: Expiration, days_before: list<int>}>
     */
    public function dueReminders(): Collection
    {
        $notifyDaysBefore = config('expirations.notify_days_before', []);

        if ($notifyDaysBefore === []) {
            return collect();
        }

        return Expiration::query()
            ->whereDate('expires_on', '<=', now()->addDays(max($notifyDaysBefore))->toDateString())
            ->orderBy('expires_on')
            ->get()
            ->map(fn (Expiration $expiration): array => [
                'expiration' => $expiration,
                'days_before' => array_values(array_filter(
                    $notifyDaysBefore,
                    fn (int $daysBefore): bool => $expiration->daysLeft() <= $daysBefore && ! $expiration->wasNotifiedAt($daysBefore),
                )),
            ])
            ->filter(fn (array $reminder): bool => $reminder['days_before'] !== [])
            ->values();
    }
}
