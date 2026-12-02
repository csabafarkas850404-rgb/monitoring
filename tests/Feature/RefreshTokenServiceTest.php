<?php

namespace Tests\Feature;

use App\DTOs\IssuedRefreshToken;
use App\Exceptions\InvalidRefreshTokenException;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\RefreshTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * A refresh token rotáció szabályai (App\Services\RefreshTokenService):
 * bejelentkezésenként egy sor, grace period és lopás-észlelés
 * (család-visszavonás).
 */
class RefreshTokenServiceTest extends TestCase
{
    use RefreshDatabase;

    private RefreshTokenService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(RefreshTokenService::class);
        config(['auth.refresh_grace_period_seconds' => 20]);
    }

    public function test_rotation_overwrites_the_session_row_instead_of_inserting_a_new_one(): void
    {
        $original = $this->service->issue(User::factory()->create());

        $successor = $this->rotate($original->plainTextToken);

        $this->assertSame($original->familyId, $successor->familyId);
        $this->assertDatabaseCount('refresh_tokens', 1);
        $this->assertDatabaseHas('refresh_tokens', [
            'family_id' => $original->familyId,
            'token_hash' => hash('sha256', $successor->plainTextToken),
            'previous_token_hash' => hash('sha256', $original->plainTextToken),
        ]);
    }

    public function test_a_rotated_token_returns_the_same_successor_within_the_grace_period(): void
    {
        $this->freezeTime();
        $original = $this->service->issue(User::factory()->create());
        $first = $this->rotate($original->plainTextToken);
        $this->travel(19)->seconds();

        $retried = $this->rotate($original->plainTextToken);

        $this->assertSame($first->plainTextToken, $retried->plainTextToken);
        $this->assertDatabaseHas('refresh_tokens', ['token_hash' => hash('sha256', $first->plainTextToken)]);
    }

    public function test_reusing_a_rotated_token_after_the_grace_period_revokes_the_session(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $original = $this->service->issue($user);
        $successor = $this->rotate($original->plainTextToken);
        $this->travel(21)->seconds();
        Queue::fake([RecordHybridAuditLogJob::class]);

        $this->assertRotationFails($original->plainTextToken);

        $this->assertDatabaseMissing('refresh_tokens', ['family_id' => $original->familyId]);
        $this->assertRotationFails($successor->plainTextToken);
        Queue::assertPushed(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'refresh_token_reuse'
            && $job->userId === $user->id
            && $job->newValues === ['family_id' => $original->familyId]);
    }

    public function test_reusing_a_token_older_than_the_previous_one_revokes_the_session(): void
    {
        $this->freezeTime();
        $original = $this->service->issue(User::factory()->create());
        $first = $this->rotate($original->plainTextToken);
        $this->travel(5)->minutes();
        $this->rotate($first->plainTextToken);

        $this->assertRotationFails($original->plainTextToken);

        $this->assertDatabaseMissing('refresh_tokens', ['family_id' => $original->familyId]);
    }

    /**
     * A family_id az access tokenből (sid) is kiolvasható - egy kitalált
     * token ezzel sem jelentkeztetheti ki a usert.
     */
    public function test_a_forged_token_with_a_known_session_id_is_rejected_without_revoking_the_session(): void
    {
        $original = $this->service->issue(User::factory()->create());
        Queue::fake([RecordHybridAuditLogJob::class]);

        $this->assertRotationFails($original->familyId.'.'.str_repeat('a', 64).'.'.str_repeat('b', 64));

        $this->assertDatabaseHas('refresh_tokens', ['family_id' => $original->familyId]);
        Queue::assertNotPushed(RecordHybridAuditLogJob::class);
    }

    public function test_a_rotated_token_cannot_be_exchanged_after_logout_even_within_the_grace_period(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $original = $this->service->issue($user);
        $this->rotate($original->plainTextToken);
        $this->service->revokeFamily($user->id, $original->familyId);

        $this->expectException(InvalidRefreshTokenException::class);

        $this->rotate($original->plainTextToken);
    }

    public function test_reusing_a_token_of_a_logged_out_session_is_not_audited_as_theft(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $original = $this->service->issue($user);
        $this->service->revokeFamily($user->id, $original->familyId);
        $this->travel(21)->seconds();
        Queue::fake([RecordHybridAuditLogJob::class]);

        $this->assertRotationFails($original->plainTextToken);

        Queue::assertNotPushed(RecordHybridAuditLogJob::class);
    }

    public function test_an_expired_token_is_rejected_without_revoking_or_auditing_the_session(): void
    {
        $issued = $this->service->issue(User::factory()->create());
        RefreshToken::query()->where('family_id', $issued->familyId)->update(['expires_at' => now()->subSecond()]);
        Queue::fake([RecordHybridAuditLogJob::class]);

        $this->assertRotationFails($issued->plainTextToken);

        $this->assertDatabaseHas('refresh_tokens', ['family_id' => $issued->familyId]);
        Queue::assertNotPushed(RecordHybridAuditLogJob::class);
    }

    private function rotate(string $plainTextToken): IssuedRefreshToken
    {
        return $this->service->rotate($plainTextToken, function (User $user): void {});
    }

    private function assertRotationFails(string $plainTextToken): void
    {
        try {
            $this->rotate($plainTextToken);
            $this->fail('A rotációnak el kellett volna buknia.');
        } catch (InvalidRefreshTokenException) {
            $this->addToAssertionCount(1);
        }
    }
}
