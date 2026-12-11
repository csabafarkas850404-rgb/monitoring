# Monitoring – útiterv a kész termékig

Ez a fájl a fejlesztést végző AI-asszisztensnek (Claude Sonnet) és a tulajdonosnak szól. Fázisokra és
lépésekre bontja, mi kell ahhoz, hogy a `monitoring` projektből (base-saas fork) eladható termék legyen.
Minden lépésnél le van írva, mikor tekinthető késznek.

Forrásötletek: `../api-status-monitor/PROJECT.md`, `../website-health-monitor/PROJECT.md` (és a TODO.md-jük).
A termék a kettő egyesítése: **uptime + API monitoring, státuszoldal, weboldal-egészség (SEO, akadálymentesség,
technikai ellenőrzések) egy dashboardon, ügynökségi nézettel.**

---

## 0. Munkaszabályok az asszisztensnek (minden lépés előtt olvasd el)

1. **Először az `AGENTS.md`-t és a `.ai/guidelines/` tartalmát olvasd el**, és tartsd be őket. A legfontosabbak:
   - Minden artisan/composer/phpunit/pint parancs a konténerben fut. **Ebben a projektben a konténer neve
     `monitoring-php-container`**, (korábban, a base-saas alapnévvel `base-saas-php-container` volt; 2026-12-11 óta a service-ek is `monitoring-*` nevűek).
     Példa: `docker exec monitoring-php-container php artisan test --compact tests/Feature/Monitoring/MonitorCrudTest.php`
   - Kommentek és docblockok magyarul, tesztmetódus-nevek angolul.
   - Minden felhasználói szöveg `__()`-n megy át, és mind a hat nyelvi fájlban szerepel (`lang/{hu,en,de,fr,es,ar}`).
     A termék saját szövegei a `lang/*/monitoring.php` fájlba kerülnek.
   - Minden új nevesített, nem-admin route kap egy oldalnevet a `lang/*/route_names.php`-ben.
   - A middleware a route-on van, nem a controllerben.
   - Táblánként pontosan egy create migráció. Indulás előtt nincs alter migráció: a create-et kell módosítani.
   - `make stan` (Larastan 5) ne adjon új hibát, a baseline-t nem szabad bővíteni.
   - PHP-módosítás után: `docker exec monitoring-php-container vendor/bin/pint --dirty --format agent`.
   - **Új composer- vagy npm-függőséget csak a tulajdonos jóváhagyásával szabad felvenni.** Erre az útitervre
     nem kell új csomag: Laravel HTTP kliens, PHP `\Dom\HTMLDocument` (CSS-szelektorokkal), `dns_get_record`,
     `stream_socket_client` + `openssl_x509_parse` mind elérhető.
2. **A termék kódja külön helyre kerül**, hogy a base-saas frissítései (`git fetch upstream && git merge upstream/<ág>`)
   konfliktus nélkül behúzhatók maradjanak:
   - a termékkód (2026-12-10 óta a szokásos `app/` mappákban: Models, Services (+ Checks, Audit, Delivery), Jobs, Http/Controllers, Notifications, Enums, Policies; korábban `app/Domain/Monitoring/` alatt)
   - `routes/monitoring.php`, a `bootstrap/app.php`-ban betöltve (ez az egy base-fájl módosul érdemben)
   - `database/migrations/` saját migrációk, `monitor_` / `status_page_` stb. táblaelőtaggal
   - `resources/views/monitoring/`, `lang/*/monitoring.php`, `tests/Feature/Monitoring/`, `tests/Unit/Monitoring/`
   - A base-fájlokat (layout, menü, `SubscriptionPlan`, `routes/console.php`, `docker-compose.yml`) csak ott
     módosítsd, ahol elkerülhetetlen, és a commit üzenetben jelöld meg.
3. **Ha valami általános (nem monitoring-specifikus) javítás**, például egy scheduler-konténer a compose-ban
   vagy egy alap-hiba, azt jelezd a tulajdonosnak. 2026-12-11 óta a **monitoring a közös alap forrása** (lásd lent
   "Új termékek alapja"): az általános javítás ide kerül, és a 2. termék előtti újraépítésnél bekerül az új alapba.
4. **Egy lépés = egy commit** a `main`-ből nyitott feature ágon (`feature/<fázis>-<rövid-név>`). Commit előtt
   fussanak le az érintett tesztek, a pint és a stan. Pusholni és merge-ölni csak a tulajdonos kérésére szabad.
5. **Biztonság:** a felhasználó által megadott URL-ekre mi küldünk kéréseket, ezért **SSRF-védelem kötelező**
   (1.2 lépés). Minden ellenőrző kód csak ezen a védett HTTP-kliensen keresztül mehet ki a hálózatra.
6. Ha egy döntés nincs leírva ebben a fájlban (a 9. pont a nyitott kérdések listája), **kérdezd meg a tulajdonost**,
   ne találd ki.
7. Egy fázis lezárásakor pipáld ki a lépéseket ebben a fájlban, és írd be a dátumot.

---

## 1. Fázis – Alapok: környezet, adatmodell, biztonságos ellenőrző motor

### 1.0 Helyi környezet befejezése — KÉSZ (2026-12-07)
**Állapot:** a DynamoDB-táblák létrehozva (`dynamodb:create-tables`, és a tesztekhez `dynamodb:create-test-tables --env=testing`),
a `db:seed` lefutott (jogi dokumentumok, GYIK, a `TestUserSeeder` teszt-felhasználója és a `test@example.com` user),
a scheduler a `monitoring-scheduler` compose-service-ként fut (`schedule:work`, a `start-docker.sh` indítja; 2026-12-11 óta nem kell kézzel).
**Ismert, nem monitoring-hiba:** az üres `AWS_BUCKET`/`AWS_AVATARS_BUCKET` miatt a `tests/Feature/Api/ProfileControllerTest.php` bukik.
A scheduler service a docker-compose-ban már megvan (2026-12-11).

- `docker exec monitoring-php-container php artisan dynamodb:create-tables` (a DynamoDB Local táblák még nincsenek létrehozva)
- `docker exec monitoring-php-container php artisan db:seed` (előtte nézd meg, mit seedel, és kérdezd meg a tulajdonost)
- Lokálisan nincs scheduler-konténer (élesben ECS scheduler task fut). Az 1 perces ellenőrzésekhez kell egy
  `schedule:work`-öt futtató service a compose-ban: ez a `monitoring-scheduler` (2026-12-11 óta, a `start-docker.sh` indítja).
- **Kész, ha:** a `/home` belépés után betölt, a DynamoDB-táblák léteznek, a scheduler lokálisan fut.

### 1.1 Adatmodell (migrációk, modellek, factoryk) — KÉSZ (2026-12-07)
**Megvalósítás:** 10 create migráció (`database/migrations/2026_12_07_1922*`), enumok az `app/Enums/`-ban, modellek az
`app/Models/`-ban (`#[UseFactory]` és `#[UsePolicy]` attribútummal, így a base-fájlokhoz nem kellett nyúlni),
policyk az `app/Policies/`-ban, factoryk a `database/factories/Monitoring/`-ban, tesztek a `tests/Feature/Monitoring/`-ban.
Eltérések a leírástól: a `monitors.expected_status` helyett `expected_status_min`/`expected_status_max` van (alapból 200/399);
az `audit_id` neve `monitor_audit_id`; az `alert_channels` kapott egy `name` mezőt; a `User` modellen nincs `monitors()` kapcsolat (a base-modellt nem módosítottuk).

Táblák (mind `user_id`-hoz kötve; csapat-/szervezetmodell nincs, az 5. fázisban jöhet):
- `monitors`: `id`, `user_id`, `name`, `type` (enum `MonitorType`: `http`, `keyword`, `tcp_port`), `url`
  (vagy host+port), `method`, `expected_status` (alapértelmezés: 200–399), `keyword` (nullable), `check_interval_seconds`
  (60 / 300), `timeout_seconds`, `is_paused`, `status` (enum `MonitorStatus`: `pending`, `up`, `down`, `degraded`),
  `last_checked_at`, `next_check_at` (index), `consecutive_failures`, `health_score` (0–100, nullable),
  `ssl_expires_at`, `domain_expires_at`, timestamps, softDeletes
