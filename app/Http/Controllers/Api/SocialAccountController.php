<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiAuthException;
use App\Exceptions\ApiFeatureException;
use App\Exceptions\AppleTokenRevocationException;
use App\Exceptions\LastSignInMethodException;
use App\Exceptions\SocialAccountLinkException;
use App\Exceptions\SocialLoginException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SocialLoginRequest;
use App\Http\Resources\SocialAccountResource;
use App\Services\Social\SocialTokenVerifier;
use App\Services\SocialAccountLinkService;
use App\Services\SocialAccountUnlinkService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Az összekapcsolt közösségi fiókok (Google/Facebook/Apple) a mobil API-n: lista
 * összekötés és leválasztás (a webes "Bejelentkezési módok" kártya megfelelője, közös
 * App\Services\SocialAccountLinkService/SocialAccountUnlinkService mögött).
 */
class SocialAccountController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return SocialAccountResource::collection(
            $request->user()->socialAccounts()->orderBy('created_at')->orderBy('id')->get()
        );
    }

    /**
     * Összekötés a Fiók oldalról (api.confirmed mögött): a natív SDK tokenje a
     * belépéssel (POST /auth/social/{provider}) azonos mezőkkel és ellenőrzéssel.
     * Kikapcsolt/ismeretlen providerre 404, érvénytelen tokenre 401/422 a belépéssel
     * azonos hibával (SocialLoginException); a provider-fiók már másé: 409
     * social_account_taken; a usernek már van ilyen providere: 409
     * social_provider_already_linked. Az ugyanennek a usernek már összekötött fiók
     * újabb összekötése idempotens. A válasz a frissített lista.
     *
     * @throws SocialLoginException
     */
    public function store(SocialLoginRequest $request, string $provider, SocialTokenVerifier $tokens, SocialAccountLinkService $linker): AnonymousResourceCollection
    {
        $identity = $tokens->identityFor($provider, $request);

        try {
            $linker->link($request->user(), $provider, $identity->id, array_filter([
                'refresh_token' => $identity->refreshToken,
                'refresh_token_client_id' => $identity->refreshTokenClientId,
            ], filled(...)));
        } catch (SocialAccountLinkException $e) {
            throw $e->accountTaken
                ? ApiFeatureException::socialAccountTaken($provider)
                : ApiFeatureException::socialProviderAlreadyLinked($provider);
        }

        return $this->index($request);
    }

    /**
     * Leválasztás (api.confirmed mögött). Ha ez az utolsó belépési mód, 409
     * last_sign_in_method; ha az Apple-token visszavonása nem sikerül, 502
     * apple_revocation_failed és a kötés marad (az app újra próbálhatja). Más
     * user kötésére (vagy ismeretlen azonosítóra) 404.
     */
    public function destroy(Request $request, int $socialAccount, SocialAccountUnlinkService $unlinker): Response
    {
        $account = $request->user()->socialAccounts()->whereKey($socialAccount)->firstOrFail();

        try {
            $unlinker->unlink($request->user(), $account);
        } catch (LastSignInMethodException) {
            throw ApiFeatureException::lastSignInMethod();
        } catch (AppleTokenRevocationException $e) {
            report($e);

            throw ApiAuthException::appleRevocationFailed();
        }

        return response()->noContent();
    }
}
