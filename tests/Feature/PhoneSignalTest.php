<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Enums\AbuseSignalKind;
use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\User;
use App\Models\UserAbuseSignal;
use App\Models\UserReport;
use App\Notifications\AccountSuspendedNotification;
use App\Services\AbuseBlocklistService;
use App\Services\AbuseSignalService;
use App\Services\AccountDeletionService;
use App\Services\UserSafetyService;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * A telefon-jel (igazolt telefonszám hash-e) és az admin "Jel-egyezések" fül tesztjei -
 * lásd AbuseSignalService, AdminReportController.
 */
class PhoneSignalTest extends TestCase
{
    use RefreshDatabase;

    private const string PHONE = '+36301234567';

    /**
     * @var list<string>
     */
    private array $sentMessages = [];

    protected function setUp(): void
    {
        parent::setUp();

        // A telefonszám-útvonalak friss megerősítést kérnek (password.confirm).
        $this->withSession(['auth.password_confirmed_at' => time()]);

        config(['login.methods.sms' => true, 'login.sms.allowed_countries' => ['HU']]);

        $this->app->instance(SmsSender::class, new class($this->sentMessages) implements SmsSender
        {
            /**
             * @param  list<string>  $sentMessages
             */
            public function __construct(private array &$sentMessages) {}

            public function send(string $phoneNumber, string $message): void
            {
                $this->sentMessages[] = $message;
            }
        });
    }

    private function verifyPhoneOnAccountPage(User $user, string $phone = self::PHONE): void
    {
        $this->actingAs($user)->post('/account/phone', ['phone' => $phone]);
        preg_match('/\d{6}/', end($this->sentMessages), $matches);
        $this->actingAs($user)->post('/account/phone/verify', ['code' => $matches[0]])->assertRedirect(route('account.edit'));
    }

    public function test_verifying_a_phone_on_the_account_page_stores_only_its_hash(): void
    {
        $user = User::factory()->create();

        $this->verifyPhoneOnAccountPage($user);

        $signal = UserAbuseSignal::where('user_id', $user->id)->sole();
        $this->assertSame(AbuseSignalKind::Phone, $signal->kind);
        $this->assertSame(AbuseBlocklistService::hash(AbuseSignalKind::Phone, self::PHONE), $signal->value_hash);
        $this->assertStringNotContainsString('36301234567', $signal->value_hash);
        $this->assertNull($user->fresh()->restricted_at);
    }

    public function test_verifying_a_banned_phone_restricts_the_account(): void
    {
        app(AbuseBlocklistService::class)->blockBanned(AbuseSignalKind::Phone, self::PHONE);
        $user = User::factory()->create();

        $this->verifyPhoneOnAccountPage($user);

        $this->assertNotNull($user->fresh()->restricted_at);
        $this->assertNull($user->fresh()->suspended_at);
        $this->assertSame([AbuseSignalKind::Phone], app(AbuseSignalService::class)->matchedBannedKinds($user));
    }

    public function test_suspending_a_user_bans_the_current_verified_phone_even_without_a_stored_signal(): void
    {
        $user = User::factory()->create();
        $user->setVerifiedPhone(self::PHONE);
        $user->save();

        app(UserSafetyService::class)->suspend($this->reportAgainst($user), 'spam');

        $this->assertTrue(app(AbuseBlocklistService::class)->isBanned(AbuseSignalKind::Phone, self::PHONE));
    }

    public function test_unsuspending_lifts_the_phone_ban(): void
    {
        $user = User::factory()->create();
        $user->setVerifiedPhone(self::PHONE);
        $user->save();
        $safety = app(UserSafetyService::class);

        $safety->suspend($this->reportAgainst($user), 'spam');
        $safety->unsuspend($user->id);

        $this->assertFalse(app(AbuseBlocklistService::class)->isBanned(AbuseSignalKind::Phone, self::PHONE));
    }

    public function test_deleting_a_suspended_account_keeps_the_phone_ban_although_the_phone_is_wiped(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $user->setVerifiedPhone(self::PHONE);
        $user->forceFill(['suspended_at' => now()])->save();

        app(AccountDeletionService::class)->deleteAccount($user);

        $this->assertNull($user->fresh()->phone);
        $this->assertTrue(app(AbuseBlocklistService::class)->isBanned(AbuseSignalKind::Phone, self::PHONE));
    }