- `monitor_check_results`: nyers mérések (`monitor_id`, `checked_at`, `is_up`, `status_code`, `response_time_ms`,
  `error` rövid szöveg, `region` nullable). Index: `(monitor_id, checked_at)`. **Nagy forgalmú tábla**,
  csomagfüggő megőrzéssel törölni kell (1.6).
- `monitor_daily_stats`: napi aggregátum (`monitor_id`, `date`, `checks`, `failures`, `uptime_percent`,
  `avg_response_ms`, `p95_response_ms`). Ebből számoljuk az uptime-történetet, nem a nyers táblából.
- `monitor_incidents`: leállások (`monitor_id`, `started_at`, `resolved_at` nullable, `cause`, `last_error`)
- `monitor_audits`: időszakos weboldal-audit futásai (`monitor_id`, `ran_at`, `score`, `summary` JSON)
- `monitor_audit_issues`: talált problémák (`audit_id`, `category` enum: `technical` / `seo` / `accessibility` / `links`,
  `severity` enum: `info` / `warning` / `critical`, `code` (pl. `missing_meta_description`), `message_params` JSON, `url`)
- `alert_channels`: értesítési csatornák (`user_id`, `type` enum: `email`, `telegram`, `slack`, `discord`, `webhook`,
  `sms`; `config` **encrypted:array cast**, `is_verified`)
- `monitor_alert_channel` pivot
- `status_pages`: (`user_id`, `slug` unique, `title`, `is_public`, `password_hash` nullable, `custom_domain` nullable,
  `logo_path` nullable, `brand_color`, `hide_branding` bool)
- `status_page_monitor` pivot (`sort_order`, `display_name`)

Modellek az `App\Models` alatt, `@return HasMany<...>` docblockokkal, factorykkal.
Policy: egy felhasználó csak a saját monitorait, csatornáit és státuszoldalait látja (`MonitorPolicy` stb.).
- **Kész, ha:** `migrate` lefut, a factoryk működnek, és van egy policy-teszt arra, hogy más user monitorja 403-at ad.

### 1.2 Biztonságos HTTP-kliens (SSRF-védelem) — KÉSZ (2026-12-07)
**Megvalósítás:** `app/Support/` (`SafeHttpClient`, `PublicTargetGuard`, `PublicAddressChecker`, `TargetUrl`, `SafeHttpResponse`),
`Contracts/HostResolver` (tesztben `Tests\Support\Monitoring\FakeHostResolver`), `Rules/PublicUrl`, `config/monitoring.php`, fordítások a `lang/*/monitoring.php`-ban.
A számmal/hexával írt IPv4 hostnevek (2130706433, 0x7f.1) és az URL-ben megadott jelszó is tiltott. A CURLOPT_RESOLVE-os IP-rögzítést és a méretkorlát-megszakítást valódi kéréssel is ellenőriztük (a `Http::fake()` ezt nem látja).
`App\Support\SafeHttpClient` (vagy hasonló):
- Csak `http`/`https` séma és csak a megengedett portok (80, 443, 8080, 8443 és a felhasználó által megadott port
  a TCP-ellenőrzésnél, de ott is csak publikus IP-re).
- A hostnevet **mi oldjuk fel**, és ha bármelyik cím privát, loopback, link-local (169.254.0.0/16, **ide tartozik
  az AWS metadata 169.254.169.254**), CGNAT, multicast vagy fenntartott (IPv4 és IPv6), akkor elutasítjuk.
  A kapcsolatot a feloldott IP-re kell kötni (Guzzle `curl` opció: `CURLOPT_RESOLVE`), hogy DNS-rebinding ne kerülhesse meg.
- Az átirányításokat kézzel követjük (max. 5), és minden ugrásnál újra ellenőrzünk.
- Timeout, maximális válaszméret (pl. 2 MB, a többit eldobjuk), saját User-Agent (`MonitoringBot/1.0 (+https://<domain>/bot)`).
- Validáció mentéskor is (`PublicUrl` validation rule), de a tényleges védelem a kérésnél van.
- **Kész, ha:** unit tesztek bizonyítják, hogy `http://127.0.0.1`, `http://169.254.169.254`, `http://[::1]`,
  `http://10.0.0.5`, egy privát IP-re feloldódó hostnév és egy privát címre mutató átirányítás mind elutasításra kerül.

### 1.3 Ellenőrzések (Checks) — KÉSZ (2026-12-07)
**Megvalósítás:** `app/Services/Checks/` (`Check` interfész + `CheckOutcome`, `HttpCheck`, `TcpPortCheck`, `SslCheck`, `DnsCheck`, `DomainExpiryCheck`, `SecurityHeadersCheck`).
A hálózat cserélhető interfészek mögött van (`TcpConnector`, `TlsCertificateFetcher`, `DnsRecordLookup`, `HostResolver`), a teszt fake-jei a `tests/Support/Monitoring/`-ban.
`CheckOutcome::$passed` az "elérhető"/"hibátlan" jelzés, az `error` stabil hibakód (`unexpected_status: 503`, `timeout`, `ssl_expired`...). A DNS-változás ujjlenyomatát a cache őrzi.
A regisztrálható domaint az utolsó 2, majd 3 címkéből találgatja (nincs public suffix lista); a `.hu` és az RDAP-kiesés "nem elérhető", nem hiba.
Közös interfész: `Check::run(Monitor): CheckOutcome` (DTO). Implementációk:
- `HttpCheck`: státuszkód, válaszidő (Guzzle `on_stats`), opcionális kulcsszó-keresés a body-ban.
- `TcpPortCheck`: `stream_socket_client` timeouttal, csak publikus IP-re. **ICMP pinget nem csinálunk**: az ECS
  Fargate nem engedi a raw socketet. A felületen ez „TCP port ellenőrzés” néven fut.
- `SslCheck`: `stream_socket_client('ssl://host:443', ... capture_peer_cert)` + `openssl_x509_parse` → lejárat,
  kibocsátó, hostnév-egyezés, lánchiba.
- `DnsCheck`: `dns_get_record` (A/AAAA/MX/NS); feloldódik-e, és változott-e az előző futás óta (változás = info).
- `DomainExpiryCheck`: RDAP (IANA bootstrap: `https://data.iana.org/rdap/dns.json` → TLD-hez tartozó RDAP szerver,
  az eredményt cache-eld). **A `.hu`-nak nincs nyilvános RDAP-ja**, ott a lejárat „nem elérhető” státuszt kap.
  Ezt ne hibaként jelezd. Naponta egyszer fut.
- `SecurityHeadersCheck`: HSTS, CSP, X-Content-Type-Options, X-Frame-Options/frame-ancestors, Referrer-Policy.
- **Kész, ha:** minden check unit tesztje `Http::fake()`-kel vagy kiemelt resolver/socket interfész fake-jével fut,
  hálózat nélkül.

### 1.4 Ütemezés és queue — KÉSZ (2026-12-07)
**Megvalósítás:** `Console/DispatchDueMonitorChecksCommand` (percenként, atomi "claim" a `next_check_at` léptetésével), `Jobs/RunMonitorCheckJob` (`checks` queue, `tries = 1`, monitoronként egyedi),
`Services/MonitorCheckRunner` (elérhetőségi ellenőrzés + másodlagos SSL óránként / domain naponta), `MonitorStateUpdater` (down 2 egymás utáni hiba után, incidens nyitás/zárás),
`MonitorExpiryTracker` (30/14/7/1 nap, küszöbönként egyszer; megújításkor újraindul), eventek: `MonitorWentDown`, `MonitorRecovered`, `SslExpiringSoon`, `DomainExpiringSoon`.
**Séma:** a `monitors` create migrációba bekerült a `ssl_notified_days` és `domain_notified_days` (json). Meglévő adatbázison kézzel kell pótolni:
`ALTER TABLE monitors ADD COLUMN ssl_notified_days JSON NULL AFTER domain_expires_at, ADD COLUMN domain_notified_days JSON NULL AFTER ssl_notified_days;`
**Base-fájlok:** `routes/console.php` (ütemezés, a fájl végére), `docker-compose.yml` (a worker a `checks` queue-t is figyeli), `bootstrap/app.php` (`withCommands` + `withEvents(discover: ...)`).
Élesben külön `checks` SQS queue és worker kell (9. pont, 8. döntés).
- Új queue: `checks` (a `App\Support\Queues` mintájára, de a domainen belül definiálva; a compose-ban a worker
  `--queue` listájába is fel kell venni, ez base-fájl: jelöld a commitban). Élesben külön SQS queue kell (9. pont).
