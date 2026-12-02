<?php

namespace Tests\Feature\AuditLog;

use App\Jobs\RecordHybridAuditLogJob;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithConsoleEvents;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * App\Support\AuditContext: minden audit-bejegyzés tudja, honnan jött
 * (route / parancs / job), melyik kéréshez tartozik (trace id), és egy
 * queue jobban történt változásnál is az indító kérés aktorát, IP-jét és
 * böngészőjét rögzíti.
 */
class AuditContextTest extends TestCase
{
    // Tesztben a Laravel alapból nem küld CommandStarting eseményt.
    use RefreshDatabase, WithConsoleEvents;

    public function test_an_audit_from_a_web_request_records_the_route_the_browser_and_a_trace_id(): void
    {
        $user = User::factory()->create();
        $user->setVerifiedPhone('+36301234567');
        $user->save();
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->actingAs($user)
            ->withHeader('User-Agent', 'AuditTest/1.0')
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('account.phone.destroy'));

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'updated'
            && $job->auditableType === User::class
            && $job->userId === $user->id
            && $job->context['source'] === 'web:account.phone.destroy'
            && $job->context['user_agent'] === 'AuditTest/1.0'
            && $job->context['impersonator_id'] === null
            && Str::isUuid($job->context['trace_id']));
    }

    /**
     * A worker folyamatban nincs bejelentkezett user és valódi kérés - a
     * jobban történt változás auditja mégis az indító kérés adatait kapja.
     */
    public function test_an_audit_from_a_queued_job_records_the_actor_and_device_of_the_dispatching_request(): void
    {
        $user = User::factory()->create();
        Route::middleware(['web', 'auth'])->post('/_audit-context-test', fn () => RenameUserForAuditTestJob::dispatch(auth()->id()))
            ->name('audit-context-test');
        config(['queue.default' => 'database']);
        $this->actingAs($user)
            ->withHeader('User-Agent', 'AuditTest/1.0')
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->post('/_audit-context-test');
        $this->app['auth']->forgetGuards();

        $this->artisan('queue:work', ['--once' => true])->assertSuccessful();

        $auditJob = $this->queuedAuditJobs()->sole(fn (RecordHybridAuditLogJob $job): bool => $job->auditableType === User::class);
        $this->assertSame('updated', $auditJob->event);
        $this->assertSame($user->id, $auditJob->userId);
        $this->assertSame('203.0.113.9', $auditJob->ipAddress);
        $this->assertSame('AuditTest/1.0', $auditJob->context['user_agent']);
        $this->assertSame('queue:'.RenameUserForAuditTestJob::class, $auditJob->context['source']);
        $this->assertTrue(Str::isUuid($auditJob->context['trace_id']));
    }

    public function test_an_audit_from_an_artisan_command_records_the_command_without_a_fake_ip(): void
    {
        $user = User::factory()->create();
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->artisan('admin:set-role', ['email' => $user->email, 'role' => 3])->assertSuccessful();

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'updated'
            && $job->auditableId === (string) $user->id
            && $job->userId === null
            && $job->ipAddress === null
            && $job->context['source'] === 'console:admin:set-role');
    }

    /**
     * @return Collection<int, RecordHybridAuditLogJob>
     */
    private function queuedAuditJobs(): Collection
    {
        return DB::table('jobs')
            ->where('queue', 'audit-logs')
            ->pluck('payload')
            ->map(fn (string $payload): RecordHybridAuditLogJob => unserialize(json_decode($payload, true)['data']['command']));
    }
}

/**
 * Egy auditált modellt (User) módosító queue job - csak ehhez a teszthez.
 */
class RenameUserForAuditTestJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(public readonly int $userId) {}

    public function handle(): void
    {
        User::findOrFail($this->userId)->update(['name' => 'Queued Name']);
    }
}
