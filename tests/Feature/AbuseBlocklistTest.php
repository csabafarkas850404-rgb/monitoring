<?php

namespace Tests\Feature;

use App\Enums\AbuseBlocklistReason;
use App\Enums\AbuseSignalKind;
use App\Enums\ReportReason;
use App\Models\AbuseBlocklistEntry;
use App\Models\User;
use App\Models\UserAbuseSignal;
use App\Models\UserReport;
use App\Services\AbuseBlocklistService;
use App\Services\AbuseSignalService;
use App\Services\AccountDeletionService;
use App\Services\UserSafetyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AbuseBlocklistTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalization_collapses_plus_tags_case_and_gmail_dots(): void
    {
        $email = AbuseSignalKind::Email;

        $this->assertSame(
            AbuseBlocklistService::hash($email, 'ab@gmail.com'),
            AbuseBlocklistService::hash($email, ' A.B+spam@GoogleMail.com ')
        );
        $this->assertSame(
            AbuseBlocklistService::hash($email, 'jani@example.com'),
            AbuseBlocklistService::hash($email, 'Jani+x@Example.com')
        );
        $this->assertNotSame(
            AbuseBlocklistService::hash($email, 'j.ani@example.com'),
            AbuseBlocklistService::hash($email, 'jani@example.com')
        );
    }

    public function test_the_same_raw_value_hashes_differently_per_kind_and_keeps_case_for_non_emails(): void
    {
        $this->assertNotSame(
            AbuseBlocklistService::hash(AbuseSignalKind::Card, 'AbC'),
            AbuseBlocklistService::hash(AbuseSignalKind::Phone, 'AbC')
        );
        $this->assertNotSame(
            AbuseBlocklistService::hash(AbuseSignalKind::Card, 'AbC'),
            AbuseBlocklistService::hash(AbuseSignalKind::Card, 'abc')
        );
    }

    public function test_deleting_a_suspended_account_keeps_ban_entries_without_raw_values(): void
    {
        Queue::fake();
        $user = User::factory()->create(['email' => 'tiltott@example.com']);
        $user->forceFill(['suspended_at' => now()])->save();
        $signals = app(AbuseSignalService::class);
        $signals->record($user, AbuseSignalKind::Card, 'fp_card_1');
        $signals->record($user, AbuseSignalKind::Phone, '+36300000001');

        app(AccountDeletionService::class)->deleteAccount($user);

        $blocklist = app(AbuseBlocklistService::class);
        $this->assertTrue($blocklist->isBanned(AbuseSignalKind::Email, 'Tiltott+valami@example.com'));
        $this->assertTrue($blocklist->isBanned(AbuseSignalKind::Card, 'fp_card_1'));
        $this->assertTrue($blocklist->isBanned(AbuseSignalKind::Phone, '+36300000001'));
        $this->assertNull(AbuseBlocklistEntry::firstOrFail()->expires_at);
        $this->assertSame(0, UserAbuseSignal::count());
        $this->assertSame(0, AbuseBlocklistEntry::whereIn('value_hash', ['fp_card_1', '+36300000001', 'tiltott@example.com'])->count());
    }

    public function test_deleting_an_account_with_a_purchase_keeps_twelve_month_email_and_card_entries_but_no_phone(): void
    {
        Queue::fake();
        $user = User::factory()->create(['email' => 'vasarlo@example.com']);
        $this->givenAPastSubscription($user);
        $signals = app(AbuseSignalService::class);
        $signals->record($user, AbuseSignalKind::Card, 'fp_card_2');
        $signals->record($user, AbuseSignalKind::Phone, '+36300000002');

        app(AccountDeletionService::class)->deleteAccount($user);

        $blocklist = app(AbuseBlocklistService::class);
        $this->assertTrue($blocklist->hadDeletedAccountWithPurchase(AbuseSignalKind::Email, 'vasarlo@example.com'));
        $this->assertTrue($blocklist->hadDeletedAccountWithPurchase(AbuseSignalKind::Card, 'fp_card_2'));
        $this->assertFalse($blocklist->hadDeletedAccountWithPurchase(AbuseSignalKind::Phone, '+36300000002'));
        $this->assertFalse($blocklist->isBanned(AbuseSignalKind::Email, 'vasarlo@example.com'));

        $entry = AbuseBlocklistEntry::where('kind', AbuseSignalKind::Email)->firstOrFail();
        $this->assertSame(AbuseBlocklistReason::DeletedWithPurchase, $entry->reason);
        $this->assertTrue($entry->expires_at->between(now()->addMonths(12)->subMinute(), now()->addMonths(12)->addMinute()));
        $this->assertSame(0, UserAbuseSignal::count());
    }

    public function test_deleting_an_account_without_a_purchase_keeps_nothing_and_drops_its_signals(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        app(AbuseSignalService::class)->record($user, AbuseSignalKind::Phone, '+36300000003');

        app(AccountDeletionService::class)->deleteAccount($user);

        $this->assertSame(0, AbuseBlocklistEntry::count());
        $this->assertSame(0, UserAbuseSignal::count());
    }

    public function test_a_purchase_entry_never_downgrades_a_ban(): void
    {
        $service = app(AbuseBlocklistService::class);
        $service->blockBanned(AbuseSignalKind::Email, 'x@example.com');

        $service->rememberDeletedWithPurchase(AbuseSignalKind::Email, 'x@example.com');

        $this->assertTrue($service->isBanned(AbuseSignalKind::Email, 'x@example.com'));
    }

    public function test_suspending_and_unsuspending_toggles_all_ban_entries(): void
    {
        $user = User::factory()->create(['email' => 'felfuggesztett@example.com']);
        app(AbuseSignalService::class)->record($user, AbuseSignalKind::Card, 'fp_card_4');
        app(AbuseSignalService::class)->record($user, AbuseSignalKind::Phone, '+36300000004');
        $safety = app(UserSafetyService::class);
        $blocklist = app(AbuseBlocklistService::class);

        $safety->suspend($this->reportAgainst($user), 'spam');
        $this->assertTrue($blocklist->isBanned(AbuseSignalKind::Email, 'felfuggesztett@example.com'));
        $this->assertTrue($blocklist->isBanned(AbuseSignalKind::Card, 'fp_card_4'));
        $this->assertTrue($blocklist->isBanned(AbuseSignalKind::Phone, '+36300000004'));

        $safety->unsuspend($user->id);
        $this->assertSame(0, AbuseBlocklistEntry::count());
    }

    public function test_unsuspending_keeps_a_signal_shared_with_another_suspended_account(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $signals = app(AbuseSignalService::class);
        $signals->record($first, AbuseSignalKind::Phone, '+36302222222');
        $signals->record($second, AbuseSignalKind::Phone, '+36302222222');
        $safety = app(UserSafetyService::class);

        $safety->suspend($this->reportAgainst($first), 'spam');
        $safety->suspend($this->reportAgainst($second), 'spam');
        $safety->unsuspend($first->id);

        $this->assertTrue(app(AbuseBlocklistService::class)->isBanned(AbuseSignalKind::Phone, '+36302222222'));

        $safety->unsuspend($second->id);

        $this->assertFalse(app(AbuseBlocklistService::class)->isBanned(AbuseSignalKind::Phone, '+36302222222'));
    }

    public function test_recording_a_banned_signal_restricts_the_new_account_until_the_admin_clears_it(): void
    {
        app(AbuseBlocklistService::class)->blockBanned(AbuseSignalKind::Card, 'fp_banned_card');
        $user = User::factory()->create();
        $signals = app(AbuseSignalService::class);

        $signals->recordAndEnforce($user, AbuseSignalKind::Card, 'fp_banned_card');

        $this->assertNotNull($user->fresh()->restricted_at);
        $this->assertSame([AbuseSignalKind::Card], $signals->matchedBannedKinds($user));
        $this->assertTrue($signals->usersAwaitingSignalReview()->whereKey($user->id)->exists());

        $signals->clearSignalReview($user);

        $this->assertNull($user->fresh()->restricted_at);
        $this->assertFalse($signals->usersAwaitingSignalReview()->whereKey($user->id)->exists());

        $signals->recordAndEnforce($user, AbuseSignalKind::Card, 'fp_banned_card');

        $this->assertNull($user->fresh()->restricted_at, 'A hamisnak minősített jel nem korlátoz újra.');
    }

    public function test_recording_the_same_signal_twice_keeps_a_single_row(): void
    {
        $user = User::factory()->create();
        $signals = app(AbuseSignalService::class);

        $signals->record($user, AbuseSignalKind::Phone, '+36303333333');
        $signals->record($user, AbuseSignalKind::Phone, '+36303333333');

        $this->assertSame(1, UserAbuseSignal::count());
        $this->assertSame(0, AbuseBlocklistEntry::count());
    }

    public function test_repeat_purchase_signals_cover_email_and_card(): void
    {
        $blocklist = app(AbuseBlocklistService::class);
        $blocklist->rememberDeletedWithPurchase(AbuseSignalKind::Email, 'ujra@example.com');
        $blocklist->rememberDeletedWithPurchase(AbuseSignalKind::Card, 'fp_old_card');
        $user = User::factory()->create(['email' => 'ujra@example.com']);
        $signals = app(AbuseSignalService::class);
        $signals->record($user, AbuseSignalKind::Card, 'fp_old_card');

        $this->assertEqualsCanonicalizing(
            [AbuseSignalKind::Email, AbuseSignalKind::Card],
            $signals->repeatPurchaseSignalKinds($user)
        );
        $this->assertSame([], $signals->repeatPurchaseSignalKinds(User::factory()->create()));
    }

    public function test_expired_entries_are_pruned_and_ignored(): void
    {
        $expired = AbuseBlocklistEntry::factory()->deletedWithPurchase()->create(['expires_at' => now()->subDay()]);
        $active = AbuseBlocklistEntry::factory()->deletedWithPurchase()->create();
        AbuseBlocklistEntry::factory()->create();

        $this->assertSame([$active->id], AbuseBlocklistEntry::active()->where('reason', AbuseBlocklistReason::DeletedWithPurchase)->pluck('id')->all());

        $this->artisan('model:prune', ['--model' => [AbuseBlocklistEntry::class]])->assertSuccessful();

        $this->assertDatabaseMissing('abuse_blocklist_entries', ['id' => $expired->id]);
        $this->assertDatabaseHas('abuse_blocklist_entries', ['id' => $active->id]);
        $this->assertSame(2, AbuseBlocklistEntry::count());
    }

    public function test_self_service_refund_is_denied_for_an_email_of_a_deleted_account_with_a_purchase(): void
    {
        app(AbuseBlocklistService::class)->rememberDeletedWithPurchase(AbuseSignalKind::Email, 'ujra@example.com');
        $user = User::factory()->create(['email' => 'ujra@example.com']);

        $this->actingAs($user)
            ->post(route('subscription.refund'))
            ->assertRedirect(route('subscription.index'))
            ->assertSessionHas('info', __('subscription.refund_repeat_blocked'));
    }

    public function test_self_service_refund_is_denied_for_a_card_of_a_deleted_account_with_a_purchase(): void
    {
        app(AbuseBlocklistService::class)->rememberDeletedWithPurchase(AbuseSignalKind::Card, 'fp_old_card');
        $user = User::factory()->create();
        app(AbuseSignalService::class)->record($user, AbuseSignalKind::Card, 'fp_old_card');

        $this->actingAs($user)
            ->post(route('subscription.refund'))
            ->assertRedirect(route('subscription.index'))
            ->assertSessionHas('info', __('subscription.refund_repeat_blocked'));
    }

    public function test_email_change_to_a_banned_address_is_rejected(): void
    {
        app(AbuseBlocklistService::class)->blockBanned(AbuseSignalKind::Email, 'tiltott@example.com');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->patch(route('account.email.update'), [
                'email' => 'tiltott@example.com',
                'email_confirmation' => 'tiltott@example.com',
                'current_password' => 'password',
            ])
            ->assertSessionHasErrors('email');
    }

    private function reportAgainst(User $user): UserReport
    {
        return UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => $user->id,
            'reason' => ReportReason::Spam,
        ]);
    }

    private function givenAPastSubscription(User $user): void
    {
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_'.$user->id,
            'stripe_status' => 'canceled',
            'stripe_price' => 'price_test',
            'quantity' => 1,
            'ends_at' => now()->subDay(),
        ]);
    }

    /**
     * A "Jel-egyezések" fül egy lapja egyben kérdezi le a jelfajtákat: minden user a saját
     * egyezéseit kapja, a feloldott (cleared) jel nem számít.
     */
    public function test_banned_signal_kinds_are_matched_for_several_users_at_once(): void
    {
        $blocklist = app(AbuseBlocklistService::class);
        $blocklist->blockBanned(AbuseSignalKind::Card, 'fp_banned_card');
        $signals = app(AbuseSignalService::class);
        $matching = User::factory()->create();
        $clean = User::factory()->create();
        $cleared = User::factory()->create();
        $signals->recordAndEnforce($matching, AbuseSignalKind::Card, 'fp_banned_card');
        $signals->recordAndEnforce($clean, AbuseSignalKind::Card, 'fp_clean_card');
        $signals->recordAndEnforce($cleared, AbuseSignalKind::Card, 'fp_banned_card');
        $signals->clearSignalReview($cleared);

        $kinds = $signals->matchedBannedKindsFor(collect([$matching, $clean, $cleared]));

        $this->assertSame([$matching->id => [AbuseSignalKind::Card], $clean->id => [], $cleared->id => []], $kinds);
    }
}
