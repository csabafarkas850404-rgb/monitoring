<?php

namespace Tests\Feature\Api;

use App\Enums\SubscriptionPlan;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Services\LikeQuotaService;
use App\Services\QrService;
use App\Services\UserSafetyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * GET /api/v1/qr/invitations/{code} és POST /qr/invitations/{code}/accept: a
 * webes QrController::show()/accept() megfelelői, közös QrService mögött.
 */
class QrInvitationControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    protected function tearDown(): void
    {
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());
        DynamoUserLike::all()->each(fn (DynamoUserLike $like) => $like->delete());
        DynamoUserNotification::all()->each(fn (DynamoUserNotification $notification) => $notification->delete());

        foreach (User::pluck('id') as $userId) {
            Redis::del("notifications:unread_count:{$userId}");
        }

        parent::tearDown();
    }

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];
    }

    private function codeOf(User $inviter): string
    {
        return app(QrService::class)->generateForUser($inviter)['token'];
    }

    public function test_issuing_returns_the_code_the_link_the_expiry_and_the_remaining_quota(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();

        $response = $this->postJson('/api/v1/qr/invitations', [], $this->bearer($user))
            ->assertCreated()
            ->assertJsonPath('data.expires_at', now()->addMinutes(60)->toIso8601String())
            ->assertJsonPath('data.quota.daily', ['limit' => 1, 'used' => 1, 'remaining' => 0])
            ->assertJsonPath('data.quota.monthly.used', 1);

        $code = $response->json('data.code');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $code);
        $this->assertSame(route('qr.accept', ['qrCode' => $code]), $response->json('data.url'));
        $this->assertSame($user->id, app(QrService::class)->inviterFor($code));
    }

    public function test_issuing_beyond_the_daily_quota_fails_audits_and_consumes_nothing(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/v1/qr/invitations', [], $this->bearer($user))->assertCreated();

        Bus::fake();
        $this->postJson('/api/v1/qr/invitations', [], $this->bearer($user))
            ->assertForbidden()
            ->assertJsonPath('error', 'qr_quota_exceeded')
            ->assertJsonPath('period', 'daily')
            ->assertJsonPath('qr_quota.daily.remaining', 0);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'qr_daily_limit_exceeded' && $job->auditableId === (string) $user->id);
        $this->assertSame(1, app(QrService::class)->getUsedInvitationsCount($user));
    }

    public function test_issuing_beyond_the_monthly_quota_reports_the_monthly_period(): void
    {
        $user = User::factory()->create();
        $monthlyLimit = SubscriptionPlan::Free->monthlyQrInvitationLimit();
        Cache::put("qr_invitations_count:{$user->id}:".now()->format('Y-m'), $monthlyLimit, now()->endOfMonth());

        Bus::fake();
        $this->postJson('/api/v1/qr/invitations', [], $this->bearer($user))
            ->assertForbidden()
            ->assertJsonPath('error', 'qr_quota_exceeded')
            ->assertJsonPath('period', 'monthly')
            ->assertJsonPath('qr_quota.monthly.limit', $monthlyLimit);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'qr_monthly_limit_exceeded');
    }

    public function test_issuing_needs_a_token_and_passes_the_access_gates(): void
    {
        $this->postJson('/api/v1/qr/invitations')->assertUnauthorized();

        $suspended = User::factory()->create();
        $headers = $this->bearer($suspended);
        $suspended->forceFill(['suspended_at' => now()])->save();

        $this->postJson('/api/v1/qr/invitations', [], $headers)->assertForbidden()->assertJsonPath('error', 'account_suspended');
    }

    public function test_the_endpoints_require_a_token(): void
    {
        $code = str_repeat('a', 32);

        $this->getJson("/api/v1/qr/invitations/{$code}")->assertUnauthorized();
        $this->postJson("/api/v1/qr/invitations/{$code}/accept")->assertUnauthorized();
    }

    public function test_viewing_shows_the_inviter_without_consuming_the_code(): void
    {
        $inviter = User::factory()->create(['name' => 'Anna']);
        $user = User::factory()->create();
        $code = $this->codeOf($inviter);

        foreach ([1, 2] as $ignored) {
            $this->getJson("/api/v1/qr/invitations/{$code}", $this->bearer($user))
                ->assertOk()
                ->assertJsonPath('data.inviter.id', $inviter->id)
                ->assertJsonPath('data.inviter.name', 'Anna')
                ->assertJsonPath('data.is_own_code', false);
        }

        $this->assertSame($inviter->id, app(QrService::class)->inviterFor($code));
    }

    public function test_the_own_code_is_marked(): void
    {
        $inviter = User::factory()->create();

        $this->getJson('/api/v1/qr/invitations/'.$this->codeOf($inviter), $this->bearer($inviter))
            ->assertOk()->assertJsonPath('data.is_own_code', true);
    }

    public function test_an_unknown_code_or_a_malformed_one_is_not_found(): void
    {
        $user = User::factory()->create();

        $this->getJson('/api/v1/qr/invitations/'.str_repeat('a', 32), $this->bearer($user))
            ->assertNotFound()->assertJsonPath('error', 'invalid_qr_code');
        $this->postJson('/api/v1/qr/invitations/'.str_repeat('a', 32).'/accept', [], $this->bearer($user))
            ->assertNotFound()->assertJsonPath('error', 'invalid_qr_code');
        $this->getJson('/api/v1/qr/invitations/rovid', $this->bearer($user))->assertNotFound();
    }

    public function test_accepting_creates_the_match_uses_one_like_and_consumes_the_code(): void
    {
        $inviter = User::factory()->create();
        $user = User::factory()->create();
        $code = $this->codeOf($inviter);

        $this->postJson("/api/v1/qr/invitations/{$code}/accept", [], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.matched_user_id', $inviter->id)
            ->assertJsonPath('data.like_quota.used', 1)
            ->assertJsonPath('data.like_quota.limit', 50);

        $this->assertNotNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $inviter->id]));
        $this->assertNotNull(DynamoUserMatch::find(['user_id' => $inviter->id, 'matched_user_id' => $user->id]));

        // Egyszer használatos.
        $this->getJson("/api/v1/qr/invitations/{$code}", $this->bearer($user))->assertNotFound();
    }

    public function test_the_own_code_cannot_be_accepted_and_stays_valid(): void
    {
        $inviter = User::factory()->create();
        $code = $this->codeOf($inviter);

        $this->postJson("/api/v1/qr/invitations/{$code}/accept", [], $this->bearer($inviter))
            ->assertUnprocessable()->assertJsonPath('error', 'cannot_accept_own_qr_code');

        $this->assertSame($inviter->id, app(QrService::class)->inviterFor($code));
    }

    public function test_an_already_matched_pair_gets_a_conflict_and_the_code_stays(): void
    {
        $inviter = User::factory()->create();
        $user = User::factory()->create();
        $this->postJson('/api/v1/qr/invitations/'.$this->codeOf($inviter).'/accept', [], $this->bearer($user))->assertOk();
        // A napi generálási keret 1: a második kódot közvetlenül a QR-token cache-be tesszük.
        $code = str_repeat('b', 32);
        Cache::put('qr:'.$code, $inviter->id, 600);

        $this->postJson("/api/v1/qr/invitations/{$code}/accept", [], $this->bearer($user))
            ->assertStatus(409)->assertJsonPath('error', 'already_matched');

        $this->assertNotNull(app(QrService::class)->inviterFor($code));
    }

    public function test_an_exhausted_like_quota_is_reported_with_the_quota_and_no_link(): void
    {
        $inviter = User::factory()->create();
        $user = User::factory()->create();
        $code = $this->codeOf($inviter);
        $quota = app(LikeQuotaService::class);
        foreach (range(1, 50) as $ignored) {
            $quota->consume($user);
        }

        $response = $this->postJson("/api/v1/qr/invitations/{$code}/accept", [], $this->bearer($user))
            ->assertForbidden()
            ->assertJsonPath('error', 'like_quota_exceeded')
            ->assertJsonPath('like_quota.remaining', 0);

        $this->assertStringNotContainsString('http', $response->getContent());
        $this->assertNotNull(app(QrService::class)->inviterFor($code));
    }

    public function test_a_blocked_pair_cannot_connect(): void
    {
        $inviter = User::factory()->create();
        $user = User::factory()->create();
        app(UserSafetyService::class)->block($inviter->id, $user->id);

        $this->postJson('/api/v1/qr/invitations/'.$this->codeOf($inviter).'/accept', [], $this->bearer($user))
            ->assertForbidden()->assertJsonPath('error', 'match_not_allowed');
    }

    public function test_a_restricted_inviter_cannot_be_connected_with(): void
    {
        $inviter = User::factory()->create();
        $inviter->forceFill(['restricted_at' => now()])->save();
        $user = User::factory()->create();
        Cache::flush();
        $code = $this->codeOf($inviter);

        $this->postJson("/api/v1/qr/invitations/{$code}/accept", [], $this->bearer($user))
            ->assertForbidden()->assertJsonPath('error', 'match_not_allowed');
    }

    public function test_accepting_requires_a_live_session(): void
    {
        $inviter = User::factory()->create();
        $user = User::factory()->create();
        $headers = $this->bearer($user);
        $this->postJson('/api/v1/auth/logout', [], $headers)->assertNoContent();

        $this->postJson('/api/v1/qr/invitations/'.$this->codeOf($inviter).'/accept', [], $headers)->assertUnauthorized();
    }
}
