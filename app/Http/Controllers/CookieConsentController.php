<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCookieConsentRequest;
use App\Services\CookieConsent\CookieConsentManager;
use Illuminate\Http\Response;

/**
 * A süti-hozzájárulás modal beküldése (POST /cookie-consent/cookie-consent):
 * a választott kategóriák a sütibe kerülnek, a nem engedélyezett sütiket a
 * böngészőből töröljük - lásd CookieConsentManager.
 */
class CookieConsentController extends Controller
{
    public function __construct(private readonly CookieConsentManager $cookieConsentManager) {}

    public function __invoke(StoreCookieConsentRequest $request): Response
    {
        $response = response('OK');

        foreach ($this->cookieConsentManager->storeConsent($request) as $expiredCookie) {
            $response->headers->setCookie($expiredCookie);
        }

        return $response;
    }
}
