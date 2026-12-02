<?php

namespace Database\Seeders;

use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use Illuminate\Database\Seeder;

/**
 * Minimális FEJLESZTŐI alapadat a legal-compliance modulhoz - enélkül a
 * /register (és a social login "profil befejezése") oldal 500-at dob, mert
 * az App\View\Components\Checkboxes komponens nem talál se országot,
 * se publikált dokumentumot.
 *
 * FONTOS: a lenti dokumentumszöveg placeholder, NEM valódi jogi tartalom -
 * éles környezetben NE fusson le. Valódi szöveget a modul admin felületén
 * (/admin/compliance) kell feltölteni és publikálni (ahhoz viszont S3
 * konfiguráció is kell - lásd AdminComplianceController::publishDocument()).
 */
class LegalComplianceSeeder extends Seeder
{
    public function run(): void
    {
        if (LegalCountry::count() > 0) {
            return;
        }

        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);

        $country = LegalCountry::create([
            'legal_region_id' => $region->id,
            'name' => 'Hungary',
            'code' => 'HU',
            'default_locale' => 'hu',
        ]);

        $privacyPolicy = LegalDocument::create([
            'type' => 'privacy_policy',
            'legal_region_id' => null,
            'version' => 1,
            'is_published' => true,
        ]);

        $terms = LegalDocument::create([
            'type' => 'terms',
            'legal_region_id' => $region->id,
            'version' => 1,
            'is_published' => true,
        ]);

        foreach ([$privacyPolicy, $terms] as $document) {
            LegalDocumentCountry::create([
                'legal_document_id' => $document->id,
                'legal_country_id' => $country->id,
                'title' => '[DEV PLACEHOLDER] '.($document->type === 'terms' ? 'Terms of Service' : 'Privacy Policy'),
                'content' => '<p>Ez egy fejlesztői placeholder szöveg, NEM valódi jogi tartalom. '
                    .'Éles publikálás előtt cseréld le a csomag admin felületén (/admin/compliance).</p>',
            ]);
        }
    }
}
