<?php

use App\Models\AbuseBlocklistEntry;
use App\Models\LoggedEvent;
use App\Models\RefreshToken;
use App\Models\ReportedError;
use App\Models\StripeWebhookEvent;
use App\Support\DataCenter;
use App\Support\ErrorReporting\SummaryWindow;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Több régiónál (lásd config/region-guard.php, APP_PRIMARY_REGION) minden
// datacenter futtatja a schedulert, de az onOneServer() zár régiónként külön
// Redisben él - a megosztott MySQL-t / globális DynamoDB táblákat érintő, vagy
// e-mailt/GitHub issue-t küldő feladatok ezért csak a primary régióban futnak
// ($primaryOnly). A régiónkénti tárakat (helyi Redis,
// régiónkénti DynamoDB táblák, helyi storage naplók) takarító feladatok
// minden régióban futnak. Single-region (üres APP_REGION) esetén minden fut.
$primaryOnly = fn (): bool => DataCenter::isPrimary();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Az SQL/cache admin napló (App\Http\Middleware\TrackSqlCacheRequestLifecycle)
// a storage/sql-cache-admin-log/ alá írt JSON kérés-naplóit a
// sql-cache-admin-log:prune-logs parancs takarítja
// (config('sql-cache-admin-log.retention_days')).
// A tényleges ütemezéshez a szerveren futnia kell a Laravel scheduler
// cron belépési pontjának (`* * * * * php artisan schedule:run`).
// A helyi storage naplók takarítása: minden régióban. onOneServer(): az SQL/
// cache profiler csak nem-production környezetben ír (lásd config/sql-cache-
// admin-log.php), ahol egyetlen app konténer fut, így a zár csak a dupla
// futást akadályozza meg; több konténeres nem-prod környezetben a közös
// storage-ot (vagy konténerenkénti futtatást) kell megoldani.
Schedule::command('sql-cache-admin-log:prune-logs')->daily()->onOneServer();

// A DynamoDB admin napló (App\Http\Middleware\TrackDynamoDbRequestLifecycle,
// App\Support\DynamoDbAdminLog\*) sem takarít magától - lásd
// App\Console\Commands\PruneDynamoDbAdminLogsCommand.
// A helyi storage naplók takarítása: minden régióban.
// onOneServer(): ugyanaz a megfontolás, mint az SQL/cache napló takarításánál.
Schedule::command('dynamodb-admin-log:prune-logs')->daily()->onOneServer();

// A lejárt API refresh-token családok (családonként egy sor, a forgatás
// UPDATE) - lásd App\Models\RefreshToken::prunable().
// A hosszan felfüggesztett userek előfizetésének lemondása - lásd
// App\Console\Commands\CancelLongSuspendedSubscriptionsCommand.
// Csak a primary régióban (megosztott MySQL (users) + Stripe).
Schedule::command('suspensions:cancel-subscriptions')
    ->when($primaryOnly)->daily()->onOneServer();

// A soha nem aktivált fiókok törlése 3 nap után (config/auth.php
// 'verification.delete_unverified_after_days') - lásd App\Console\Commands\
// DeleteUnverifiedAccountsCommand.
// Csak a primary régióban (megosztott MySQL (users)).
Schedule::command('users:delete-unverified')
    ->when($primaryOnly)
    ->daily()
    ->withoutOverlapping()
    ->onOneServer();

// A ReportedError/LoggedEvent a régi lezárt hibasorokat törli (config('error-reporter.prune_after_days')).
// Csak a primary régióban (megosztott MySQL táblák (refresh_tokens, abuse_blocklist, hibabejelentő, stripe_webhook_events)).
Schedule::command('model:prune', ['--model' => [RefreshToken::class, AbuseBlocklistEntry::class, ReportedError::class, LoggedEvent::class, StripeWebhookEvent::class]])
    ->when($primaryOnly)->daily()->onOneServer();

