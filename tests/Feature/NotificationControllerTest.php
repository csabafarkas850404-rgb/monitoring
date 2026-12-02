<?php

namespace Tests\Feature;

use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Models\UserLocation;
use App\Services\UserLocationService;
use App\Services\UserNotificationService;
use App\Support\Cities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class NotificationControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Az oldal a Platinum kézi helyzetet is mutatja (user_locations,
        // lásd UserLocationService::manualCityId()).
        Artisan::call('locations:create-table');
    }

    protected function tearDown(): void
    {
        DynamoUserNotification::all()->each(fn (DynamoUserNotification $n) => $n->delete());
        UserLocation::query()->delete();

        // A getUnreadCount() a számlálót Redisbe cache-eli - a user id-k
        // tesztenként újrahasznosulnak, egy itt maradt kulcs egy későbbi
        // teszt állítását rontaná el (a DB-t a parent::tearDown() görgeti
        // vissza, itt még olvasható).
        foreach (User::pluck('id') as $userId) {
            Redis::del("notifications:unread_count:{$userId}");
        }

        parent::tearDown();
    }

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get('/notifications')->assertRedirect(route('login'));
    }

    /**
     * A /notifications oldal NEM az értesítések listáját mutatja (azt a
     * harang-legördülő adja, lásd recent()) - a push/helyzet-megosztás
     * beállításait rendereli, lásd resources/views/notifications/index.blade.php.
     */
    public function test_index_renders_the_notification_settings_page(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/notifications');

        $response->assertOk();
        $response->assertSee(__('account.location_sharing_title'));
        $response->assertSee(__('notifications.push_title'));
    }

    public function test_a_non_platinum_user_sees_the_upsell_instead_of_the_location_picker(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/notifications');

        $response->assertSee(__('account.manual_location_upsell'));
        $response->assertDontSee('id="manual-location-form"', false);
    }

    public function test_a_platinum_user_sees_the_location_picker_with_the_current_city_selected(): void
    {
        config(['services.stripe.plans.platinum' => 'price_platinum_test']);
        $user = User::factory()->create(['default_country_code' => 'HU']);
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_platinum',
            'stripe_status' => 'active',
            'stripe_price' => 'price_platinum_test',
            'quantity' => 1,
        ]);
        app(UserLocationService::class)->setManualLocation($user, Cities::find(715429));

        $response = $this->actingAs($user)->get('/notifications');

        $response->assertSee('id="manual-location-form"', false);
        $response->assertSee('<option value="715429" selected', false);
        $response->assertSee(route('location.manual.destroy'));
    }

    public function test_read_marks_a_single_notification_as_read(): void
    {
        $user = User::factory()->create();
        $notification = app(UserNotificationService::class)->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'x');

        $response = $this->actingAs($user)->post('/notifications/'.urlencode($notification->sort_key).'/read');

        $response->assertRedirect(route('notifications.index'));
        $this->assertNull(DynamoUserNotification::find(['user_id' => $user->id, 'sort_key' => $notification->sort_key]));
    }

    public function test_recent_returns_at_most_eight_notifications_with_read_state(): void
    {
        $user = User::factory()->create();
        $service = app(UserNotificationService::class);
        $notification = $service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'Szöveg', '/chat');
        $service->markAsRead($user->id, $notification->sort_key);
        for ($i = 0; $i < 9; $i++) {
            $service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, "Cím {$i}", 'x');
        }

        $response = $this->actingAs($user)->getJson('/notifications/recent');

        $response->assertOk();
        $this->assertCount(8, $response->json('notifications'));
        $this->assertNotNull($response->json('notifications.0.sort_key'));
    }

    public function test_read_returns_json_when_requested_as_json(): void
    {
        $user = User::factory()->create();
        $notification = app(UserNotificationService::class)->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'x');

        $response = $this->actingAs($user)->postJson('/notifications/'.urlencode($notification->sort_key).'/read');

        $response->assertOk()->assertJson(['ok' => true]);
        $this->assertNull(DynamoUserNotification::find(['user_id' => $user->id, 'sort_key' => $notification->sort_key]));
    }

    public function test_read_all_returns_json_when_requested_as_json(): void
    {
        $user = User::factory()->create();
        app(UserNotificationService::class)->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'x');

        $response = $this->actingAs($user)->postJson('/notifications/read-all');

        $response->assertOk()->assertJson(['ok' => true]);
    }

    public function test_read_all_marks_every_notification_as_read(): void
    {
        $user = User::factory()->create();
        $service = app(UserNotificationService::class);
        $service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'A', 'x');
        $service->sendToUser($user, UserNotificationService::TYPE_ADMIN_MESSAGE, 'B', 'x');

        $this->actingAs($user)->post('/notifications/read-all');

        $this->assertSame(0, $service->getUnreadCount($user->id));
    }

    /**
     * Egy user nem tudja egy MÁSIK user értesítését olvasottá jelölni -
     * markAsRead() a saját user_id-jával olvas (compositeKey GetItem), egy
     * másik userhez tartozó sort_key-re ez egyszerűen nem talál semmit.
     */
    public function test_a_user_cannot_mark_another_users_notification_as_read(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $notification = app(UserNotificationService::class)->sendToUser($owner, UserNotificationService::TYPE_ADMIN_MESSAGE, 'Cím', 'x');

        $this->actingAs($intruder)->post('/notifications/'.urlencode($notification->sort_key).'/read');

        $this->assertNull(DynamoUserNotification::find(['user_id' => $owner->id, 'sort_key' => $notification->sort_key])->read_at);
    }

    public function test_index_explains_that_the_switches_keep_the_browser_permission(): void
    {
        $this->actingAs(User::factory()->create())->get('/notifications')
            ->assertOk()
            ->assertSee(__('notifications.push_browser_hint'))
            ->assertSee(__('account.location_sharing_browser_hint'));
    }
}
