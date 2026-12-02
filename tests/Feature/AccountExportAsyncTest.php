<?php

namespace Tests\Feature;

use App\Enums\AccountExportStatus;
use App\Jobs\GenerateAccountExportJob;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\AccountExport;
use App\Models\DynamoMessage;
use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Notifications\AccountExportReadyNotification;
use App\Services\AccountDeletionService;
use App\Services\AccountExportRequestService;
use App\Services\AccountExportService;
use App\Services\ChatService;
use App\Services\MatchesService;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Az aszinkron GDPR adatexport: kérés (web), a GenerateAccountExportJob, letöltés, értesítés,
 * fióktörlés. Az API-s és a kaput érintő eseteket lásd Api\AccountSettingsControllerTest és
 * LegalCompliance\LegalAcceptanceHardeningTest, a prune parancsot PruneAccountExportsCommandTest.
 */
class AccountExportAsyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('hu');
        Storage::fake('s3_exports');
    }

    protected function tearDown(): void
    {
        DynamoMessage::all()->each(fn (DynamoMessage $message) => $message->delete());
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());
        DynamoUserLike::all()->each(fn (DynamoUserLike $like) => $like->delete());

        parent::tearDown();
    }

    private function runJob(User $user): GenerateAccountExportJob
    {
        $job = new GenerateAccountExportJob($user->id);
        $job->handle(app(AccountExportService::class));

        return $job;
    }

    private function readyExport(User $user, string $contents = '{"x":1}', ?string $path = null): AccountExport
    {
        $path ??= "account-exports/{$user->id}/ready.json";
        Storage::disk('s3_exports')->put($path, $contents);

        return AccountExport::create([
            'user_id' => $user->id,
            'status' => AccountExportStatus::Ready,
            'path' => $path,
            'size_bytes' => strlen($contents),
            'requested_at' => now()->subMinute(),
            'completed_at' => now(),
            'expires_at' => now()->addDays(7),
        ]);
    }

    public function test_the_request_creates_the_row_dispatches_the_job_and_audits_the_ip(): void
    {
        Bus::fake([GenerateAccountExportJob::class, RecordHybridAuditLogJob::class]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->post(route('account.export'))
            ->assertRedirect(route('account.edit'))
            ->assertSessionHas('success');

        $export = AccountExport::findOrFail($user->id);
        $this->assertSame(AccountExportStatus::Pending, $export->status);
        $this->assertNull($export->path);
        Bus::assertDispatched(GenerateAccountExportJob::class, fn (GenerateAccountExportJob $job): bool => $job->userId === $user->id && $job->queue === 'default');
        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'account_export_requested'
            && $job->auditableId === (string) $user->id
            && $job->userId === $user->id
            && $job->ipAddress === '203.0.113.7');
    }

    public function test_a_second_request_while_pending_does_not_dispatch_again(): void
    {
        Bus::fake([GenerateAccountExportJob::class, RecordHybridAuditLogJob::class]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('account.export'));
        $this->actingAs($user)->post(route('account.export'))->assertRedirect(route('account.edit'))->assertSessionHas('error');

        Bus::assertDispatchedTimes(GenerateAccountExportJob::class, 1);
        $this->assertCount(1, Bus::dispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'account_export_requested'));
    }

    public function test_a_stuck_pending_export_can_be_requested_again(): void
    {
        Bus::fake([GenerateAccountExportJob::class, RecordHybridAuditLogJob::class]);
        $user = User::factory()->create();
        app(AccountExportRequestService::class)->request($user);

        $this->travel(config('account-export.stale_after_minutes') + 1)->minutes();
        [, $started] = app(AccountExportRequestService::class)->request($user);

        $this->assertTrue($started);
        Bus::assertDispatchedTimes(GenerateAccountExportJob::class, 2);
    }

    public function test_the_request_is_throttled_to_three_per_hour(): void
    {
        Bus::fake([GenerateAccountExportJob::class, RecordHybridAuditLogJob::class]);
        $user = User::factory()->create();

        foreach (range(1, 3) as $ignored) {
            $this->actingAs($user)->post(route('account.export'))->assertRedirect(route('account.edit'));
        }

        $this->actingAs($user)->post(route('account.export'))->assertStatus(429);
    }

    public function test_a_guest_cannot_request_or_download(): void
    {
        $this->post(route('account.export'))->assertRedirect(route('login'));
        $this->get(route('account.export.download'))->assertRedirect(route('login'));
    }

    public function test_the_job_writes_the_same_document_the_service_produces_and_marks_the_export_ready(): void
    {
        Notification::fake();
        config(['account-export.message_page_size' => 2]);
        $user = User::factory()->create(['name' => 'Teszt Elek']);
        AccountExport::create(['user_id' => $user->id, 'status' => AccountExportStatus::Pending, 'requested_at' => now()]);

        $job = $this->runJob($user);

        $export = AccountExport::findOrFail($user->id);
        $this->assertSame(AccountExportStatus::Ready, $export->status);
        $this->assertSame($job->objectKey, $export->path);
        $this->assertStringStartsWith("account-exports/{$user->id}/", $export->path);
        Storage::disk('s3_exports')->assertExists($export->path);
        $contents = Storage::disk('s3_exports')->get($export->path);
        $this->assertSame(strlen($contents), $export->size_bytes);
        $this->assertTrue($export->completed_at->isToday());
        $this->assertEquals(now()->addDays(7)->toDateString(), $export->expires_at->toDateString());

        $stream = fopen('php://temp', 'w+b');
        app(AccountExportService::class)->writeTo($user->fresh(), $stream);
        rewind($stream);
        $this->assertSame(json_decode(stream_get_contents($stream), true), json_decode($contents, true));
        $this->assertSame('Teszt Elek', json_decode($contents, true)['profil']['nev']);
    }

    public function test_the_export_file_holds_the_messages_of_several_matches_across_dynamo_pages(): void
    {
        Notification::fake();
        config(['account-export.message_page_size' => 2]);
        $user = User::factory()->create();
        [$peerOne, $peerTwo, $peerThree] = User::factory()->count(3)->create();
        foreach ([$peerOne, $peerTwo, $peerThree] as $peer) {
            app(MatchesService::class)->createMatch($user->id, $peer->id);
        }
        $chat = app(ChatService::class);
        foreach (range(1, 5) as $number) {
            $chat->sendMessage($user->id, $peerOne->id, "egy-{$number}");
        }
        $chat->sendMessage($peerTwo->id, $user->id, 'ketto-1');
        AccountExport::create(['user_id' => $user->id, 'status' => AccountExportStatus::Pending, 'requested_at' => now()]);

        $this->runJob($user);

        $matches = collect(json_decode(Storage::disk('s3_exports')->get(AccountExport::find($user->id)->path), true)['matchek_es_uzenetek'])
            ->keyBy('matchelt_felhasznalo_id');
        $this->assertCount(3, $matches);
        $this->assertSame(['egy-1', 'egy-2', 'egy-3', 'egy-4', 'egy-5'], array_column($matches[$peerOne->id]['uzenetek'], 'szoveg'));
        $this->assertSame([], $matches[$peerThree->id]['uzenetek']);
        $this->assertSame(['ketto-1'], array_column($matches[$peerTwo->id]['uzenetek'], 'szoveg'));
    }

    public function test_the_job_notifies_the_user_when_the_file_is_ready(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        AccountExport::create(['user_id' => $user->id, 'status' => AccountExportStatus::Pending, 'requested_at' => now()]);

        $this->runJob($user);

        Notification::assertSentTo($user, AccountExportReadyNotification::class, function (AccountExportReadyNotification $notification) use ($user): bool {
            $mail = $notification->toMail($user);
            $rendered = (string) $mail->render();

            return $notification->viaQueues() === ['mail' => 'mail']
                && $notification->via($user) === ['mail']
                && str_contains($rendered, route('account.export.download'))
                && str_contains($rendered, $notification->export->expires_at->format('Y.m.d. H:i'));
        });
    }

    public function test_a_new_export_replaces_the_previous_file_after_the_new_one_is_written(): void
    {
        Notification::fake();
        Bus::fake([GenerateAccountExportJob::class, RecordHybridAuditLogJob::class]);
        $user = User::factory()->create();
        $old = $this->readyExport($user, '{"old":true}');
        $oldPath = $old->path;

        [, $started] = app(AccountExportRequestService::class)->request($user);
        $this->assertTrue($started);
        // Amíg az új nem kész, a sor Pending, de a régi fájl még megvan.
        $this->assertSame(AccountExportStatus::Pending, $old->fresh()->status);
        Storage::disk('s3_exports')->assertExists($oldPath);

        $job = $this->runJob($user);

        $export = $old->fresh();
        $this->assertSame($job->objectKey, $export->path);
        $this->assertNotSame($oldPath, $export->path);
        Storage::disk('s3_exports')->assertMissing($oldPath);
        Storage::disk('s3_exports')->assertExists($export->path);
    }

    public function test_the_job_stops_quietly_for_a_deleted_user(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        AccountExport::create(['user_id' => $user->id, 'status' => AccountExportStatus::Pending, 'requested_at' => now()]);
        $user->forceDelete();

        $this->runJob($user);

        $this->assertSame([], Storage::disk('s3_exports')->allFiles());
        Notification::assertNothingSent();
    }

    public function test_the_job_skips_an_export_that_is_already_finished(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $export = $this->readyExport($user);

        $this->runJob($user);

        $this->assertSame('account-exports/'.$user->id.'/ready.json', $export->fresh()->path);
        Notification::assertNothingSent();
    }

    public function test_a_file_written_for_a_user_deleted_meanwhile_is_removed(): void
    {
        Notification::fake();
        Queue::fake();
        $user = User::factory()->create();
        AccountExport::create(['user_id' => $user->id, 'status' => AccountExportStatus::Pending, 'requested_at' => now()]);

        // A fióktörlés a sort a feltöltés előtt törli: a job ne hagyjon árva fájlt.
        $this->mock(AccountExportService::class, function ($mock) use ($user): void {
            $mock->shouldReceive('writeTo')->once()->andReturnUsing(function ($ignored, $stream) use ($user): void {
                fwrite($stream, '{}');
                AccountExport::whereKey($user->id)->delete();
            });
        });

        $job = new GenerateAccountExportJob($user->id);
        $job->handle(app(AccountExportService::class));

        $this->assertSame([], Storage::disk('s3_exports')->allFiles());
        Notification::assertNothingSent();
    }

    public function test_a_failed_job_marks_the_export_failed_and_leaves_no_file(): void
    {
        $user = User::factory()->create();
        $this->readyExport($user);
        AccountExport::whereKey($user->id)->update(['status' => AccountExportStatus::Pending]);
        $job = new GenerateAccountExportJob($user->id);
        Storage::disk('s3_exports')->put($job->objectKey, 'partial');

        $job->failed(new Exception('boom'));

        $export = AccountExport::findOrFail($user->id);
        $this->assertSame(AccountExportStatus::Failed, $export->status);
        $this->assertNull($export->path);
        $this->assertNull($export->expires_at);
        $this->assertSame([], Storage::disk('s3_exports')->allFiles());
    }

    public function test_the_job_takes_its_settings_from_the_config(): void
    {
        config(['account-export.tries' => 5, 'account-export.timeout' => 33, 'account-export.backoff' => [7, 9]]);

        $job = new GenerateAccountExportJob(1);

        $this->assertSame(5, $job->tries);
        $this->assertSame(33, $job->timeout);
        $this->assertSame([7, 9], $job->backoff());
    }

    public function test_the_owner_downloads_the_ready_file_and_the_download_is_audited_with_the_ip(): void
    {
        Bus::fake([RecordHybridAuditLogJob::class]);
        $user = User::factory()->create();
        $this->readyExport($user, '{"adat":"ertek"}');

        $response = $this->actingAs($user)
            ->withServerVariables(['REMOTE_ADDR' => '198.51.100.4'])
            ->get(route('account.export.download'))
            ->assertOk();

        $this->assertSame('{"adat":"ertek"}', $response->streamedContent());
        $this->assertSame('attachment; filename=adataim-'.now()->format('Y-m-d').'.json', $response->headers->get('Content-Disposition'));
        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'account_exported'
            && $job->auditableId === (string) $user->id
            && $job->userId === $user->id
            && $job->ipAddress === '198.51.100.4'
            && $job->context['source'] === 'web:account.export.download');
    }

    public function test_another_user_cannot_download_the_file(): void
    {
        $owner = User::factory()->create();
        $this->readyExport($owner);

        $this->actingAs(User::factory()->create())->get(route('account.export.download'))->assertNotFound();
    }

    public function test_the_download_is_404_unless_the_export_is_ready_and_unexpired(): void
    {
        Bus::fake([RecordHybridAuditLogJob::class]);
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('account.export.download'))->assertNotFound();

        $export = $this->readyExport($user);
        $export->forceFill(['status' => AccountExportStatus::Processing])->save();
        $this->actingAs($user)->get(route('account.export.download'))->assertNotFound();

        $export->forceFill(['status' => AccountExportStatus::Ready, 'expires_at' => now()->subSecond()])->save();
        $this->actingAs($user)->get(route('account.export.download'))->assertNotFound();

        Bus::assertNotDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'account_exported');
    }

    public function test_the_account_page_shows_the_state_of_the_export(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('account.edit'))
            ->assertOk()
            ->assertSee(__('account.export_request'))
            ->assertDontSee('data-export-pending', false);

        $export = AccountExport::create(['user_id' => $user->id, 'status' => AccountExportStatus::Pending, 'requested_at' => now()]);
        $this->actingAs($user)->get(route('account.edit'))->assertSee('data-export-pending', false)->assertSee(__('account.export_pending'));

        $export->forceFill(['status' => AccountExportStatus::Failed])->save();
        $this->actingAs($user)->get(route('account.edit'))->assertSee('data-export-failed', false)->assertSee(__('account.export_retry'));

        Storage::disk('s3_exports')->put('account-exports/x.json', '{}');
        $export->forceFill(['status' => AccountExportStatus::Ready, 'path' => 'account-exports/x.json', 'expires_at' => now()->addDay()])->save();
        $this->actingAs($user)->get(route('account.edit'))->assertSee('data-export-ready', false)->assertSee(route('account.export.download'), false);
    }

    public function test_deleting_the_account_removes_the_export_file_and_row(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $export = $this->readyExport($user);

        app(AccountDeletionService::class)->deleteAccount($user);

        $this->assertDatabaseMissing('account_exports', ['user_id' => $user->id]);
        Storage::disk('s3_exports')->assertMissing($export->path);
    }
}
