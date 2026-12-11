<?php

/*
|--------------------------------------------------------------------------
| Nagykorúsági korhatár országonként / államonként
|--------------------------------------------------------------------------
|
| FIGYELEM: a korhatár-ellenőrzés (születési dátum, AdultBirthdate szabály,
| AdultAgeService) kivezetésre került, a korhatár-értékek már nem
| ellenőrzés célját szolgálják. A fájl az App\Support\Countries az ismert
| országok forrása (a 'countries' kulcsai, a 'subdivisions' az államok),
| ezért marad; az átnevezése egyelőre nem cél. Az országkód ISO 3166-1 alpha-2 (ugyanaz, mint a
| legal_countries.code / X-Country-Code fejléc), az állam/tartomány kód
| ISO 3166-2 második fele (pl. US-MS -> 'MS').
|
| 'subdivision_header': opcionális, a Cloudflare Transform Rule-lal
| beállítható fejléc a látogató államával (ip.src.subdivision_1_iso_code)
| - csak akkor vesszük figyelembe, ha a kérés országa megegyezik az
| ellenőrzött országgal.
|
| 'strictest_when_subdivision_unknown': ha egy ilyen ország állama nem
| ismert, az ország legszigorúbb korhatára érvényes (USA: 21, Kanada: 19).
|
| FONTOS: a lista tájékoztató jellegű, jogász által ellenőrizendő. Ahol a
| forrás bizonytalan volt, a szigorúbb (magasabb) értéket vettük fel,
| megjegyzéssel jelölve.
|
*/

return [
    // A táblázatban nem szereplő országokra.
    'default' => 18,

    'subdivision_header' => 'X-Region-Code',

    'strictest_when_subdivision_unknown' => true,

    'countries' => [
        // Európa
        'AD' => 18, 'AL' => 18, 'AM' => 18, 'AT' => 18, 'AZ' => 18, 'BA' => 18,
        'BE' => 18, 'BG' => 18, 'BY' => 18, 'CH' => 18, 'CY' => 18, 'CZ' => 18,
        'DE' => 18, 'DK' => 18, 'EE' => 18, 'ES' => 18, 'FI' => 18, 'FR' => 18,
        'GB' => 18, 'GE' => 18, 'GR' => 18, 'HR' => 18, 'HU' => 18, 'IE' => 18,
        'IS' => 18, 'IT' => 18, 'LI' => 18, 'LT' => 18, 'LU' => 18, 'LV' => 18,
        'MC' => 18, 'MD' => 18, 'ME' => 18, 'MK' => 18, 'MT' => 18, 'NL' => 18,
        'NO' => 18, 'PL' => 18, 'PT' => 18, 'RO' => 18, 'RS' => 18, 'RU' => 18,
        'SE' => 18, 'SI' => 18, 'SK' => 18, 'SM' => 18, 'TR' => 18, 'UA' => 18,
        'VA' => 18, 'XK' => 18,

        // Amerika
        'AG' => 18, 'AR' => 18, 'BB' => 18, 'BO' => 18, 'BR' => 18, 'BS' => 18,
        'BZ' => 18, 'CA' => 18, 'CL' => 18, 'CO' => 18, 'CR' => 18, 'CU' => 18,
        'DM' => 18, 'DO' => 18, 'EC' => 18, 'GD' => 18, 'GT' => 18, 'GY' => 18,
        'HT' => 18, 'JM' => 18, 'KN' => 18, 'LC' => 18, 'MX' => 18, 'PA' => 18,
        'PE' => 18, 'PY' => 18, 'SR' => 18, 'SV' => 18, 'TT' => 18, 'US' => 18,
        'UY' => 18, 'VC' => 18, 'VE' => 18,
        'PR' => 21, // Puerto Rico
        'HN' => 21, // bizonytalan forrás - szigorúbb érték, ellenőrizendő
        'NI' => 21, // bizonytalan forrás - szigorúbb érték, ellenőrizendő

        // Óceánia
        'AU' => 18, 'FJ' => 18, 'FM' => 18, 'KI' => 18, 'MH' => 18, 'NR' => 18,
        'NZ' => 18, 'PG' => 18, 'PW' => 18, 'SB' => 18, 'TV' => 18, 'VU' => 18,
        'WS' => 21, // Szamoa
        'TO' => 21, // bizonytalan forrás - szigorúbb érték, ellenőrizendő
    ],

    // USA: csak az országos értéktől ELTÉRŐ államok; Kanada: mind a 10
    // tartomány és 3 territórium (a hiányzó állam az országos értéket kapja).
    'subdivisions' => [
        'US' => ['AL' => 19, 'NE' => 19, 'MS' => 21],
        'CA' => [
            'AB' => 18, // Alberta
            'BC' => 19, // British Columbia
            'MB' => 18, // Manitoba
            'NB' => 19, // New Brunswick
            'NL' => 19, // Newfoundland and Labrador
            'NS' => 19, // Nova Scotia
            'NT' => 19, // Northwest Territories
            'NU' => 19, // Nunavut
            'ON' => 18, // Ontario
            'PE' => 18, // Prince Edward Island
            'QC' => 18, // Québec
            'SK' => 18, // Saskatchewan
            'YT' => 19, // Yukon
        ],
    ],
];
