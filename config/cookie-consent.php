<?php

return [
    // A hozzájárulás-sütit érvénytelenítő policy-verzió: ha változik, a modal
    // újra megjelenik (lásd App\Support\CookieConsentState).
    'policy' => [
        'version' => env('COOKIE_CONSENT_POLICY_VERSION', '1'),
    ],

    'cookie' => [
        'name' => env('COOKIE_CONSENT_COOKIE_NAME', 'cookie_consent'),
        'duration_minutes' => 60 * 24 * 365,
        'path' => '/',
        'domain' => null,
        'secure' => null,
        'http_only' => false,
        'raw' => false,
        'same_site' => 'lax',
    ],

    'groups' => [
        'required' => [
            'default_checked' => true,
            'disabled' => true,
            'required' => true,
            'cookies' => [],
        ],
        // Az elutasított csoport "cookies" listáját törli a böngészőből a
        // BrowserCookieCleaner (a végén "*": előtag-minta, pl. a GA4 "_ga_<ID>"
        // sütijére) - a többi süti (session, remember, nyelv, CSRF) érintetlen.
        'analytics' => [
            'default_checked' => false,
            'disabled' => false,
            'required' => false,
            'cookies' => ['_ga', '_ga_*', '_gid', '_gat', '_gat_*'],
        ],
        'marketing' => [
            'default_checked' => false,
            'disabled' => false,
            'required' => false,
            'cookies' => [],
        ],
    ],
];
