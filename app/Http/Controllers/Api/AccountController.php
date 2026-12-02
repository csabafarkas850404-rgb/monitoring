<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiAuthException;
use App\Exceptions\AppleTokenRevocationException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\JwtAuthMiddleware;
use App\Http\Requests\DestroyAccountRequest;
use App\Http\Resources\AccountExportResource;
use App\Http\Resources\AccountResource;
use App\Models\AccountExport;
use App\Models\DynamoFcmToken;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\AccessTokenBlacklist;
use App\Services\AccountDeletionService;
use App\Services\AccountExportRequestService;
use App\Services\ApiConfirmationService;
use App\Services\LegalComplianceService;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * A fiók törlése a mobil API-n (DELETE /api/v1/account) - az App Store és a
 * Google Play megköveteli az appból indítható törlést. Ugyanaz a
 * App\Services\AccountDeletionService, mint a weben (AccountController::destroy()):
 * a hatókör (mit anonimizálunk, mit őrzünk meg jogi kötelezettség miatt) azonos,
 * és az Apple-token visszavonása (App Store 5.1.1(v)) a szolgáltatás része, így
 * a webes törlés is elvégzi.
 *
 * Az API-n a törlés megerősítést kér (api.confirmed: jelszó vagy e-mailes kód),
 * a webes törlés a tulajdonosi döntés szerint nem (lásd routes/web.php).
 */
class AccountController extends Controller
{
    public function __construct(
        private readonly AccountDeletionService $accountDeletion,
        private readonly AccessTokenBlacklist $blacklist,
        private readonly ApiConfirmationService $confirmations,
    ) {}

    /**
     * A fiók adatai (a webes Fiókom oldal tartalma): nyelv, belépési módok, a
     * marketing hozzájárulás állapota. A közösségi fiókok részletei a
     * GET /account/social végponton.
     */
    public function show(Request $request, LegalComplianceService $legalCompliance): AccountResource
    {
        $user = $request->user();
        $published = $legalCompliance->getPublishedDocuments($user->default_country_code);

        return new AccountResource([
            'user' => $user,
            'marketing_consent_version' => $legalCompliance->getUserCompliance($user)['marketing_consent'] ?? null,
            'marketing_consent_available' => isset($published['marketing_consent']),
            'social_accounts_count' => $user->socialAccounts()->count(),
            'blocked_users_count' => UserBlock::where('blocker_id', $user->id)->count(),
            'phone_masked' => $user->phone ? PhoneNumber::mask($user->phone) : null,
        ]);
    }

    /**
     * GDPR 15., 20. cikk: az adatexport kérése. A fájlt a háttérben a
     * GenerateAccountExportJob állítja elő (e-mailben is értesít); az állapotot a
     * GET /account/export adja, a kész fájlt a GET /account/export/download.
     * Ha már van függő vagy futó export, nem indul újabb, a válasz ugyanúgy 202.
     */
    public function requestExport(Request $request, AccountExportRequestService $exportRequests): JsonResponse
    {
        [$export] = $exportRequests->request($request->user());

        return (new AccountExportResource($export))->response()->setStatusCode(202);
    }

    /**
     * Az export aktuális állapota; 404, ha a user még nem kért exportot.
     */
    public function showExport(Request $request): AccountExportResource
    {
        return new AccountExportResource(AccountExport::query()->findOrFail($request->user()->id));
    }

    /**
     * A kész, le nem járt exportfájl letöltése (Content-Disposition: attachment) - a mobil app
     * menti vagy megosztja. 404, ha nincs kész fájl.
     */
    public function downloadExport(Request $request, AccountExportRequestService $exportRequests): StreamedResponse
    {
        $user = $request->user();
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
     * Sikernél 204. Hibánál (Stripe-lemondás, Apple-visszavonás, váratlan hiba)
     * a fiók érintetlen marad, és az app újra próbálhatja.
     *
     * @throws ApiAuthException
     */
    public function destroy(DestroyAccountRequest $request): Response
    {
        $claims = JwtAuthMiddleware::claims($request);
        $user = User::query()->findOrFail($request->user()->id);

        try {
            $this->accountDeletion->deleteAccount($user);
        } catch (ApiErrorException $e) {
            report($e);

            throw ApiAuthException::subscriptionCancellationFailed();
        } catch (AppleTokenRevocationException $e) {
            report($e);

            throw ApiAuthException::appleRevocationFailed();
        } catch (Throwable $e) {
            report($e);

            throw ApiAuthException::accountDeletionFailed();
        }

        // A deleteAccount() a refresh tokeneket már törölte (nincs több
        // frissítés), itt nem töröljük újra; az aktuális access token a
        // lejáratáig érvényes lenne - blacklist.
        $this->blacklist->add($claims);
        $this->confirmations->forget((string) $request->header('X-Confirmation-Token'));

        $this->forgetPushTokens($user->id);

        return response()->noContent();
    }

    /**
     * A natív app push-tokenjeinek törlése. Best-effort: a fiók már törölve van,
     * a DynamoDB átmeneti hibája miatt nem bukhat a válasz (a webes tokeneket és
     * a többi DynamoDB-adatot a DeleteUserDynamoDataJob úgyis törli).
     */
    private function forgetPushTokens(int $userId): void
    {
        try {
            DynamoFcmToken::deleteMobileTokensFor($userId);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