// A sikertelen queue jobok (failed_jobs, MySQL) 30 nap után törlődnek: a
// QUEUE_FAILED_DRIVER alapértéke database-uuids, így élesben is ide kerülnek
// (akkor is, ha a queue maga SQS/Redis), és a payloadjuk a job paramétereit
// (pl. push-üzenet szövege) is tartalmazza. 30 nap elég a kivizsgálásra és
// egy queue:retry-ra.
// Csak a primary régióban (megosztott MySQL (failed_jobs)).
Schedule::command('queue:prune-failed', ['--hours' => 720])
    ->when($primaryOnly)
    ->daily()
    ->onOneServer();

// A lejárt jelszó-visszaállító tokenek (password_reset_tokens: e-mail-cím +
// token-hash) - a Laravel nem törli őket magától, csak ugyanarra a címre
// kért új token írja felül a sort.
// Csak a primary régióban (megosztott MySQL (password_reset_tokens)).
Schedule::command('auth:clear-resets')
    ->when($primaryOnly)
    ->hourly()
    ->onOneServer();

// A lejárt GDPR adatexport fájlok (S3, `account-exports/` prefix) és sorok törlése - lásd
// App\Console\Commands\PruneAccountExportsCommand. A fájl a kérést kiszolgáló régió
// diszkjén él, ezért minden régióban fut, és a parancs csak a saját régió sorait törli.
Schedule::command('account-exports:prune')
    ->daily()
    ->withoutOverlapping()
    ->onOneServer();

// A RecordHybridAuditLogJob által Redisben pufferelt audit eseményeket
// írja ki batch-elve S3-ra (lásd App\Console\Commands\FlushAuditLogsToS3Command
// és App\Jobs\RecordHybridAuditLogJob docblockja) - 5 percenként, hogy az
// archívum ne maradjon el sokáig, miközben az eseményenkénti (rengeteg apró
// fájlt eredményező) írás helyett napi legfeljebb néhány száz S3 objektum
// keletkezzen. withoutOverlapping()+onOneServer(): ha egy futtatás elhúzódik
// (nagy puffer), vagy több app szerver is futtatja az ütemezőt, ne fusson
// párhuzamosan kétszer ugyanaz a flush.
// A helyi Redis audit-puffer kiírása: minden régióban.
Schedule::command('audit-logs:flush-s3')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Az S3 audit-archívum konfigurált megőrzési időnél régebbi napi
// partícióit törli (lásd App\Console\Commands\PruneAuditLogsS3Command és
// config/audit.php) - amíg a `audit.s3_retention_days` nincs beállítva, ez
// no-op, semmit nem töröl. Napi futás elég (a partíciók napi granularitásúak),
// withoutOverlapping()+onOneServer() ugyanazért, mint a flush-s3-nál.
// Csak a primary régióban (a megosztott (primary) S3 audit-archívum).
Schedule::command('audit-logs:prune-s3')
    ->when($primaryOnly)
    ->daily()
    ->withoutOverlapping()
    ->onOneServer();

// Egyezteti a sikeres Stripe-fizetéseket a helyi számla-állapottal, ELŐSZÖR
// automatikusan megpróbálja javítani, és csak azt riasztja emailben, ami
// eztán is fennáll (lásd App\Services\InvoiceReconciliationService és
// App\Console\Commands\ReconcileInvoicesCommand docblockja - a
// StripeWebhookController szándékosan minden saját hibáját elnyeli, hogy ne
// generáljon felesleges Stripe-retry-t, ez viszont azt jelenti, hogy egy
// sikeres fizetéshez tartozó számla kiállítása csendben, véglegesen
// elmaradhat, amíg ez a parancs meg nem találja). Napi futás elég - a
// beépített ellenőrzések (2 órás/48 órás ablak) úgyis csak a nem-túl-friss
// elmaradásokat jelzik. runInBackground(): a parancs az automatikus javítás
// után akár percekig is várakozhat (lásd ReconcileInvoicesCommand::
// waitForFixesToSettle()), ez alatt nem szabad blokkolnia a scheduler
// ugyanazon percére eső többi ütemezett feladatát.
// Csak a primary régióban (megosztott MySQL + Stripe, e-mail riasztás).
Schedule::command('invoices:reconcile')
    ->when($primaryOnly)
    ->daily()
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Havi AI (Claude) token-keret ellenőrzés - lásd App\Console\Commands\
// CheckAiTokenUsageBudgetCommand és config/ai-usage.php. Naponta elég (a
// parancs saját maga véd a havonta egynél többszöri riasztás ellen), a
// napi digest (lásd lent) UTÁN fut, hogy ha mindkettő riasztana, ne
// egyszerre két emailt kapjon az admin ugyanabban a percben.
// Csak a primary régióban (megosztott MySQL, e-mail riasztás).
Schedule::command('ai-usage:check-budget')
    ->when($primaryOnly)
    ->dailyAt('08:05')
    ->withoutOverlapping()
    ->onOneServer();

