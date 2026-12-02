<?php

namespace Tests\Feature\Api;

use App\Enums\ReportReason;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserLocation;
use App\Services\MatchesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * Letiltás és jelentés a mobil API-n (/api/v1/users/*): a webes
 * UserSafetyController megfelelői (App Store: felhasználói tartalom).
 */
class UserSafetyControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('locations:create-table');
    }

    protected function tearDown(): void
    {
        UserLocation::query()->delete();
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());

        parent::tearDown();
    }

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];
    }

    public function test_block_creates_the_block_dissolves_the_match_and_is_idempotent(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();
        app(MatchesService::class)->createMatch($user->id, $target->id);
        $headers = $this->bearer($user);

        $this->postJson("/api/v1/users/{$target->id}/block", [], $headers)->assertNoContent();
        $this->postJson("/api/v1/users/{$target->id}/block", [], $headers)->assertNoContent();

        $this->assertDatabaseCount('user_blocks', 1);
        $this->assertDatabaseHas('user_blocks', ['blocker_id' => $user->id, 'blocked_id' => $target->id]);
        $this->assertNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $target->id]));
    }

    public function test_a_user_cannot_block_themselves_and_an_unknown_user_is_a_404(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearer($user);

        $this->postJson("/api/v1/users/{$user->id}/block", [], $headers)->assertUnprocessable()->assertJsonPath('error', 'cannot_block_self');
        $this->postJson('/api/v1/users/999999999/block', [], $headers)->assertNotFound()->assertJsonPath('error', 'not_found');
        $this->assertDatabaseCount('user_blocks', 0);
    }

    public function test_unblock_removes_the_block_and_is_idempotent(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();
        UserBlock::create(['blocker_id' => $user->id, 'blocked_id' => $target->id]);
        $headers = $this->bearer($user);

        $this->deleteJson("/api/v1/users/{$target->id}/block", [], $headers)->assertNoContent();
        $this->assertDatabaseCount('user_blocks', 0);
        $this->deleteJson("/api/v1/users/{$target->id}/block", [], $headers)->assertNoContent();
    }

    public function test_a_block_of_another_user_is_not_removed(): void
    {
        $blocker = User::factory()->create();
        $target = User::factory()->create();
        $someoneElse = User::factory()->create();
        UserBlock::create(['blocker_id' => $blocker->id, 'blocked_id' => $target->id]);

        $this->deleteJson("/api/v1/users/{$target->id}/block", [], $this->bearer($someoneElse))->assertNoContent();

        $this->assertDatabaseCount('user_blocks', 1);
    }

    public function test_the_blocked_list_is_paged_with_a_cursor_newest_first(): void
    {
        $user = User::factory()->create();
        $targets = User::factory()->count(3)->create();

        foreach ($targets as $target) {
            UserBlock::create(['blocker_id' => $user->id, 'blocked_id' => $target->id]);
        }

        // Más user tiltása nem látszik a listában
        UserBlock::create(['blocker_id' => $targets[0]->id, 'blocked_id' => $user->id]);
        $headers = $this->bearer($user);

        $first = $this->getJson('/api/v1/users/blocked?limit=2', $headers)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.user_id', $targets[2]->id)
            ->assertJsonPath('data.0.name', $targets[2]->name)
            ->assertJsonPath('data.0.avatar_url', $targets[2]->profile->avatarUrl())
            ->assertJsonPath('data.1.user_id', $targets[1]->id)
            ->assertJsonStructure(['data' => [['user_id', 'name', 'avatar_url', 'blocked_at']], 'meta' => ['per_page', 'next_cursor']]);

        $second = $this->getJson('/api/v1/users/blocked?limit=2&cursor='.$first->json('meta.next_cursor'), $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', $targets[0]->id)
            ->assertJsonPath('meta.next_cursor', null);
        $this->assertNotNull($second->json('data.0.blocked_at'));
    }

    public function test_deleted_accounts_are_not_listed_and_the_cursor_is_validated(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();
        UserBlock::create(['blocker_id' => $user->id, 'blocked_id' => $target->id]);
        $headers = $this->bearer($user);

        $this->getJson('/api/v1/users/blocked', $headers)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/users/blocked?cursor=garbage', $headers)->assertUnprocessable()->assertJsonValidationErrors(['cursor']);

        $target->delete();
        $this->getJson('/api/v1/users/blocked', $headers)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_blocked_list_is_available_with_an_unfinished_profile(): void
    {
        $user = User::factory()->withoutProfile()->create();
        $target = User::factory()->create();

        $this->getJson('/api/v1/users/blocked', $this->bearer($user))->assertOk();
        $this->postJson("/api/v1/users/{$target->id}/block", [], $this->bearer($user))->assertForbidden()->assertJsonPath('error', 'profile_incomplete');
    }

    public function test_report_creates_a_report_for_a_matched_user(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();
        app(MatchesService::class)->createMatch($user->id, $target->id);

        $response = $this->postJson("/api/v1/users/{$target->id}/report", ['reason' => 'harassment', 'description' => 'Zaklató üzenetek.'], $this->bearer($user))
            ->assertCreated()
            ->assertJsonPath('data.reason', 'harassment');

        $this->assertDatabaseHas('user_reports', [
            'id' => $response->json('data.id'),
            'reporter_id' => $user->id,
            'reported_user_id' => $target->id,
            'reason' => 'harassment',
            'description' => 'Zaklató üzenetek.',
        ]);
        $this->assertNotNull($response->json('data.created_at'));
    }

    public function test_the_underage_report_restricts_the_reported_user_as_on_the_web(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();
        app(MatchesService::class)->createMatch($user->id, $target->id);

        $this->postJson("/api/v1/users/{$target->id}/report", ['reason' => 'underage'], $this->bearer($user))->assertCreated();

        $this->assertNotNull($target->fresh()->restricted_at);
    }

    public function test_reporting_a_stranger_is_refused(): void
    {
        $user = User::factory()->create();
        $stranger = User::factory()->create();

        $this->postJson("/api/v1/users/{$stranger->id}/report", ['reason' => 'spam'], $this->bearer($user))
            ->assertForbidden()
            ->assertExactJson(['message' => __('safety.cannot_report_unknown_user'), 'error' => 'report_not_allowed']);
        $this->assertDatabaseCount('user_reports', 0);
    }

    public function test_report_validates_the_input_and_refuses_self_reports(): void
    {
        $user = User::factory()->create();
        $headers = $this->bearer($user);

        $this->postJson("/api/v1/users/{$user->id}/report", ['reason' => 'spam'], $headers)->assertUnprocessable()->assertJsonPath('error', 'cannot_report_self');
        $this->postJson("/api/v1/users/{$user->id}/report", ['reason' => 'nonsense'], $headers)->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->postJson("/api/v1/users/{$user->id}/report", ['reason' => 'spam', 'description' => str_repeat('a', 2001)], $headers)->assertUnprocessable()->assertJsonValidationErrors(['description']);
        $this->assertDatabaseCount('user_reports', 0);
    }

    public function test_reports_stop_with_429_after_the_hourly_limit(): void
    {
        $user = User::factory()->create();
        $stranger = User::factory()->create();
        $headers = $this->bearer($user);

        for ($report = 0; $report < 10; $report++) {
            $this->postJson("/api/v1/users/{$stranger->id}/report", ['reason' => 'spam'], $headers)->assertForbidden();
        }

        $this->postJson("/api/v1/users/{$stranger->id}/report", ['reason' => 'spam'], $headers)->assertTooManyRequests()->assertJsonPath('error', 'too_many_requests');
    }

    public function test_the_report_reasons_are_listed_in_the_request_language(): void
    {
        $user = User::factory()->create();

        $response = $this->getJson('/api/v1/users/report-reasons', $this->bearer($user) + ['Accept-Language' => 'en'])->assertOk();

        $this->assertSame(array_map(fn (ReportReason $reason) => $reason->value, ReportReason::cases()), array_column($response->json('data'), 'key'));
        $response->assertJsonFragment(['key' => 'underage', 'label' => 'Underage user']);
    }

    public function test_all_endpoints_need_a_token(): void
    {
        $this->getJson('/api/v1/users/blocked')->assertUnauthorized();
        $this->getJson('/api/v1/users/report-reasons')->assertUnauthorized();
        $this->postJson('/api/v1/users/1/block')->assertUnauthorized();
        $this->deleteJson('/api/v1/users/1/block')->assertUnauthorized();
        $this->postJson('/api/v1/users/1/report', [])->assertUnauthorized();
    }
}
