<?php

namespace App\Providers;

use App\Support\ExternalApiLog\ExternalApiLog;
use App\Support\ExternalApiLog\ExternalApiLogStorage;
use App\Support\ExternalApiLog\ExternalApiRequestContext;
use App\Support\ExternalApiLog\ExternalApiRequestLogContext;
use App\Support\ExternalApiLog\LoggingStripeHttpClient;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Stripe\ApiRequestor;
use Stripe\HttpClient\CurlClient;

/**
 * A külső API (Stripe/Billingo) admin napló bekötése - lásd
 * App\Support\ExternalApiLog\ExternalApiLog::isEnabled() arról, mikor
 * aktív (élesben is; teszt-futásokban nem).
 *
 * Három forgalom-forrást fed le:
 * 1. HTTP kérés közben történő kimenő hívások (pl. admin visszatérítés
 *    indítása) és a bejövő Stripe webhook - az
 *    App\Http\Middleware\TrackExternalApiRequestLifecycle perzisztálja a
 *    request végén (bootstrap/app.php).
 * 2. Queue jobban történő kimenő hívások (a Billingo-hívások szinte
 *    KIZÁRÓLAG jobokból mennek, lásd CreateInvoiceJob stb.) - ITT, a
 *    JobProcessed/JobExceptionOccurred/JobFailed eseményekkel perzisztáljuk,
 *    mert ezekhez nincs HTTP request lifecycle. A hibás kísérletek is
 *    kellenek (a Billingo-job újrapróbálkozik), nem csak a végleges
 *    kudarc.
 * 3. Artisan parancsokban történő hívások (pl. az ütemezett
 *    invoices:reconcile) - a CommandFinished eseménnyel.
 *
 * A bejövő Stripe webhook naplózása NEM itt, hanem a middleware-ben
 * történik (az a forgalom nem egy SDK-hívás eredménye, hanem maga a
 * beérkező request).
 */
class ExternalApiLogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(ExternalApiRequestContext::class);

        // A App\Support\DynamoDbAdminLog\DynamoDbLogStorage bindingjának
        // mintája - egyetlen konkrét osztály, nincs driver-választás.
        $this->app->singleton(ExternalApiLogStorage::class);
    }

    public function boot(): void
    {
        if (! ExternalApiLog::isEnabled()) {
            return;
        }

        // Stripe SDK-szintű dekorálás - lásd LoggingStripeHttpClient
        // docblockja arról, miért NEM kap konstruktorban kontextust.
        ApiRequestor::setHttpClient(new LoggingStripeHttpClient(CurlClient::instance()));

        Queue::after(function (JobProcessed $event) {
            $this->persistContext('JOB', $event->job->resolveName());
        });

        Event::listen(JobExceptionOccurred::class, function (JobExceptionOccurred $event) {
            $this->persistContext('JOB', $event->job->resolveName());
        });

        Queue::failing(function (JobFailed $event) {
            $this->persistContext('JOB', $event->job->resolveName());
        });

        Event::listen(CommandFinished::class, function (CommandFinished $event) {
            $this->persistContext('CLI', $event->command ?? 'artisan');
        });
    }

    /**
     * A flush() miatt ugyanaz a hívás sosem íródik ki kétszer (pl. egy job
     * utolsó kísérletén a JobExceptionOccurred és a JobFailed is lefut).
     */
    private function persistContext(string $method, string $uri): void
    {
        $entries = $this->app->make(ExternalApiRequestContext::class)->flush();

        if (empty($entries)) {
            return;
        }

        $this->app->make(ExternalApiLogStorage::class)->saveOrReport(new ExternalApiRequestLogContext(
            traceId: (string) Str::uuid(),
            method: $method,
            uri: $uri,
            actionName: null,
            startTime: $entries[0]->timestamp,
            durationMs: array_sum(array_map(fn ($entry) => $entry->timeMs, $entries)),
            entries: $entries,
        ));
    }
}
