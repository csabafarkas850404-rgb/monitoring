# Új termék indítása a monitoring alapjából

A monitoring a base-saas alapra épült, és azóta annak általános javításait is tartalmazza (céges számlázás, ajánlóprogram,
forrás-mérés, biztonsági frissítések, Dusk-kompatibilitás). Új termékhez **ez a repó az alap**: lemásolod, kiveszed a
monitoring-specifikus kódot, és beírod a sajátodat. Ez az útmutató megmondja, mi tartozik az alapba, mi a termék, és hol kell
a közös fájlokat átírni.

A termékkód a szokásos Laravel-mappákban él (nincs külön `app/Domain`), ezért a kivétel **fájllista alapján** megy, nem
mappatörléssel. A pontos, mindig friss lista: a base-saas utolsó közös commitja a `638e570`, ehhez képest minden termékfájl:

```bash
git diff --name-status 638e570..HEAD | less        # A = új fájl, M = módosított base-fájl
```

(A lista csak addig pontos, amíg ez a történet megvan. Egy tiszta másolatnál használd az alábbi listákat.)

## 1. Indítás

1. `git clone <ez a repó> <uj-termek>`, az `origin` legyen az új termék repója. A `upstream` (base-saas) remote nem kell: `git remote remove upstream`.
2. `.env`: `APP_SLUG` (kisbetű, kötőjel), `DB_DATABASE` (snake_case), `SESSION_COOKIE`, `APP_URL`. Az `.env.example` végén a
   **host-portok** (`HOST_PORT_*`) minden projektnél mások legyenek, így több projekt futhat egyszerre.
3. Hosts-bejegyzés és mkcert-tanúsítvány a `<slug>.test` névre (`start-docker.sh`, `docker/nginx/default.conf`, `docker/certs`), a MySQL
   adatbázis a `docker/mysql/init.sql`-ben. A `docker-compose.yml` service-nevei (`monitoring-php` stb.) belső DNS-nevek és a termék nevét viselik: új terméknél repó-szintű keresés-csere (`monitoring-` → `<slug>-`, `monitoring_` → `<slug_snake>_`, `Monitoring` → a termék neve), majd `docker compose down --remove-orphans` és `docker network rm <slug>` (a régi hálózat címkéje miatt).
4. `docker compose up -d`, `php artisan migrate`, `npm install && npm run build`. Dusk előtt: `make test-dusk`.
5. A `composer.json` `conflict` szabálya a `symfony/console` 8.2-t tiltja (a Dusk nem működik vele): maradjon, amíg egy új Dusk ezt nem javítja.

## 2. Az alapban marad (minden termékhez hasznos)

| Terület | Fájlok |
|---|---|
| **Céges (B2B) számlázás**: magánszemély/cég, adószám-ellenőrzés (HU, EU VIES, US EIN, AU ABN), fordított adózás, Stripe tax ID, elállási jog kizárása cégnek, VIES újraellenőrzés | `Enums/BillingCustomerType`, `Enums/VatVerification`, `Contracts/VatNumberVerifier`, `Services/TaxNumberValidator`, `Services/ViesVatNumberVerifier`, `Console/Commands/ReverifyVatNumbersCommand`, `Notifications/VatNumberRevokedNotification`; módosított base-fájlok: `Models/BillingAccount`, `Models/User` (`syncStripeTaxId`), `Http/Controllers/BillingController`, `Http/Controllers/PaymentController`, `Http/Requests/UpdateBillingAddressRequest`, `Jobs/CreatePendingInvoiceJob`, `Services/VatRateResolver`, `Services/BillingoInvoiceProvider`, `Services/WithdrawalRefundService`, `Providers/BillingServiceProvider`, `config/invoicing.php`, `config/services.php` (`vies`), `resources/views/billing/edit.blade.php`, `lang/*/billing.php`. Leírás: `/admin/docs/invoicing#ceges-vevok` |
| **Ajánlóprogram** (meghívó link, jutalom az első fizetéskor, visszaélés-védelem, visszatérítéskor visszavonás) | `Models/Referral`, `Models/ReferralCode`, `Services/ReferralService`, `Listeners/AttributeReferral`, `Listeners/RewardReferral`, `Listeners/ReverseReferralReward`, `Http/Controllers/ReferralController`, `Console/Commands/ReviewReferralsCommand`, `resources/views/monitoring/referrals/`, migrációk `referral_codes`, `referrals`, `config/monitoring.php` (`referral`) |
| **Forrás-mérés** (utm, ajánló, csatornánként regisztrálók és fizetők, Admin → Marketing) | `Models/SignupAttribution`, `Support/AttributionResolver`, `Http/Middleware/CaptureAttribution` (a `bootstrap/app.php`-ban), `Listeners/RecordSignupAttribution`, `Services/MarketingAttributionReport`, `Http/Controllers/Admin/AdminMarketingController`, `resources/views/admin/marketing/`, migráció `signup_attributions` |
| **Csak olvasható megosztó link + PDF** (dompdf) mintája | `Models/ReportShare`, `Policies/ReportSharePolicy`, `Http/Controllers/ReportShareController`, `SharedReportController`, `Services/ReportPdf`, migráció `report_shares`. A tartalma (`ReportData`, a riport-nézetek) monitoring-specifikus, a minta újrahasznosítható |
| **Önfelügyelet** (scheduler/worker életjel, queue-késés, `/health/...` végpont) mintája | `Services/SelfMonitor`, `Console/Commands/SelfCheckCommand`, `Jobs/SelfMonitoringHeartbeatJob`, `Notifications/SelfMonitoringAlertNotification`, `Http/Controllers/HealthController`, `Support/MonitoringQueues` (a queue neve átírandó) |
| **Docker és környezet** | `docker-compose.yml` (`HOST_PORT_*`), `start-docker.sh`, `.env.example`, `composer.json` / `composer.lock` (frissített Laravel, dompdf, `conflict`) |
| **Jogi tervezetek mintája** | `docs/legal-drafts/` (ÁSZF és adatkezelési tájékoztató; a monitoring-specifikus szöveget cseréld) |