- `monitors:dispatch-due` parancs, minden percben (`routes/console.php`: `->everyMinute()->withoutOverlapping()->onOneServer()`):
  kiválasztja a `next_check_at <= now()` és nem szüneteltetett monitorokat, chunkolva `RunMonitorCheckJob`-ot dispatchel,
  és előre lépteti a `next_check_at`-et (jitterrel, hogy ne egyszerre menjen minden kérés).
- `RunMonitorCheckJob`: lefuttatja a típusnak megfelelő checket, elmenti a `monitor_check_results` sort, frissíti a
  monitor állapotát. Az SSL-check óránként, a domain napi egyszer fut, nem minden ciklusban.
- **Flapping elleni védelem:** a `down` állapot csak **2 egymást követő** hiba után áll be, akkor nyílik incidens.
  Az első siker zárja az incidenst.
- **Kész, ha:** feature teszt: két hibás futás után nyílik incidens és megy ki egy riasztás-esemény, egy sikeres
  futás lezárja. A `dispatch-due` csak az esedékes monitorokat veszi fel.

### 1.5 Riasztás (első kör: e-mail) — KÉSZ (2026-12-07)
**Megvalósítás:** `Listeners/SendMonitorAlerts` (queue-s listener) → `Notifications/Monitor{Down,Recovered}Notification`, `{Ssl,Domain}ExpiringSoonNotification` (közös `MonitorAlertNotification`, base markdown sablon: `resources/views/monitoring/emails/alert.blade.php`, `mail` queue)
+ harang/push értesítés a tulajdonos nyelvén (`UserNotificationService`). Hibakódok fordítása: `Support/MonitorErrorPresenter`. Mind a 6 nyelv kész (`lang/*/monitoring.php`).
**Később:** az értesítések linkje most a kezdőlap (`Support/MonitorLinks::show()`), a 2.3 lépésben a monitor részletoldalára kell állítani. Csak a tulajdonos kap levelet, a csatornák kezelése a 2.4 / 3.4 lépés.
- `MonitorDown`, `MonitorRecovered`, `SslExpiringSoon` (30/14/7/1 nap, mindegyik egyszer), `DomainExpiringSoon`
  Laravel Notificationök a `mail` queue-n, a base e-mail sablonjait használva.
- Az értesítés a harang-értesítések közé is bekerül (a base `UserNotificationService` / DynamoDB értesítések mintájára).
- **Kész, ha:** tesztek: down/recovered/ssl lejárat e-mail egyszer megy ki, ismétlés nélkül.

### 1.6 Adatmegőrzés és aggregálás — KÉSZ (2026-12-07)
**Megvalósítás:** `Console/AggregateDailyMonitorStatsCommand` (`monitors:aggregate-daily [--date=]`, 00:20, idempotens) + `Services/DailyStatsAggregator` (uptime %, átlag, nearest-rank p95),
`Console/PruneMonitorResultsCommand` (`monitors:prune-results`, 03:30, 5000-es kötegekben). A megőrzés most a `config/monitoring.php` `result_retention_days` tömbjéből jön a tulajdonos csomagja
(`SubscriptionPlan::cachedForUser`) szerint: a 4.1 lépésben ezt `SubscriptionPlan::resultRetentionDays()`-ra kell cserélni. A napi aggregátumot 400 napig őrizzük.
- `monitors:aggregate-daily` (naponta, hajnalban): az előző nap nyers adataiból `monitor_daily_stats`.
- `monitors:prune-results`: a nyers eredményeket a csomag szerinti napnál régebbről törli (pl. Free 7, Standard 30,
  Premium 90, Platinum 365 nap; lásd 4.1).
- **Kész, ha:** tesztek az aggregálás számaira (uptime %, p95) és a törlésre.

---

## 2. Fázis – Felhasználói felület (MVP)

A base layoutját és komponenseit használd (Blade + Turbo, Bootstrap/Tailwind). Előbb nézd meg, mi van már a
`resources/views/components`-ben.

### 2.1 Dashboard (a `/home` helyett vagy mellett) — KÉSZ (2026-12-07)
**Megvalósítás:** `monitors.index` (`MonitorController@index`, `Services/MonitorDashboardQuery`): összesítő (elérhető / instabil / leállt / szüneteltetett / nyitott incidens), szűrés (mind / csak hibásak / elérhetők / szüneteltetettek), keresés, rendezés (állapot / név / SSL-lejárat),
soronként 24 órás uptime és válaszidő-trendvonal (egy-egy lekérdezéssel az oldal monitoraira, nincs N+1), SSL-lejárat napokban, utolsó ellenőrzés, lapozás (25). A health score oszlop "—" amíg a 3.2 lépés nem tölti ki.
A `/home` változatlan maradt (a főmenübe került a "Monitorok" és a "Riasztások" link); ha a belépés utáni cél a dashboard legyen, az egy 1 soros átirányítás a `HomeController`-ben (tulajdonosi döntés).
- Felül összesítő: hány monitor `up` / `degraded` / `down`, nyitott incidensek száma. **Ez az ügynökségi nézet**: sok weboldal egy
  listában, státusz, health score, válaszidő-sparkline, SSL-lejárat napokban, utolsó ellenőrzés; szűrés
  (csak hibásak), keresés, rendezés.
- Üres állapot: „Add hozzá az első weboldalad” CTA.
- A főmenübe (base layout) bekerül a „Monitorok”, „Riasztások” és „Státuszoldalak” menüpont. Ez base-fájl-módosítás, legyen minimális.

### 2.2 Monitor CRUD — KÉSZ (2026-12-07)
**Megvalósítás:** `Http/Controllers/MonitorController`, `Http/Requests/MonitorRequest` (típusfüggő szabályok, `PublicUrl` / `PublicHost`, felkínált gyakoriság: 1 / 3 / 5 perc), `resources/views/monitoring/monitors/`, `resources/js/monitoring-form.js` (a típushoz nem tartozó mezők elrejtése).
Létrehozáskor az első ellenőrzés azonnal sorba kerül, a `next_check_at` egy intervallummal későbbre áll; törlés soft delete; szüneteltetés / folytatás. **Még nincs:** az első audit indítása (3.1), csomagfüggő gyakoriság- és darabszám-korlát (4.1).
- Létrehozás egyszerű űrlappal (URL → a többi mező alapértelmezett), haladó beállítások lenyitható blokkban.
- Létrehozáskor rögtön lefut egy első ellenőrzés és egy audit, hogy a felhasználó azonnal lássa az eredményt.
- Szüneteltetés/folytatás, törlés megerősítéssel.

### 2.3 Monitor részletoldal — KÉSZ (2026-12-07)
**Megvalósítás:** `monitors.show`: uptime 24 óra / 7 / 30 / 90 nap (`Services/MonitorUptimeCalculator`: a lezárt napok aggregátuma + a mai nyers mérések, mérésszámmal súlyozva), 24 órás válaszidő-grafikon (`Services/ResponseTimeSeries`, 15 perces kosarak, JS nélküli inline SVG,
`components/monitoring/response-chart`, a kimaradásokat jelöli, nincs új függőség), SSL- és domain-lejárat, incidensek, hozzárendelt csatornák, legutóbbi audit kategóriánként (a problémakódok `monitoring.audit.issues.*` fordítása a 3.1-gyel jön, addig a kód látszik).
- Uptime 24 óra / 7 nap / 30 nap / 90 nap (a `monitor_daily_stats`-ból), válaszidő-grafikon, incidenslista,
  SSL- és domainadatok, legutóbbi audit eredménye kategóriánként, problémák listája javítási tippel.
