<?php

namespace App\Http\Controllers;

use App\Contracts\LegalAcceptanceRepository;
use App\Http\Requests\AcceptDocumentRequest;
use App\Http\Requests\StoreUserRegionRequest;
use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Services\LegalComplianceService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class PublicComplianceController extends Controller
{
    public function __construct(private readonly LegalComplianceService $legalCompliance) {}

    public function index(Request $request): View
    {
        return view('legal-compliance.public.index');
    }

    public function documents(Request $request, string $type): View
    {
        $groupedDocuments = LegalDocument::showComplianceDocuments($type);

        return view('legal-compliance.public.documents', compact('type', 'groupedDocuments'));
    }

    public function checkRegion(Request $request): View
    {
        $countriesAndRegions = LegalCountry::getRegionsForCountries();
        $requestCountry = $this->legalCompliance->getRequestCountry();
        // Ha a kérés országkódjához nincs legal_countries sor (pl. a
        // dev/teszt adatbázisban csak HU van felvéve), a régi közvetlen
        // tömb-elérés "Undefined array key" hibát dobott - ugyanaz a hiba,
        // amit a LegalComplianceService::isCountryInRegion() már kezel.
        // Ilyenkor a felhasználónak megjelenő szövegben magát az
        // (ismeretlen) országkódot mutatjuk, a régiót nem ismerjük.
        $region = $countriesAndRegions[$requestCountry] ?? $requestCountry;

        $defaultAvailable = $this->legalCompliance->canSetRequestCountryAsDefault();

        return view('legal-compliance.public.check-region', compact('region', 'defaultAvailable'));
    }

    public function storeRegion(StoreUserRegionRequest $request): RedirectResponse
    {
        if (! $this->legalCompliance->storeRequestRegion(auth()->user(), $request->validated('locationType'))) {
            return redirect()->route('legal-compliance::region.check')->with('error', __('legal-compliance.region_default_unavailable'));
        }

        return redirect()->route('legal-compliance::checkpoint');
    }

    public function checkpoint(Request $request): View|RedirectResponse
    {
        $user = Auth::user();
        ['published' => $published, 'region' => $region, 'required' => $required] = $this->legalCompliance->getComplianceCheckpointState($user);

        if (! array_filter($required)) {
            return redirect()->route(config('legal-compliance.redirect_after_checkpoint'));
        }

        $mode = config('legal-compliance.acceptance_mode', 'checkboxes');

        return view('legal-compliance.public.checkpoint', compact('required', 'published', 'region', 'mode'));
    }

    public function accept(AcceptDocumentRequest $request): RedirectResponse
    {
        $this->legalCompliance->recordCheckpointAcceptance(
            Auth::user(),
            $request->publishedDocuments,
            $request->userCompliance,
            $request->required,
            termsChecked: $request->has('terms'),
            marketingChecked: $request->filled('marketing_consent'),
        );

        return redirect()->route(config('legal-compliance.redirect_after_checkpoint'));
    }

    public function history(): View
    {
        $acceptances = app(LegalAcceptanceRepository::class)->getHistoryForUser(auth()->id());

        // Soronként az elfogadott dokumentum megnyitható URL-je - lásd
        // LegalComplianceService::documentUrlsForAcceptances().
        $documentUrls = $this->legalCompliance->documentUrlsForAcceptances($acceptances);

        return view('legal-compliance.public.history', compact('acceptances', 'documentUrls'));
    }
}
