<?php

return [

    'title' => 'Profil',
    'page_description' => 'Az alapadataid (név, fióktípus, cég, felhasználási cél, időzóna) és a profilképed.',
    'nav_label' => 'Profilom',

    'avatar_title' => 'Profilkép',
    'avatar_dropzone_hint' => 'Húzz ide egy képet, vagy kattints a tallózáshoz',
    'avatar_zoom_label' => 'Nagyítás',
    'avatar_save_button' => 'Mentés',
    'avatar_cancel_button' => 'Mégse',
    'avatar_upload_error' => 'Nem sikerült feltölteni a képet. Próbáld újra.',
    'avatar_throttled' => 'Túl sok próbálkozás. Próbáld újra :time múlva.',
    'avatar_saved' => 'Mentve',
    'avatar_remove_button' => 'Profilkép eltávolítása',
    'avatar_remove_confirm' => 'Biztosan eltávolítod a profilképedet? Utána a neved kezdőbetűje jelenik meg helyette.',
    'avatar_removed' => 'A profilképedet eltávolítottuk.',

    'name_label' => 'Név',
    'account_type_label' => 'Fióktípus',
    'account_type_individual' => 'Magánszemély',
    'account_type_company' => 'Cég',
    'company_name_label' => 'Cégnév',
    'website_label' => 'Weboldal',
    'website_company_label' => 'Cég weboldala',
    'website_hint' => 'Teljes cím, pl. https://pelda.hu',
    'company_size_label' => 'Cégméret',
    'job_title_label' => 'Beosztás',
    'use_case_label' => 'Felhasználási cél',
    'timezone_label' => 'Időzóna',
    'timezone_hint' => 'Az időpontok (kiesések, értesítések, ellenőrzések) ebben az időzónában jelennek meg. Előválasztva a rendszer alapértelmezése (:default) áll. A havi riport hónaphatárai a rendszer időzónájához igazodnak.',
    'not_specified' => '– Nincs megadva –',

    'company_size' => [
        '1' => 'Egyedül dolgozom',
        '2_10' => '2–10 fő',
        '11_50' => '11–50 fő',
        '51_200' => '51–200 fő',
        '201_plus' => '201 fő felett',
    ],

    'use_case' => [
        'own_websites' => 'Saját weboldalak',
        'client_websites' => 'Ügyfelek weboldalai',
        'saas_product' => 'SaaS termék',
        'ecommerce' => 'Webáruház',
        'other' => 'Egyéb',
    ],

    'save_button' => 'Mentés',
    'profile_updated' => 'A profilod frissült.',
    'monthly_report_label' => 'Havi riport e-mail kérése',
    'monthly_report_hint' => 'Az ügynökségi csomagokhoz (Premium, Platinum) tartozó havi riport összefoglalója e-mailben, minden hónap elsején. Kikapcsolva a riport az oldalon továbbra is elérhető.',
];