## 3. Termékspecifikus, kiveszed (monitoring-domain)

Ami ezen a listán van, az a weboldal-/API-figyelésről szól. Új termékben törölni vagy átírni kell.

- **Modellek** (`app/Models`): `Monitor`, `MonitorGroup`, `MonitorAudit`, `MonitorAuditIssue`, `MonitorCheckResult`, `MonitorDailyStat`, `MonitorIncident`, `AlertChannel`, `StatusPage`, `StatusPageMonitor`. Policyk (`app/Policies`): `Monitor*`, `AlertChannelPolicy`, `StatusPagePolicy`. Factoryk (`database/factories`): `Monitor*`, `AlertChannelFactory`, `StatusPageFactory`.
- **Migrációk**: `monitors`, `monitor_groups`, `monitor_check_results`, `monitor_daily_stats`, `monitor_incidents`, `monitor_audits`, `monitor_audit_issues`, `alert_channels`, `monitor_alert_channel`, `status_pages`, `status_page_monitor`. (A `2026_12_07_*` sorozat.) A `database/migrations`-ben a base-táblák módosítását (pl. `billing_accounts` céges oszlopai) **tartsd meg**.
- **Ellenőrző motor**: `app/Services/Checks/`, `app/Services/Audit/`, `app/Services/Delivery/`, `Services/MonitoringAccountData` (a fióktörlés, az export és az admin törölt-fiók-ellenőrzés monitoring-része: a `AccountDeletionService`, `AccountExportService` és `AccountResidualDataService` hívja, az új termék saját adataival cseréld), `Services/Monitor*` (`MonitorCheckRunner`, `MonitorStateUpdater`, `MonitorExpiryTracker`, `MonitorPlanLimits`, `MonitorDashboardQuery`, `MonitorUptimeCalculator`), `DailyStatsAggregator`, `HealthScoreService`, `ResponseTimeSeries`, `StatusPageData`, `FreeAuditService`, `ReportData`.
- **SSRF-védelem és hálózati segédek** (csak akkor tartsd meg, ha az új termék is idegen címekre küld kérést): `Support/SafeHttpClient`, `SafeHttpResponse`, `PublicTargetGuard`, `PublicAddressChecker`, `TargetUrl`, `System*` osztályok, `Contracts/HostResolver`, `TcpConnector`, `TlsCertificateFetcher`, `DnsRecordLookup`, `Rules/PublicUrl`, `Rules/PublicHost`, `Exceptions/UnsafeTargetException`.
- **Jobok, események, listenerek, értesítések**: `Jobs/RunMonitor*`, `SendChannelAlertJob`, `Events/*` (`MonitorWentDown`, `MonitorRecovered`, `SslExpiringSoon`, `DomainExpiringSoon`), `Listeners/SendMonitorAlerts`, `CreateMonitorFromFreeAudit`, `Notifications/Monitor*`, `AlertChannel*`, `DomainExpiringSoonNotification`, `SslExpiringSoonNotification`, `MonthlyReportNotification`.
- **Parancsok** (`app/Console/Commands`): `Dispatch*Monitor*`, `AggregateDailyMonitorStatsCommand`, `EnforceMonitorPlanLimitsCommand`, `PruneMonitorResultsCommand`, `TelegramPollCommand`, `SendMonthlyReportsCommand`, `LoadTestCommand`. Az ütemezésük a `routes/console.php`-ban (a `monitors:*` blokkok) kerül ki.
- **Kontrollerek és kérések**: `MonitorController`, `MonitorGroupController`, `AlertChannelController`, `StatusPageController`, `PublicStatusPageController`, `PublicToolController`, `ReportController`, `BotController`, `SeoController`, `PartnerController` (a partneroldal általános lehet), `Requests/Monitor*`, `AlertChannelRequest`, `StatusPageRequest`. A route-ok: `routes/monitoring.php` (a `routes/web.php` végén töltődik be).
- **Nézetek és szövegek**: `resources/views/monitoring/`, `resources/views/components/monitoring/`, `resources/js/monitoring-form.js` (a `vite.config.js`-ben), `lang/*/monitoring.php`, `lang/*/monitoring_route_names.php`, a monitoring-szakaszok a `lang/*/pages.php`-ban (landing), `config/monitoring.php` (a `referral`, `telegram`, `outbound_ips` stb. blokkokból csak az általános marad).
- **Docs oldalak** (`/admin/docs`): `monitoring`, a `todo` monitoring-szakasza, és a monitoring-specifikus részek az `invoicing`/`payment` oldalakon.
- **Tesztek**: `tests/Feature/Monitoring/`, `tests/Support/Monitoring/`, `tests/Browser/MonitoringJourneyTest.php`. A forrás-mérés, az ajánlóprogram és a céges számlázás tesztjei maradnak.

