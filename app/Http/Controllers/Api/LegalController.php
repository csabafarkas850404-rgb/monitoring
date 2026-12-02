<?php

namespace App\Http\Controllers\Api;

use App\Contracts\LegalAcceptanceRepository;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApiAcceptLegalRequest;
use App\Http\Requests\ApiStoreLegalRegionRequest;
use App\Http\Resources\LegalAcceptanceResource;
use App\Http\Resources\LegalPendingResource;
use App\Http\Resources\LegalRegionStateResource;
use App\Models\LegalCountry;
use App\Models\User;
use App\Services\AccessGateService;
use App\Services\LegalComplianceService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * Jogi megfelelőség a mobil API-n (a webes PublicComplianceController
 * megfelelője, közös App\Services\LegalComplianceService mögött): régió-
 * ellenőrzés, a még el nem fogadott dokumentumok a szövegükkel, elfogadás és az
 * elfogadási előzmény. Ezeken oldható fel az API region_check_required és
 * legal_acceptance_required kapuja.
 *
 * A kapu itt szándékosan nem zár (a webes legal-compliance::* kivétele): a
 * felfüggesztés és a régiózár viszont igen. A nyilvános dokumentumlista nincs
 * az API-n: az app/config urls mezője a weboldalra mutat.
 */
class LegalController extends Controller
{
    public function __construct(
        private readonly LegalComplianceService $legalCompliance,
        private readonly AccessGateService $gates,
    ) {}

    /**
     * A régió-ellenőrzés állapota: a kérés országa és a user régiói. Ha a
     * check_required igaz, a user a POST /legal/region-nal adja meg, hogy az
     * ország a tartós vagy az ideiglenes tartózkodási helye.
     */
    public function region(Request $request): LegalRegionStateResource
    {
        return new LegalRegionStateResource($this->regionState($request->user()));
    }

    public function storeRegion(ApiStoreLegalRegionRequest $request): LegalRegionStateResource
    {
        $user = $request->user();

        if (! $this->legalCompliance->storeRequestRegion($user, $request->validated('location_type'))) {
            throw ValidationException::withMessages(['location_type' => __('legal-compliance.region_default_unavailable')]);
        }

        return new LegalRegionStateResource($this->regionState($user));
    }

    /**
     * A még el nem fogadott dokumentumok a teljes szöveggel; üres 'documents'
     * esetén nincs teendő (a legal_acceptance_required kapu nyitva).
     */
    public function pending(Request $request): LegalPendingResource
    {
        return new LegalPendingResource($this->legalCompliance->pendingDocumentsFor($request->user()));
    }

    /**
     * Az esedékes dokumentumok elfogadása; a válasz a fennmaradó teendők (üres,
     * ha mind elfogadva). A nem esedékes dokumentumra küldött elfogadás hatás
     * nélküli (idempotens), mint a webes űrlap újraküldése.
     */
    public function accept(ApiAcceptLegalRequest $request): LegalPendingResource
    {
        $user = $request->user();

        $this->legalCompliance->recordCheckpointAcceptance(
            $user,
            $request->publishedDocuments,
            $request->userCompliance,
            $request->required,
            termsChecked: $request->acceptsTerms(),
            marketingChecked: $request->acceptsMarketingConsent(),
        );

        return new LegalPendingResource($this->legalCompliance->pendingDocumentsFor($user));
    }

    /**
     * A user elfogadási előzménye, legújabb elöl (a webes /compliance/history
     * megfelelője). Soronként kevés van (a dokumentumok verziónként egyszer),
     * ezért nincs lapozás.
     */
    public function history(Request $request): AnonymousResourceCollection
    {
        $acceptances = app(LegalAcceptanceRepository::class)->getHistoryForUser($request->user()->id)->values();
        $urls = $this->legalCompliance->documentUrlsForAcceptances($acceptances);

        return LegalAcceptanceResource::collection(
            $acceptances->map(fn ($acceptance, int $index): array => ['acceptance' => $acceptance, 'url' => $urls[$index] ?? null])
        );
    }

    /**
     * @return array{request_country: string, request_region: ?string, default_region_code: ?string, temp_region_code: ?string, check_required: bool, default_available: bool}
     */
    private function regionState(User $user): array
    {
        $country = $this->legalCompliance->getRequestCountry();

        return [
            'request_country' => $country,
            'request_region' => LegalCountry::getRegionsForCountries()[$country] ?? null,
            'default_region_code' => $user->default_region_code,
            'temp_region_code' => $user->temp_region_code,
            'check_required' => $this->gates->isRegionCheckRequired($user),
            'default_available' => $this->legalCompliance->canSetRequestCountryAsDefault(),
        ];
    }
}