- A grafikonhoz használd a meglévő frontend eszközöket (nézd meg a `package.json`-t). Ha nincs chart-könyvtár, **kérdezd meg
  a tulajdonost**, vagy egyszerű inline SVG-vel oldd meg.

### 2.4 Riasztási csatornák kezelése — KÉSZ (2026-12-07)
**Megvalósítás:** `alert-channels.*` (`Http/Controllers/AlertChannelController`): lista, új e-mail csatorna, törlés, "teszt küldése", megerősítő levél (aláírt, 3 napig érvényes, a tulajdonos belépését kéri, újraküldhető). A fiók saját címe azonnal megerősített.
A csatornák a monitor űrlapján rendelhetők hozzá (csak saját, a nem megerősítettek tiltva); a hozzárendelt, megerősített címek a tulajdonos mellett EXTRA címzettként is megkapják a riasztást (`SendMonitorAlerts`, a tulajdonos nyelvén; a tulajdonos saját címe nem kap duplán).
A cím titkosítva tárolódik, felhasználónként egyszer vehető fel. Telegram / Slack / Discord / webhook / SMS: 3.4.
- Csatorna lista, hozzáadás/törlés, „Teszt üzenet küldése” gomb, csatornák hozzárendelése monitorokhoz.
- Az első körben csak e-mail (a fiók e-mail címe és további, megerősített címek). A többi csatorna a 3. fázisban jön.

**Dusk smoke-teszt:** `tests/Browser/MonitoringJourneyTest.php` (`make test-dusk FILE=tests/Browser/MonitoringJourneyTest.php`): monitor létrehozása → megjelenik a dashboardon, típusfüggő mezők, belső cím elutasítása, csatorna felvétele. A belépő animáció alatt a Selenium még rejtettnek látja a szöveget, ott `waitForText` kell `assertSee` helyett. **Egyetlen böngésző:** a Selenium konténer egyszerre egy munkamenetet enged, a többböngészős (`browse(fn ($a, $b))`) teszt ezért végtelenségig vár; vendég-nézethez `->logout()` kell. Ha egy Dusk-futást megszakítasz, az árva munkamenet kb. 10 percig blokkolja a következőt, és a `.env` a `.env.backup`-ban marad: állítsd vissza (`cp .env.backup .env`).
- **A 2. fázis kész, ha:** belépés után egy felhasználó felvesz egy monitort, látja az állapotát, leállásról
  e-mailt kap, és a 6 nyelvi fájl teljes (lásd `route_names` teszt). Dusk smoke-teszt: monitor létrehozása → megjelenik a listában.

---

## 3. Fázis – Megkülönböztető funkciók

### 3.1 Weboldal-audit (SEO, akadálymentesség, linkek) — KÉSZ (2026-12-07)
**Megvalósítás:** `app/Services/Audit/`: tiszta szabályosztályok HTML-re (`\Dom\HTMLDocument`, nincs új függőség): `SeoRules`, `AccessibilityRules`, `MixedContentRules`, `RobotsRules`, `LinkExtractor`; a hálózatos rész a `MonitorAuditRunner` (főoldal, robots.txt, sitemap, http→https átirányítás, belső linkek HEAD-del, 405/501 esetén GET-tel; 401/403/429 nem törött link),
mind a `SafeHttpClienten`. A biztonsági fejlécek közös szabálya a `Support/SecurityHeaderEvaluator`. Eredmény: `MonitorAudit` + `MonitorAuditIssue` (stabil kód + paraméterek, törött linknél az URL). Nem HTML cél (JSON API) "nem alkalmazható" auditot kap.
Ütemezés: létrehozáskor (URL-es monitor), és `monitors:audit-due` naponta 02:15 (a gyakoriság most `config('monitoring.audit_interval_days')` csomagonként: Free 7, többi 1 nap; a 4.1-ben a `SubscriptionPlan`-ba költözik). A sitemap első N oldalának auditja (csomagfüggő) még nincs, csak a főoldal és annak belső linkjei.
A problémák fordítása és javítási tippje: `monitoring.audit.issues.*` / `monitoring.audit.tips.*` (29 kód, 6 nyelv).
- `RunMonitorAuditJob`, alapból naponta (csomagtól függően ritkábban vagy gyakrabban), a `checks` queue-n.
- A főoldal HTML-jét `\Dom\HTMLDocument::createFromString()`-gel elemezzük (CSS-szelektorok: `querySelectorAll`).
- **SEO:** `<title>` megléte és hossza, meta description, canonical, `robots.txt` elérhető-e és nem tilt-e mindent, `sitemap.xml`
  (robots.txt-ből vagy alapútvonalról), h1 megléte, `noindex` figyelmeztetés.
- **Akadálymentesség (alap WCAG):** `<img>` alt nélkül, heading-szintek ugrálása, `<html lang>` hiánya, label nélküli
  form-mezők, üres linkek/gombok.
- **Linkek:** a főoldal (és csomagtól függően a sitemap első N oldalának) belső linkjei, HEAD-kérés, 4xx/5xx → törött link.
  Oldalanként és auditonként legyen felső korlát (pl. 50 / 200 link), és udvarias késleltetés.
- **Technikai:** security headerek (1.3), HTTPS-átirányítás, vegyes tartalom.
- Problémakódok + `__()` fordítás + rövid javítási tipp minden kódhoz.
- **Kész, ha:** minden szabálynak van unit tesztje egy kis HTML-fixture-rel.

### 3.2 Health score — KÉSZ (2026-12-07)
**Megvalósítás:** `Audit/HealthScoreCalculator` (+ `HealthScore` DTO, `Enums/HealthBand`): elérhetőség 30% (7 napi uptime, leállt = 0), tanúsítvány 20% (SSL + domain lejárat), technikai 15% (a linkekkel), SEO 20%, akadálymentesség 15%; a súlyok és a levonások (kritikus 40, figyelmeztetés 15, infó 5) a `config/monitoring.php`-ban.
Ami nem értelmezhető (nincs audit / nem HTML), kimarad, a súlyok újraosztódnak. Sávok: 90+ egészséges, 70-89 figyelmeztetés, 70 alatt kritikus. A `HealthScoreService` az audit után és leálláskor / helyreálláskor is frissíti a `monitors.health_score`-t.
Megjelenés: a dashboardon színes pontszám és egészség szerinti számlálók (ez az ügynökségi nézet "48 healthy, 2 warning, 0 critical" sora), a részletoldalon pontszám + komponensenkénti sávok.
- 0–100 pont, súlyozva: elérhetőség (30%), SSL/domain (20%), technikai (15%), SEO (20%), akadálymentesség (15%).
  Critical hiba nagyot von le, warning keveset. **A pontos súlyozást a tulajdonos hagyja jóvá (9. pont)**, addig
  ez az alapértelmezés. A képlet egy helyen legyen (`HealthScoreCalculator`), unit tesztekkel.
- Szöveges jelzés: 90+ healthy, 70–89 warning, <70 critical. Ez az ügynökségi nézet számlálója.

