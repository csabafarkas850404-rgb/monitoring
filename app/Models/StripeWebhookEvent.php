<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Egy Stripe webhook esemény feldolgozási állapota a megosztott MySQL-ben -
 * lásd App\Http\Controllers\StripeWebhookController::handleWebhook(). Korábban
 * a "feldolgozva" jelölés és a zár a régió saját Redisében élt, így két régióba
 * is kézbesített esemény kétszer feldolgozódott volna.
 *
 * Egy sor = egy esemény: létrejöttekor zárolt (locked_until a jövőben), sikeres
 * feldolgozás után processed_at-tel jelölt. Hiba esetén a sor törlődik
 * (release()), egy menet közben leállt folyamat sora a zár lejártáig marad.
 *
 * @property int $id
 * @property string $event_id
 * @property Carbon|null $locked_until
 * @property string|null $lock_owner
 * @property Carbon|null $processed_at
 * @property Carbon|null $created_at
 */
class StripeWebhookEvent extends Model
{
    use MassPrunable;

    public const string CLAIMED = 'claimed';

    public const string PROCESSED = 'processed';

    public const string BUSY = 'busy';

    /**
     * Ennyi ideig emlékszünk egy eseményre - a Stripe egy sikertelen
     * kézbesítést legfeljebb 3 napig küld újra.
     */
    public const int RETENTION_DAYS = 7;

    public $timestamps = false;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'locked_until' => 'datetime',
            'processed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Az esemény feldolgozásának megszerzése: atomikus insert-or-ignore, ami
     * a unique event_id-n dönt. CLAIMED = a hívó dolgozhatja fel (a zárat
     * $lockSeconds-ig tartja), PROCESSED = már sikeresen feldolgozták,
     * BUSY = más épp feldolgozza. Egy lejárt, nem feldolgozott zárat a hívó
     * egyetlen feltételes UPDATE-tel átvesz. A $owner a hívó (kézbesítés)
     * véletlen azonosítója: a release() csak az ezzel megszerzett zárat
     * engedi el.
     *
     * @return self::CLAIMED|self::PROCESSED|self::BUSY
     */
    public static function claim(string $eventId, int $lockSeconds, string $owner): string
    {
        $now = now();
        $lockedUntil = $now->copy()->addSeconds($lockSeconds);

        $inserted = DB::table('stripe_webhook_events')->insertOrIgnore([
            'event_id' => $eventId,
            'locked_until' => $lockedUntil,
            'lock_owner' => $owner,
            'processed_at' => null,
            'created_at' => $now,
        ]);

        if ($inserted > 0) {
            return self::CLAIMED;
        }

        $tookOver = DB::table('stripe_webhook_events')
            ->where('event_id', $eventId)
            ->whereNull('processed_at')
            ->where(fn ($query) => $query->whereNull('locked_until')->orWhere('locked_until', '<', $now))
            ->update(['locked_until' => $lockedUntil, 'lock_owner' => $owner]);

        if ($tookOver > 0) {
            return self::CLAIMED;
        }

        return DB::table('stripe_webhook_events')->where('event_id', $eventId)->whereNotNull('processed_at')->exists()
            ? self::PROCESSED
            : self::BUSY;
    }

    public static function isProcessed(string $eventId): bool
    {
        return DB::table('stripe_webhook_events')->where('event_id', $eventId)->whereNotNull('processed_at')->exists();
    }

    /**
     * A sikeres feldolgozás jelölése (a zár is megszűnik).
     */
    public static function markProcessed(string $eventId): void
    {
        DB::table('stripe_webhook_events')->where('event_id', $eventId)->update([
            'processed_at' => now(),
            'locked_until' => null,
            'lock_owner' => null,
        ]);
    }

    /**
     * A zár elengedése sikertelen feldolgozás után: a sor törlődik, így a
     * Stripe következő újraküldése újra megszerezheti. Feldolgozott sort nem
     * érint, és csak a saját ($owner) zárat engedi el: ha a feldolgozás a zár
     * lejártáig elhúzódott, és közben egy újabb kézbesítés átvette, annak a
     * zárja megmarad (különben egy harmadik kézbesítés párhuzamosan indulhatna).
     */
    public static function release(string $eventId, string $owner): void
    {
        DB::table('stripe_webhook_events')
            ->where('event_id', $eventId)
            ->where('lock_owner', $owner)
            ->whereNull('processed_at')
            ->delete();
    }

    /**
     * RETENTION_DAYS-nál régebbi sorok napi törlése (model:prune, lásd
     * routes/console.php).
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(self::RETENTION_DAYS));
    }
}
