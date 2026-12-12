<?php

namespace App\Models;

use App\Enums\MonitorStatus;
use Database\Factories\MonitorCheckFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Egyedi ellenőrzés: a monitorozott weboldal tulajdonosa által megvalósított állapot-végpont (pl. /health/db),
 * amelyet a monitor ciklusa minden futáskor meghív. A végpont HTTP 2xx-szel jelzi, hogy az adott alrendszer
 * (adatbázis, Redis, sor...) rendben van, bármi mással (vagy kulcsszó nélkül) hibát.
 *
 * A cím mindig a monitor URL-jének origin-jén (séma + host + port) marad, csak az útvonal egyedi: így az
 * egyedi ellenőrzés nem használható tetszőleges hostok pingelésére. A rendszer által írt mezők (status,
 * consecutive_failures, failing_since, last_*) és a token szándékosan nem tömegesen kitölthetők.
 *
 * @property string $token
 */
#[Fillable(['name', 'path', 'expected_status_min', 'expected_status_max', 'keyword', 'timeout_seconds'])]
#[UseFactory(MonitorCheckFactory::class)]
class MonitorCheck extends Model
{
    /** @use HasFactory<MonitorCheckFactory> */
    use HasFactory;

    /**
     * A kéréssel küldött titok fejléce (a példák ezt ellenőrzik).
     */
    public const string TOKEN_HEADER = 'X-Monitoring-Token';

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'status' => MonitorStatus::class,
            'failing_since' => 'immutable_datetime',
            'last_checked_at' => 'immutable_datetime',
        ];
    }

    /**
     * Új, véletlen titok (a felhasználó ezt tölti be a saját alkalmazása konfigurációjába).
     */
    public static function newToken(): string
    {
        return Str::random(40);
    }

    /**
     * @return BelongsTo<Monitor, $this>
     */
    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }

    /**
     * A meghívott teljes cím: a monitor URL-jének origin-je + az egyedi útvonal.
     */
    public function fullUrl(): string
    {
        $parts = parse_url((string) $this->monitor->url);

        return ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '').$this->path;
    }

    public function isDown(): bool
    {
        return $this->status === MonitorStatus::Down;
    }
}
