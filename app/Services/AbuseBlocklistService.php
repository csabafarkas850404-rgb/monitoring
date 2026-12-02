<?php

namespace App\Services;

use App\Enums\AbuseBlocklistReason;
use App\Enums\AbuseSignalKind;
use App\Models\AbuseBlocklistEntry;
use Illuminate\Support\Collection;

/**
 * Törölt/tiltott fiókok jeleinek (e-mail, Stripe kártya-ujjlenyomat, eszköz-
 * azonosító) megőrzése HASH-ként - nyers érték nem marad meg. Visszaélés
 * ellen: tiltott user ne térhessen vissza, és a "használ, töröl, újraregisztrál,
 * újra elál" ciklus ne ismétlődhessen.
 *
 * - Banned: a tiltás feloldásáig él (expires_at = null). E-mailnél a
 *   regisztráció tiltott; kártyánál/eszköznél az új fiók korlátozott
 *   állapotba kerül (lásd AbuseSignalService).
 * - DeletedWithPurchase: config('abuse-blocklist.retention_months') hónapig
 *   él (e-mail és kártya); a regisztrációt nem akadályozza, csak az ismételt
 *   önkiszolgáló visszatérítést (lásd VoluntaryRefundService::refundCurrentPeriod()) és
 *   figyelmezteti az admint (lásd AdminRefundController::index()).
 *
 * A hash HMAC-SHA256 az APP_KEY-jel (ugyanaz a minta, mint a
 * users.phone_hash-nél, lásd App\Support\PhoneNumber::hash()), a jel
 * fajtájával előtagolva. FONTOS: APP_KEY-cserénél a hash-eket újra kellene
 * számolni - ez nem lehetséges nyers érték nélkül, ezért kulcscserénél a
 * tábla elveszti a hatását.
 *
 * Az értéket kapó metódusok a nyers jelet hash-elik; a *Hash végűek az már
 * hash-elt értéket (user_abuse_signals.value_hash) várják.
 */
class AbuseBlocklistService
{
    /**
     * E-mailnél: kisbetűs, a '+címke' nélküli cím; Gmailnél a pontok nélkül is -
     * így a triviális változatok (a.b+x@gmail.com) ugyanarra a hash-re esnek.
     * Más fajtánál csak a szóközök levágása.
     */
    public static function normalize(AbuseSignalKind $kind, string $value): string
    {
        if ($kind !== AbuseSignalKind::Email) {
            return trim($value);
        }

        $email = mb_strtolower(trim($value));
        $at = strrpos($email, '@');

        if ($at === false) {
            return $email;
        }

        $local = substr($email, 0, $at);
        $domain = substr($email, $at + 1);

        $local = explode('+', $local, 2)[0];

        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = str_replace('.', '', $local);
            $domain = 'gmail.com';
        }

        return $local.'@'.$domain;
    }

    public static function hash(AbuseSignalKind $kind, string $value): string
    {
        return hash_hmac('sha256', 'abuse-blocklist:'.$kind->value.':'.self::normalize($kind, $value), (string) config('app.key'));
    }

    public function blockBanned(AbuseSignalKind $kind, string $value): void
    {
        $this->blockBannedHash($kind, self::hash($kind, $value));
    }

    public function blockBannedHash(AbuseSignalKind $kind, string $hash): void
    {
        AbuseBlocklistEntry::updateOrCreate(
            ['kind' => $kind, 'value_hash' => $hash],
            ['reason' => AbuseBlocklistReason::Banned, 'expires_at' => null],
        );
    }

    /**
     * A tiltás feloldásakor a tiltás-bejegyzést törli (a DeletedWithPurchase
     * bejegyzést nem érinti).
     */
    public function unblockBanned(AbuseSignalKind $kind, string $value): void
    {
        $this->unblockBannedHash($kind, self::hash($kind, $value));
    }

    public function unblockBannedHash(AbuseSignalKind $kind, string $hash): void
    {
        AbuseBlocklistEntry::where('kind', $kind)
            ->where('value_hash', $hash)
            ->where('reason', AbuseBlocklistReason::Banned)
            ->delete();
    }

    public function rememberDeletedWithPurchase(AbuseSignalKind $kind, string $value): void
    {
        $this->rememberDeletedWithPurchaseHash($kind, self::hash($kind, $value));
    }

    /**
     * Egy már meglévő (tiltási) bejegyzést nem gyengít le.
     */
    public function rememberDeletedWithPurchaseHash(AbuseSignalKind $kind, string $hash): void
    {
        if (AbuseBlocklistEntry::where('kind', $kind)->where('value_hash', $hash)->where('reason', AbuseBlocklistReason::Banned)->exists()) {
            return;
        }

        AbuseBlocklistEntry::updateOrCreate(
            ['kind' => $kind, 'value_hash' => $hash],
            [
                'reason' => AbuseBlocklistReason::DeletedWithPurchase,
                'expires_at' => now()->addMonths((int) config('abuse-blocklist.retention_months')),
            ],
        );
    }

    public function isBanned(AbuseSignalKind $kind, string $value): bool
    {
        return $this->hasActiveHash($kind, self::hash($kind, $value), AbuseBlocklistReason::Banned);
    }

    /**
     * Igaz, ha ez a jel a megőrzési időn belül egy vásárlással rendelkező,
     * törölt fiókhoz tartozott.
     */
    public function hadDeletedAccountWithPurchase(AbuseSignalKind $kind, string $value): bool
    {
        return $this->hasActiveHash($kind, self::hash($kind, $value), AbuseBlocklistReason::DeletedWithPurchase);
    }

    public function hasActiveHash(AbuseSignalKind $kind, string $hash, AbuseBlocklistReason $reason): bool
    {
        return AbuseBlocklistEntry::active()
            ->where('kind', $kind)
            ->where('value_hash', $hash)
            ->where('reason', $reason)
            ->exists();
    }

    /**
     * hasActiveHash() sok hash-re egy lekérdezéssel: a megadott hash-ek közül azok, amelyekre
     * van aktív, $reason okú bejegyzés, "fajta|hash" kulcsokkal (lásd
     * AbuseSignalService::matchedBannedKindsFor()).
     *
     * @param  Collection<int, string>  $hashes
     * @return array<string, true>
     */
    public function activeKindHashKeys(Collection $hashes, AbuseBlocklistReason $reason): array
    {
        if ($hashes->isEmpty()) {
            return [];
        }

        return AbuseBlocklistEntry::active()
            ->where('reason', $reason)
            ->whereIn('value_hash', $hashes)
            ->get(['kind', 'value_hash'])
            ->mapWithKeys(fn (AbuseBlocklistEntry $entry) => [$entry->kind->value.'|'.$entry->value_hash => true])
            ->all();
    }
}
