<?php

// Az admin "Dokumentáció" (App\Http\Controllers\Admin\AdminDocController, config/admin-docs.php)
// feliratai: az oldalak címe és összefoglalója (a menüben, a csempéken és a
// breadcrumbban), valamint a szekciók nevei. Az oldalak TARTALMA magyar
// nyelvű (resources/views/admin/docs/pages).

return [
    'overview' => [
        'title' => 'Áttekintés',
        'summary' => 'A dokumentumok témakörönként: telepítés és üzemeltetés, infrastruktúra, modulok, jogi egyeztetések.',
    ],

    'guide' => [
        'title' => 'Részletes leírás',
        'subtitle' => 'üzleti és programozói leírás, figyelmeztetések, függőségek',
        'open_in_docs' => 'Megnyitás a dokumentációban (tartalomjegyzékkel)',
    ],

    'ui' => [
        'open_admin_page' => 'Az admin oldal megnyitása',
        'menu' => 'Menü',
        'toc' => 'Az oldal tartalma',
        'pager' => 'Lapozás',
        'scroll_top' => 'Ugrás az oldal tetejére',
    ],

    'sections' => [
        'operations' => 'Telepítés és üzemeltetés',
        'infrastructure' => 'Adatbázis és infrastruktúra',
        'modules' => 'Modulok',
        'legal' => 'Jogi egyeztetések',
        'admin-accounts' => 'Admin: felhasználók és támogatás',
        'admin-finance' => 'Admin: pénzügy',
        'admin-moderation' => 'Admin: moderáció és megfelelőség',
        'admin-logs' => 'Admin: kérésenkénti naplók',
        'admin-monitoring' => 'Admin: monitorozás és üzemeltetés',
        'admin-other' => 'Admin: vezérlőpult, útmutatók, tesztek',
    ],

    'pages' => [
        'database' => [
            'title' => 'Adatbázis',
            'summary' => 'Melyik adat melyik tárolóban él (MySQL, PostgreSQL, DynamoDB, Redis), és a MySQL read/write split (Aurora).',
        ],
        'aws' => [
            'title' => 'AWS',
            'summary' => 'Minden AWS-beállítás egy helyen: a használt AWS-szolgáltatások (S3, DynamoDB, SNS, SES, SQS, CloudWatch, Cost Explorer stb.) beállítása és költsége, környezetenkénti használat és az infra felállítása.',
        ],
        'payments' => [
            'title' => 'Fizetés és számlázás',
            'summary' => 'A befizetéssel kapcsolatos dokumentumok: Stripe-os fizetés, számlázás (Billingo) és visszatérítési szabályok.',
        ],
        'deploy' => [
            'title' => 'Telepítés/Frissítés',
            'summary' => 'A branch-ek, a CI és a deploy-folyamat áttekintése; innen érhető el a lokális, a development és a production környezet leírása.',
        ],
        'deploy-local' => [
            'title' => 'Lokális',
            'summary' => 'A projekt felhúzása nulláról Dockerrel: előfeltételek, .env, HTTPS, táblák létrehozása, tesztek, hibaelhárítás.',
        ],
        'deploy-development' => [
            'title' => 'Development',
            'summary' => 'A development környezet (booker-infra-dev): deploy, különbségek az éleshez képest, és a terraform plan útmutató.',
        ],
        'deploy-production' => [
            'title' => 'Production',
            'summary' => 'Blokkoló tételek és checklist az éles (AWS) indításhoz, szakaszonként.',
        ],
        'expansion-country' => [
            'title' => 'Új ország meglévő régióban',
            'summary' => 'Teendők, ha egy már működő jogi régióba (pl. EU) új országot nyitunk: üzlet, jog, adó és számlázás, kód, infra, sorrend és tesztelés.',
        ],
        'expansion-region' => [
            'title' => 'Új régió indítása',
            'summary' => 'Teendők egy új jogi régió (pl. US, UK, AU) és szükség esetén egy új adatközpont indításához: döntések, jog, adó, kód, infra, üzemeltetés, sorrend.',
        ],
        'queue' => [
            'title' => 'Queue worker',
            'summary' => 'A queue-k, a worker futtatása és ellenőrzése lokálisan és élesben.',
        ],
        'opcache' => [
            'title' => 'OPcache',
            'summary' => 'Az OPcache hangolása konténer-szinten (lokál és éles), ellenőrzés, gyakori hibák.',
        ],
        'assets' => [
            'title' => 'Statikus asset-ek (S3)',
            'summary' => 'A Vite build és a képek kiszolgálása lokálisan vagy S3/CDN-ről, feltöltés és ellenőrzés.',
        ],
        'todo' => [
            'title' => 'Nyitott teendők',
            'summary' => 'A még nem megoldott, emberi/üzleti döntést igénylő feladatok.',
        ],
        'databases' => [
            'title' => 'Adatbázis-kapcsolatok',
            'summary' => 'Melyik adat melyik tárolóban él (MySQL, PostgreSQL, DynamoDB, Redis), régiók szerint, és a lekérdezés-átvizsgálások.',
        ],
        'aurora' => [
            'title' => 'MySQL read/write split (Aurora)',
            'summary' => 'Olvasó/író végpont szétválasztása, lokális replikáció és az Aurora Serverless v2 élesítési teendői.',
        ],
        'request-io' => [
            'title' => 'Kérés-I/O térkép',
            'summary' => 'Melyik útvonal milyen MySQL-, PostgreSQL-, Redis- és DynamoDB-műveletet futtat (mért pillanatfelvétel).',
        ],
        'aws-s3-setup' => [
            'title' => 'AWS S3 beállítása',
            'summary' => 'Az S3 bucket, az IAM policy és a kulcsok beállítása lokális teszteléshez.',
        ],
        'aws-sms-setup' => [
            'title' => 'AWS SNS: SMS-küldés beállítása',
            'summary' => 'AWS-oldali teendők és költségek a valódi SMS-küldéshez (SNS): IAM jog, költségkeret, sandbox, lokális és pre-prod használat.',
        ],
        'aws-costs' => [
            'title' => 'AWS költségek környezetenként',
            'summary' => 'Becsült havi AWS-költség local, development és production környezetben, tételesen, és hol látható a tényleges számla.',
        ],
        'aws-cost-explorer-setup' => [
            'title' => 'AWS Cost Explorer',
            'summary' => 'A havi AWS-költség lekérdezésének előkészítése a Stripe-bevétellel való összevetéshez (tervezett).',
        ],
        'auth' => [
            'title' => 'Belépés és hitelesítés',
            'summary' => 'Belépési módok, kötelező aktiválás, jelszó-újramegerősítés, admin MFA, a middleware-lánc és a JWT API.',
        ],
        'api' => [
            'title' => 'Mobil API',
            'summary' => 'Az /api/v1 alapelvei, fejlécei (nyelv, appverzió), egységes hibaformátuma és hibakódjai, a hozzáférési kapuk és a végpontok listája.',
        ],
        'notifications' => [
            'title' => 'Értesítések',
            'summary' => 'Admin- és rendszerértesítések DynamoDB-ben, valós idejű kézbesítés és push-fallback.',
        ],
        'emails' => [
            'title' => 'Kimenő levelek',
            'summary' => 'Minden e-mail, amit az alkalmazás küld: mi indítja, ki kapja és melyik queue-n megy ki.',
        ],
        'payment' => [
            'title' => 'Fizetés (Stripe)',
            'summary' => 'Az egyszeri fizetés és az előfizetések: folyamat, csomagváltás, lemondás, webhookok, tesztelés, éles teendők.',
        ],
        'invoicing' => [
            'title' => 'Számlázás (Billingo)',
            'summary' => 'A provider-független számlázási architektúra, az idempotencia, a PDF-archívum és a napi egyeztetés.',
        ],
        'refund-policy' => [
            'title' => 'Visszatérítési szabályok',
            'summary' => 'A goodwill és a jogszabályi visszatérítés szétválasztása, a policy-k, a bekötés és az ismert korlátok.',
        ],
        'account-deletion' => [
            'title' => 'Fióktörlés és visszaélés elleni védelem',
            'summary' => 'Mi történik törléskor az előfizetéssel, az elállási joggal, és hogyan őrizzük meg hash-ként a tiltott/törölt fiókok e-mail-címét.',
        ],
        'ai-integrations' => [
            'title' => 'AI (Claude) integrációk',
            'summary' => 'Az auto-fix pipeline és a futásidejű Anthropic-hívások: működés, beállítás, hibakeresés, token-keret.',
        ],
        'events' => [
            'title' => 'Események és feldolgozóik',
            'summary' => 'Mely eseményeknek van listenerük, és melyekre lehetne még feliratkozni.',
        ],
        'monitoring' => [
            'title' => 'Monitoring termék',
            'summary' => 'A monitoring termék felépítése: ellenőrzések, queue és worker, infrastruktúra-terv, fix kimenő IP-k, önfelügyelet, terheléses próba, környezeti változók.',
        ],
        'fcm-social-login' => [
            'title' => 'FCM és social login',
            'summary' => 'Firebase (web push), Google és Facebook belépés kulcsainak beszerzése, helyi fejlesztői domain.',
        ],
        'login-privacy-checklist' => [
            'title' => 'Belépési módok adatkezelése',
            'summary' => 'Ügyvéddel egyeztetendő nyitott kérdések a jelszó nélküli belépési módok adatkezeléséről.',
        ],
        'refund-aszf-checklist' => [
            'title' => 'ÁSZF- és checkout-szövegek',
            'summary' => 'Mit kell az ÁSZF-be, a checkoutba és az e-mailekbe írni a visszatérítési logika miatt.',
        ],
        'refund-prelaunch-legal-checklist' => [
            'title' => 'Indulás előtti jogi egyeztetés',
            'summary' => 'Ügyvéddel és könyvelővel átbeszélendő kérdések a visszatérítési réteg élesítése előtt.',
        ],
        'admin-users' => [
            'title' => 'Felhasználók',
            'summary' => 'Felhasználó keresése, fiókműveletek (aktiválás, jelszó-emlékeztető, cache, átjelentkezés, törlés, szerepkör) és kézi fiók-létrehozás.',
        ],
        'admin-error-reporter' => [
            'title' => 'Hibabejelentések',
            'summary' => 'Az alkalmazás egyedi hibái, a feliratkozott felhasználók és a hibák lezárása értesítéssel.',
        ],
        'admin-reports' => [
            'title' => 'Felhasználó bejelentések',
            'summary' => 'Bejelentések elbírálása (elutasítás vagy felfüggesztés), fellebbezések kezelése és a kitiltott fiókok kártyájával/telefonszámával egyező új fiókok ellenőrzése, AI-támogatással.',
        ],
        'admin-support-tickets' => [
            'title' => 'Észrevételek/panaszok',
            'summary' => 'A felhasználók és vendégek hibabejelentései: olvasás, AI-fordítás magyarra, válasz e-mailben és lezárás.',
        ],
        'admin-notifications' => [
            'title' => 'Értesítés küldése',
            'summary' => 'Alkalmazáson belüli értesítés küldése egy felhasználónak vagy mindenkinek (élő kézbesítés, push, előzmény).',
        ],
        'admin-refunds' => [
            'title' => 'Visszatérítések',
            'summary' => 'Kézi (tetszőleges összegű) visszatérítés indítása számlára, jogszabályi összeg-javaslattal; Stripe-visszautalás és helyesbítő számla.',
        ],
        'admin-transactions' => [
            'title' => 'Tranzakciók',
            'summary' => 'Fizetési napló grafikonon: sikeres/sikertelen fizetések, forgalom pénznemenként, legutóbbi tételek.',
        ],
        'admin-reconciliation' => [
            'title' => 'Számla-egyeztetés',
            'summary' => 'A sikeres fizetések és a számlák egyezésének élő ellenőrzése (9 ellenőrzés).',
        ],
        'admin-payout-reconciliation' => [
            'title' => 'Banki kiutalás-egyeztetés',
            'summary' => 'Stripe payout feloldása egyedi tranzakciókra és a helyi számlákhoz rendelés.',
        ],
        'admin-aws-cost' => [
            'title' => 'AWS költség',
            'summary' => 'Egy hónap AWS-költsége szolgáltatásonként (Cost Explorer), a hónap bruttó Stripe-bevétele mellett.',
        ],
        'admin-compliance' => [
            'title' => 'Megfelelőség (régiók, országok, jogi dokumentumok)',
            'summary' => 'Régiók, országok és jogi dokumentumok (ÁSZF, adatkezelés, marketing) kezelése és publikálása.',
        ],
        'admin-faq' => [
            'title' => 'GYIK',
            'summary' => 'A nyilvános GYIK és a hibabejelentő tartalmának szerkesztése és publikálása.',
        ],
        'admin-db-logs' => [
            'title' => 'Adatbázis-naplók',
            'summary' => 'Kérésenkénti SQL-lekérdezések naplója (csak nem éles környezetben).',
        ],
        'admin-cache-logs' => [
            'title' => 'Cache-naplók',
            'summary' => 'Kérésenkénti gyorsítótár-műveletek (HIT/MISSED/WRITE/FORGET), csak nem éles környezetben.',
        ],
        'admin-dynamodb-log' => [
            'title' => 'DynamoDB-napló',
            'summary' => 'Kérésenkénti DynamoDB-műveletek naplója (local/staging).',
        ],
        'admin-request-log' => [
            'title' => 'Kérés-napló',
            'summary' => 'Egy kérés DB-, cache- és DynamoDB-műveletei egyesített nézetben.',
        ],
        'admin-external-api-log' => [
            'title' => 'Külső API napló',
            'summary' => 'A Stripe és Billingo hívások és a Stripe webhookok naplója (7 nap).',
        ],
        'admin-audit-logs' => [
            'title' => 'Audit napló',
            'summary' => 'Ki, mikor, mit módosított: rekord-előzmények, belépési események, CSV-export.',
        ],
        'admin-logged-events' => [
            'title' => 'Naplózott események',
            'summary' => 'A warning+ szintű naplóbejegyzések összesítve (háttérhibák, figyelmeztetések).',
        ],
        'admin-daily-stats' => [
            'title' => 'Napi statisztika',
            'summary' => 'Regisztráció, bejelentkezés, match és fizetés napi/időszaki összesítése és trendje.',
        ],
        'admin-marketing' => [
            'title' => 'Marketing (regisztrációs források)',
            'summary' => 'A regisztrálók csatornánkénti forrása (utm) és a most fizetők száma.',
        ],
        'admin-ai-usage' => [
            'title' => 'AI token használat',
            'summary' => 'Havi AI (Claude) token-felhasználás a kerethez képest, funkciónként.',
        ],
        'admin-expirations' => [
            'title' => 'Lejáratok',
            'summary' => 'Tanúsítványok, domainek, kulcsok és szerződések lejárata, e-mailes emlékeztetővel.',
        ],
        'admin-aws-monitoring' => [
            'title' => 'AWS monitorozás',
            'summary' => 'Élő CloudWatch metrikák, üzemeltetési útmutató és AI tanácsadó az éles infrastruktúrához.',
        ],
        'admin-dashboard' => [
            'title' => 'Vezérlőpult',
            'summary' => 'Teendők, 14 napos grafikonok és csoport-csempék a Superadmin nyitóoldalán.',
        ],
        'admin-guides' => [
            'title' => 'Útmutatók',
            'summary' => 'Az első kirakás, az új országok megnyitása és a reklámozás lépésenkénti útmutatói.',
        ],
        'admin-test-social-login' => [
            'title' => 'Social login teszt',
            'summary' => 'Google/Facebook belépés szimulátor fejlesztői és tesztkörnyezetben.',
        ],
        'admin-test-stripe-payment' => [
            'title' => 'Stripe fizetés teszt',
            'summary' => 'Fizetés-átirányítás és Stripe-webhook szimulátor fejlesztői és tesztkörnyezetben.',
        ],
        'admin-test-sms' => [
            'title' => 'SMS teszt',
            'summary' => 'Próba-SMS küldése az aktuális SMS-driverrel (log vagy AWS SNS) fejlesztői és tesztkörnyezetben.',
        ],
        'admin-test-error-reporter' => [
            'title' => 'Hibabejelentő teszt',
            'summary' => 'Szándékos hibák kiváltása a hibabejelentő csomag és a javítási értesítés kipróbálásához fejlesztői és tesztkörnyezetben.',
        ],
        'admin-test-local-reset' => [
            'title' => 'Lokális reset',
            'summary' => 'Lokális környezet tiszta lapra állítása (minden adat törlése + kezdő admin seedelése). Csak APP_ENV=local alatt.',
        ],
    ],
];
