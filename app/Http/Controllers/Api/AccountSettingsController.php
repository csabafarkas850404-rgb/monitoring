<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiFeatureException;
use App\Http\Controllers\Controller;
use App\Services\LegalComplianceService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A fiók kisebb beállításai a mobil API-n (a webes AccountController
 * megfelelői): marketing-hozzájárulás.
 */
class AccountSettingsController extends Controller
{
    /**
     * Hozzájárulás a user országára publikált legfrissebb marketing
     * nyilatkozathoz (GDPR 7. cikk). Idempotens. Ha nincs publikált nyilatkozat,
     * 409 marketing_consent_unavailable.
     */
    public function grantMarketingConsent(Request $request, LegalComplianceService $legalCompliance): Response
    {
        if (! $legalCompliance->grantMarketingConsent($request->user())) {
            throw ApiFeatureException::marketingConsentUnavailable();
        }

        return response()->noContent();
    }

    /**
     * A hozzájárulás visszavonása (a visszavonás is bekerül az elfogadási
     * naplóba). Idempotens: hozzájárulás nélkül is 204.
     */
    public function withdrawMarketingConsent(Request $request, LegalComplianceService $legalCompliance): Response
    {
        $legalCompliance->withdrawMarketingConsent($request->user());

        return response()->noContent();
    }
}
