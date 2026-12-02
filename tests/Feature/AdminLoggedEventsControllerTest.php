<?php

namespace Tests\Feature;

use App\Enums\ErrorStatus;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\LoggedEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * A "db" log csatorna (config/logging.php, LOG_STACK=single,db) a
 * DatabaseLogHandler-én keresztül a warning+
 * szintű Log::*() hívásokat a logged_events táblába írja - ugyanabba az
 * admin felületbe, mint a reported_errors. Lásd
 * App\Support\ErrorReporting\DatabaseLoggerFactory docblockja.
 */
class AdminLoggedEventsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/error-reporter/logs')->assertRedirect(route('login'));
    }

    public function test_a_non_admin_user_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/admin/error-reporter/logs')->assertForbidden();
    }

    public function test_a_warning_level_log_call_is_persisted_and_visible_to_an_admin(): void
    {
        Log::warning('Teszt figyelmeztetés', ['probe' => true]);

        $this->assertDatabaseCount('logged_events', 1);
        $event = LoggedEvent::sole();
        $this->assertSame('warning', $event->level);
        $this->assertSame(1, $event->occurrences);
        $this->assertSame(ErrorStatus::Open, $event->status);

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/error-reporter/logs')
            ->assertOk()
            ->assertSee('Teszt figyelmeztetés');

        // A context JSON-ját a show.blade.php szándékosan escape-elve írja ki
        // ({{ }}, nem {!! !!}) - a context tetszőleges, akár támadó által
        // befolyásolt szöveget is tartalmazhat (pl. egy Log::warning()
        // context-jébe kerülő user-agent/query param), ezért itt a HTML-
        // escape-elt alakot ellenőrizzük, nem a nyers JSON-t.
        $this->actingAs($admin)->get("/admin/error-reporter/logs/{$event->id}")
            ->assertOk()
            ->assertSee('Teszt figyelmeztetés')
            ->assertSee('probe')
            ->assertSee('&quot;probe&quot;: true', false);
    }

    public function test_a_debug_level_log_call_is_not_persisted(): void
    {
        Log::debug('Ezt nem szabad eltárolni');

        $this->assertDatabaseCount('logged_events', 0);
    }

    /**
     * A dedup a signature-ön (szint+channel+üzenet+HÍVÁSI HELY, azaz
     * file:line) alapul - lásd LogEventData::fromMonologRecord() docblockja -
     * ugyanúgy, ahogy a reported_errors is exception-osztály+file+line
     * alapján dedupol. Ezért itt szándékosan UGYANAZT a sort hívjuk
     * ismételten (egy ciklusban), nem három külön Log::warning() hívást -
     * utóbbi három KÜLÖNBÖZŐ signature-t adna (más file:line), tehát nem
     * dedupolna, még azonos üzenetszöveg mellett sem.
     */
    public function test_repeated_calls_from_the_same_call_site_increment_occurrences_instead_of_duplicating(): void
    {
        for ($i = 0; $i < 3; $i++) {
            Log::warning('Ismétlődő figyelmeztetés');
        }

        $this->assertDatabaseCount('logged_events', 1);
        $this->assertSame(3, LoggedEvent::sole()->occurrences);
    }

    public function test_an_exception_reported_via_the_default_handler_is_captured_with_its_context(): void
    {
        report(new \RuntimeException('Teszt kivétel a report()-on keresztül'));

        $event = LoggedEvent::sole();
        $this->assertSame('error', $event->level);
        $this->assertSame('RuntimeException', $event->context['exception']['class'] ?? null);
    }

    /**
     * A report()-olt kivételeknél a hívási hely mindig a Laravel exception
     * handler saját naplózó sora lenne - a dedup ezért a kivétel
     * keletkezési helyén alapul, a (gyakran dinamikus) üzenet nélkül.
     */
    public function test_reported_exceptions_from_the_same_throw_site_are_deduplicated_regardless_of_their_message(): void
    {
        foreach ([1, 2] as $userId) {
            try {
                throw new \RuntimeException("User #{$userId} not found");
            } catch (\RuntimeException $exception) {
                $throwLine = $exception->getLine();
                report($exception);
            }
        }

        $event = LoggedEvent::sole();
        $this->assertSame(2, $event->occurrences);
        $this->assertSame(__FILE__, $event->file);
        $this->assertSame($throwLine, $event->line);
    }

    public function test_admin_can_resolve_a_logged_event(): void
    {
        Log::warning('Megoldandó figyelmeztetés');
        $event = LoggedEvent::sole();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post("/admin/error-reporter/logs/{$event->id}/resolve")
            ->assertRedirect(route('admin.logged-events.index'));

        $this->assertSame(ErrorStatus::Resolved, $event->fresh()->status);
    }

    public function test_resolving_is_audited_once_and_a_repeated_resolve_only_informs(): void
    {
        Log::warning('Megoldandó figyelmeztetés');
        $event = LoggedEvent::sole();
        $admin = User::factory()->admin()->create();
        Queue::fake();

        // A flash a session része: a második kérés előtt kell ellenőrizni.
        $this->actingAs($admin)->post("/admin/error-reporter/logs/{$event->id}/resolve")
            ->assertSessionHas('success', __('error-reporter.event_resolved'));
        $this->actingAs($admin)->post("/admin/error-reporter/logs/{$event->id}/resolve")
            ->assertSessionHas('info', __('error-reporter.already_resolved'));

        $resolutionAudits = Queue::pushed(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job) => $job->event === 'error_resolved');
        $this->assertCount(1, $resolutionAudits);
        $this->assertSame(LoggedEvent::class, $resolutionAudits->first()->auditableType);
        $this->assertSame($admin->id, $resolutionAudits->first()->userId);
    }

    public function test_resolving_an_unknown_event_is_not_found(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())->post('/admin/error-reporter/logs/999999/resolve');

        $response->assertNotFound();
    }
}
