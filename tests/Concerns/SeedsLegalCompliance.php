<?php

namespace Tests\Concerns;

use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;

/**
 * Egy 'HU' országot (EU régióban) és egy-egy publikált privacy_policy / terms
 * dokumentumot hoz létre - a minimum, ami a regisztráció jogi mezőihez
 * (LegalComplianceService::getCheckboxRulesForValidation()) kell.
 */
trait SeedsLegalCompliance
{
    protected function seedLegalCompliance(): void
    {
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);

        LegalCountry::create([
            'legal_region_id' => $region->id,
            'name' => 'Hungary',
            'code' => 'HU',
            'default_locale' => 'hu',
        ]);

        $privacyPolicy = LegalDocument::create(['type' => 'privacy_policy', 'legal_region_id' => null, 'version' => 1, 'is_published' => true]);
        $terms = LegalDocument::create(['type' => 'terms', 'legal_region_id' => $region->id, 'version' => 1, 'is_published' => true]);

        foreach ([$privacyPolicy, $terms] as $document) {
            LegalDocumentCountry::create([
                'legal_document_id' => $document->id,
                'legal_country_id' => LegalCountry::where('code', 'HU')->first()->id,
                'title' => 'Test document',
                'content' => 'Test content',
                'url' => 'https://example.test/'.$document->type,
            ]);
        }
    }
}