// A hibabejelentő összefoglaló e-mailjei (új hibák, új feliratkozások; az
// intervallum a config('error-reporter.summary_interval_minutes'), alapból 10 perc,
// a parancsok ablakát a SummaryWindow watermarkja adja) - csak ha az ERROR_REPORTER_COMMANDS_ENABLED be van
// kapcsolva (config/error-reporter.php).
if (config('error-reporter.commands_enabled')) {
    // Csak a primary régióban (megosztott MySQL, összefoglaló e-mail).
    Schedule::command('error-reporter:send-summary')
        ->when($primaryOnly)->cron(SummaryWindow::cron())->withoutOverlapping()->onOneServer();
    // Csak a primary régióban (megosztott MySQL, összefoglaló e-mail).
    Schedule::command('error-reporter:send-sub-summary')
        ->when($primaryOnly)->cron(SummaryWindow::cron())->withoutOverlapping()->onOneServer();
}

// 5 percenként jelzi a booker-commands repo Claude auto-fix workflow-jának
// (repository_dispatch) az OPEN, még nem dispatchelt hibabejelentő (reported_errors)
// hibákat - lásd App\Services\ErrorDispatchService és booker-commands/
// .github/workflows/auto-fix-reported-error.yml. withoutOverlapping()+
// onOneServer(): ugyanaz az indoklás, mint az audit-logs:flush-s3-nál.
// Csak a primary régióban (megosztott MySQL (reported_errors) + GitHub).
Schedule::command('errors:dispatch-to-github')
    ->when($primaryOnly)
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Napi üzemeltetési összefoglaló (App\Console\Commands\SendOpsDigestCommand)
// - MAIL_ERROR_ADDRESSES nélkül no-op. 08:00-kor fut, hogy a nap eleji
// átnézéshez időben megérkezzen.
// Csak a primary régióban (megosztott MySQL, összefoglaló e-mail).
Schedule::command('ops:daily-digest')
    ->when($primaryOnly)
    ->dailyAt('08:00')
    ->withoutOverlapping()
    ->onOneServer();

// Napi statisztika-pillanatkép (regisztráció, bejelentkezés, fizetés
// pénznemenként, match, fiók-törlés) mentése a daily_stats táblába -
// lásd App\Services\DailyStatsService és App\Console\Commands\
// CollectDailyStatsCommand. Az előző napot dolgozza fel, ugyanúgy, mint
// az invoices:*-summary parancsok.
// Csak a primary régióban (megosztott MySQL (daily_stats)).
Schedule::command('stats:collect-daily')
    ->when($primaryOnly)
    ->dailyAt('08:15')
    ->withoutOverlapping()
    ->onOneServer();

