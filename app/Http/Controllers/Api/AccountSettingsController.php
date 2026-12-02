<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiFeatureException;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateLocationSharingRequest;
use App\Http\Resources\LocationSharingResource;
use App\Services\LegalComplianceService;
use App\Services\UserLocationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A fiók kisebb beállításai a mobil API-n (a webes AccountController
 * megfelelői): marketing-hozzájárulás és helymegosztás.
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

    /**
     * A helymegosztás kapcsolója. Az "engedélyezve van-e" állapotot az app
     * tárolja (a szerver nem jegyzi, mint a webes localStorage-flag); a
     * kikapcsolás törli a tárolt pozíciót, így a user rögtön kiesik a Felfedezés
     * találatai közül. Bekapcsoláskor nincs teendő: az app a következő
     * POST /location-nel küldi az aktuális pozíciót.
     */
    public function updateLocationSharing(UpdateLocationSharingRequest $request, UserLocationService $userLocationService): LocationSharingResource
    {
        $enabled = $request->boolean('enabled');

        if (! $enabled) {
            $userLocationService->clearLocation($request->user());
        }

        return new LocationSharingResource(['enabled' => $enabled]);
    }
}
