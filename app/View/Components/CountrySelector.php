<?php

namespace App\View\Components;

use App\Models\LegalCountry;
use App\Services\LegalComplianceService;
use Illuminate\View\Component;

class CountrySelector extends Component
{
    public function __construct(private readonly LegalComplianceService $legalCompliance) {}

    public string $selectedCountryCode;

    public array $countryCodes;

    public array $published;

    public ?string $region;

    public string $mode;

    public function render(): string
    {
        $this->selectedCountryCode = $this->legalCompliance->getSelectedCountry();
        $this->countryCodes = LegalCountry::getCountryCodes();

        // A kiválasztott országhoz tartozó publikált dokumentumok/verziók -
        // ahhoz kell, hogy 'implicit' módban (lásd
        // config('legal-compliance.acceptance_mode')) a doboz saját,
        // kiemelt tájékoztatója linkelni tudjon az adatkezelési
        // tájékoztatóra/ÁSZF-re.
        $this->published = $this->legalCompliance->getPublishedDocuments($this->selectedCountryCode);

        $countryRegionMap = LegalCountry::getRegionsForCountries();
        $this->region = $countryRegionMap[$this->selectedCountryCode] ?? null;

        $this->mode = config('legal-compliance.acceptance_mode', 'checkboxes');

        return 'legal-compliance.components.country-selector';
    }
}
