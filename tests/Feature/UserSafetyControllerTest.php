<?php

namespace Tests\Feature;

use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\MatchesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserSafetyControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());

        parent::tearDown();
    }

    public function test_a_guest_is_redirected_to_login_for_block(): void
    {
        $target = User::factory()->create();

        $this->post("/users/{$target->id}/block")->assertRedirect(route('login'));
    }

    public function test_block_creates_a_block_row(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();

        $response = $this->actingAs($user)->from('/home')->post("/users/{$target->id}/block");

        $response->assertRedirect('/home');
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('user_blocks', ['blocker_id' => $user->id, 'blocked_id' => $target->id]);
    }

    public function test_a_user_cannot_block_themselves(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/home')->post("/users/{$user->id}/block");

        $response->assertSessionHas('error');
        $this->assertDatabaseCount('user_blocks', 0);
    }

    public function test_unblock_removes_the_block_row(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();
        $this->actingAs($user)->post("/users/{$target->id}/block");

        $response = $this->actingAs($user)->from('/home')->delete("/users/{$target->id}/block");

        $response->assertRedirect('/home');
        $this->assertDatabaseCount('user_blocks', 0);
    }

    public function test_report_creates_a_report_row(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();
        app(MatchesService::class)->createMatch($user->id, $target->id);

        $response = $this->actingAs($user)->from('/home')->post("/users/{$target->id}/report", [
            'reason' => 'harassment',
            'description' => 'Zaklató üzenetek.',
        ]);

        $response->assertRedirect('/home');
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('user_reports', [
            'reporter_id' => $user->id,
            'reported_user_id' => $target->id,
            'reason' => 'harassment',
        ]);
    }

    public function test_report_requires_a_valid_reason(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();

        $response = $this->actingAs($user)->from('/home')->post("/users/{$target->id}/report", [
            'reason' => 'not-a-real-reason',
        ]);

        $response->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('user_reports', 0);
    }

    public function test_a_user_cannot_report_themselves(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/home')->post("/users/{$user->id}/report", [
            'reason' => 'spam',
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseCount('user_reports', 0);
    }

    public function test_reporting_a_user_the_reporter_never_encountered_returns_403(): void
    {
        $user = User::factory()->create();
        $stranger = User::factory()->create();

        $response = $this->actingAs($user)->postJson("/users/{$stranger->id}/report", [
            'reason' => 'underage',
        ]);

        $response->assertForbidden()->assertJson(['message' => __('safety.cannot_report_unknown_user')]);
        $this->assertDatabaseCount('user_reports', 0);
        $this->assertNull($stranger->fresh()->restricted_at);
    }

    public function test_reports_stop_with_429_after_the_hourly_limit(): void
    {
        $user = User::factory()->create();
        $target = User::factory()->create();

        for ($report = 0; $report < 10; $report++) {
            $this->actingAs($user)->postJson("/users/{$target->id}/report", ['reason' => 'spam'])->assertForbidden();
        }

        $this->actingAs($user)->postJson("/users/{$target->id}/report", ['reason' => 'spam'])->assertTooManyRequests();
    }

    public function test_blocked_users_page_lists_only_the_users_i_blocked_with_an_unblock_button(): void
    {
        $user = User::factory()->create();
        $blocked = User::factory()->create(['name' => 'Letiltott Lili']);
        $blockedByOther = User::factory()->create(['name' => 'Másé Máté']);
        UserBlock::create(['blocker_id' => $user->id, 'blocked_id' => $blocked->id]);
        UserBlock::create(['blocker_id' => User::factory()->create()->id, 'blocked_id' => $blockedByOther->id]);

        $response = $this->actingAs($user)->get(route('account.blocked-users'));

        $response->assertOk();
        $response->assertSee('Letiltott Lili');
        $response->assertSee(route('users.unblock', $blocked->id), false);
        $response->assertDontSee('Másé Máté');
    }

    public function test_blocked_users_page_shows_the_empty_state_without_blocks(): void
    {
        $this->actingAs(User::factory()->create())->get(route('account.blocked-users'))
            ->assertOk()
            ->assertSee(__('account.blocked_users_empty'));
    }

    public function test_a_guest_is_redirected_to_login_from_the_blocked_users_page(): void
    {
        $this->get(route('account.blocked-users'))->assertRedirect(route('login'));
    }
}
