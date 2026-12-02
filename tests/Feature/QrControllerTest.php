<?php

namespace Tests\Feature;

use App\Enums\SubscriptionPlan;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Services\QrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class QrControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

    }

    protected function tearDown(): void
    {
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());

        parent::tearDown();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/qr/invite');

        $response->assertRedirect(route('login'));
    }

    /**
     * A megerősítő köztes lépés (lásd QrController::confirm() docblockja)
     * NEM hívja a QrService::generateForUser()-t, tehát önmagában nem
     * fogyaszt a user napi QR-generálási keretéből.
     */
    public function test_confirm_page_renders_without_generating_a_qr_code(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/qr/invite/confirm');

        $response->assertOk();
        $response->assertSee(__('qr.confirm_question'));
        $response->assertSee(route('qr.invite'), false);
    }

    public function test_confirm_page_hides_the_generate_button_once_the_daily_limit_is_reached(): void
    {
        $user = User::factory()->create();
        $qrService = app(QrService::class);

        // A napi limit (Free csomagon) kimerítése a service-en keresztül.
        $dailyLimit = SubscriptionPlan::Free->dailyQrInvitationLimit();
        for ($i = 0; $i < $dailyLimit; $i++) {
            $qrService->generateForUser($user);
        }

        $response = $this->actingAs($user)->get('/qr/invite/confirm');

        $response->assertOk();
        $response->assertSee(__('qr.confirm_limit_reached'));
        $response->assertDontSee(__('qr.confirm_question'));
        $response->assertDontSee(__('qr.confirm_button'));
    }

    public function test_authenticated_user_can_generate_a_qr_code(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/qr/invite');

        $response->assertOk();
        $response->assertViewIs('qr.show');
        $response->assertViewHas('qrCode');
    }

    public function test_reaching_the_daily_limit_redirects_back_with_an_error(): void
    {
        $user = User::factory()->create();
        $qrService = app(QrService::class);

        // A napi limit (Free csomagon) kimerítése a service-en keresztül.
        $dailyLimit = SubscriptionPlan::Free->dailyQrInvitationLimit();
        for ($i = 0; $i < $dailyLimit; $i++) {
            $qrService->generateForUser($user);
        }

        $response = $this->actingAs($user)->from('/qr/invite')->get('/qr/invite');

        $response->assertRedirect('/qr/invite');
        $response->assertSessionHas('error');
    }

    public function test_reaching_the_daily_limit_dispatches_an_audit_log_job(): void
    {
        $user = User::factory()->create();
        $qrService = app(QrService::class);

        $dailyLimit = SubscriptionPlan::Free->dailyQrInvitationLimit();
        for ($i = 0; $i < $dailyLimit; $i++) {
            $qrService->generateForUser($user);
        }

        Bus::fake();
        $this->actingAs($user)->get('/qr/invite');

        // A QrService::generateForUser() a limitet ATOMI increment-first
        // mintával érvényesíti (lásd ott a docblokkot) - a limit fölé lépő
        // KÍSÉRLET maga is növeli a számlálót, mielőtt elutasításra kerül,
        // tehát itt már eggyel többet várunk a napi limitnél (a sikeres
        // generálások + 1 elutasított).
        Bus::assertDispatched(RecordHybridAuditLogJob::class, function (RecordHybridAuditLogJob $job) use ($user, $dailyLimit) {
            return $job->event === 'qr_daily_limit_exceeded'
                && $job->auditableId === (string) $user->id
                && ($job->newValues['used'] ?? null) === $dailyLimit + 1;
        });
    }

    public function test_reaching_the_monthly_limit_dispatches_an_audit_log_job(): void
    {
        $user = User::factory()->create();
        $monthlyLimit = SubscriptionPlan::Free->monthlyQrInvitationLimit();

        Cache::put(
            "qr_invitations_count:{$user->id}:".now()->format('Y-m'),
            $monthlyLimit,
            now()->endOfMonth()
        );

        Bus::fake();
        $response = $this->actingAs($user)->from('/qr/invite')->get('/qr/invite');

        $response->assertRedirect('/qr/invite');
        $response->assertSessionHas('error');

        Bus::assertDispatched(RecordHybridAuditLogJob::class, function (RecordHybridAuditLogJob $job) use ($user, $monthlyLimit) {
            return $job->event === 'qr_monthly_limit_exceeded'
                && $job->auditableId === (string) $user->id
                && ($job->newValues['used'] ?? null) === $monthlyLimit + 1;
        });
    }

    public function test_a_guest_scanning_the_code_is_sent_to_login_and_the_code_is_kept_pending(): void
    {
        $inviter = User::factory()->create();
        $token = app(QrService::class)->generateForUser($inviter)['token'];

        $response = $this->get("/qr/accept/{$token}");

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('pending_qr_code', $token);
        $response->assertSessionHas('url.intended', route('qr.accept', ['qrCode' => $token]));
    }

    public function test_opening_the_code_shows_the_inviter_without_using_the_code_up(): void
    {
        $inviter = User::factory()->create(['name' => 'Meghívó Mária']);
        $acceptor = User::factory()->create();
        $token = app(QrService::class)->generateForUser($inviter)['token'];

        $response = $this->actingAs($acceptor)->get("/qr/accept/{$token}");

        $response->assertOk();
        $response->assertSee(__('qr.accept_question', ['name' => 'Meghívó Mária']));
        $response->assertSee(route('qr.accept.store', ['qrCode' => $token]));
        $this->assertSame($inviter->id, app(QrService::class)->inviterFor($token));
    }

    public function test_an_authenticated_user_accepting_a_valid_code_gets_matched_with_the_inviter(): void
    {
        $inviter = User::factory()->create();
        $acceptor = User::factory()->create();
        $token = app(QrService::class)->generateForUser($inviter)['token'];

        $response = $this->actingAs($acceptor)->post("/qr/accept/{$token}");

        $response->assertRedirect(route('matches.index'));
        $response->assertSessionHas('success', __('qr.accept_success'));
        $this->assertNotNull(DynamoUserMatch::find(['user_id' => $acceptor->id, 'matched_user_id' => $inviter->id]));
        $this->assertNotNull(DynamoUserMatch::find(['user_id' => $inviter->id, 'matched_user_id' => $acceptor->id]));
        $this->assertNull(app(QrService::class)->inviterFor($token));
    }

    public function test_a_code_can_only_be_accepted_once(): void
    {
        $inviter = User::factory()->create();
        $firstAcceptor = User::factory()->create();
        $secondAcceptor = User::factory()->create();
        $token = app(QrService::class)->generateForUser($inviter)['token'];

        $this->actingAs($firstAcceptor)->post("/qr/accept/{$token}");

        $response = $this->actingAs($secondAcceptor)->post("/qr/accept/{$token}");

        $response->assertRedirect(route('home'));
        $response->assertSessionHas('error', __('qr.errors.invalid_code'));
        $this->assertNull(DynamoUserMatch::find(['user_id' => $secondAcceptor->id, 'matched_user_id' => $inviter->id]));
    }

    public function test_opening_an_unknown_code_shows_an_error(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/qr/accept/'.str_repeat('a', 32));

        $response->assertRedirect(route('home'));
        $response->assertSessionHas('error', __('qr.errors.invalid_code'));
    }

    public function test_accepting_your_own_code_is_rejected_and_keeps_the_code_usable(): void
    {
        $user = User::factory()->create();
        $token = app(QrService::class)->generateForUser($user)['token'];

        $this->actingAs($user)->get("/qr/accept/{$token}")->assertSee(__('qr.accept_own_code'));
        $response = $this->actingAs($user)->post("/qr/accept/{$token}");

        $response->assertRedirect(route('home'));
        $response->assertSessionHas('error', __('qr.cannot_accept_own'));
        $this->assertCount(0, DynamoUserMatch::all());
        $this->assertSame($user->id, app(QrService::class)->inviterFor($token));
    }

    public function test_accepting_a_code_once_the_acceptors_monthly_match_limit_is_reached_shows_an_error_and_keeps_the_code(): void
    {
        $inviter = User::factory()->create();
        $acceptor = User::factory()->create();
        $token = app(QrService::class)->generateForUser($inviter)['token'];

        // A Free csomag havi kerete 50 - lásd
        // App\Enums\SubscriptionPlan::Free->monthlyLikeLimit().
        Cache::put("matches_count:{$acceptor->id}:".now()->format('Y-m'), 50, now()->endOfMonth());

        $response = $this->actingAs($acceptor)->post("/qr/accept/{$token}");

        $response->assertRedirect(route('home'));
        $response->assertSessionHas('error');
        $this->assertNull(DynamoUserMatch::find(['user_id' => $acceptor->id, 'matched_user_id' => $inviter->id]));
        $this->assertSame($inviter->id, app(QrService::class)->inviterFor($token));
    }

    /**
     * Regisztráció/onboarding után a user a főoldalra érkezik - innen kell
     * a függő meghívóhoz vinni, lásd HomeController::index().
     */
    public function test_the_home_page_forwards_a_signed_in_user_to_a_pending_qr_invite(): void
    {
        $user = User::factory()->create();
        $token = str_repeat('b', 32);

        $response = $this->actingAs($user)->withSession(['pending_qr_code' => $token])->get('/home');

        $response->assertRedirect(route('qr.accept', ['qrCode' => $token]));
    }
}