### 3.3 Státuszoldal — KÉSZ (2026-12-07)
**Megvalósítás:** publikus `status-page.show` (`/status/{slug}`, `PublicStatusPageController`, bejelentkezés nélkül, `throttle.light`; ismeretlen vagy nem publikus oldal 404, a tulajdonos előnézetet lát) és `status-page.unlock` (jelszavas oldal: a jelszó session-ben él, a jelszócsere érvényteleníti a feloldást, a tulajdonost nem kéri). A tartalom `Services/StatusPageData`: összesített állapot (a szüneteltetettek kimaradnak),
monitoronként 90 napos uptime-sáv (napi aggregátum + a mai nyers mérések), a legutóbbi (14 napos vagy nyitott) incidensek; **belső részletet (hibaokot, URL-t) nem tartalmaz**, 45 mp-re cache-elt (szerkesztéskor törlődik). Önálló, minimális elrendezés (`monitoring/public/layout`), "Működteti: ..." lábléccel.
Kezelés: `status-pages.*` (lista, létrehozás, szerkesztés, törlés; cím, slug, publikus kapcsoló, jelszó, monitorok kiválasztása megjelenő névvel és sorrenddel; `StatusPageMonitor` pivot). A `RouteAuthenticationTest` publikus listájára felkerült a két publikus route.
**Még nincs (csomagfüggő, 4.1):** logó, márkaszín, "Működteti" elrejtése, custom domain (az oszlopok megvannak a `status_pages` táblában, a felület még nem használja). A custom domain külön döntés (9. pont, 4.).
- Publikus route: `/status/{slug}` (a `bot-block` middleware NE legyen rajta, hiszen publikus), cache-elve (30–60 mp).
- Opcionális jelszóvédelem (session-ben tárolt feloldás, throttle a jelszó-próbálkozásokra).
- Tartalom: összesített állapot, monitoronként 90 napos uptime-sáv, aktuális és múltbeli incidensek.
- Későbbre (Platinum csomag): logó, márkaszín, „Powered by” elrejtése.
- **Custom domain** (status.ugyfel.hu) **külön döntés kell (9. pont)**: élesben TLS-tanúsítvány kell idegen
  domainekre (pl. Cloudflare for SaaS vagy Caddy on-demand TLS). Az MVP-ben ne csináld meg, csak a mező legyen előkészítve.

### 3.4 További riasztási csatornák — KÉSZ (2026-12-07; az SMS nélkül)
**Megvalósítás:** `Delivery/ChannelDispatcher` (Slack és Discord bejövő webhook, általános webhook JSON-nal és **HMAC-SHA256** aláírással: `X-Monitoring-Signature: sha256=...`, `X-Monitoring-Event`; Telegram `sendMessage`), minden kimenő kérés a `SafeHttpClienten` (ez kapott opcionális kérés-törzset);
`Jobs/SendChannelAlertJob` (`external` queue, 3 próba, 30 / 120 mp backoff), `Delivery/AlertMessage`. A `SendMonitorAlerts` a hozzárendelt, megerősített csatornákra küld: e-mail címre levelet, a többire jobot.
Létrehozás: Slack / Discord / webhook csak akkor jön létre, ha az azonnali **tesztüzenet megérkezik** (különben validációs hiba), a Slack / Discord URL szigorú mintával, a webhook `PublicUrl`-lel validált; a webhook titkos kulcsát csak egyszer mutatjuk. Az URL-ek a listában maszkoltak (host + a vége).
**Telegram:** a `MONITORING_TELEGRAM_BOT_TOKEN` és `MONITORING_TELEGRAM_BOT_USERNAME` (`.env.example`) megadásakor kínálható fel. A felhasználó a bothoz küldött `/start <kód>` üzenettel köti össze a csevegést; ezt a percenként ütemezett `monitors:telegram-poll` (getUpdates) dolgozza fel, a kód 24 óráig érvényes, újragenerálható. A bot webhook-ja nem lehet beállítva.
**SMS:** nincs (9. pont, 5. döntés: az indulás után, költség és SNS sender ID miatt). A csomagfüggő csatornatípus-korlát a 4.1-ben jön.
- Telegram (bot token a `.env`-ben; a felhasználó a bothoz `/start <kód>`-dal köti a csevegőjét), Slack és Discord
  (incoming webhook URL), általános webhook (JSON POST, HMAC-aláírással). **A webhook URL-ek is a SafeHttpClienten
  mennek ki.**
- SMS: a base `SmsSender` (SNS) újrahasznosításával, csak magasabb csomagban, havi kerettel (költség!).
- **Kész, ha:** minden csatornához van „teszt üzenet” és tesztek `Http::fake()`-kel.

---

## 4. Fázis – Csomagok és fizetés

### 4.1 Csomagkorlátok a `SubscriptionPlan` enumban — KÉSZ (2026-12-07)
A számok a `App\Enums\SubscriptionPlan` metódusaiban vannak (ez az egyetlen forrás; a `config/monitoring.php`-ból kikerültek a csomagtömbök). **Az árak és számok a ROADMAP javaslata, a tulajdonos hagyja jóvá (9. pont, 2. döntés).**

| | Free | Standard | Premium | Platinum |
|---|---|---|---|---|
| Javasolt ár (a `config/stripe-products.php` alapértéke) | 0 Ft | 3 990 Ft/hó | 12 900 Ft/hó | 29 990 Ft/hó |
| `monitorLimit()` | 2 | 10 | 50 | 150 |
| `minCheckIntervalSeconds()` | 300 | 180 | 60 | 60 |
| `auditIntervalDays()` | 7 | 1 | 1 | 1 |
| `auditSitemapPages()` | 0 | 0 | 50 | 200 |
| `statusPageLimit()` | 1 | 1 | 5 | korlátlan |
| `resultRetentionDays()` | 7 | 30 | 90 | 365 |
| `allowedAlertChannelTypes()` | e-mail | + Telegram, Slack, Discord | + webhook | + SMS (még nincs megvalósítva) |

**Kikényszerítés:** `Services/MonitorPlanLimits`: monitor létrehozása (a szüneteltetettek is beleszámítanak, a törölt nem; a dashboardon "2 / 10 monitor (Standard csomag)" és "Csomagváltás" gomb), státuszoldal-limit, a felkínált és validált gyakoriság (a futtatás is `max(beállított, csomag-minimum)`-ot használ, így a lefokozás azonnal érvényesül), csatornatípusok (új csatorna validációja, a már meglévő, de nem engedélyezett csatorna "Magasabb csomag kell" jelölést kap és nem kap riasztást), megőrzés és audit-gyakoriság.
**Sitemap-audit** (Premium 50, Platinum 200 oldal): `Audit/SitemapReader` + a `MonitorAuditRunner` a sitemap (robots.txt `Sitemap:` sorai vagy `/sitemap.xml`, sitemap-index egy szinten) azonos hostú oldalainak SEO- és akadálymentességi auditját futtatja soronként, 600 mp-es időkerettel; a problémák az oldal URL-jével kerülnek az eredménybe, a health score-ban ugyanaz a kód csak egyszer von le pontot (a törött linkek egyenként).
**Lefokozás:** `monitors:enforce-plan-limits` (óránként): az első N monitor (létrehozás szerint) marad, a többi szünetel (`monitors.paused_by_plan`; az adat megmarad), a tulajdonos egy e-mailt kap; csomagváltás után a korláton belülre kerülők automatikusan újraindulnak, a felhasználó saját szüneteltetését a parancs nem írja felül; a csomag miatt szüneteltetett monitor a korláton kívül nem folytatható kézzel.
**Séma:** a `monitors` create migrációba bekerült a `paused_by_plan`. Meglévő adatbázison: `ALTER TABLE monitors ADD COLUMN paused_by_plan TINYINT(1) NOT NULL DEFAULT 0 AFTER is_paused;`
**Csomagválasztó:** a `/payment` kártyáin a `components/monitoring/plan-features` listázza a korlátokat (base-fájl: `resources/views/payment/choose.blade.php`, egy sor).

### 4.2 Stripe beállítás (tulajdonosi feladat + ellenőrzés) — A TULAJDONOS TEENDŐJE VAN HÁTRA
**Állapot:** a kód kész, a Stripe-kulcsok üresek (`.env`: `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_PRICE_STANDARD/PREMIUM/PLATINUM`), ezért nem tudtam végigpróbálni. Ellenőrzőlista:
1. Stripe **teszt módú** kulcsok a `.env`-be (`STRIPE_KEY`, `STRIPE_SECRET`).
2. Az árak jóváhagyása a `config/stripe-products.php`-ban (alapérték: 3 990 / 12 900 / 29 990 Ft), majd `docker exec monitoring-php-container php artisan stripe:sync-plan-prices --dry-run`, és ha rendben: `--force` (létrehozza a hiányzó Product + Price-okat, és kitölti a pénznem-opciókat); a kapott price ID-k a `STRIPE_PRICE_*` env-ekbe.
3. `docker compose up -d monitoring-stripe-cli` (a webhook-fogadáshoz; a `STRIPE_WEBHOOK_SECRET` a CLI-tól jön).
4. Végigpróba teszt kártyával (`4242 4242 4242 4242`): Free -> Standard (a limit 2 -> 10, a gyakoriság-választó kibővül) -> Premium -> lemondás -> visszaesés Free-re (`monitors:enforce-plan-limits` szünetelteti a 2 fölötti monitorokat, e-mail megy). Csomagváltás után az újraindulás a következő óránál (vagy kézzel: `php artisan monitors:enforce-plan-limits`).
5. A Billingo számla (base funkció) teszt módban.

