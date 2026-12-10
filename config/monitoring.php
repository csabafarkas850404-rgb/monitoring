<?php

/*
|--------------------------------------------------------------------------
| Monitoring termék beállításai
|--------------------------------------------------------------------------
|
| A monitoring termék ellenőrző motorjának közös beállításai. A
| felhasználó által megadott URL-ekre MI küldünk kéréseket, ezért minden
| kimenő kérés a SafeHttpClienten megy át (SSRF-védelem), ennek a
| korlátai vannak itt.
|
*/

return [
    /*
     | A felhasználónak mutatott időpontok (kiesések, auditok, riasztó levelek) és a havi riport
     | ütemezése ebben az időzónában (lásd App\Support\LocalTime). Az adatbázis és az app UTC marad.
     */
    'timezone' => env('MONITORING_TIMEZONE', 'Europe/Budapest'),

    /*
     | A kimenő ellenőrző kérések User-Agentje. A hivatkozott /bot oldal
     | leírja, ki és miért küld kéréseket (lásd ROADMAP 6. fázis).
     */
    'user_agent' => 'MonitoringBot/1.0 (+'.rtrim((string) env('APP_URL', 'https://monitoring.test'), '/').'/bot)',

    /*
     | A kimenő ellenőrzések fix forrás-IP-címei (NAT Gateway Elastic IP-k), vesszővel elválasztva. A
     | felhasználók tűzfalai ezeket engedélyezik; a nyilvános /bot oldalon és a /bot/ips.txt-ben
     | jelennek meg. Üresen az oldal jelzi, hogy a lista még nem publikus (lásd ROADMAP 6. fázis).
     */
    'outbound_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('MONITORING_OUTBOUND_IPS', ''))))),

    /*
     | A bot-oldalon és a jogi szövegekben megadott kapcsolati e-mail-cím (alapértelmezés: a levelek feladója).
     */
    'contact_email' => env('MONITORING_CONTACT_EMAIL'),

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
     | A csomagfüggő korlátok (monitorok száma, gyakoriság, megőrzés, audit-gyakoriság, csatornatípusok,
     | státuszoldalak) a App\Enums\SubscriptionPlan metódusaiban vannak. A napi aggregátumokat
     | (az uptime-történetet) minden csomagnál ennyi napig őrizzük.
     */
    'daily_stats_retention_days' => 400,

    /*
     | Weboldal-audit: a főoldal belső linkjeiből legfeljebb ennyit ellenőrzünk (törött
     | link keresés), és ennyi másodperces időkorláttal. A sitemap-oldalak száma és az audit
     | gyakorisága csomagfüggő (SubscriptionPlan).
     */
    'audit_max_links' => 40,
    'audit_link_timeout_seconds' => 4,
    'audit_max_reported_broken_links' => 20,
    'audit_page_budget_seconds' => 600,
    'audit_max_page_issues' => 300,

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
     | Ajánlóprogram: ha igaz, a meghívott első kifizetésekor a meghívó Stripe-egyenlege is jóváíródik
     | (egy havi díj). Alapértelmezés: kikapcsolva, amíg a tulajdonos nem hagyja jóvá a szabályt.
     */
    'referral' => [
        'apply_credit' => (bool) env('MONITORING_REFERRAL_APPLY_CREDIT', false),
        // Egy meghívó legfeljebb ennyi jutalmat kap 30 naponként; a további a felülvizsgálatig visszatartva marad.
        'max_rewards_per_month' => 10,
        // A jutalom után ennyi napig vonja vissza a meghívott teljes visszatérítése a jutalmat.
        'refund_window_days' => 30,
    ],

    /*
     | Webhook-, Slack-, Discord- és Telegram-kézbesítés időkorlátja (mp).
     */
    'channel_delivery_timeout_seconds' => 8,
];
