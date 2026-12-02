<?php

return [
    'title' => 'Süti beállítások',
    'description' => 'Sütiket használunk az oldal működtetéséhez és élményed javításához. Válaszd ki, mely opcionális kategóriákat engedélyezed.',
    'accept' => 'Beállítások mentése',
    'close' => 'Bezárás',
    'save_failed' => 'A beállítások mentése nem sikerült. Kérjük, próbáld újra.',
    'accept_all' => 'Összes elfogadása',
    'reject_all' => 'Összes elutasítása',
    'details_show' => 'Részletek',
    'details_hide' => 'Részletek elrejtése',
    'required_hint' => 'Ez a kategória kötelező, nem kapcsolható ki.',
    'table_caption' => ':group kategóriához tartozó sütik',
    'table_header' => [
        'name' => 'Név',
        'domain' => 'Domain',
        'objective' => 'Cél',
        'expiry' => 'Lejárat',
    ],
    'validation' => [
        'invalid_group' => 'A kiválasztott sütikategória érvénytelen.',
    ],
    'groups' => [
        'required' => [
            'title' => 'Kötelező sütik',
            'description' => 'Ezek a sütik szükségesek az oldal megfelelő működéséhez, nem kapcsolhatók ki.',
            'table_rows' => [
                [
                    'name' => config('session.cookie'),
                    'domain' => config('app.url'),
                    'objective' => 'Felhasználó adatainak tárolására, kérdéseire vonatkozó információk tárolására szolgál.',
                    'expiry' => 'SESSION',
                ],
                [
                    'name' => 'XSRF-TOKEN',
                    'domain' => config('app.url'),
                    'objective' => 'Az aktuális CSRF token tárolására használja a rendszer. (A CSRF token megkönnyíti az alkalmazás védelmét az oldalakon keresztüli kérelemhamisítással (CSRF) szemben.)',
                    'expiry' => 'SESSION',
                ],
                [
                    'name' => config('cookie-consent.cookie.name'),
                    'domain' => config('app.url'),
                    'objective' => 'Felhasználó elfogadott sütikezelési nyilatkozatát tárolja.',
                    'expiry' => '1 év',
                ],
                [
                    'name' => 'app_locale',
                    'domain' => config('app.url'),
                    'objective' => 'A kiválasztott (vagy a böngészőből felismert) nyelvet tárolja.',
                    'expiry' => '1 év',
                ],
                [
                    'name' => 'remember_web_*',
                    'domain' => config('app.url'),
                    'objective' => 'A „Maradjak bejelentkezve” választást tárolja (csak ha bejelölöd a belépéskor).',
                    'expiry' => '400 nap',
                ],
            ],
        ],
        'analytics' => [
            'title' => 'Analitikai sütik',
            'description' => 'Ezek a sütik segítenek megérteni, hogyan használják a látogatók az oldalt.',
            'table_rows' => [
                [
                    'name' => '_ga',
                    'domain' => 'Google LLC',
                    'objective' => 'Statisztikai adatokat készít a weboldal használatával kapcsolatban.',
                    'expiry' => '2 év',
                ],
                [
                    'name' => '_gid',
                    'domain' => 'Google LLC',
                    'objective' => 'Statisztikai adatokat készít a weboldal használatával kapcsolatban.',
                    'expiry' => 'SESSION',
                ],
                [
                    'name' => '_gat',
                    'domain' => 'Google LLC',
                    'objective' => 'A Google Analytics használja a lekérések gyakoriságának szabályzásához.',
                    'expiry' => 'SESSION',
                ],
                [
                    'name' => '_ga_<ID>',
                    'domain' => 'Google LLC',
                    'objective' => 'A munkamenet állapotát tárolja (Google Analytics 4).',
                    'expiry' => '2 év',
                ],
            ],
        ],
        'marketing' => [
            'title' => 'Marketing sütik',
            'description' => 'Ezek a sütik hirdetési és kampánymérési célokat szolgálnak.',
            'table_rows' => [],
        ],
    ],
];