## 5. Fázis – Növekedési funkciók (az indulás előtt vagy közvetlenül utána)

### 5.1 Ingyenes audit (lead magnet, regisztráció nélkül) — KÉSZ (2026-12-08)
Megvalósítás: `Services/FreeAuditService` (négy eszköz: `website-audit`, `ssl-checker`, `broken-link-checker`, `security-headers-checker`), `PublicToolController` (`tools.show` / `tools.run`; Turnstile, `throttle.light:6,60`, domainenkénti 1 órás cache, a cél a session-ben: `free_audit_url`), regisztrációkor a `Listeners/CreateMonitorFromFreeAudit` monitort hoz létre; a `MonitorAuditRunner::analyze()` perzisztencia nélküli, a `HealthScoreCalculator::scoreFindings()` csak a találatokból pontoz.
- Publikus oldal: domain megadása → egyszeri audit (a 3.1-es szabályokkal) → rövid riport → CTA: „Figyeljük automatikusan?
  Regisztrálj ingyen.” Regisztrációkor a domain automatikusan monitor lesz.
- Védelem: Turnstile (a base-ben van: `TurnstileVerifier`), IP-alapú throttle, eredmény-cache domainenként (pl. 1 óra).
- Külön SEO-landing aloldalak ugyanerre: SSL checker, broken link checker, security headers checker.

### 5.2 Landing oldal és SEO — KÉSZ (2026-12-08)
Megvalósítás: `resources/views/monitoring/landing/_sections.blade.php` (a `welcome.blade.php` beemeli), `SeoController` (`seo.sitemap`, `seo.robots`; a statikus `public/robots.txt` megszűnt), JSON-LD a `Support/StructuredData`-ban, Open Graph és meta tagek; szövegek mind a hat nyelven.
- A `welcome.blade.php` lecserélése a termék landingjére (probléma → megoldás → ügynökségi nézet képernyőkép →
  árak → GYIK → CTA). Magyar és angol tartalom elsőként, a többi nyelv fordítással.
- `sitemap.xml`, meta tagek, Open Graph.

### 5.3 Ügynökségi extrák (Premium/Platinum) — KÉSZ (2026-12-08; a csapatmodell helyett csak olvasható megosztás)
- **Csoportok:** `monitor_groups` tábla (user_id, név, egyedi felhasználónként), `monitors.monitor_group_id` (nullOnDelete). A monitor űrlapján egy szabad szövegmező (datalist a meglévő csoportokkal) hoz létre vagy talál csoportot; csak `SubscriptionPlan::hasAgencyFeatures()` (Premium, Platinum) mellett, alacsonyabb csomagnál a mező tiltott, és a validáció elutasítja. A dashboardon csoportszűrő (`?group=ID|none`) és jelvény, a `/groups` oldalon lista, törlés (a monitorok megmaradnak).
- **Havi riport:** `Services/ReportData::forMonth()` (napi aggregátumokból súlyozott uptime, átlagos válaszidő, a hónapra vágott kiesések, health score, SSL napok, az előző hónaphoz mért változás), nyomtatható weboldal `/reports/{ÉÉÉÉ-HH}[?group=]` (böngészős „Nyomtatás / PDF”, **nincs új függőség**), `monitors:send-monthly-reports [--month=]` (minden hónap 1-jén 06:00, csoportonként egy e-mail + egy a csoport nélküliekről, üres csoportról nincs levél).
- **Séma:** új create migráció a `monitor_groups`-ra, a `monitors` create migrációba bekerült a `monitor_group_id`. Meglévő adatbázison: `CREATE TABLE monitor_groups (...)` a migráció szerint, és `ALTER TABLE monitors ADD COLUMN monitor_group_id BIGINT UNSIGNED NULL`, FK-val.
- **PDF (dompdf, jóváhagyott új függőség):** `Services/ReportPdf` (A4 fekvő, DejaVu Sans, nincs távoli erőforrás; arab felületnél a PDF angol, mert a dompdf nem tud RTL/arab kapcsolást). Letöltés: `/reports/{hónap}/pdf`, és a havi e-mailhez csatolva.
- **Csak olvasható megosztás** (a csapatmodell helyett, a tulajdonos döntése): `report_shares` tábla, a link `/shared/reports/{token}` (40 karakteres véletlen token, **csak hash-ként tárolva**, a link a létrehozáskor jelenik meg egyszer; csoportra vagy az összes monitorra szűkíthető; bármikor visszavonható; `noindex`; ha a tulajdonos elveszíti az ügynökségi csomagot, 404). Az ügyfél a riportot hónapokra lapozhatja és PDF-ben letöltheti, módosítani semmit nem tud.
- **NYITOTT korábban, most lezárva:** (a) *Csapattagok meghívása* NINCS megvalósítva (a tulajdonos döntése: elég a csak olvasható megosztás). Terv: `teams` + `team_user` (szerep: owner/admin/viewer) tábla, a monitorok, csoportok, csatornák és státuszoldalak `user_id` helyett `team_id`-hoz tartoznak, a csomag a csapat tulajdonosáé; a policyk és minden `where('user_id')` lekérdezés átíródik, a számlázás marad az owner-nél. Ez a base-tól eltérő, nagy átalakítás, ezért a döntés előtt nem kezdjük el. Kérdés: kell-e az indulásra, vagy elég a „meghívás nézőként” (csak olvasható megosztás a riporthoz)? (b) *PDF*: a `dompdf/dompdf` felkerült.
- Csapattagok meghívása (több felhasználó egy fiókban). Ehhez szervezet/csapat modell kell, ez nagyobb munka,
  **előtte terv a tulajdonossal**.
- Havi PDF/e-mail riport ügyfelenként (uptime, incidensek, health score trend). Ez az „SLA riport”.
- Monitor-csoportok / címkék ügyfelenként.

### 5.4 Ajánlóprogram — KÉSZ, a jóváírás kapcsolóval (2026-12-08)
Megvalósítás: `referral_codes` (felhasználónként egy 8 karakteres kód) és `referrals` (meghívó, meghívott egyedi, jutalom) tábla; a `/r/{kód}` publikus link a kódot a sessionbe teszi és a regisztrációra visz (`Listeners/AttributeReferral` a `Registered` eseményen rögzíti, saját magát nem hívhatja meg, egy meghívott csak egy meghívóhoz tartozhat); `Listeners/RewardReferral` a Cashier `WebhookReceived` eseményén az első pozitív összegű `invoice.payment_succeeded`-re rögzíti a jutalmat (a base webhook-kontrollert nem módosítja); a `/referrals` oldalon link, meghívottak, fizetők és megszerzett jóváírás.
**Alapértelmezett szabály:** a jutalom a meghívott első kifizetett számlájának összege (egy havi díj). A Stripe-egyenlegre jóváírás csak a `MONITORING_REFERRAL_APPLY_CREDIT=true` env-vel történik meg (alapból KI: amíg a tulajdonos a szabályt nem hagyja jóvá, csak nyilvántartjuk); sikertelen jóváíráskor a `credit_applied_at` üres marad.
**Visszaélés-védelem:** a meghívott IP-jét és böngészőjét (a `/r/kód` és a `/referrals` oldal által kitett `referral_device` süti) HMAC-hash-ként tároljuk. Gyanús (jutalom visszatartva): `same_device` / `same_ip` (a kód tulajdonosáéval egyezik), `ip_cluster` / `device_cluster` (ugyanattól az IP-ről/böngészőből már volt meghívása ugyanannak a meghívónak), `cap` (havi 10 jutalom, `monitoring.referral.max_rewards_per_month`). A visszatartott meghívás fizetéskor is rögzíti az összeget, de a jutalom csak jóváhagyáskor jön létre: `php artisan referrals:review` (lista), `referrals:review ID --approve|--reject`. A meghívó csak annyit lát, hogy „ellenőrzés alatt” (az okot nem). **Visszatérítés:** a `Listeners/ReverseReferralReward` a Cashier `charge.refunded` eseményén: ha a meghívott fizetése teljesen visszatérítésre kerül a jutalom után 30 napon belül (`monitoring.referral.refund_window_days`), a jutalom érvényét veszti (`reversed_at`; nem számít a statisztikába és a havi plafonba), a már jóváírt Stripe-egyenleg levonódik (`debitBalance`, hiba esetén a `credit_reversed_at` üres marad, kézi rendezésre); a még visszatartott meghívás `refunded` jelöléssel lezárul, jóváhagyni többé nem lehet. Részleges visszatérítés nem hat.
**Séma:** két új create migráció (`referral_codes`, `referrals`), a hash-oszlopokkal együtt.
- Meghívó link, a meghívott regisztrál és fizet, a meghívó 1 hónap jóváírást kap (Stripe coupon / balance). A pontos
  szabályt a tulajdonos dönti el.

