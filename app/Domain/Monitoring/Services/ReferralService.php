<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Models\Referral;
use App\Domain\Monitoring\Models\ReferralCode;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Az ajánlóprogram: meghívó-kód felhasználónként, a regisztrációkor rögzített meghívás, és a jutalom,
 * amikor a meghívott először fizet. A jutalom a meghívott első kifizetett számlájának összege (egy
 * havi díj); a pontos szabály a tulajdonos döntése (ROADMAP 9. pont). A jóváírás a meghívó
 * Stripe-egyenlegére csak akkor történik meg, ha a monitoring.referral.apply_credit be van kapcsolva.
 *
 * Visszaélés-védelem: a meghívás rögzítésekor a meghívott IP-jét és böngészőjét (süti) hash-elve eltároljuk,
 * és összevetjük a kód tulajdonosáéval (same_ip, same_device) és a tulajdonos korábbi meghívásaival
 * (ip_cluster, device_cluster). Gyanús meghívás jutalma visszatartva marad, amíg a tulajdonos át nem nézi
 * (referrals:review); ugyanígy a havi jutalom-plafon (monitoring.referral.max_rewards_per_month) feletti.
 *
 * Visszatérítés: ha a meghívott a jutalom után (monitoring.referral.refund_window_days napon belül)
 * teljes visszatérítést kap, a jutalom érvényét veszti, és a már jóváírt Stripe-egyenleg visszakerül
 * (reverse()). Részleges visszatérítés nem érinti a jutalmat.
 */
class ReferralService
{
    public const string SESSION_KEY = 'referral_code';

    /** Az eszközt azonosító süti neve (véletlen érték; csak a visszaélés-észleléshez). */
    public const string DEVICE_COOKIE = 'referral_device';

