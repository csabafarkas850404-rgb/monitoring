<?php

namespace App\Services;

use App\Enums\LoginMethod;
use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Egy még nem aktivált fiók átvétele az e-mail-cím tulajdonosa által: a
 * belépő link (App\Http\Controllers\Auth\LoginLinkController) vagy a
 * jelszó-visszaállítás (App\Http\Controllers\Auth\ResetPasswordController)
 * aktiválatlan fióknál ezt hívja, mielőtt beléptetne.
 *
 * Aktiválatlan fiókot bárki létrehozhat egy idegen e-mail-címre (jelszóval,
 * SMS-sel vagy e-mail nélküli Facebookkal), és a saját belépési módjával
 * belépve tarthatja. Ha a cím valódi tulajdonosa ezután a belépő linkkel
 * vagy jelszó-visszaállítással belép és aktivál, a regisztráló belépési
 * módja nélküle megmaradna, a fiók összes későbbi adatával (csevegések,
 * matchek) együtt. Ezért az átvétel törli a fiók többi belépési módját: a
 * jelszót, a telefonszámot és a Google/Facebook-kötéseket, a függőben lévő
 * e-mail-cserét, és kilépteti a fiók többi sessionjét (sessions_invalidated_at,
 * lásd App\Http\Middleware\EnsureSessionIsCurrent), a "remember me" sütiket
 * (remember_token csere) és a mobil refresh tokeneket.
 *
 * Ugyanígy jár a jóhiszemű regisztráló is, ha az aktiváló levél helyett
 * belépő linkkel vagy jelszó-visszaállítással aktivál: a két esetet itt nem
 * lehet megkülönböztetni. A belépett sessionben megnyitott aktiváló link
 * (App\Http\Controllers\Auth\VerificationController) nem átvétel, az minden
 * belépési módot megtart.
 *
 * Számlázási adatot (BillingAccount, Billingo-partner) és Stripe-ügyfelet az
 * átvétel nem kezel, mert aktiválatlan fióknak nem lehet: a számlázási, a
 * fizetési és az előfizetési oldalak aktiválás nélkül nem érhetők el
 * (App\Http\Middleware\EnsureEmailIsVerified), a mobil API-ba pedig
 * aktiválatlan fiók be sem léphet - lásd Tests\Feature\Auth\
 * EmailVerificationRequiredTest. Ha ez a gát megnyílna, az előző regisztráló
 * számlázási adatait és Stripe-ügyfelét itt le kellene választani.
 */
class UnverifiedAccountClaimService
{
    use DispatchesAuthAudit;

    /**
     * A köztes átirányításokat is túlélő figyelmeztetés session-kulcsa: az
     * első kirajzolt oldal jeleníti meg és törli (lásd
     * resources/views/components/flash-message.blade.php). A flash nem
     * elég, mert az átvétel utáni első oldal (/home) jellemzően tovább
     * irányít, pl. az onboardingra.
     */
    public const string NOTICE_SESSION_KEY = 'persistent_warning';

    public function __construct(
        private readonly RefreshTokenService $refreshTokens,
        private readonly AuditContext $auditContext,
    ) {}

    /**
     * Aktiválja a fiókot, és törli a többi belépési módját.
     *
     * @return list<string> a törölt belépési módok: 'password', 'phone', illetve a social providerek ('google', 'facebook')
     */
    public function claim(User $user, LoginMethod $via): array
    {
        $removedSignInMethods = [];

        if ($user->password !== null) {
            $removedSignInMethods[] = 'password';
        }
        if ($user->phone_hash !== null) {
            $removedSignInMethods[] = 'phone';
        }
        foreach ($user->socialAccounts()->pluck('provider') as $provider) {
            $removedSignInMethods[] = $provider;
        }

        // A user cache-ét a User::booted() saved hookja a COMMIT után is törli
        // (DB::afterCommit), így a tranzakció alatt újra beírt régi sor sem marad.
        // Egy tranzakcióban: félúton elhasaló lépés után ne maradjon meg a
        // regisztráló belépési módjainak egy része (pl. a social kötések már
        // törölve, de a jelszava és a refresh tokenjei még élnek).
        DB::transaction(function () use ($user): void {
            $user->socialAccounts()->delete();

            $user->setVerifiedPhone(null);
            $user->forceFill([
                'password' => null,
                'pending_email' => null,
                'remember_token' => Str::random(60),
                'sessions_invalidated_at' => now(),
                'email_verified_at' => now(),
            ])->save();

            $this->refreshTokens->revokeAllForUser($user->id);
        });

        event(new Verified($user));

        // Aktor nincs (a belépés előtt, vendégként történik) - a bejegyzés a
        // user audit-előzményébe kerül.
        $this->dispatchAuthAudit(
            auditableType: User::class,
            auditableId: (string) $user->id,
            event: 'unverified_account_claimed',
            userId: null,
            ipAddress: $this->auditContext->ipAddress(),
            newValues: ['via' => $via->value, 'removed_sign_in_methods' => $removedSignInMethods],
        );

        return $removedSignInMethods;
    }
}
