<?php

return [
    // A nyelvválasztó sütije (lásd App\Support\LocaleManager, ApplyWebLocale).
    // A bootstrap/app.php az 'app_locale'-t kiveszi a süti-titkosításból, mert
    // az ApplyWebLocale a 'web' csoport elején, a titkosítás előtt olvassa.
    'cookie_name' => 'app_locale',
    'default_locale' => 'hu',
    'cookie_minutes' => 60 * 24 * 365,
    'cookie_path' => '/',
    'cookie_domain' => null,
    'cookie_secure' => null,
    'cookie_same_site' => 'lax',

    // A támogatott nyelvek: lang/{kód}/ mappák, a sorrend a nyelvválasztóé.
    // Az arab (lang/ar, database/seeders/faq/ar.php) SZÁNDÉKOSAN nincs a listában: az
    // oldalnak nincs RTL-támogatása (dir="rtl" + tükrözött CSS, lásd rtlcss), így
    // balról jobbra jelenne meg. Az RTL elkészültekor 'ar' visszaveendő ide és a
    // 'labels'-be (a fordítófájlok megvannak).
    'locales' => ['en', 'hu', 'de', 'fr', 'es'],

    // A nyelvválasztó feliratai: minden nyelv a SAJÁT nevén (autonym), így a
    // felhasználó a számára ismeretlen felületen is megtalálja a nyelvét.
    // A 'locales' szándékosan marad egyszerű lista (az allowlistek ezt használják).
    'labels' => [
        'en' => 'English',
        'hu' => 'Magyar',
        'de' => 'Deutsch',
        'fr' => 'Français',
        'es' => 'Español',
    ],
];
