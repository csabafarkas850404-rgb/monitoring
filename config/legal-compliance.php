<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Adatbázis Kapcsolat
    |--------------------------------------------------------------------------
    */
    'connection' => env('DB_CONNECTION', 'mysql'),

    /*
    |--------------------------------------------------------------------------
    | A kérés országa (App\Services\LegalComplianceService::getRequestCountry())
    |--------------------------------------------------------------------------
    |
    | Az országot egy edge-proxy (Cloudflare, lásd booker-infra cloudflare.tf)
    | írja a kérés X-Country-Code fejlécébe. Ettől függ a jogi régió, a
    | megjelenített pénznem és a nagykorúsági szabály - ezért a fejlécet CSAK
    | akkor fogadjuk el, ha a trust_country_header be van kapcsolva, vagyis a
    | fejlécet garantáltan az edge állítja be (Cloudflare mögött, ahol az ALB
    | csak a Cloudflare IP-iről érhető el). Egyébként a kliens bármilyen
    | országot küldhetne. Élesben alapból kikapcsolt (az infra a Cloudflare
    | bekapcsolásával együtt kapcsolja be), máshol (lokál, tesztek, dev) a
    | fejléccel lehet országot szimulálni.
    |
    | test_country_code: az alapértelmezett ország, ha nincs (megbízható)
    | fejléc.
    */
    'test_country_code' => env('LEGAL_DEFAULT_COUNTRY_CODE', 'HU'),

    'country_code_name_in_request_header' => 'X-Country-Code',

    'trust_country_header' => (bool) env('TRUST_COUNTRY_HEADER', env('APP_ENV') !== 'production'),

    'document_types' => [
        'terms',
        'privacy_policy',
        'marketing_consent',
    ],

    'regional_document_types' => [
        'terms',
    ],

    'cache_keys' => [
        'published_document' => 'published_legal_documents',
        'published_document_version' => 'published_legal_document_versions',
        'user_acceptance' => 'user_acceptance:',
        'regions_for_countries' => 'regions_for_countries',
    ],

    'cache_ttls' => [
        'published_document' => 3600,
        'published_document_version' => 3600,
        'user_acceptance' => 3600,
        'regions_for_countries' => 3600,
    ],

    /*
    |--------------------------------------------------------------------------
    | Elfogadási log (LegalAcceptance) driver
    |--------------------------------------------------------------------------
    |
    | 'eloquent' - a legal_acceptances tábla a fő adatbázisban (mysql), Eloquent-tel.
    | 'dynamodb' - a baopham/dynamodb csomagon keresztül DynamoDB-be írja a logot.
    |              Ehhez a baopham/dynamodb csomagnak telepítve kell lennie, és a
    |              táblát (GSI nélkül) a dynamodb:create-legal-acceptances-table parancs
    |              hozza létre - lásd DynamoLegalAcceptance model doc blockját.
    */
    'acceptance' => [
        'driver' => env('LEGAL_COMPLIANCE_ACCEPTANCE_DRIVER', 'eloquent'),

        'dynamodb' => [
            'table' => env('LEGAL_COMPLIANCE_DYNAMODB_TABLE', 'legal_acceptances'),
            'connection' => env('LEGAL_COMPLIANCE_DYNAMODB_CONNECTION'),
        ],
    ],

    // A route-ok (prefix/middleware/name) routes/web.php-ban vannak
    // regisztrálva, egyenes értékekkel - lásd ott a docblokkot.
    'redirect_after_checkpoint' => 'home',

    /*
    |--------------------------------------------------------------------------
    | Elfogadási mód (checkpoint.blade.php)
    |--------------------------------------------------------------------------
    |
    | Kizárólag a privacy_policy + terms (kötelező) dokumentumokra vonatkozik
    | - a marketing_consent GDPR-értelemben vett külön "consent", ezért az
    |   MINDIG önálló, alapból ki nem pipált, NEM kötelező checkbox marad,
    |   függetlenül ettől a beállítástól (lásd PublicComplianceController).
    |
    | 'checkboxes'      - minden esedékes dokumentumnak saját, kötelezően
    |                      kipipálandó checkbox-a van (jelenlegi/alapértelmezett
    |                      viselkedés).
    | 'single_checkbox' - egyetlen közös, kötelező checkbox fogadja el egyszerre
    |                      az összes esedékes dokumentumot.
    | 'implicit'         - nincs checkbox, csak tájékoztató szöveg - a "Nyilatkozat(ok)
    |                      elfogadása" gomb megnyomása maga jelenti az elfogadást
    |                      (clickwrap, checkbox nélkül - pl. Tinder/Badoo mintájára).
    |
    | A REGISZTRÁCIÓS űrlapokon és a checkpointon ('checkboxes' és
    | 'single_checkbox' módban egyaránt) csak az ÁSZF-nek (terms) van
    | checkbox-a, az adatkezelési tájékoztató (privacy_policy) csak
    | szöveges, linkes tudnivaló - az nem elfogadandó dokumentum (lásd
    | checkboxes.blade.php, checkpoint.blade.php,
    | LegalComplianceService::getCheckboxRulesForValidation(),
    | AcceptDocumentRequest::rules()). A beküldés ettől függetlenül
    | naplózza a megjelenített privacy_policy verziót.
    */
    'acceptance_mode' => env('LEGAL_COMPLIANCE_ACCEPTANCE_MODE', 'checkboxes'),
];
