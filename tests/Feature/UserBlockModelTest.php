<?php

namespace Tests\Feature;

use App\Jobs\RecordHybridAuditLogJob;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserRegion;
use App\Services\UserSafetyService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use LogicException;
use Tests\TestCase;

/**
 * A user_blocks összetett (blocker_id, blocked_id) elsődleges kulcsa, a
 * profiles és a user_regions pedig a user_id kulccsal: az audit-azonosító és
 * a példányszintű mentés/törlés nem támaszkodhat id oszlopra.
 */
class UserBlockModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_block_audits_it_under_the_composite_id(): void
    {
        Bus::fake();
        $blocker = User::factory()->create();
        $blocked = User::factory()->create();

        UserBlock::create(['blocker_id' => $blocker->id, 'blocked_id' => $blocked->id]);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job) => $job->auditableType === UserBlock::class
            && $job->auditableId === "{$blocker->id}:{$blocked->id}"
            && $job->event === 'created');
    }

    public function test_unblocking_removes_only_that_row_and_instance_delete_is_refused(): void
    {
        $blocker = User::factory()->create();
        [$first, $second] = User::factory()->count(2)->create();
        $block = UserBlock::create(['blocker_id' => $blocker->id, 'blocked_id' => $first->id]);
        UserBlock::create(['blocker_id' => $blocker->id, 'blocked_id' => $second->id]);
        UserBlock::create(['blocker_id' => $first->id, 'blocked_id' => $blocker->id]);

        try {
            $block->delete();
            $this->fail('A példányon hívott delete()-nek LogicException-t kell dobnia.');
        } catch (LogicException) {
            $this->assertDatabaseCount('user_blocks', 3);
        }

        app(UserSafetyService::class)->unblock($blocker->id, $first->id);

        $this->assertDatabaseCount('user_blocks', 2);
        $this->assertDatabaseMissing('user_blocks', ['blocker_id' => $blocker->id, 'blocked_id' => $first->id]);
    }

    public function test_the_same_pair_cannot_be_stored_twice(): void
    {
        $blocker = User::factory()->create();
        $blocked = User::factory()->create();
        UserBlock::create(['blocker_id' => $blocker->id, 'blocked_id' => $blocked->id]);

        $this->expectException(UniqueConstraintViolationException::class);

        UserBlock::create(['blocker_id' => $blocker->id, 'blocked_id' => $blocked->id]);
    }

    public function test_one_to_one_models_are_keyed_and_audited_by_the_user_id(): void
    {
        Bus::fake();
        $user = User::factory()->create();

        $profile = $user->profile;
        $region = UserRegion::recordRegion($user->id, 'EU');

        $this->assertSame($user->id, $profile->getKey());
        $this->assertSame($user->id, $region->getKey());
        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job) => $job->auditableType === Profile::class && $job->auditableId === (string) $user->id);
        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job) => $job->auditableType === UserRegion::class && $job->auditableId === (string) $user->id);

        $region->update(['region_code' => 'US']);
        $this->assertDatabaseHas('user_regions', ['user_id' => $user->id, 'region_code' => 'US']);

        $profile->update(['avatar_path' => null]);
        $this->assertDatabaseCount('profiles', 1);
    }
}
