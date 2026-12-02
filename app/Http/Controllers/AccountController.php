<?php

namespace App\Http\Controllers;

use App\Enums\EmailChangeOutcome;
use App\Enums\PasswordUpdateOutcome;
use App\Exceptions\AccountDeletionInProgressException;
use App\Exceptions\AppleTokenRevocationException;
use App\Exceptions\LastSignInMethodException;
use App\Http\Requests\DestroyAccountRequest;
use App\Http\Requests\UpdateAccountEmailRequest;
use App\Http\Requests\UpdateAccountPasswordRequest;
use App\Http\Requests\UpdateLocationSharingRequest;
use App\Listeners\RecordSessionLoginTime;
use App\Models\AccountExport;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\AccountDeletionService;
use App\Services\AccountEmailChangeService;
use App\Services\AccountExportRequestService;
use App\Services\AccountPasswordService;
use App\Services\LegalComplianceService;
use App\Services\SocialAccountUnlinkService;
use App\Services\UserLocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AccountController extends Controller
{
    /**
     * A "Bejelentkezési módok" kártyához: melyik social providerrel
     * (Google/Facebook) van összekötve a fiók, és van-e jelszava (a csak
     * social úton regisztrált usernek nincs, lásd SocialLoginController).
     */
    public function edit(AccountDeletionService $accountDeletionService, LegalComplianceService $legalCompliance): Response
    {
        $user = Auth::user();
        $needsIdentityConfirmation = $user->password === null && ! $this->hasRecentPasswordConfirmation();

        if ($needsIdentityConfirmation) {
            // A password.confirm oldal a megerősítés után ide hozza vissza a usert.
            session(['url.intended' => route('account.edit')]);
        }

        return response()->view('account.edit', [
            'needsIdentityConfirmation' => $needsIdentityConfirmation,
            'activeSubscriptions' => $accountDeletionService->activeSubscriptionSummaries($user),
            'socialAccounts' => $user->socialAccounts()->orderBy('created_at')->get(),
            'hasPassword' => $user->password !== null,
            'marketingConsentDocument' => $legalCompliance->getPublishedDocuments($user->default_country_code)['marketing_consent'] ?? null,
            'marketingConsentVersion' => $legalCompliance->getUserCompliance($user)['marketing_consent'] ?? null,
            'blockedUsersCount' => UserBlock::where('blocker_id', $user->id)->count(),
            'accountExport' => AccountExport::query()->find($user->id),
        ]);
    }

    /**
     * Egy Google/Facebook/Apple-összekötés megszüntetése a "Bejelentkezési
     * módok" kártyáról - a szabályokat (marad-e másik belépési mód, Apple
     * token visszavonása) lásd SocialAccountUnlinkService.
     */
    public function destroySocialAccount(Request $request, SocialAccount $socialAccount, SocialAccountUnlinkService $unlinker): RedirectResponse
    {
        $user = $request->user();

        abort_unless($socialAccount->user_id === $user->id, 404);

        try {
            $unlinker->unlink($user, $socialAccount);
        } catch (LastSignInMethodException) {
            return redirect()->route('account.edit')->with('error', __('account.social_unlink_last_method'));
        } catch (AppleTokenRevocationException $e) {
            report($e);

            return redirect()->route('account.edit')->with('error', __('account.social_unlink_apple_failed'));
        }

        return redirect()->route('account.edit')->with('success', __('account.social_unlinked', [
            'provider' => __('account.sign_in_method_'.$socialAccount->provider),
        ]));
    }

    /**
     * A "Marketing hozzájárulás" kártya - lásd LegalComplianceService::
     * grantMarketingConsent() / withdrawMarketingConsent().
     */
    public function grantMarketingConsent(Request $request, LegalComplianceService $legalCompliance): RedirectResponse
    {
        if (! $legalCompliance->grantMarketingConsent($request->user())) {
            return redirect()->route('account.edit')->with('error', __('account.marketing_consent_unavailable'));
        }

        return redirect()->route('account.edit')->with('success', __('account.marketing_consent_granted'));
    }

    public function withdrawMarketingConsent(Request $request, LegalComplianceService $legalCompliance): RedirectResponse
    {
        $legalCompliance->withdrawMarketingConsent($request->user());

        return redirect()->route('account.edit')->with('success', __('account.marketing_consent_withdrawn'));
    }

    /**
     * Nem közvetlenül az email oszlopot módosítja - a pending_email-be
     * kerül, amíg a user az ÚJ címére kiküldött linken meg nem erősíti
     * (lásd confirmEmail()). A password.confirm middleware (routes/web.php)
     * újra-authentikációt kér az érzékeny művelet előtt.
     */
    public function updateEmail(UpdateAccountEmailRequest $request, AccountEmailChangeService $emailChange): RedirectResponse
    {
        $newEmail = $request->validated()['email'];

        $emailChange->request($request->user(), $newEmail);

        return redirect()->route('account.edit')->with('success', __('account.email_change_requested', ['email' => $newEmail]));
    }

    /**
     * A véglegesítés szabályait (foglalt cím, régi cím értesítése) lásd
     * AccountEmailChangeService::confirm().
     */
    public function confirmEmail(Request $request, int $id, string $hash, AccountEmailChangeService $emailChange): RedirectResponse
    {
        $user = $request->user();

        abort_if($user->id !== $id, 403);

        return match ($emailChange->confirm($user, $hash)) {
            EmailChangeOutcome::Invalid => abort(403),
            EmailChangeOutcome::EmailTaken => redirect()->route('account.edit')->with('error', __('account.email_change_taken')),
            EmailChangeOutcome::Changed => redirect()->route('account.edit')->with('success', __('account.email_changed')),
        };
    }

    public function cancelPendingEmail(Request $request, AccountEmailChangeService $emailChange): RedirectResponse
    {
        $emailChange->cancel($request->user());

        return redirect()->route('account.edit')->with('success', __('account.email_change_cancelled'));
    }

    /**
     * Jelszó nélküli fióknál ez az ELSŐ jelszó beállítása - a szabályokat lásd
     * AccountPasswordService::update(). Cserénél ez a session marad: a belépési
     * ideje az érvénytelenítéssel egyidős lesz.
     */
    public function updatePassword(UpdateAccountPasswordRequest $request, AccountPasswordService $passwords): RedirectResponse
    {
        $user = $request->user();

        $outcome = $passwords->update($user, $request->validated()['password']);

        if ($outcome === PasswordUpdateOutcome::Changed) {
            $request->session()->put(RecordSessionLoginTime::SESSION_KEY, $user->sessions_invalidated_at->getTimestamp());
        }

        return redirect()->route('account.edit')->with(
            'success',
            $outcome === PasswordUpdateOutcome::FirstPasswordSet ? __('account.password_set') : __('account.password_updated'),
        );
    }

    /**
     * A fiókom-oldali "Helyzet megosztása" kapcsoló (lásd resources/js/app.js
     * initLocationSharingSettings()) - az "engedélyezve van-e" állapotot
     * böngészőnkénti localStorage-flag tükrözi, NEM ez a végpont (lásd
     * initLocationHeartbeat() docblockja, miért nem szerver-oldali flag ez).
     * Ez a végpont KIZÁRÓLAG a tárolt App\Models\UserLocation sort kezeli.
     *
     * Bekapcsoláskor ezért itt NINCS mit perzisztálni - a kliens (lásd
     * initLocationSharingSettings() onToggle()-je) MÁR elküldte az aktuális
     * pozíciót egy window.shareLocationNow() hívással, mielőtt ez a
     * végpont egyáltalán meghívódna, tehát a sor addigra már létezik.
     * Kikapcsoláskor viszont ez a végpont törli a tárolt pozíciót - ez adja
     * a garanciát, hogy egy kikapcsolt user rögtön kiesik a Discover
     * találatok közül (App\Services\UserLocationService::nearbyUserIds()
     * csak a tárolt sorral rendelkező usereket adja vissza), nem marad ott
     * egy elévült pozícióval.
     */
    public function updateLocationSharing(UpdateLocationSharingRequest $request, UserLocationService $userLocationService): JsonResponse
    {
        $validated = $request->validated();

        if (! $validated['enabled']) {
            $userLocationService->clearLocation($request->user());
        }

        return response()->json(['enabled' => $validated['enabled']]);
    }

    /**
     * GDPR 15., 20. cikk - az adatexport kérése. A fájlt a háttérben a
     * GenerateAccountExportJob állítja elő, és e-mailben értesít, ha letölthető
     * (lásd AccountExportRequestService).
     */
    public function export(AccountExportRequestService $exportRequests): RedirectResponse
    {
        [, $started] = $exportRequests->request(auth()->user());

        return redirect()->route('account.edit')->with(
            $started ? 'success' : 'error',
            $started ? __('account.export_requested') : __('account.export_already_pending'),
        );
    }

    /**
     * A kész, le nem járt exportfájl letöltése a tulajdonosnak. A tartalom az S3-ról streamelve
     * érkezik (nincs a memóriában); minden más esetben 404.
     */
    public function downloadExport(AccountExportRequestService $exportRequests): StreamedResponse
    {
        $user = auth()->user();
        $export = AccountExport::query()->find($user->id);
        $stream = $export ? $exportRequests->downloadStream($export) : null;

        abort_if($stream === null, 404);

        $exportRequests->auditDownload($user);

        $filename = __('account.export_filename_prefix').now()->format('Y-m-d').'.json';

        return response()->streamDownload(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, $filename, [
            'Content-Type' => 'application/json',
            'Content-Length' => (string) $export->size_bytes,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * GDPR 17. cikk - önkiszolgáló fiók-törlés. Lásd
     * AccountDeletionService::deleteAccount() a pontos hatókörért (mit
     * anonimizálunk/törlünk, és mit őrzünk meg jogi kötelezettség miatt).
     */
    public function destroy(DestroyAccountRequest $request, AccountDeletionService $accountDeletionService): RedirectResponse
    {
        $user = auth()->user();

        try {
            $accountDeletionService->deleteAccount($user);
        } catch (AccountDeletionInProgressException) {
            return redirect()->route('account.edit')->with('error', __('account.delete_in_progress'));
        } catch (ApiErrorException $e) {
            report($e);

            return redirect()->route('account.edit')->with(
                'error',
                __('account.delete_failed_subscription')
            );
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('account.edit')->with(
                'error',
                __('account.delete_failed_unexpected')
            );
        }

        Auth::logout();

        $session = request()->session();
        $session->invalidate();
        $session->regenerateToken();

        return redirect()->route('login')->with('info', __('account.deleted'));
    }

    /**
     * Ugyanaz a feltétel, mint a Laravel password.confirm middlewarében
     * (RequirePassword): a megerősítés még nem járt le.
     */
    private function hasRecentPasswordConfirmation(): bool
    {
        return time() - session('auth.password_confirmed_at', 0) < config('auth.password_timeout');
    }
}
