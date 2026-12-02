<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * Lásd App\Console\Commands\DeleteUnverifiedAccountsCommand.
 */
class DeleteUnverifiedAccountsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    public function test_an_unverified_account_older_than_three_days_is_deleted_and_its_email_freed(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'squatted@example.com', 'created_at' => now()->subDays(3)->subMinute()]);

        $this->artisan('users:delete-unverified')->assertSuccessful();

        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('users', ['email' => 'squatted@example.com']);
    }

    public function test_recent_unverified_accounts_are_kept(): void
    {
        $user = User::factory()->unverified()->create(['created_at' => now()->subDays(3)->addMinute()]);

        $this->artisan('users:delete-unverified')->assertSuccessful();

        $this->assertNotSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_old_verified_accounts_are_kept(): void
    {
        $user = User::factory()->create(['created_at' => now()->subDays(30)]);

        $this->artisan('users:delete-unverified')->assertSuccessful();

        $this->assertNotSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_old_unverified_admin_accounts_are_kept(): void
    {
        $admin = User::factory()->unverified()->create(['created_at' => now()->subDays(30)]);
        $admin->role = Role::Superadmin;
        $admin->save();

        $this->artisan('users:delete-unverified')->assertSuccessful();

        $this->assertNotSoftDeleted('users', ['id' => $admin->id]);
    }

    public function test_the_exact_cutoff_moment_is_kept_and_one_second_older_is_deleted(): void
    {
        $this->freezeTime();
        $onCutoff = User::factory()->unverified()->create(['created_at' => now()->subDays(3)]);
        $older = User::factory()->unverified()->create(['created_at' => now()->subDays(3)->subSecond()]);

        $this->artisan('users:delete-unverified')->assertSuccessful();

        $this->assertNotSoftDeleted('users', ['id' => $onCutoff->id]);
        $this->assertSoftDeleted('users', ['id' => $older->id]);
    }

    public function test_the_threshold_follows_the_configured_number_of_days(): void
    {
        config(['auth.verification.delete_unverified_after_days' => 7]);
        $fiveDays = User::factory()->unverified()->create(['created_at' => now()->subDays(5)]);
        $eightDays = User::factory()->unverified()->create(['created_at' => now()->subDays(8)]);

        $this->artisan('users:delete-unverified')->assertSuccessful();

        $this->assertNotSoftDeleted('users', ['id' => $fiveDays->id]);
        $this->assertSoftDeleted('users', ['id' => $eightDays->id]);
    }

    public function test_only_the_stale_unverified_regular_accounts_go_through_the_deletion_service(): void
    {
        $stale = User::factory()->unverified()->count(2)->create(['created_at' => now()->subDays(10)]);
        User::factory()->unverified()->create(['created_at' => now()->subDay()]);
        User::factory()->create(['created_at' => now()->subDays(10)]);
        $admin = User::factory()->unverified()->create(['created_at' => now()->subDays(10)]);
        $admin->role = Role::BillingAdmin;
        $admin->save();

        $service = $this->mock(AccountDeletionService::class);
        $service->shouldReceive('deleteAccount')->twice()
            ->with(\Mockery::on(fn (User $user) => $stale->contains('id', $user->id)));

        $this->artisan('users:delete-unverified')
            ->expectsOutput('Törölt aktiválatlan fiók: 2, sikertelen: 0.')
            ->assertSuccessful();
    }

    public function test_a_failing_deletion_is_reported_and_does_not_stop_the_others(): void
    {
        $first = User::factory()->unverified()->create(['created_at' => now()->subDays(10)]);
        $second = User::factory()->unverified()->create(['created_at' => now()->subDays(9)]);

        $service = $this->mock(AccountDeletionService::class);
        $service->shouldReceive('deleteAccount')->once()
            ->with(\Mockery::on(fn (User $user) => $user->id === $first->id))
            ->andThrow(new RuntimeException('Stripe nem elérhető'));
        $service->shouldReceive('deleteAccount')->once()
            ->with(\Mockery::on(fn (User $user) => $user->id === $second->id));

        $this->artisan('users:delete-unverified')
            ->expectsOutput('Törölt aktiválatlan fiók: 1, sikertelen: 1.')
            ->assertFailed();
    }

    public function test_an_account_activated_after_the_query_is_not_deleted(): void
    {
        $user = User::factory()->unverified()->create(['created_at' => now()->subDays(10)]);

        // A parancs a lekérdezés után frissíti a sort: itt az első refresh() előtt aktiváljuk.
        User::retrieved(function (User $retrieved) use ($user) {
            if ($retrieved->id === $user->id && ! $retrieved->hasVerifiedEmail()) {
                User::withoutEvents(fn () => User::whereKey($user->id)->update(['email_verified_at' => now()]));
            }
        });

        $service = $this->mock(AccountDeletionService::class);
        $service->shouldNotReceive('deleteAccount');

        $this->artisan('users:delete-unverified')->assertSuccessful();

        $this->assertNotSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_it_succeeds_when_there_is_nothing_to_delete(): void
    {
        $this->artisan('users:delete-unverified')
            ->expectsOutput('Törölt aktiválatlan fiók: 0, sikertelen: 0.')
            ->assertSuccessful();
    }
}