// Napi/heti/havi számla-összesítő a könyvelőnek (App\Services\
// InvoiceSummaryService, App\Console\Commands\Send{Daily,Weekly,Monthly}
// InvoiceSummaryCommand) - mindhárom a már teljesen lezárt (előző) időszakot
// összesíti, hogy ne maradjon ki belőle egy még aznap kiállítható számla.
// ACCOUNTANT_ADDRESSES nélkül mindhárom no-op. Az időpontok (08:30, 08:45,
// 09:00) budapesti helyi idők (config/invoicing.php 'timezone'), hogy a
// lezárt időszak és az indulás ugyanazon időzóna szerint essen egybe.
// Csak a primary régióban (megosztott MySQL, e-mail a könyvelőnek).
Schedule::command('invoices:daily-summary')
    ->when($primaryOnly)
    ->dailyAt('08:30')
    ->timezone(config('invoicing.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

// Csak a primary régióban (megosztott MySQL, e-mail a könyvelőnek).
Schedule::command('invoices:weekly-summary')
    ->when($primaryOnly)
    ->weeklyOn(1, '08:45')
    ->timezone(config('invoicing.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

// Csak a primary régióban (megosztott MySQL, e-mail a könyvelőnek).
Schedule::command('invoices:monthly-summary')
    ->when($primaryOnly)
    ->monthlyOn(1, '09:00')
    ->timezone(config('invoicing.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

// Az admin "Lejáratok" oldal automatikus tételeinek (TLS-tanúsítványok)
// frissítése és a 14/7 nappal lejárat előtti emlékeztetők - lásd
// App\Console\Commands\CheckExpirationsCommand és config/expirations.php.
// Csak a primary régióban (megosztott MySQL, e-mail emlékeztető).
Schedule::command('expirations:check')
    ->when($primaryOnly)
    ->dailyAt('07:00')
    ->withoutOverlapping()
    ->onOneServer();

// --- Monitoring termék ---
// A termék parancsai az app/Console/Commands alatt élnek (monitors:*, billing:*, referrals:*).

// Percenként az esedékes monitorok ellenőrzése a "checks" queue-ra (lásd
// DispatchDueMonitorChecksCommand). A MySQL-t írja, ezért csak a primary
// régióban; az onOneServer() a több scheduler-példány dupla futását zárja ki.
Schedule::command('monitors:dispatch-due')
    ->when($primaryOnly)
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

// Az előző nap nyers méréseinek napi aggregátuma (uptime %, átlag és p95
// válaszidő) - lásd AggregateDailyMonitorStatsCommand. Hajnalban, a törlés
// (lent) ELŐTT fut, hogy a nyers adat törlése előtt az aggregátum meglegyen.
Schedule::command('monitors:aggregate-daily')
    ->when($primaryOnly)
    ->dailyAt('00:20')
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// A csomag szerinti megőrzésnél régebbi nyers mérések és az elavult napi
// aggregátumok törlése - lásd PruneMonitorResultsCommand.
Schedule::command('monitors:prune-results')
    ->when($primaryOnly)
    ->dailyAt('03:30')
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Naponta a lejárt audit-ciklusú monitorok weboldal-auditja a checks queue-ra - lásd
// DispatchDueMonitorAuditsCommand (a csomag szerinti gyakoriság a config-ban).
Schedule::command('monitors:audit-due')
    ->when($primaryOnly)
    ->dailyAt('02:15')
    ->withoutOverlapping()
    ->onOneServer();

// A Telegram riasztási csatornák összekötése a bothoz küldött /start <kód> üzenetekkel (csak ha a
// bot token be van állítva) - lásd TelegramPollCommand.
Schedule::command('monitors:telegram-poll')
    ->when(fn (): bool => $primaryOnly() && filled(config('monitoring.telegram.bot_token')))
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

// Óránként a csomag monitor-korlátján túli monitorok szüneteltetése (és csomagváltás után az
// újraindítás) - lásd EnforceMonitorPlanLimitsCommand.
Schedule::command('monitors:enforce-plan-limits')
    ->when($primaryOnly)
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();

// Minden hónap elsején az előző havi riport összefoglalója az ügynökségi csomagok tulajdonosainak - lásd
// SendMonthlyReportsCommand. Az ütemezés és a hónaphatárok a globális időzónán maradnak (nem a felhasználók profil-időzónáján).
Schedule::command('monitors:send-monthly-reports')
    ->when($primaryOnly)
    ->monthlyOn(1, '06:00')
    ->timezone((string) config('monitoring.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

// Percenként a monitoring saját életjele (scheduler-jelzés, worker életjel-job, queue-késés, riasztás) -
// lásd SelfCheckCommand. A külső figyelő szolgáltatás a /health/monitoring végpontot nézi.
Schedule::command('monitors:self-check')
    ->when($primaryOnly)
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

// Naponta a VIES-sel megerősített EU-s közösségi adószámok időszakos újraellenőrzése (a fordított adózás
// megszűnik, ha az adószám érvénytelenné vált) - lásd ReverifyVatNumbersCommand.
Schedule::command('billing:reverify-vat')
    ->when($primaryOnly)
    ->dailyAt('04:10')
    ->withoutOverlapping()
    ->onOneServer();
