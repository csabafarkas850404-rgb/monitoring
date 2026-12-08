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
 */
class ReferralService
{
    public const string SESSION_KEY = 'referral_code';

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
     * A regisztráló felhasználó meghívásának rögzítése. Saját magát nem hívhatja meg, és egy meghívott
     * csak egy meghívóhoz tartozhat.
     */
    public function attribute(User $referred, string $code): ?Referral
    {
        $owner = ReferralCode::query()->where('code', Str::lower($code))->first();

        if ($owner === null || $owner->user_id === $referred->id) {
            return null;
        }

        return Referral::query()->firstOrCreate(
            ['referred_user_id' => $referred->id],
            ['referrer_id' => $owner->user_id],
        );
    }

    /**
     * A meghívott első kifizetett számlájakor a jutalom rögzítése (egyszer), és ha engedélyezett, a
     * meghívó Stripe-egyenlegének jóváírása. A jóváírás hibája nem veszti el a jutalmat: a
     * credit_applied_at üres marad, így a tulajdonos kézzel rendezheti.
     */
    public function reward(User $referred, int $amount, string $currency): ?Referral
    {
        if ($amount <= 0) {
            return null;
        }

        $claimed = Referral::query()
            ->where('referred_user_id', $referred->id)
            ->whereNull('rewarded_at')
            ->update(['rewarded_at' => now(), 'reward_amount' => $amount, 'reward_currency' => Str::upper($currency)]);

        if ($claimed === 0) {
            return null;
        }

        $referral = Referral::query()->where('referred_user_id', $referred->id)->with('referrer')->firstOrFail();

        if (config('monitoring.referral.apply_credit') && $referral->referrer !== null) {
            $this->applyCredit($referral, $referral->referrer);
        }

        return $referral;
    }

    /**
     * @return array{invited: int, paying: int, credit: array<string, int>}
     */
    public function statsFor(User $user): array
    {
        $referrals = Referral::query()->where('referrer_id', $user->id)->get();
        $credit = [];

        foreach ($referrals->whereNotNull('rewarded_at') as $referral) {
            $currency = (string) $referral->reward_currency;
            $credit[$currency] = ($credit[$currency] ?? 0) + (int) $referral->reward_amount;
        }

        return ['invited' => $referrals->count(), 'paying' => $referrals->whereNotNull('rewarded_at')->count(), 'credit' => $credit];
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