## 4. A közös fájlok, amiket át kell írni

Ezek a base-fájlok tartalmaznak termékhez kötött részt; új terméknél kézzel kell átnézni:

| Fájl | Mit |
|---|---|
| `app/Enums/SubscriptionPlan.php` | A csomagok **korlátai** (monitorszám, gyakoriság, státuszoldal, megőrzés, csatornák, `hasAgencyFeatures`) a termékhez kötöttek: írd át a saját korlátaidra, a csomagnevek és az ár-logika maradhat |
| `config/stripe-products.php`, `config/services.php` | Csomag-azonosítók, árak (HUF), `stripe:sync-plan-prices` |
| `routes/web.php` | A `require __DIR__.'/monitoring.php'` sor (új termék route-fájlja) |
| `routes/console.php` | A `monitors:*` ütemezések; a `billing:reverify-vat` marad |
| `bootstrap/app.php` | A `CaptureAttribution` middleware (marad), a listener-felfedezés (`app/Listeners`) |
| `config/admin-docs.php`, `config/admin-nav.php` | A `monitoring` docs-oldal és a Marketing menü |
| `resources/views/welcome.blade.php`, `layouts/app.blade.php` | Landing és menü (monitoring-szövegek) |
| `resources/views/payment/choose.blade.php`, `components/monitoring/plan-features` | A csomagkártyák korlát-listája |
| `docker/mysql/init.sql`, `docker/nginx/default.conf`, `docker/certs` | Adatbázis és hostnév |
| `lang/*/pages.php`, `lang/*/route_names.php`, `lang/*/admin*.php`, `lang/*/billing.php` | Monitoring-szövegek; a `billing.php` céges szövegei maradnak |

## 5. Lépések a kivételhez

1. Új ág, majd a 3. szakasz listájának fájljai törlése (`git rm`). A tesztek ugyanígy.
2. A `routes/web.php` `require` sorát és a `routes/console.php` `monitors:*` blokkjait töröld, a `bootstrap/app.php` marad.
3. A `SubscriptionPlan` korlát-metódusait cseréld az új termékére, és igazítsd a `stripe-products.php`-t.
4. `php artisan migrate:fresh --seed` **csak a helyi adatbázison** (a `.env` `DB_DATABASE`-e a termék saját adatbázisa legyen, soha ne a monitoringé).
5. Írd meg az új termék kódját a szokásos mappákba, a route-jait pedig egy új `routes/<termek>.php`-ba (a `routes/web.php` végén töltsd be).
6. Frissítsd a `ROADMAP.md`-t (a monitoring-terv helyére), a `/admin/docs` oldalakat és a jogi tervezeteket.
7. `make stan`, a teljes tesztcsomag (`docker exec <slug>-php-container php -d memory_limit=2G vendor/bin/phpunit`) és a Dusk legyen zöld, mielőtt új funkciót kezdesz.

