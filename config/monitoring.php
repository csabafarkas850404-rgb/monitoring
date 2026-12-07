<?php

/*
|--------------------------------------------------------------------------
| Monitoring termék beállításai
|--------------------------------------------------------------------------
|
| Az ellenőrző motor (App\Domain\Monitoring) közös beállításai. A
| felhasználó által megadott URL-ekre MI küldünk kéréseket, ezért minden
| kimenő kérés a SafeHttpClienten megy át (SSRF-védelem), ennek a
| korlátai vannak itt.
|
*/

return [
    /*
     | A kimenő ellenőrző kérések User-Agentje. A hivatkozott /bot oldal
     | leírja, ki és miért küld kéréseket (lásd ROADMAP 6. fázis).
     */
    'user_agent' => 'MonitoringBot/1.0 (+'.rtrim((string) env('APP_URL', 'https://monitoring.test'), '/').'/bot)',

    /*
     | HTTP(S) ellenőrzésnél engedélyezett célportok. TCP port típusnál a
     | felhasználó bármilyen portot megadhat, de csak publikus IP-re.
     */
    'http_allowed_ports' => [80, 443, 8080, 8443],

    /*
     | Legfeljebb ennyi átirányítást követünk, minden ugrásnál újra
     | ellenőrizve a célt.
     */
    'max_redirects' => 5,

    /*
     | Ennél nagyobb választ nem olvasunk be (bájt), a kapcsolatot megszakítjuk.
     */
    'max_response_bytes' => 2 * 1024 * 1024,

    /*
     | Hány egymást követő hibás ellenőrzés után számít a monitor leállottnak
     | (flapping elleni védelem). Az első hiba után "degraded" az állapot.
     */
    'failures_before_down' => 2,

    /*
     | A másodlagos ellenőrzések gyakorisága: az SSL óránként, a domain-lejárat
     | naponta egyszer fut, nem minden ellenőrzési ciklusban.
     */
    'ssl_check_interval_minutes' => 60,
    'domain_check_interval_hours' => 24,

    /*
     | Hány nappal a lejárat előtt szóljunk az SSL-tanúsítvány és a domain
     | lejáratáról (mindegyik küszöbnél legfeljebb egyszer).
     */
    'expiry_notify_days_before' => [30, 14, 7, 1],

    /*
     | A nyers mérések (monitor_check_results) megőrzési ideje napokban,
     | csomagonként (SubscriptionPlan értéke); a monitors:prune-results ennél
     | régebbieket törli. Az uptime-történet a napi aggregátumból (monitor_daily_stats)
     | számolódik, ami ennél jóval tovább megmarad.
     */
    'result_retention_days' => [
        'free' => 7,
        'standard' => 30,
        'premium' => 90,
        'platinum' => 365,
    ],

    'daily_stats_retention_days' => 400,

    /*
     | Weboldal-audit: a főoldal belső linkjeiből legfeljebb ennyit ellenőrzünk (törött
     | link keresés), és ennyi másodperces időkorláttal; plusz csomagonként, hány naponta
     | fusson újra az audit (a ROADMAP 4.1-ben a SubscriptionPlan-ba költözik).
     */
    'audit_max_links' => 40,
    'audit_link_timeout_seconds' => 4,
    'audit_max_reported_broken_links' => 20,
    'audit_interval_days' => [
        'free' => 7,
        'standard' => 1,
        'premium' => 1,
        'platinum' => 1,
    ],

    /*
     | Health score (0-100): a komponensek súlya, és hogy egy probléma súlyossága hány
     | pontot von le a kategória 100 pontjából. Ahol egy komponens nem értelmezhető
     | (pl. nincs audit), a súlyok a többi komponens között újraosztódnak.
     */
    'health_weights' => [
        'availability' => 30,
        'certificate' => 20,
        'technical' => 15,
        'seo' => 20,
        'accessibility' => 15,
    ],
    'health_penalties' => [
        'critical' => 40,
        'warning' => 15,
        'info' => 5,
    ],

    /*
     | A Telegram riasztási csatorna: a bot tokenje (BotFather) és a bot felhasználóneve (@nélkül).
     | Ha nincs megadva, a Telegram csatorna nem kínálható fel. A csevegést a felhasználó a
     | bothoz küldött "/start <kód>" üzenettel köti össze (monitors:telegram-poll).
     */
    'telegram' => [
        'bot_token' => env('MONITORING_TELEGRAM_BOT_TOKEN'),
        'bot_username' => env('MONITORING_TELEGRAM_BOT_USERNAME'),
        'link_code_ttl_hours' => 24,
    ],

    /*
     | Webhook-, Slack-, Discord- és Telegram-kézbesítés időkorlátja (mp).
     */
    'channel_delivery_timeout_seconds' => 8,
];