    public function test_deleting_an_account_with_a_purchase_does_not_keep_the_phone(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $user->setVerifiedPhone(self::PHONE);
        $user->save();
        $user->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_ph_1', 'stripe_status' => 'canceled', 'stripe_price' => 'price_test', 'quantity' => 1, 'ends_at' => now()->subDay()]);

        app(AccountDeletionService::class)->deleteAccount($user);

        $blocklist = app(AbuseBlocklistService::class);
        $this->assertFalse($blocklist->isBanned(AbuseSignalKind::Phone, self::PHONE));
        $this->assertFalse($blocklist->hadDeletedAccountWithPurchase(AbuseSignalKind::Phone, self::PHONE));
    }

    public function test_the_phone_hash_differs_from_the_users_phone_hash_column(): void
    {
        $this->assertNotSame(PhoneNumber::hash(self::PHONE), AbuseBlocklistService::hash(AbuseSignalKind::Phone, self::PHONE));
    }

    public function test_the_signals_tab_lists_only_restricted_users_matching_a_banned_signal(): void
    {
        $flagged = $this->flaggedUser('Gyanus Gábor');
        User::factory()->create(['name' => 'Ártatlan Ági']);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.reports.index', ['tab' => 'signals']))
            ->assertOk()
            ->assertSee('Gyanus Gábor')
            ->assertSee(__('admin.reports.signal_kinds.phone'))
            ->assertDontSee('Ártatlan Ági');

        $this->assertNotNull($flagged->fresh()->restricted_at);
    }

    public function test_a_regular_user_cannot_open_the_signals_tab_or_act_on_it(): void
    {
        $flagged = $this->flaggedUser();
        $regular = User::factory()->create();

        $this->actingAs($regular)->get(route('admin.reports.index', ['tab' => 'signals']))->assertForbidden();
        $this->actingAs($regular)->post(route('admin.reports.signals.clear', $flagged->id))->assertForbidden();
        $this->actingAs($regular)->post(route('admin.reports.signals.suspend', $flagged->id))->assertForbidden();
    }

    public function test_the_admin_can_clear_a_false_match(): void
    {
        $flagged = $this->flaggedUser();

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.reports.signals.clear', $flagged->id))
            ->assertRedirect(route('admin.reports.index', ['tab' => 'signals']))
            ->assertSessionHas('success', __('admin.reports.signal_cleared'));

        $this->assertNull($flagged->fresh()->restricted_at);
        $this->assertFalse(app(AbuseSignalService::class)->usersAwaitingSignalReview()->whereKey($flagged->id)->exists());
    }

    public function test_the_admin_can_suspend_a_genuine_match_which_creates_an_actioned_report_and_notifies_the_user(): void
    {
        Notification::fake();
        $flagged = $this->flaggedUser();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.reports.signals.suspend', $flagged->id), ['resolution_note' => 'Ugyanaz a telefonszám.'])
            ->assertRedirect(route('admin.reports.index', ['tab' => 'signals']))
            ->assertSessionHas('success', __('admin.reports.signal_suspended'));

        $flagged->refresh();
        $this->assertNotNull($flagged->suspended_at);
        $report = UserReport::findOrFail($flagged->suspended_by_report_id);
        $this->assertSame(ReportStatus::Actioned, $report->status);
        $this->assertSame(ReportReason::Other, $report->reason);
        $this->assertSame($admin->id, $report->reviewed_by);
        $this->assertSame('Ugyanaz a telefonszám.', $report->resolution_note);
        Notification::assertSentTo($flagged, AccountSuspendedNotification::class);
    }

    public function test_acting_on_a_user_who_is_not_awaiting_review_is_rejected(): void
    {
        $other = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.reports.signals.suspend', $other->id))
            ->assertRedirect(route('admin.reports.index', ['tab' => 'signals']))
            ->assertSessionHas('error', __('admin.reports.signal_gone'));

        $this->assertNull($other->fresh()->suspended_at);
    }

    private function reportAgainst(User $user): UserReport
    {
        return UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => $user->id,
            'reason' => ReportReason::Spam,
        ]);
    }

    private function flaggedUser(string $name = 'Gyanus Gábor'): User
    {
        app(AbuseBlocklistService::class)->blockBanned(AbuseSignalKind::Phone, self::PHONE);
        $user = User::factory()->create(['name' => $name]);
        app(AbuseSignalService::class)->recordAndEnforce($user, AbuseSignalKind::Phone, self::PHONE);

        return $user;
    }
}