---

## 6. Fázis – Indulásra kész állapot (production)

**Állapot (2026-12-08): a kódolható rész KÉSZ, az infrastruktúra és a jogi átnézés a tulajdonosé.**
- Kész: `/bot` oldal + `/bot/ips.txt` (a fix IP-k a `MONITORING_OUTBOUND_IPS` env-ből), önfelügyelet (`monitors:self-check` percenként, `/health/monitoring` külső figyelőnek, riasztás a superadminoknak), `monitors:load-test` + `MonitoringScaleTest` (500 monitor: 504 lekérdezés a kiküldésre, 3 lekérdezés/ellenőrzés), jogi tervezetek a `docs/legal-drafts/` alatt, `/admin/docs/monitoring` oldal és a monitoring-teendők az `/admin/docs/todo`-n.
- A tulajdonosra vár: éles infrastruktúra (Terraform, NAT-EIP-k, SQS + worker a `checks`-hez, egyetlen scheduler), külső figyelő a `/health/monitoring`-ra, valódi terheléses próba stagingen, ügyvédi átnézés és feltöltés, Stripe (4.2), a termék végleges neve. Részletek: `/admin/docs/monitoring` és `/admin/docs/todo`.

- **Infrastruktúra:** a base Terraform/ECS (`booker-infra` mintára) új környezete a `monitoring` termékhez: web, queue-worker
  (külön worker a `checks` queue-ra, skálázható), scheduler task, SQS queue a `checks`-hez, RDS, Redis, DynamoDB táblák.
  **Ez a tulajdonossal közös munka**, az asszisztens csak a terveket és a konfigurációt készíti elő.
  A részletes terv (közös platform-repó több SaaS-nak, a booker infrája érintetlen): `docs/SHARED-INFRA-PLAN.md`.
- **Kimenő IP:** a felhasználók tűzfalai miatt érdemes fix kimenő IP-ket (NAT Gateway, Elastic IP) használni, és ezeket
  dokumentálni egy publikus oldalon („Ezekről az IP-kről ellenőrzünk”).
- **Saját magunk monitorozása:** a scheduler és a queue-worker életjel (heartbeat), riasztás, ha a `checks` queue
  késése 2 percnél nagyobb. Egy külső, független szolgáltatás figyelje magát a monitoringot.
- **Jogi:** ÁSZF és adatvédelmi tájékoztató a monitoring-termékre szabva (a base jogi modulja kezeli a verziókat és az elfogadást),
  bot-oldal (`/bot`) a User-Agentben hivatkozott leírással.
- **Teljesítmény:** terheléses próba 500 monitorral, percenkénti ütemezéssel, a queue-átfutás mérése.
- **Dokumentáció:** új `/admin/docs` oldal a monitoring modulról (`config/admin-docs.php`, `resources/views/admin/docs/pages/`),
  a nyitott teendők a `/admin/docs/todo`-ra.
- **Teljes tesztcsomag** (`make test`, `make test-dusk`, `make stan`) zöld.
- **Kész, ha:** egy teszt-ügyfél éles környezetben regisztrál, fizet, felvesz 3 monitort, leállást szimulálunk, és riasztást kap.

---

## 7. Fázis – Piacra lépés (tulajdonosi feladatok, a fejlesztés támogatja)

**Állapot (2026-12-09): a fejlesztői támogatás KÉSZ, a közzététel és a tárgyalás a tulajdonosé.**
- Kész: kész szövegtervezetek a `docs/outreach/` alatt (HUP.hu, Reddit, Facebook, LinkedIn-üzenetsorozat, tárhelypartner-megkeresés, utm-elnevezési szabályok); forrás-mérés (`capture-attribution` middleware, `signup_attributions` tábla, `RecordSignupAttribution` listener, **Admin → Marketing** oldal csatornánként a regisztrálókkal és a most fizetőkkel); „Küldd el az ügyfeleidnek” megosztás-blokk az ingyenes eszközök eredményoldalán; publikus `/partners` oldal (a sitemapben).
- A tulajdonosra vár: a posztok és üzenetek közzététele a saját fiókokból (a végleges domainnel), a partnerfeltételek eldöntése (9/11.), a `MONITORING_CONTACT_EMAIL` beállítása, a partnerekkel való egyeztetés.

- HUP.hu, Reddit r/devops és r/hungary, magyar Laravel/Node Facebook-csoportok: az ingyenes audit és SSL checker eszközök posztolása.
- LinkedIn outbound ügynökségi CTO-knak és webügynökségeknek („egy dashboardon az összes ügyfeled weboldala”).
- Partnerség tárhelycégekkel (reseller/affiliate).
- Cél: ~40 fizető ügyfél ≈ 300 000 Ft/hó.

---

## 8. Ajánlott sorrend röviden

1.0 → 1.1 → 1.2 → 1.3 → 1.4 → 1.5 → 1.6 → 2.1–2.4 → **(belső demó)** → 3.1 → 3.2 → 3.3 → 3.4 → 4.1 → 4.2 →
5.1 → 5.2 → 6 → **(indulás)** → 5.3 / 5.4 → 7

Egy munkamenetben egy lépést (vagy kettő kisebbet) érdemes kérni az asszisztenstől.

---

## 9. Nyitott döntések (a tulajdonos válaszolja meg; amíg nincs válasz, az itt jelzett alapértelmezés él)

1. **Termék neve és domainje** (most: „Monitoring”, `monitoring.test`). Alapértelmezés: marad, a landinghez kell a végleges.
2. **Csomagárak és -korlátok** (4.1 táblázat). Alapértelmezés: a táblázat javaslata.
3. **Health score súlyozása** (3.2). Alapértelmezés: 30/20/15/20/15.
4. **Custom domain a státuszoldalhoz:** mikor és milyen megoldással (Cloudflare for SaaS / Caddy). Alapértelmezés: az indulás után.
5. **SMS riasztás:** benne legyen-e az indulásnál (költség, SNS sender ID). Alapértelmezés: nem, csak az indulás után.
6. **Grafikon-könyvtár** a részletoldalhoz, ha a projektben még nincs ilyen. Alapértelmezés: inline SVG, új függőség nélkül.
7. **Több régióból ellenőrzés** (pl. Frankfurt + egy másik régió, hogy a hamis riasztások kiszűrhetők legyenek). Alapértelmezés: egy
   régió + a 2 egymás utáni hibás eredmény szabálya.
8. **Éles queue:** külön SQS queue és worker a `checks`-hez. Alapértelmezés: igen.
9. **Git remote:** KÉSZ: `origin` = `github.com/csabafarkas850404-rgb/monitoring` (privát), a `base-saas` az `upstream` marad, amíg az újraépítés meg nem történik.
10. **Az APP_SLUG ág** (`project-slug-parametrization`): ELVETVE, a base-saas nem kap további fejlesztést; az új alap a monitoringból épül újra (lásd lent).
11. **Partnerfeltételek** (tárhelycégek, ügynökségek): jutalék (mekkora, meddig) vagy kedvezmény. Alapértelmezés: nincs eldöntve, a partneroldal nem ígér összeget, a partnerlink csak mér (`utm_source=partner-<cégnév>`), a kifizetés kézi.

