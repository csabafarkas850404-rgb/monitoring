<?php

namespace Tests\Feature;

use App\Enums\Gender;
use App\Enums\SubscriptionPlan;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\LegalCountry;
use App\Models\LegalRegion;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserRegion;
use App\Notifications\ResetPasswordQueued;
use App\Notifications\VerifyEmailQueued;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminUserControllerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    /**
     * A store() validációja létező jogi országot kér. Amint van ilyen, a
     * jogi middleware a régió-egyezést is nézi, ezért az admin is az EU
     * régióba kerül (lásd HomeControllerTest ugyanerről).
     */
    private function seedHungary(): void
    {
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        LegalCountry::create(['legal_region_id' => $region->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
    }

    private function euAdmin(): User
    {
        return User::factory()->admin()->create(['default_region_code' => 'EU']);
    }

    /**
     * Az ügyfélszolgálati fiók-létrehozás: jelszót az admin nem ad meg, a
     * user a jelszó-beállító linkkel lép be először (lásd
     * AdminUserController::store() docblockja).
     */
    public function test_store_creates_a_verified_user_in_the_countrys_region_and_sends_a_password_link(): void
    {
        Notification::fake();
        $this->seedHungary();

        $response = $this->actingAs($this->euAdmin())->post('/admin/users', [
            'name' => 'Telefonos Teréz',
            'email' => 'teresz@example.com',
            'country_code' => 'HU',
        ]);

        $user = User::where('email', 'teresz@example.com')->firstOrFail();
        $response->assertRedirect(route('admin.users.index', ['user_query' => 'teresz@example.com']));
        $response->assertSessionHas('success', __('admin.users.created'));
        $this->assertSame('Telefonos Teréz', $user->name);
        $this->assertSame('EU', $user->default_region_code);
        $this->assertSame('HU', $user->default_country_code);
        $this->assertSame('EU', $user->temp_region_code);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->password);
        $this->assertNull($user->profile);
        Notification::assertSentTo($user, ResetPasswordQueued::class);
    }

    public function test_store_creates_the_profile_when_requested(): void
    {
        Notification::fake();
        $this->seedHungary();

        $this->actingAs($this->euAdmin())->post('/admin/users', [
            'name' => 'Profilos Pál',
            'email' => 'pal@example.com',
            'country_code' => 'HU',
            'create_profile' => '1',
            'gender' => Gender::Male->value,
            'birthdate' => '1990-05-17',
        ]);

        $profile = User::where('email', 'pal@example.com')->firstOrFail()->profile;
        $this->assertInstanceOf(Profile::class, $profile);
        $this->assertSame(Gender::Male, $profile->gender);
        $this->assertSame('1990-05-17', $profile->birthdate->toDateString());
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function invalidStorePayloads(): array
    {
        return [
            'profile without a gender' => [['create_profile' => '1'], 'gender'],
            'underage birthdate' => [['birthdate' => now()->subYears(10)->toDateString()], 'birthdate'],
            'country without a legal setup' => [['country_code' => 'XX'], 'country_code'],
        ];
    }

    /**
     * @param  array<string, string>  $override
     */
    #[DataProvider('invalidStorePayloads')]
    public function test_store_rejects_an_invalid_payload_without_creating_the_user(array $override, string $invalidField): void
    {
        Notification::fake();
        $this->seedHungary();

        $response = $this->actingAs($this->euAdmin())->from('/admin/users')->post('/admin/users', array_merge([
            'name' => 'Hibás Hugó',
            'email' => 'hugo@example.com',
            'country_code' => 'HU',
        ], $override));

        $response->assertSessionHasErrors($invalidField);
        $this->assertNull(User::where('email', 'hugo@example.com')->first());
        Notification::assertNothingSent();
    }

    public function test_store_rejects_an_email_that_already_has_an_account(): void
    {
        $this->seedHungary();
        $existing = User::factory()->create();

        $response = $this->actingAs($this->euAdmin())->from('/admin/users')->post('/admin/users', [
            'name' => 'Másodpéldány',
            'email' => $existing->email,
            'country_code' => 'HU',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertSame(1, User::where('email', $existing->email)->count());
    }

    public function test_store_is_forbidden_without_the_users_admin_permission(): void
    {
        $this->seedHungary();
        $billingAdmin = User::factory()->billingAdmin()->create(['default_region_code' => 'EU']);

        $response = $this->actingAs($billingAdmin)->post('/admin/users', [
            'name' => 'Tiltott Tamás',
            'email' => 'tamas@example.com',
            'country_code' => 'HU',
        ]);

        $response->assertForbidden();
        $this->assertNull(User::where('email', 'tamas@example.com')->first());
    }

    public function test_search_finds_the_user_by_email_and_shows_profile_data(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create(['name' => 'Cél Elek']);

        $response = $this->actingAs($admin)->get('/admin/users?user_query='.urlencode($target->email));

        $response->assertOk();
        $response->assertSee('Cél Elek');
        $response->assertSee($target->profile->gender->label());
    }

    public function test_search_result_shows_the_clear_cache_button(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();

        $response = $this->actingAs($admin)->get('/admin/users?user_query='.urlencode($target->email));

        $response->assertOk();
        $response->assertSee(__('admin.users.clear_cache_button'));
        $response->assertSee(route('admin.users.clear-cache', $target), false);
    }

    /**
     * A findByEmailLikeOrId() (App\Models\User) - nem numerikus keresésnél
     * LIKE %query% illesztéssel keres, nem pontos egyezéssel, hogy egy
     * admin egy email-részletre is rátaláljon a userre.
     */
    public function test_search_finds_the_user_by_a_partial_email(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create(['email' => 'cel.elek@example.com', 'name' => 'Cél Elek']);

        $response = $this->actingAs($admin)->get('/admin/users?user_query=cel.elek');

        $response->assertOk();
        $response->assertSee('Cél Elek');
    }

    /**
     * Több részleges találatnál nem egy tetszőleges fiók kap műveleti gombokat, hanem a
     * jelöltek listája jelenik meg, és az admin választ.
     */
    public function test_search_lists_every_partial_match_instead_of_picking_one(): void
    {
        $admin = $this->admin();
        $anna = User::factory()->create(['email' => 'anna.zq@example.com']);
        $joanna = User::factory()->create(['email' => 'joanna.zq@example.com']);

        $response = $this->actingAs($admin)->get('/admin/users?user_query=anna.zq');

        $response->assertViewHas('foundUser', null);
        $response->assertViewHas('candidates', fn ($candidates) => $candidates->pluck('id')->all() === [$anna->id, $joanna->id]);
        $response->assertSee(route('admin.users.index', ['user_query' => $joanna->id]), false);
        $response->assertDontSee(route('admin.users.destroy', $anna), false);
    }

    public function test_an_exact_email_match_wins_over_partial_matches(): void
    {
        $admin = $this->admin();
        $anna = User::factory()->create(['email' => 'anna.zq@example.com']);
        User::factory()->create(['email' => 'joanna.zq@example.com']);

        $response = $this->actingAs($admin)->get('/admin/users?user_query='.urlencode('anna.zq@example.com'));

        $response->assertViewHas('foundUser', fn ($foundUser) => $foundUser->is($anna));
    }

    public function test_search_lists_at_most_twenty_candidates_and_says_so(): void
    {
        $admin = $this->admin();
        foreach (range(1, 21) as $number) {
            User::factory()->create(['email' => sprintf('trunc%02d.zq@example.com', $number)]);
        }

        $response = $this->actingAs($admin)->get('/admin/users?user_query=trunc');

        $response->assertViewHas('candidates', fn ($candidates) => $candidates->count() === 20);
        $response->assertSee(__('admin.users.candidates_truncated', ['count' => 20]));
    }

    /**
     * A megerősítő kérdés a JS-be @js()-sel kerül: egy aposztrófos fordítás (francia)
     * korábban szintaxishibát okozott, és a böngésző megerősítés nélkül küldte el az űrlapot.
     */
    public function test_the_confirm_dialogs_keep_an_apostrophe_of_the_translation_escaped(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();

        $response = $this->actingAs($admin)->withHeader('Accept-Language', 'fr')->get('/admin/users?user_query='.$target->id);

        $response->assertSee('(soft delete) l\u0027utilisateur', false);
        $response->assertDontSee('(soft delete) l&#039;utilisateur', false);
    }

    public function test_search_by_id_still_requires_an_exact_match(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();

        $response = $this->actingAs($admin)->get('/admin/users?user_query='.$target->id);

        $response->assertOk();
        $response->assertViewHas('foundUser', fn ($foundUser) => $foundUser->is($target));
    }

    public function test_search_shows_not_found_for_an_unknown_query(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get('/admin/users?user_query=nincs-ilyen@example.com');

        $response->assertOk();
        $response->assertViewHas('foundUser', null);
    }

    public function test_activate_marks_an_unverified_user_as_verified(): void
    {
        $admin = $this->admin();
        $target = User::factory()->unverified()->create();

        $response = $this->actingAs($admin)->post("/admin/users/{$target->id}/activate", ['confirm_email_ownership' => 1]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertNotNull($target->fresh()->email_verified_at);
    }

    public function test_activate_requires_the_email_ownership_confirmation(): void
    {
        Queue::fake();
        $admin = $this->admin();
        $target = User::factory()->unverified()->create();

        $response = $this->actingAs($admin)->post("/admin/users/{$target->id}/activate");

        $response->assertSessionHasErrors('confirm_email_ownership');
        $this->assertNull($target->fresh()->email_verified_at);
        Queue::assertNotPushed(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'admin_email_activated');
    }

    public function test_activate_writes_an_audit_entry_with_the_admin_as_actor(): void
    {
        Queue::fake();
        $admin = $this->admin();
        $target = User::factory()->unverified()->create();

        $this->actingAs($admin)->post("/admin/users/{$target->id}/activate", ['confirm_email_ownership' => 1]);

        Queue::assertPushed(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'admin_email_activated'
            && $job->userId === $admin->id
            && $job->auditableId === (string) $target->id);
    }

    public function test_activate_is_a_noop_for_an_already_verified_user(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();
        $verifiedAt = $target->email_verified_at;

        $response = $this->actingAs($admin)->post("/admin/users/{$target->id}/activate");

        $response->assertSessionHas('info');
        $this->assertEquals($verifiedAt, $target->fresh()->email_verified_at);
    }

    public function test_send_verification_notifies_an_unverified_user(): void
    {
        Notification::fake();

        $admin = $this->admin();
        $target = User::factory()->unverified()->create();

        $response = $this->actingAs($admin)->post("/admin/users/{$target->id}/send-verification");

        $response->assertSessionHas('success');
        Notification::assertSentTo($target, VerifyEmailQueued::class);
    }

    public function test_send_password_reset_sends_a_reset_notification(): void
    {
        Notification::fake();

        $admin = $this->admin();
        $target = User::factory()->create();

        $response = $this->actingAs($admin)->post("/admin/users/{$target->id}/send-password-reset");

        $response->assertSessionHas('success');
        Notification::assertSentTo($target, ResetPasswordQueued::class);
    }

    /**
     * Végigmegy App\Services\UserCacheClearingService::clear() minden
     * ismert cache-bejegyzésén (lásd ott a docblokkot a szándékosan
     * kihagyottakról - QR-token cache, lejárt napi/havi kulcsok), egy-egy
     * bejegyzést előre beültetve mindegyikhez, majd ellenőrzi, hogy a
     * "Cache ürítése" admin művelet után egyik sem található meg többé.
     */
    public function test_clear_cache_clears_every_known_cache_entry_for_the_user(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();
        $userId = $target->id;

        Cache::store(config('cache-auth-user.store'))->put(config('cache-auth-user.key_prefix', 'auth_user:').$userId, ['id' => $userId], 60);
        Cache::put(User::nameCacheKey($userId), 'Teszt Elek', 60);
        Cache::put(UserRegion::cacheKey($userId), ['region_code' => 'EU'], 60);
        Cache::put(config('legal-compliance.cache_keys.user_acceptance').$userId, [], 60);
        Cache::put(SubscriptionPlan::planCacheKey($userId), 'free', 60);
        Cache::put("qr_invitations_count:{$userId}:".now()->format('Y-m-d'), 1, 60);
        Cache::put("qr_invitations_count:{$userId}:".now()->format('Y-m'), 1, 60);
        Cache::put("event_invites:sent:daily:{$userId}:".now()->format('Y-m-d'), 1, 60);
        Cache::put("event_invites:sent:monthly:{$userId}:".now()->format('Y-m'), 1, 60);
        Cache::put("event_invites:received:daily:{$userId}:".now()->format('Y-m-d'), 1, 60);
        Cache::put("event_invites:received:monthly:{$userId}:".now()->format('Y-m'), 1, 60);
        Cache::put("matches_count:{$userId}:".now()->format('Y-m'), 1, 60);
        Redis::setex("chat:unread_count:{$userId}", 60, 3);

        $response = $this->actingAs($admin)->post("/admin/users/{$userId}/clear-cache");

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertNull(Cache::store(config('cache-auth-user.store'))->get(config('cache-auth-user.key_prefix', 'auth_user:').$userId));
        $this->assertNull(Cache::get(User::nameCacheKey($userId)));
        $this->assertNull(Cache::get(UserRegion::cacheKey($userId)));
        $this->assertNull(Cache::get(config('legal-compliance.cache_keys.user_acceptance').$userId));
        $this->assertNull(Cache::get(SubscriptionPlan::planCacheKey($userId)));
        $this->assertNull(Cache::get("qr_invitations_count:{$userId}:".now()->format('Y-m-d')));
        $this->assertNull(Cache::get("qr_invitations_count:{$userId}:".now()->format('Y-m')));
        $this->assertNull(Cache::get("event_invites:sent:daily:{$userId}:".now()->format('Y-m-d')));
        $this->assertNull(Cache::get("event_invites:sent:monthly:{$userId}:".now()->format('Y-m')));
        $this->assertNull(Cache::get("event_invites:received:daily:{$userId}:".now()->format('Y-m-d')));
        $this->assertNull(Cache::get("event_invites:received:monthly:{$userId}:".now()->format('Y-m')));
        $this->assertNull(Cache::get("matches_count:{$userId}:".now()->format('Y-m')));
        $this->assertNull(Redis::get("chat:unread_count:{$userId}"));
    }

    public function test_impersonate_logs_the_admin_in_as_the_target_user(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();

        $response = $this->actingAs($admin)->post("/admin/users/{$target->id}/impersonate");

        $response->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($target);
        $this->assertSame($admin->id, session('impersonator_id'));
    }

    public function test_impersonate_refuses_to_impersonate_self(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post("/admin/users/{$admin->id}/impersonate");

        $response->assertSessionHas('error');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_impersonate_stop_switches_back_to_the_admin(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();

        $this->actingAs($admin)->post("/admin/users/{$target->id}/impersonate");

        $response = $this->post('/impersonate/stop');

        $response->assertRedirect(route('admin.users.index'));
        $this->assertAuthenticatedAs($admin);
        $this->assertNull(session('impersonator_id'));
    }

    public function test_impersonate_stop_is_forbidden_without_an_active_impersonation(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/impersonate/stop');

        $response->assertForbidden();
    }

    public function test_destroy_deletes_the_target_account(): void
    {
        Queue::fake();

        $admin = $this->admin();
        $target = User::factory()->create();
        $targetId = $target->id;

        $response = $this->actingAs($admin)->post("/admin/users/{$targetId}/destroy");

        // A törlés után a megmaradt adatok ellenőrző oldalára visz.
        $response->assertRedirect(route('admin.users.deleted-data', ['user_query' => $targetId]));
        $response->assertSessionHas('success', __('admin.users.deleted'));
        $this->assertSoftDeleted('users', ['id' => $targetId]);
    }

    public function test_destroy_refuses_to_delete_self(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post("/admin/users/{$admin->id}/destroy");

        $response->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'deleted_at' => null]);
    }
}