## 6. Ismert megkötések

- A `tests/Feature/Api/ProfileControllerTest::test_it_returns_the_own_profile` üres AWS-bucket env miatt bukik (S3 nélkül); az `.env`-ben a bucket beállítása megszünteti.
- A fordított adózás Billingo-kódja (`INVOICE_REVERSE_CHARGE_VAT_CODE`, alapból `EU`) és az ÁSZF üzleti ügyfeles pontja könyvelői/jogi jóváhagyásra vár: új termék indulása előtt erősítsd meg.
- A `monitoring` név több helyen a termékhez kötött (queue-név `checks`, tábla- és config-nevek): a kivételkor keress rá a `monitor` szóra (`grep -ril monitor app resources routes config lang tests`).
- Nincs profilkitöltési kapu (sem a weben, sem az API-n: `AccessGate::ProfileIncomplete`, `/api/v1/onboarding*`, `OnboardingStep` megszűnt). Ha egy új termék kötelező profilt kér, új kaput kell felvenni az `AccessGate` enumba és az `AccessGateService`-be.
- A Facebook- és az Apple-belépés alapból ki van kapcsolva (`LOGIN_FACEBOOK_ENABLED`, `LOGIN_APPLE_ENABLED`), a kód megmaradt; a `phpunit.xml` bekapcsolva futtatja a tesztjeiket.
- **Moderáció:** a user-user letiltás és bejelentés megszűnt (2026-12-10): nincs `UserBlock`, `/users/{user}/block|report`, `/account/blocked-users`, `/api/v1/users/*`. Megmaradt a felfüggesztés + fellebbezés váza (`UserReport`/`UserReportAppeal`, `UserSafetyService` suspend/restrict, `AdminReportController`, `AbuseSignalService`, `AppealController`): ezt az admin és a jel-egyezés használja; egy olyan új terméknél, ahol nincs felfüggesztés, egyben kivehető.
- **Havi riport kapcsoló és időzóna:** `users.monthly_report_enabled` (profil oldal) és `config('monitoring.timezone')` / `App\Support\LocalTime` (a megjelenített időpontok időzónája; az adatbázis és az app UTC marad). Új terméknél a `MONITORING_TIMEZONE` env átnevezendő vagy a kapcsoló kivehető.

## 7. A mobil API és az FCM sorsa (döntés: egyelőre marad)

A monitoring-termék webes, a mobil API-t (JWT + refresh token, App Check, push-token, `/api/v1/*`) egyelőre **nem használja**, de nem vettük ki: egy későbbi termék (vagy mobilapp) alapja lehet, és a tesztek lefedik. Amit érdemes tudni:

- **Mit érint, ha kiveszed:** `routes/api.php`, `app/Http/Controllers/Api/*`, `app/Http/Resources/*`, `Services/JwtService`, `Models/RefreshToken`, `Services/AppCheck/*`, `Contracts/AppCheckVerifier`, `Services/PushNotificationService`, `Http/Controllers/Api/DevicePushTokenController`, a `config/mobile.php`, a JWT-beállítások (`config/auth.php`) és a Firebase-beállítások (`config/services.php`), az `.well-known/apple-app-site-association` és `assetlinks.json` végpontok, valamint a hozzájuk tartozó `tests/Feature/Api`, `Adversarial` tesztek és az admin docs `api` oldala.
- **Mi marad akkor is:** a webes belépés, a fióktörlés (a `RefreshToken` törlése az `AccountDeletionService`-ben), az `AccessGateService` (a webes middleware-ek is használják).
- **Mikor érdemes kivenni:** ha a termék végleg csak webes, és az API-felület fenntartási költsége (tesztek, docs, App Check/Firebase titkok) zavar. Addig az `MOBILE_APP_CHECK_MODE=off` és a `FIREBASE_CREDENTIALS` üresen hagyva nem okoz működési terhet.

