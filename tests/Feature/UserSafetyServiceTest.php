<?php

namespace Tests\Feature;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\User;
use App\Models\UserReport;
use App\Services\UserSafetyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserSafetyServiceTest extends TestCase
{
    use RefreshDatabase;

    private UserSafetyService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(UserSafetyService::class);
    }

    private function reportAgainst(User $user, ReportStatus $status = ReportStatus::Pending): UserReport
    {
        return UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => $user->id,
            'reason' => ReportReason::Spam,
            'status' => $status,
        ]);
    }

    public function test_restrict_marks_the_user_and_is_idempotent(): void
    {
        $user = User::factory()->create();

        $this->service->restrict($user->id);
        $first = $user->fresh()->restricted_at;
        $this->service->restrict($user->id);

        $this->assertNotNull($first);
        $this->assertEquals($first, $user->fresh()->restricted_at);
        $this->assertTrue($this->service->isAnyRestricted($user->id));
    }

    /**
     * A felfüggesztés erősebb a korlátozásnál - a korlátozás nem írja felül.
     */
    public function test_restrict_does_not_touch_a_suspended_user(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['suspended_at' => now()])->save();

        $this->service->restrict($user->id);

        $this->assertNull($user->fresh()->restricted_at);
        $this->assertNotNull($user->fresh()->suspended_at);
    }

    public function test_the_restriction_is_only_lifted_when_no_report_is_pending(): void
    {
        $user = User::factory()->create();
        $this->service->restrict($user->id);
        $pending = $this->reportAgainst($user);

        $this->service->liftRestrictionIfNoPendingReports($user->id);
        $this->assertNotNull($user->fresh()->restricted_at);

        $pending->update(['status' => ReportStatus::Dismissed]);
        $this->service->liftRestrictionIfNoPendingReports($user->id);
        $this->assertNull($user->fresh()->restricted_at);
    }

    public function test_suspend_and_unsuspend_toggle_the_account_lock(): void
    {
        $user = User::factory()->create();

        $this->service->suspend($this->reportAgainst($user), 'spam');
        $this->assertNotNull($user->fresh()->suspended_at);

        $this->service->unsuspend($user->id);
        $this->assertNull($user->fresh()->suspended_at);
    }
}