---

## Új termékek alapja (döntés: 2026-12-11)

**Hibrid újraépítés a 2. termék indítása előtt.** A `base-saas` sablon elavult (a monitoring 59 committal és kb. 650 fájllal
előrébb jár, az általános fejlesztések csak itt vannak meg), ezért nem fejlesztjük tovább. A 2. termék elindítása előtt a
`base-saas`-t **egyszer újraépítjük a monitoringból**: a monitoring-specifikus részek (monitor- és ellenőrzési modellek, szolgáltatások,
jobok, nézetek, `routes/monitoring.php`, `lang/*/monitoring.php`, a csomagkorlátok tartalma, a docs-oldalak monitoring-részei, tesztek) kikerülnek,
az általános alap (belépés, fiók, számlázás, kinézet, CI, deploy, hat nyelv) marad. Az újraépített alapból indulnak az új termékek
külön repóként, `upstream` remote-tal, hogy az alap javításai `git merge`-dzsel behúzhatók legyenek.
Addig: az általános javítások a monitoringban készülnek, és külön, jól elnevezett commitokban (a későbbi kigyűjtéshez); a `base-saas` fájljaiból semmi nem szükséges.
Az infrastruktúra (`saas-platform-infra`) és a CI/deploy workflow-k ettől függetlenek.

## Állapotnapló

- 2026-12-11: lokális scheduler: `monitoring-scheduler` compose-service (`schedule:work`), a `start-docker.sh` indítja, a docs `deploy-local` oldala frissítve; nem kell kézzel `schedule:work`-öt indítani.
- 2026-12-11: profil a monitoring-termékhez igazítva: fióktípus (magánszemély/cég), cégnév, weboldal, cégméret, beosztás, felhasználási cél és saját időzóna a `profiles` táblában (a `/billing` ebből tölti elő a típust és a nevet); a megjelenített időpontok és a riasztások a felhasználó időzónájában, a havi riport hónaphatárai a globális `MONITORING_TIMEZONE`-on. A születési dátum és a korellenőrzés (`AdultBirthdate`, `AdultAgeService`) teljesen kivezetve (a `config/adult-age.php` az ismert országok forrásaként marad). A `/notifications`, `/monitors`, `/alert-channels`, `/status-pages` oldalak magyarázó szövege bővítve.
- 2026-12-11: döntés az új termékek alapjáról (hibrid újraépítés a 2. termék előtt, lásd fent); közös infra terve (`docs/SHARED-INFRA-PLAN.md`, Lite profil) és az infra-repó váza (`saas-platform-infra`) kész, AWS-en semmi nem jött létre; CI workflow-k (`.github/workflows`), `REDIS_PREFIX=mon:`.
- 2026-12-10: az alapból örökölt maradékok tisztítása kész: webes és API profilkapu + onboarding kivéve, Facebook/Apple belépés alapból kikapcsolva, fióktörlés a monitoring-adatokra is, havi riport kikapcsolható + megjelenítési időzóna (`MONITORING_TIMEZONE`), user-user tiltás/bejelentés kivéve (a felfüggesztés + fellebbezés marad), a mobil API egyelőre marad (`docs/NEW-PRODUCT.md` 7. pont).
- 2026-12-09: céges (B2B) számlázás kész: magánszemély/cég választó, adószám (HU ellenőrző számjeggyel, EU közösségi adószám VIES-sel, US EIN, AU ABN), fordított adózás megerősített EU-s adóalanynál, Stripe tax ID, Billingo-partner (FOREIGN külföldinél). A cégekre nem vonatkozik az elállási jog (`WithdrawalRefundService::hasStatutoryRight()` hamis cégnek, nincs elállási gomb és azonnali-teljesítési nyilatkozat), a megerősített EU-s adószámokat a `billing:reverify-vat` naponta/30 naponként újraellenőrzi. A fordított adózás Billingo-kódja és az ÁSZF üzleti ügyfeles pontja könyvelői/jogi jóváhagyásra vár (lásd /admin/docs/invoicing#ceges-vevok). A base-fájlokat módosítja (BillingAccount, BillingController, VatRateResolver, Billingo-adapter): a base-saasba is át kell vinni.
- 2026-12-09: a 7. fázis fejlesztői része kész (kiadási anyagok a `docs/outreach/` alatt, forrás-mérés + Admin → Marketing oldal, megosztás-blokk az eszközökön, `/partners` oldal). Új tábla: `signup_attributions` (a dev adatbázison `php artisan migrate`).
- 2026-12-08: az 5–6. fázis kész és a tesztek zöldek (PHPUnit 3432 teszt, 1 ismert bukás: üres AWS bucket env; `make stan` hibátlan; Dusk `MonitoringJourneyTest` 6/6). A `laravel/framework` 13.46-ra frissült (biztonsági javítások). **Figyelem:** a `composer.json` `conflict` szabálya a `symfony/console` 8.2-t tiltja, mert a Symfony 8.2 parancs-fája miatt a `php artisan dusk <fájl>` (és `--filter`) nem működik (Laravel Dusk 8.7). Ha egy újabb Dusk ezt javítja, a szabály törölhető (`composer.json` `conflict`, majd `composer update symfony/*`).
- 2026-12-08: a 6. fázis kódolható része kész (bot-oldal, önfelügyelet, terheléses próba, jogi tervezetek, admin docs). Teljes tesztfuttatás a fázis végén.
- 2026-12-08: 5.4 kész (ajánlóprogram). Az 5. fázis lezárult.
- 2026-12-08: 5.1–5.3 kész (ingyenes audit, landing + SEO, csoportok + havi riport). Az 5.3 csapatmodellje és a PDF-függőség a tulajdonos döntésére vár (lásd 5.3).
- 2026-12-07: helyi környezet kész (`.env`, tanúsítványok, függőségek, stack fut, migrációk lefutottak). Ez az útiterv elkészült.
- 2026-12-07: a 4.1 után: teljes PHPUnit 3324 teszt (1 ismert bukás: üres AWS bucket env), `make stan` hibátlan, Dusk 6/6 zöld (a Dusk-tesztek a Free csomaggal számolnak; a Slack-teszt Standardra állítja a felhasználót a Redis-es csomag-gyorsítótáron át).
- 2026-12-07: 4.1 kész (csomagkorlátok az enumban és kikényszerítve, sitemap-audit, lefokozás-kezelés); a 4.2 (Stripe) a tulajdonos teendője, ellenőrzőlista fent.
- 2026-12-07: a 2–3. fázis tesztjei együtt: teljes PHPUnit-csomag (3295 teszt, 1 ismert bukás: üres AWS bucket env), `make stan` hibátlan, Dusk `MonitoringJourneyTest` 6/6 zöld.
- 2026-12-07: 3.4 kész (Telegram, Slack, Discord, webhook; SMS nélkül). A 3. fázis lezárult.
- 2026-12-07: 3.3 kész (publikus és jelszavas státuszoldal + kezelőfelület).
- 2026-12-07: 3.1–3.2 kész (weboldal-audit, health score). Ág: `feature/1-alapok-adatmodell` (az egész 1–3. fázis egy ágon).
- 2026-12-07: 2.1–2.4 kész (dashboard, monitor CRUD, részletoldal, riasztási csatornák). Az új szövegek mind a hat nyelven megvannak. A 2. fázis lezárult; a Dusk smoke-teszt zöld.
- 2026-12-07: 1.2–1.6 kész (SafeHttpClient, hat ellenőrzés, ütemezés + incidensek, e-mail/harang riasztás, aggregálás + törlés). A teljes csomag és a `make stan` ellenőrizve. Az 1. fázis lezárult.
- 2026-12-07: 1.0 és 1.1 kész (adatmodell, policyk, factoryk, 16 teszt zöld, `make stan` hibátlan, `db:seed` lefutott). Ág: `feature/1-alapok-adatmodell`.
