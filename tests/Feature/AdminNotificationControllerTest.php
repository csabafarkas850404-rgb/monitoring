<?php

namespace Tests\Feature;

use App\Jobs\BroadcastNotificationJob;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Services\UserNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminNotificationControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

    }

    protected function tearDown(): void
    {
        DynamoUserNotification::all()->each(fn (DynamoUserNotification $n) => $n->delete());

        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_search_finds_the_user_by_email(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create(['name' => 'Cél Elek']);

        $response = $this->actingAs($admin)->get('/admin/notifications?user_query='.urlencode($target->email));

        $response->assertOk();
        $response->assertSee('Cél Elek');
    }

    public function test_search_shows_not_found_for_an_unknown_query(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get('/admin/notifications?user_query=nincs-ilyen@example.com');

        $response->assertOk();
        $response->assertViewHas('foundUser', null);
    }

    public function test_send_to_user_creates_a_notification_for_that_user(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();

        $response = $this->actingAs($admin)->post('/admin/notifications/user', [
            'user_id' => $target->id,
            'title' => 'Fontos',
            'body' => 'Üzenet szövege',
            'url' => '/chat',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $list = app(UserNotificationService::class)->getForUser($target->id);
        $this->assertCount(1, $list);
        $this->assertSame('Fontos', $list->first()->title);
        $this->assertSame($admin->id, $list->first()->sender_admin_id);
    }

    public function test_send_to_user_requires_an_existing_user_id(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/admin/notifications/user', [
            'user_id' => 999999,
            'title' => 'Fontos',
            'body' => 'Üzenet szövege',
        ]);

        $response->assertSessionHasErrors('user_id');
    }

    public function test_send_to_all_dispatches_the_broadcast_job(): void
    {
        Bus::fake();
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/admin/notifications/all', [
            'title' => 'Mindenkinek',
            'body' => 'Üzenet szövege',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        Bus::assertDispatched(
            BroadcastNotificationJob::class,
            fn (BroadcastNotificationJob $job) => $job->title === 'Mindenkinek' && $job->senderAdminId === $admin->id,
        );
    }

    public static function invalidUrls(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'protocol-relative' => ['//evil.example/x'],
            'http' => ['http://example.com/x'],
            'backslash' => ['/\\evil.example'],
            'plain text' => ['chat'],
        ];
    }

    #[DataProvider('invalidUrls')]
    public function test_the_notification_link_must_be_an_internal_path_or_https_url(string $url): void
    {
        Bus::fake();
        $target = User::factory()->create();

        $this->actingAs($this->admin())->post('/admin/notifications/all', ['title' => 'T', 'body' => 'B', 'url' => $url])
            ->assertSessionHasErrors('url');
        $this->actingAs($this->admin())->post('/admin/notifications/user', ['user_id' => $target->id, 'title' => 'T', 'body' => 'B', 'url' => $url])
            ->assertSessionHasErrors('url');

        Bus::assertNotDispatched(BroadcastNotificationJob::class);
    }

    public function test_internal_paths_and_https_links_are_accepted(): void
    {
        Bus::fake();
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/notifications/all', ['title' => 'A', 'body' => 'B', 'url' => '/chat'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/notifications/all', ['title' => 'C', 'body' => 'D', 'url' => 'https://example.com/x'])->assertSessionHasNoErrors();

        Bus::assertDispatchedTimes(BroadcastNotificationJob::class, 2);
    }

    public function test_the_same_broadcast_is_not_sent_twice_in_a_row(): void
    {
        Bus::fake();
        $admin = $this->admin();
        $payload = ['title' => 'Mindenkinek', 'body' => 'Üzenet szövege'];

        $this->actingAs($admin)->post('/admin/notifications/all', $payload)->assertSessionHas('success');
        $this->actingAs($admin)->post('/admin/notifications/all', $payload)->assertSessionHas('error', __('admin.notifications.duplicate_broadcast'));

        Bus::assertDispatchedTimes(BroadcastNotificationJob::class, 1);
    }

    public function test_sending_to_a_user_is_audited_with_the_admin_as_actor(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->actingAs($admin)->post('/admin/notifications/user', [
            'user_id' => $target->id,
            'title' => 'Fontos',
            'body' => 'Üzenet szövege',
        ])->assertRedirect();

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'admin_notification_sent'
            && $job->auditableType === User::class
            && $job->auditableId === (string) $target->id
            && $job->userId === $admin->id
            && $job->newValues === ['title' => 'Fontos', 'body' => 'Üzenet szövege', 'url' => null]);
    }

    public function test_a_broadcast_is_audited_once_and_a_blocked_duplicate_is_not(): void
    {
        $admin = $this->admin();
        Bus::fake([RecordHybridAuditLogJob::class, BroadcastNotificationJob::class]);
        $payload = ['title' => 'Mindenkinek', 'body' => 'Közlemény', 'url' => '/chat'];

        $this->actingAs($admin)->post('/admin/notifications/all', $payload)->assertSessionHas('success');
        $this->actingAs($admin)->post('/admin/notifications/all', $payload)->assertSessionHas('error');

        $this->assertCount(1, Bus::dispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'admin_broadcast_sent'));
        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'admin_broadcast_sent'
            && $job->auditableType === 'AdminBroadcast'
            && $job->userId === $admin->id
            && $job->newValues['title'] === 'Mindenkinek');
    }
}
