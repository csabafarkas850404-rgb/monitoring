<?php

namespace Tests\Feature;

use App\DTOs\BillingAddressData;
use App\Enums\AppealStatus;
use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Enums\SupportTicketAuthorType;
use App\Models\BillingAccount;
use App\Models\DynamoFcmToken;
use App\Models\DynamoUserNotification;
use App\Models\Profile;
use App\Models\RefreshToken;
use App\Models\SocialAccount;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserRegion;
use App\Models\UserReport;
use App\Models\UserReportAppeal;
use App\Services\AccountDeletionService;
use App\Services\AccountResidualDataService;
use App\Support\SortableId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A fióktörlés (AccountDeletionService) után nem maradhat bent személyes adat azokon a tárhelyeken,
 * ahol nincs rá megőrzési ok - és az admin "Törölt fiók ellenőrzése" oldal (AdminUserController::deletedData()) ezt jelzi.
 */
class AccountResidualDataTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        DynamoFcmToken::where('user_id', 9001)->withIndex('user_id-index')->get()->each->delete();
        DynamoUserNotification::deleteAllFor(9001);

        parent::tearDown();
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function userWithData(): array
    {
        $user = User::factory()->create(['id' => 9001, 'name' => 'Valódi Név', 'email' => 'valodi@example.com', 'phone' => '+36201234567']);
        $other = User::factory()->create();

        $user->profile ?? Profile::factory()->create(['user_id' => $user->id]);
        $user->profile()->update(['discover_age_min' => 20, 'discover_age_max' => 30]);
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-1']);
        RefreshToken::factory()->create(['user_id' => $user->id]);
        UserRegion::create(['user_id' => $user->id, 'region_code' => 'EU', 'switched_at' => now()]);
        UserBlock::create(['blocker_id' => $user->id, 'blocked_id' => $other->id]);
        UserBlock::create(['blocker_id' => $other->id, 'blocked_id' => $user->id]);

        $own = SupportTicket::create(['user_id' => $user->id, 'subject' => 'Titkos', 'original_locale' => 'hu', 'original_body' => 'Személyes szöveg', 'status' => 'open']);
        SupportTicketReply::create(['support_ticket_id' => $own->id, 'author_type' => SupportTicketAuthorType::Admin, 'author_id' => $other->id, 'body' => 'Válasz']);
        SupportTicket::create(['guest_email' => 'Valodi@Example.com', 'subject' => 'Vendégként', 'original_locale' => 'hu', 'original_body' => 'Szöveg', 'status' => 'open']);
        SupportTicket::create(['guest_email' => 'masik@example.com', 'subject' => 'Más jegye', 'original_locale' => 'hu', 'original_body' => 'Szöveg', 'status' => 'open']);

        // A user bejelentőként (saját szöveg + kétoldalú beszélgetés-pillanatkép) és bejelentettként is szerepel.
        UserReport::create([
            'reporter_id' => $user->id,
            'reported_user_id' => $other->id,
            'reason' => 'spam',
            'description' => 'A saját szövegem',
            'evidence_snapshot' => [
                ['sender_id' => $user->id, 'recipient_id' => $other->id, 'body' => 'Az én üzenetem', 'created_at' => now()->toIso8601String()],
                ['sender_id' => $other->id, 'recipient_id' => $user->id, 'body' => 'A másik üzenete', 'created_at' => now()->toIso8601String()],
            ],
            'status' => 'pending',
        ]);
        $about = UserReport::create([
            'reporter_id' => $other->id,
            'reported_user_id' => $user->id,
            'reason' => 'spam',
            'description' => 'rólam',
            'evidence_snapshot' => [['sender_id' => $user->id, 'recipient_id' => $other->id, 'body' => 'Üzenet', 'created_at' => now()->toIso8601String()]],
            'resolution_note' => 'Döntési megjegyzés',
            'status' => 'pending',
        ]);
        $about->forceFill(['ai_summary' => 'AI összefoglaló'])->save();
        UserReportAppeal::create(['user_id' => $user->id, 'user_report_id' => $about->id, 'message' => 'Fellebbezésem szövege', 'admin_response' => 'Válasz']);
        BillingAccount::create(['user_id' => $user->id, 'name' => 'Valódi Név', 'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Nagy Lajos u. 12.')]);

        DynamoFcmToken::register($user->id, 'token-9001');
        (new DynamoUserNotification([
            'user_id' => $user->id,
            'sort_key' => SortableId::make(now()),
            'type' => 'system',
            'title' => 'Értesítés',
            'body' => 'Személyes tartalom',
            'created_at' => now()->toIso8601String(),
        ]))->save();

        return [$user, $other];
    }

    public function test_a_deleted_account_keeps_nothing_that_should_be_gone(): void
    {
        [$user] = $this->userWithData();

        app(AccountDeletionService::class)->deleteAccount($user->fresh());

        $rows = app(AccountResidualDataService::class)->inspect($user->id);
        $problems = array_values(array_filter($rows, fn (array $row) => ! $row['ok']));

        $this->assertSame([], $problems);
        $this->assertSame(1, SupportTicket::where('guest_email', 'masik@example.com')->count(), 'Más jegyét nem törölhetjük.');
        $this->assertSame(0, SupportTicket::whereNull('user_id')->where('guest_email', 'Valodi@Example.com')->count());
    }

    public function test_the_admin_page_confirms_a_clean_deletion_and_flags_a_live_account(): void
    {
        [$user] = $this->userWithData();
        $admin = User::factory()->useradmin()->create();

        $this->actingAs($admin)->get(route('admin.users.deleted-data', ['user_query' => $user->id]))
            ->assertOk()
            ->assertDontSee(__('admin.deleted_data.summary_ok'))
            ->assertSee(__('admin.deleted_data.detail.not_deleted'));

        app(AccountDeletionService::class)->deleteAccount($user->fresh());

        $this->actingAs($admin)->get(route('admin.users.deleted-data', ['user_query' => $user->id]))
            ->assertOk()
            ->assertSee(__('admin.deleted_data.summary_ok'));
    }

    public function test_the_admin_page_finds_the_deleted_user_by_the_anonymized_email(): void
    {
        [$user] = $this->userWithData();
        app(AccountDeletionService::class)->deleteAccount($user->fresh());

        $this->actingAs(User::factory()->useradmin()->create())
            ->get(route('admin.users.deleted-data', ['user_query' => 'deleted-'.$user->id.'@deleted.local']))
            ->assertOk()
            ->assertSee(__('admin.deleted_data.summary_ok'));
    }

    public function test_the_admin_page_does_not_show_raw_personal_values(): void
    {
        [$user] = $this->userWithData();
        app(AccountDeletionService::class)->deleteAccount($user->fresh());

        $this->actingAs(User::factory()->useradmin()->create())
            ->get(route('admin.users.deleted-data', ['user_query' => $user->id]))
            ->assertOk()
            ->assertSee('V********v')
            ->assertDontSee('Valódi Név')
            ->assertDontSee('valodi@example.com');
    }

    public function test_the_admin_page_reports_an_unknown_user_and_rejects_non_admins(): void
    {
        $this->actingAs(User::factory()->useradmin()->create())
            ->get(route('admin.users.deleted-data', ['user_query' => '999999']))
            ->assertOk()
            ->assertSee(__('admin.deleted_data.not_found'));

        $this->actingAs(User::factory()->create())
            ->get(route('admin.users.deleted-data'))
            ->assertForbidden();
    }

    public function test_the_retained_records_are_listed_with_masked_personal_values(): void
    {
        [$user] = $this->userWithData();
        app(AccountDeletionService::class)->deleteAccount($user->fresh());

        $billing = collect(app(AccountResidualDataService::class)->inspect($user->id))->firstWhere('location', 'MySQL billing_accounts');

        $this->assertSame(1, $billing['count']);
        $this->assertStringContainsString('V********v', $billing['detail']);
        $this->assertStringNotContainsString('Valódi Név', $billing['detail']);
    }

    public function test_reports_and_appeals_keep_their_skeleton_but_lose_the_personal_content(): void
    {
        [$user, $other] = $this->userWithData();

        app(AccountDeletionService::class)->deleteAccount($user->fresh());

        $asReporter = UserReport::where('reporter_id', $user->id)->sole();
        $this->assertSame('spam', $asReporter->reason->value);
        $this->assertNull($asReporter->description);
        $this->assertSame('', $asReporter->evidence_snapshot[0]['body'], 'A törölt user saját üzenete kitakarva.');
        $this->assertSame('A másik üzenete', $asReporter->evidence_snapshot[1]['body'], 'A másik fél üzenete bizonyíték marad.');

        $asReported = UserReport::where('reported_user_id', $user->id)->sole();
        $this->assertSame('spam', $asReported->reason->value);
        $this->assertNull($asReported->description);
        $this->assertNull($asReported->evidence_snapshot);
        $this->assertNull($asReported->ai_summary);
        $this->assertNull($asReported->resolution_note);

        $appeal = UserReportAppeal::where('user_id', $user->id)->sole();
        $this->assertSame('', $appeal->message);
        $this->assertNull($appeal->admin_response);
        $this->assertSame($other->id, $asReported->reporter_id);
    }

    /**
     * A törölt fiók elleni függő bejelentés és a fiók függő fellebbezése tárgytalan - lezárul,
     * hogy ne maradjon örökre a moderációs sorban; a törölt user SAJÁT bejelentése (egy élő
     * fiók ellen) viszont elbírálandó marad, és egy már eldöntött jelentés sem változik.
     */
    public function test_pending_reports_against_and_the_pending_appeal_of_a_deleted_account_are_closed(): void
    {
        [$user, $other] = $this->userWithData();
        $actioned = UserReport::create([
            'reporter_id' => $other->id,
            'reported_user_id' => $user->id,
            'reason' => ReportReason::Harassment,
            'status' => ReportStatus::Actioned,
        ]);

        app(AccountDeletionService::class)->deleteAccount($user->fresh());

        $asReporter = UserReport::where('reporter_id', $user->id)->sole();
        $this->assertSame(ReportStatus::Pending, $asReporter->status);

        $closed = UserReport::where('reported_user_id', $user->id)->where('id', '!=', $actioned->id)->sole();
        $this->assertSame(ReportStatus::Dismissed, $closed->status);
        $this->assertNotNull($closed->reviewed_at);
        $this->assertNull($closed->reviewed_by);
        $this->assertNull($closed->resolution_note);

        $this->assertSame(ReportStatus::Actioned, $actioned->fresh()->status);
        $this->assertSame(AppealStatus::Denied, UserReportAppeal::where('user_id', $user->id)->sole()->status);
    }
}
