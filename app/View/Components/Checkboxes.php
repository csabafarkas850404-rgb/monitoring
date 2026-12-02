<?php

namespace App\View\Components;

use App\Models\LegalCountry;
use App\Services\LegalComplianceService;
use Illuminate\View\Component;

class Checkboxes extends Component
{
    public string $selectedCountryCode;

    public array $published;

    public ?string $region;

    public string $mode;

    /**
     * @param  bool  $hideImplicitNotice  'implicit' módban a hívó oldal
     *                                    (pl. register.blade.php a
     *                                    country-selector doboznál) esetleg
     *                                    már megjelenít egy saját, jobban
     *                                    testreszabott elfogadási
     *                                    tájékoztatót - ilyenkor ez a
     *                                    komponens NE dupláz(z)a azt.
     */
    public function __construct(
        private readonly LegalComplianceService $legalCompliance,
        public bool $hideImplicitNotice = false,
    ) {}

    public function render(): string
    {
        $this->selectedCountryCode = $this->legalCompliance->getSelectedCountry();
        $this->published = $this->legalCompliance->getPublishedDocuments($this->selectedCountryCode);

        $countryRegionMap = LegalCountry::getRegionsForCountries();
        // Ha az országhoz nincs legal_countries sor (pl. üres/friss adatbázis),
        // nincs régió sem - a nézet ilyenkor egyszerűen nem listáz dokumentumot.
        $this->region = $countryRegionMap[$this->selectedCountryCode] ?? null;

        $this->mode = config('legal-compliance.acceptance_mode', 'checkboxes');

        return 'legal-compliance.components.checkboxes';
    }
}