    public function codeFor(User $user): string
    {
        $existing = ReferralCode::query()->where('user_id', $user->id)->value('code');

        if (is_string($existing)) {
            return $existing;
        }

        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                return ReferralCode::query()->create(['user_id' => $user->id, 'code' => Str::lower(Str::random(8))])->code;
            } catch (UniqueConstraintViolationException) {
                // Egyidejű létrehozás vagy kódütközés: újraolvasás, majd új kód.
                $existing = ReferralCode::query()->where('user_id', $user->id)->value('code');

                if (is_string($existing)) {
                    return $existing;
                }
            }
        }

        throw new \RuntimeException('Nem sikerült egyedi meghívó-kódot generálni.');
    }

    public function codeExists(string $code): bool
    {
        return ReferralCode::query()->where('code', Str::lower($code))->exists();
    }

    /**
     * A kód tulajdonosának IP-je és böngészője (a meghívó oldal megnyitásakor frissül).
     */
    public function rememberOwner(User $owner, ?string $ip, ?string $device): void
    {
        $this->codeFor($owner);

        ReferralCode::query()->where('user_id', $owner->id)->update([
            'owner_ip_hash' => $this->hash($ip),
            'owner_device_hash' => $this->hash($device),
        ]);
    }

    /**
     * A regisztráló felhasználó meghívásának rögzítése. Saját magát nem hívhatja meg, és egy meghívott
     * csak egy meghívóhoz tartozhat. A gyanús meghívás flagged_reason-nel jelölve jön létre.
     */
    public function attribute(User $referred, string $code, ?string $ip = null, ?string $device = null): ?Referral
    {
        $owner = ReferralCode::query()->where('code', Str::lower($code))->first();

        if ($owner === null || $owner->user_id === $referred->id) {
            return null;
        }

        $ipHash = $this->hash($ip);
        $deviceHash = $this->hash($device);

        return Referral::query()->firstOrCreate(
            ['referred_user_id' => $referred->id],
            [
                'referrer_id' => $owner->user_id,
                'referred_ip_hash' => $ipHash,
                'referred_device_hash' => $deviceHash,
                'flagged_reason' => $this->suspicion($owner, $ipHash, $deviceHash),
            ],
        );
    }

    /**
     * A meghívott első kifizetett számlájakor az összeg rögzítése (egyszer). Tiszta meghívásnál azonnal
     * jutalom lesz belőle (és ha engedélyezett, a meghívó Stripe-egyenlegének jóváírása); gyanúsnál vagy a
     * havi plafon felett visszatartva marad az összeg a felülvizsgálatig. A jóváírás hibája nem veszti el a
     * jutalmat: a credit_applied_at üres marad, így a tulajdonos kézzel rendezheti.
     */
    public function reward(User $referred, int $amount, string $currency): ?Referral
    {
        if ($amount <= 0) {
            return null;
        }

        $claimed = Referral::query()
            ->where('referred_user_id', $referred->id)
            ->whereNull('reward_amount')
            ->update(['reward_amount' => $amount, 'reward_currency' => Str::upper($currency)]);

        if ($claimed === 0) {
            return null;
        }

        $referral = Referral::query()->where('referred_user_id', $referred->id)->with('referrer')->firstOrFail();

        if ($referral->flagged_reason === null && $this->capReached($referral->referrer_id)) {
            $referral->forceFill(['flagged_reason' => 'cap'])->save();
        }

        if ($referral->flagged_reason !== null) {
            return null;
        }

        return $this->finalize($referral);
    }

    /**
     * A meghívott teljes visszatérítésekor (charge.refunded): a jutalom érvényét veszti. A még
     * visszatartott meghívás sosem kap jutalmat; a kifizetett és jóváírt jutalom levonódik a meghívó
     * Stripe-egyenlegéről (az egyenleg negatívba, vagyis a következő számlára terhelve mehet). Csak a
     * jutalom utáni ablakon belüli visszatérítés számít; ismételt hívás nem hat újra.
     */
    public function reverse(User $referred): ?Referral
    {
        $referral = Referral::query()->where('referred_user_id', $referred->id)->whereNotNull('reward_amount')->whereNull('reversed_at')->with('referrer')->first();

        if ($referral === null) {
            return null;
        }

        $rewarded = $referral->rewarded_at !== null;

        if ($rewarded && $referral->rewarded_at->lessThan(now()->subDays((int) config('monitoring.referral.refund_window_days')))) {
            return null;
        }

        $referral->forceFill(['reversed_at' => now()] + ($rewarded ? [] : ['flagged_reason' => 'refunded', 'reviewed_at' => now()]))->save();

        if ($referral->credit_applied_at !== null && $referral->referrer !== null) {
            $this->reverseCredit($referral, $referral->referrer);
        }

        return $referral;
    }

    /**
     * A tulajdonos döntése egy visszatartott meghívásról: jóváhagyva, ha az összeg már megvan, a jutalom
     * azonnal létrejön; elutasítva sosem jár érte jutalom.
     */
    public function review(Referral $referral, bool $approve): Referral
    {
        if ($approve) {
            $referral->forceFill(['flagged_reason' => null, 'reviewed_at' => now()])->save();

            if ($referral->reward_amount !== null && $referral->rewarded_at === null) {
                $referral->loadMissing('referrer');

                return $this->finalize($referral);
            }

            return $referral;
        }

        $referral->forceFill(['flagged_reason' => 'rejected', 'reviewed_at' => now()])->save();

        return $referral;
    }

    /**
     * @return array{invited: int, paying: int, held: int, credit: array<string, int>}
     */
    public function statsFor(User $user): array
    {
        $referrals = Referral::query()->where('referrer_id', $user->id)->get();
        $valid = $referrals->whereNotNull('rewarded_at')->whereNull('reversed_at');
        $credit = [];

        foreach ($valid as $referral) {
            $currency = (string) $referral->reward_currency;
            $credit[$currency] = ($credit[$currency] ?? 0) + (int) $referral->reward_amount;
        }

        return [
            'invited' => $referrals->count(),
            'paying' => $valid->count(),
            'held' => $referrals->whereNotNull('flagged_reason')->whereNull('reviewed_at')->count(),
            'credit' => $credit,
        ];
    }

    private function finalize(Referral $referral): Referral
    {
        $referral->forceFill(['rewarded_at' => now()])->save();

        if (config('monitoring.referral.apply_credit') && $referral->referrer !== null) {
            $this->applyCredit($referral, $referral->referrer);
        }

        return $referral;
    }

    private function suspicion(ReferralCode $owner, ?string $ipHash, ?string $deviceHash): ?string
    {
        if ($deviceHash !== null && $deviceHash === $owner->owner_device_hash) {
            return 'same_device';
        }

        if ($ipHash !== null && $ipHash === $owner->owner_ip_hash) {
            return 'same_ip';
        }

        $others = Referral::query()->where('referrer_id', $owner->user_id);

        if ($deviceHash !== null && (clone $others)->where('referred_device_hash', $deviceHash)->exists()) {
            return 'device_cluster';
        }

        if ($ipHash !== null && (clone $others)->where('referred_ip_hash', $ipHash)->exists()) {
            return 'ip_cluster';
        }

        return null;
    }

    private function capReached(int $referrerId): bool
    {
        return Referral::query()
            ->where('referrer_id', $referrerId)
            ->where('rewarded_at', '>=', now()->subDays(30))
            ->whereNull('reversed_at')
            ->count() >= (int) config('monitoring.referral.max_rewards_per_month');
    }

    /**
     * HMAC-hash (az app kulcsával): az összevetéshez elég, de a nyers IP / süti-érték nem tárolódik.
     */
    private function hash(?string $value): ?string
    {
        return $value === null || $value === '' ? null : hash_hmac('sha256', $value, (string) config('app.key'));
    }

    private function reverseCredit(Referral $referral, User $referrer): void
    {
        try {
            $referrer->debitBalance((int) $referral->reward_amount, 'Referral reward reversed (refund)', ['currency' => Str::lower((string) $referral->reward_currency)]);
            $referral->forceFill(['credit_reversed_at' => now()])->save();
        } catch (Throwable $e) {
            Log::warning('Ajánlói jóváírás visszavonása sikertelen', ['referral_id' => $referral->id, 'error' => $e->getMessage()]);
        }
    }

    private function applyCredit(Referral $referral, User $referrer): void
    {
        try {
            $referrer->creditBalance((int) $referral->reward_amount, 'Referral reward', ['currency' => Str::lower((string) $referral->reward_currency)]);
            $referral->forceFill(['credit_applied_at' => now()])->save();
        } catch (Throwable $e) {
            Log::warning('Ajánlói jóváírás sikertelen', ['referral_id' => $referral->id, 'error' => $e->getMessage()]);
        }
    }
}
