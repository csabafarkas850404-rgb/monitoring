<?php

namespace App\Providers;

use App\Contracts\ErrorRepository;
use App\Contracts\LogRepository;
use App\Contracts\SubscriptionRepository;
use App\Repositories\EloquentErrorRepository;
use App\Repositories\EloquentLogRepository;
use App\Repositories\EloquentSubscriptionRepository;
use App\Support\ErrorReporting\ExceptionRecorder;
use App\Support\ErrorReporting\ThrottledLogRepository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * A hibabejelentő (reported_errors, error_subscriptions, logged_events)
 * bekötése: a repository-k, a kivétel-rögzítő és a handler reportable()
 * callbackje. A route-ok, a nézetek és a parancsok a standard helyükön
 * vannak (routes/web.php, resources/views, app/Console/Commands).
 */
class ErrorReportingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ErrorRepository::class, EloquentErrorRepository::class);
        $this->app->bind(SubscriptionRepository::class, EloquentSubscriptionRepository::class);
        $this->app->bind(LogRepository::class, EloquentLogRepository::class);
        $this->app->scoped(ExceptionRecorder::class);

        // A naplósor-írása (logged_events) elé egy hibaaláírásonkénti fék -
        // egy incidens alatt az azonos hibák sokasága különben ugyanazt a
        // MySQL-sort UPDATE-elné, lásd App\Support\ErrorReporting\SignatureWriteThrottle.
        $this->app->extend(LogRepository::class, fn (LogRepository $repository, $app) => $app->make(ThrottledLogRepository::class, ['repository' => $repository]));
    }

    public function boot(): void
    {
        $this->registerExceptionRecording();
        $this->registerJobRetryTracking();
    }

    /**
     * A queue worker a JobExceptionOccurred eseményt a kivétel jelentése ELŐTT
     * küldi, és ekkor már eldőlt, hogy a job elbukott-e véglegesen vagy
     * visszakerül a sorba - a rögzítő ebből tudja, hogy az átmeneti (még
     * újrapróbálandó) kivételt ne rögzítse, lásd ExceptionRecorder.
     */
    protected function registerJobRetryTracking(): void
    {
        Event::listen(JobExceptionOccurred::class, function (JobExceptionOccurred $event): void {
            // Nem dobhat kivételt: egy hiba itt magát a queue workert (és a job
            // eredeti hibájának jelentését) buktatná el.
            try {
                $this->app->make(ExceptionRecorder::class)->noteJobException(
                    $event->exception,
                    ! $event->job->hasFailed(),
                    $event->job->attempts(),
                );
            } catch (Throwable) {
            }
        });
    }

    /**
     * Minden jelentett kivétel a reported_errors táblába kerül, bárhol
     * keletkezik (web és API kérés, a web csoport korai middleware-jei,
     * queue job, artisan parancs) - lásd ExceptionRecorder. A callback nem
     * ad vissza értéket, így a handler alapértelmezett naplózása (log
     * csatornák) változatlanul lefut utána. Az 'enabled' kapcsolót
     * kivételenként olvassa, nem regisztráláskor, hogy futás közben (pl.
     * tesztben) is kikapcsolható legyen.
     */
    protected function registerExceptionRecording(): void
    {
        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if (! method_exists($handler, 'reportable')) {
                return;
            }

            $handler->reportable(function (Throwable $exception): void {
                if (config('error-reporter.enabled', true)) {
                    $this->app->make(ExceptionRecorder::class)->record($exception);
                }
            });
        });
    }
}
