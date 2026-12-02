<?php

namespace Tests\Feature;

use App\Providers\ExternalApiLogServiceProvider;
use App\Support\ExternalApiLog\ExternalApiLogEntry;
use App\Support\ExternalApiLog\ExternalApiLogStorage;
use App\Support\ExternalApiLog\ExternalApiRequestContext;
use App\Support\ExternalApiLog\LoggingStripeHttpClient;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use RuntimeException;
use Stripe\ApiRequestor;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

/**
 * A külső API naplózás (Stripe-kliens dekorálása, job- és parancs-
 * kontextusok mentése) minden környezetben él, a teszt-futásokat kivéve.
 */
class ExternalApiLogServiceProviderTest extends TestCase
{
    private mixed $originalStripeHttpClient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalStripeHttpClient = $this->stripeHttpClient();
    }

    /**
     * A Stripe SDK HTTP-kliense statikus, a teljes PHP-processzre érvényes -
     * a többi teszt ne kapja meg az itt beállítottat.
     */
    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient($this->originalStripeHttpClient);
        // A tábla neve a környezettől függ (lásd UsesTestScopedTable): a
        // törlés a teszt-táblára kell, ne az éles/dev névre.
        $this->app['env'] = 'testing';
        (new ExternalApiLogStorage)->clear();

        parent::tearDown();
    }

    private function stripeHttpClient(): mixed
    {
        return (new ReflectionProperty(ApiRequestor::class, '_httpClient'))->getValue();
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool}>
     */
    public static function environments(): array
    {
        return [
            'production' => ['production', true, true],
            'testing' => ['testing', true, false],
            'dusk' => ['dusk.local', true, false],
            'local' => ['local', true, true],
            'staging' => ['staging', true, true],
            'staging, switched off' => ['staging', false, false],
        ];
    }

    #[DataProvider('environments')]
    public function test_stripe_traffic_is_logged_everywhere_except_tests_and_when_switched_off(string $environment, bool $enabled, bool $expectsLogging): void
    {
        ApiRequestor::setHttpClient(null);
        config(['external-api-log.enabled' => $enabled]);
        $this->app['env'] = $environment;

        (new ExternalApiLogServiceProvider($this->app))->boot();

        $this->assertSame($expectsLogging, $this->stripeHttpClient() instanceof LoggingStripeHttpClient);
    }

    /**
     * A listenerek bekötésére a naplózás nem teszt-környezetben aktív; utána
     * visszaállítjuk a 'testing'-et, hogy a mentés a "_test" táblára menjen
     * (lásd UsesTestScopedTable), ne az éles/dev táblára.
     */
    private function bootLogging(): void
    {
        $this->app['env'] = 'production';

        (new ExternalApiLogServiceProvider($this->app))->boot();

        $this->app['env'] = 'testing';
    }

    private function addCall(): void
    {
        app(ExternalApiRequestContext::class)->addEntry(new ExternalApiLogEntry(
            service: 'billingo',
            direction: 'outgoing',
            method: 'POST',
            url: 'https://api.billingo.hu/v3/documents',
            requestHeaders: [],
            requestBody: null,
            responseStatus: 200,
            responseHeaders: [],
            responseBody: null,
            timeMs: 80.0,
            timestamp: microtime(true),
        ));
    }

    private function job(): Job
    {
        return Mockery::mock(Job::class, ['resolveName' => 'App\\Jobs\\CreateInvoiceJob']);
    }

    /**
     * @return list<array{method: string, uri: string}>
     */
    private function savedLogs(): array
    {
        return array_map(
            fn ($summary) => ['method' => $summary->method, 'uri' => $summary->uri],
            (new ExternalApiLogStorage)->paginate(50)['items'],
        );
    }

    public function test_the_calls_of_a_processed_job_are_saved_under_the_job_name(): void
    {
        $this->bootLogging();
        $this->addCall();

        event(new JobProcessed('redis', $this->job()));

        $this->assertSame([['method' => 'JOB', 'uri' => 'App\\Jobs\\CreateInvoiceJob']], $this->savedLogs());
    }

    public function test_a_failed_attempt_is_saved_and_the_final_failure_does_not_save_it_again(): void
    {
        $this->bootLogging();
        $this->addCall();
        $exception = new RuntimeException('Billingo is down');

        event(new JobExceptionOccurred('redis', $this->job(), $exception));
        event(new JobFailed('redis', $this->job(), $exception));

        $this->assertCount(1, $this->savedLogs());
    }

    public function test_the_calls_of_an_artisan_command_are_saved_under_the_command_name(): void
    {
        $this->bootLogging();
        $this->addCall();

        event(new CommandFinished('invoices:reconcile', new ArrayInput([]), new NullOutput, 0));

        $this->assertSame([['method' => 'CLI', 'uri' => 'invoices:reconcile']], $this->savedLogs());
    }

    public function test_a_job_without_external_calls_saves_nothing(): void
    {
        $this->bootLogging();

        event(new JobProcessed('redis', $this->job()));

        $this->assertSame([], $this->savedLogs());
    }
}
