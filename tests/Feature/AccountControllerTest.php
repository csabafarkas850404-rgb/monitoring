<?php

namespace Tests\Feature;

use App\Contracts\LegalAcceptanceRepository;
use App\Exceptions\AppleTokenRevocationException;
use App\Jobs\DeleteUserDynamoDataJob;
use App\Jobs\RedactUserAuditTrailJob;
use App\Models\DynamoPaymentRecord;
use App\Models\DynamoUserMatch;
use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\UserLocation;
use App\Services\Social\AppleAuthService;
use App\Services\UserLocationService;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Mockery;
use RuntimeException;
use Stripe\Exception\ApiConnectionException;
use Stripe\StripeClient;
use Tests\TestCase;

class AccountControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A "locations" Postgres kapcsolat NEM ephemeral (lásd
        // UserLocationServiceTest docblockja) - a lenti
        // updateLocationSharing() tesztekhez kell.
        Artisan::call('locations:create-table');
    }

    protected function tearDown(): void
    {
        DynamoPaymentRecord::all()->each(fn (DynamoPaymentRecord $record) => $record->delete());
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());
        UserLocation::query()->delete();

        parent::tearDown();
    }

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get('/account')->assertRedirect(route('login'));
    }

    public function test_edit_page_renders_for_an_authenticated_user(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/account');

        $response->assertOk();
        $response->assertViewIs('account.edit');
    }

    /**
     * A "Profil" card (név szerkesztés, születési dátum) teljesen kikerült
     * a /account oldalról - a név szerkesztése és a profilkép/nem kezelése
     * mostantól kizárólag a /profile oldalon érhető el, lásd
     * resources/views/profile/edit.blade.php.
     */
    public function test_edit_page_no_longer_shows_a_profile_card(): void
    {
        $user = User::factory()->create(['name' => 'Teszt Elek']);

        $response = $this->actingAs($user)->get('/account');

        $response->assertOk();
        $response->assertDontSee('id="name"', false);
        $response->assertDontSee('avatar-cropper', false);
    }

    public function test_edit_page_lists_the_connected_social_providers_without_the_password_method(): void
    {
        $user = User::factory()->create(['password' => null]);
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'facebook', 'provider_user_id' => 'facebook-123']);

        $response = $this->actingAs($user)->get('/account');

        $response->assertOk();
        $response->assertSee('data-provider="google"', false);
        $response->assertSee('data-provider="facebook"', false);
        $response->assertDontSee(__('account.sign_in_method_password'));
    }

    /**
     * Jelszó nélküli fióknál nincs "jelenlegi jelszó", amit megadhatna - az
     * újra-azonosítás a password.confirm oldalon emailben küldött kóddal megy.
     */
    public function test_edit_page_offers_setting_a_password_without_current_password_fields_for_a_user_without_a_password(): void
    {
        $user = User::factory()->withoutPassword()->create();

        $response = $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get('/account');

        $response->assertSee(__('account.password_set_title'));
        $response->assertSee(__('account.password_set_button'));
        $response->assertDontSee('name="current_password"', false);
    }

    /**
     * A password.confirm middleware az űrlap elküldésekor elvesztené a beírt
     * adatokat, ezért megerősítés nélkül az űrlap helyett a megerősítésre
     * irányítunk, és utána ide hozzuk vissza a usert.
     */
    public function test_a_user_without_a_password_must_confirm_identity_before_seeing_the_sensitive_forms(): void
    {
        $user = User::factory()->withoutPassword()->create();

        $response = $this->actingAs($user)->get('/account');

        $response->assertSee(__('account.confirm_identity_button'));
        $response->assertDontSee('name="password_confirmation"', false);
        $response->assertDontSee('name="email_confirmation"', false);
        $response->assertSessionHas('url.intended', route('account.edit'));
    }

    public function test_edit_page_asks_for_the_current_password_for_a_user_with_a_password(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/account');

        $response->assertSee(__('account.password_save_button'));
        $response->assertSee('id="email_current_password"', false);
        $response->assertSee('id="current_password"', false);
        $response->assertDontSee(__('account.password_set_button'));
    }

    /**
     * A böngésző jelszókezelője ne töltse be a mentett jelszót a "Jelenlegi
     * jelszó" mezőkbe - azt a usernek kell beírnia.
     */
    public function test_the_current_password_fields_opt_out_of_password_autofill(): void
    {
        $user = User::factory()->create();

        $html = $this->actingAs($user)->get('/account')->getContent();

        foreach (['email_current_password', 'current_password'] as $id) {
            $this->assertMatchesRegularExpression('/<input(?=[^>]*\\bid="'.$id.'")(?=[^>]*\\bautocomplete="new-password")[^>]*>/', $html, "A(z) #{$id} mező autofill-je nincs kikapcsolva.");
        }
    }

    public function test_edit_page_lists_only_the_password_method_for_a_user_without_social_accounts(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/account');

        $response->assertOk();
        $response->assertSee(__('account.sign_in_method_password'));
        $response->assertDontSee('data-provider=', false);
    }

    public function test_edit_page_renders_the_export_copy(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/account');

        $response->assertOk();
        $response->assertSee(__('account.export_title'));
        $response->assertSee(__('account.export_intro'));
    }

    /**
     * Bekapcsoláskor a végpont nem perzisztál semmit - a kliens
     * (window.shareLocationNow(), lásd resources/js/app.js) már elküldte a
     * pozíciót ezelőtt, tehát a sor ekkorra már létezik. Ez a teszt csak
     * azt ellenőrzi, hogy a végpont maga nem hoz létre/nem nyúl a sorhoz.
     */
    public function test_enabling_location_sharing_does_not_persist_anything_itself(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->patchJson('/account/location-sharing', ['enabled' => true]);

        $response->assertOk()->assertJson(['enabled' => true]);
        $this->assertNull(UserLocation::find($user->id));
    }

    /**
     * Kikapcsoláskor a tárolt pozíció törlődik - ez adja a garanciát, hogy
     * a user rögtön kiesik a Discover találatok közül (App\Services\
     * UserLocationService::nearbyUserIds() csak a tárolt sorral rendelkező
     * usereket adja vissza).
     */
    public function test_disabling_location_sharing_clears_the_stored_location(): void
    {
        $user = User::factory()->create();
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);
        $this->assertNotNull(UserLocation::find($user->id));

        $response = $this->actingAs($user)->patchJson('/account/location-sharing', ['enabled' => false]);

        $response->assertOk()->assertJson(['enabled' => false]);
        $this->assertNull(UserLocation::find($user->id));
    }

    public function test_destroy_reports_success_and_logs_out_even_if_a_post_commit_step_fails(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $this->mock(UserLocationService::class)->shouldReceive('clearLocation')->andThrow(new RuntimeException('Postgres nem elérhető'));

        $response = $this->actingAs($user)->delete('/account', ['acknowledge_deletion' => 1]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('info', __('account.deleted'));
        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->assertGuest();
    }

    public function test_destroy_shows_a_message_while_the_deletion_is_already_running(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $lock = Cache::lock('account_deletion:'.$user->id, 60);
        $lock->get();

        $response = $this->actingAs($user)->delete('/account', ['acknowledge_deletion' => 1]);
        $lock->release();

        $response->assertRedirect(route('account.edit'));
        $response->assertSessionHas('error', __('account.delete_in_progress'));
        $this->assertNotSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_destroy_soft_deletes_the_account_and_logs_out(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete('/account', ['acknowledge_deletion' => 1]);

        $response->assertRedirect(route('login'));
        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->assertGuest();
    }

    /**
     * Ha az előfizetés lemondása a Stripe-on elbukik, a fiók nem törlődhet:
     * a törölt (anonimizált) fiók előfizetését a Stripe tovább terhelné, és
     * a user később már nem tudná azonosítani magát a lemondáshoz.
     */
    public function test_a_failed_stripe_cancellation_keeps_the_account_and_shows_an_error(): void
    {
        Queue::fake([DeleteUserDynamoDataJob::class, RedactUserAuditTrailJob::class]);
        $user = User::factory()->create(['stripe_id' => 'cus_delete_fail', 'email' => 'marad@example.com']);
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_delete_fail',
            'stripe_status' => 'active',
            'stripe_price' => 'price_test',
            'quantity' => 1,
        ]);
        $subscriptions = Mockery::mock();
        $subscriptions->shouldReceive('cancel')->andThrow(new ApiConnectionException('timeout'));
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->subscriptions = $subscriptions;
        $this->app->bind(StripeClient::class, fn () => $stripe);

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete('/account', ['acknowledge_deletion' => 1]);

        $response->assertRedirect(route('account.edit'));
        $response->assertSessionHas('error', __('account.delete_failed_subscription'));
        $this->assertNotSoftDeleted('users', ['id' => $user->id, 'email' => 'marad@example.com']);
        $this->assertAuthenticatedAs($user);
        Queue::assertNothingPushed();
    }

    public function test_destroy_requires_the_deletion_acknowledgement(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete('/account');

        $response->assertSessionHasErrors('acknowledge_deletion');
        $this->assertNotSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_the_delete_modal_shows_the_subscription_and_withdrawal_notice_for_a_fresh_subscription(): void
    {
        // Elállási joga csak annak van, akit a jogszabály megillet (EU) - lásd WithdrawalRefundService.
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        Cache::flush();
        $user = User::factory()->compliant('HU')->create(['default_country_code' => 'HU']);
        $this->createDefaultSubscription($user, now());

        $this->actingAs($user)->get(route('account.edit'))
            ->assertOk()
            ->assertSee(__('account.delete_subscription_title'))
            ->assertSee(__('account.delete_withdrawal_link'))
            ->assertSee(__('account.delete_acknowledge_subscription'));
    }

    public function test_the_delete_modal_omits_the_withdrawal_notice_after_the_withdrawal_window(): void
    {
        $user = User::factory()->create();
        $this->createDefaultSubscription($user, now()->subDays(30));

        $this->actingAs($user)->get(route('account.edit'))
            ->assertOk()
            ->assertSee(__('account.delete_subscription_title'))
            ->assertDontSee(__('account.delete_withdrawal_link'));
    }

    public function test_the_delete_modal_has_no_subscription_notice_without_a_subscription(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('account.edit'))
            ->assertOk()
            ->assertDontSee(__('account.delete_subscription_title'))
            ->assertSee(__('account.delete_acknowledge'));
    }

    private function createDefaultSubscription(User $user, CarbonInterface $createdAt): void
    {
        $subscription = $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_'.$user->id,
            'stripe_status' => 'active',
            'stripe_price' => 'price_test',
            'quantity' => 1,
        ]);
        $subscription->forceFill(['created_at' => $createdAt])->save();
    }

    public function test_destroy_does_not_require_a_recent_password_confirmation(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->delete('/account', ['acknowledge_deletion' => '1']);

        $response->assertRedirect(route('login'));
        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_unlinking_a_social_account_keeps_the_other_sign_in_methods(): void
    {
        $user = User::factory()->create();
        $google = SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);

        $response = $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->delete(route('account.social.destroy', $google->id));

        $response->assertRedirect(route('account.edit'));
        $response->assertSessionHas('success', __('account.social_unlinked', ['provider' => __('account.sign_in_method_google')]));
        $this->assertModelMissing($google);
    }

    public function test_unlinking_an_apple_account_revokes_its_refresh_token_first(): void
    {
        $user = User::factory()->create();
        $apple = SocialAccount::create(['user_id' => $user->id, 'provider' => 'apple', 'provider_user_id' => 'apple-sub', 'refresh_token' => 'apple-refresh-1', 'refresh_token_client_id' => 'hu.booker.web']);
        $this->mock(AppleAuthService::class)->shouldReceive('revokeRefreshToken')->once()->with('apple-refresh-1', 'hu.booker.web');

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->delete(route('account.social.destroy', $apple->id))
            ->assertSessionHas('success');

        $this->assertModelMissing($apple);
    }

    public function test_a_failed_apple_revocation_keeps_the_link(): void
    {
        $user = User::factory()->create();
        $apple = SocialAccount::create(['user_id' => $user->id, 'provider' => 'apple', 'provider_user_id' => 'apple-sub', 'refresh_token' => 'apple-refresh-1', 'refresh_token_client_id' => 'hu.booker.web']);
        $this->mock(AppleAuthService::class)->shouldReceive('revokeRefreshToken')->once()->andThrow(new AppleTokenRevocationException('Apple nem elérhető'));

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->delete(route('account.social.destroy', $apple->id))
            ->assertSessionHas('error', __('account.social_unlink_apple_failed'));

        $this->assertModelExists($apple);
    }

    public function test_unlinking_an_apple_account_without_a_stored_token_does_not_call_the_apple(): void
    {
        $user = User::factory()->create();
        $apple = SocialAccount::create(['user_id' => $user->id, 'provider' => 'apple', 'provider_user_id' => 'apple-sub']);
        $this->mock(AppleAuthService::class)->shouldNotReceive('revokeRefreshToken');

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->delete(route('account.social.destroy', $apple->id));

        $this->assertModelMissing($apple);
    }

    public function test_the_only_sign_in_method_cannot_be_unlinked(): void
    {
        config(['login.methods.email_link' => false]);
        $user = User::factory()->withoutPassword()->create();
        $google = SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);

        $response = $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->delete(route('account.social.destroy', $google->id));

        $response->assertSessionHas('error', __('account.social_unlink_last_method'));
        $this->assertModelExists($google);
    }

    public function test_a_user_without_a_password_can_unlink_when_the_email_login_link_is_available(): void
    {
        config(['login.methods.email_link' => true]);
        $user = User::factory()->withoutPassword()->create();
        $google = SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->delete(route('account.social.destroy', $google->id));

        $this->assertModelMissing($google);
    }

    public function test_unlinking_a_social_account_requires_a_recent_identity_confirmation(): void
    {
        $user = User::factory()->create();
        $google = SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);

        $this->actingAs($user)->delete(route('account.social.destroy', $google->id))->assertRedirect(route('password.confirm'));

        $this->assertModelExists($google);
    }

    public function test_another_users_social_account_cannot_be_unlinked(): void
    {
        $owner = User::factory()->create();
        $google = SocialAccount::create(['user_id' => $owner->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);

        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()])->delete(route('account.social.destroy', $google->id))->assertNotFound();

        $this->assertModelExists($google);
    }

    public function test_the_marketing_consent_card_is_hidden_without_a_published_declaration(): void
    {
        $this->actingAs(User::factory()->create())->get(route('account.edit'))
            ->assertOk()
            ->assertDontSee(__('account.marketing_consent_title'));
    }

    public function test_granting_marketing_consent_records_it_and_logs_the_acceptance(): void
    {
        $user = $this->userWithPublishedMarketingDeclaration();
        $this->actingAs($user)->get(route('account.edit'))->assertSee(__('account.marketing_consent_grant_button'));

        $response = $this->actingAs($user)->post(route('account.marketing-consent.store'));

        $response->assertRedirect(route('account.edit'));
        $response->assertSessionHas('success', __('account.marketing_consent_granted'));
        $this->assertSame(1, $user->fresh()->accepted_compliance['marketing_consent']);
        $this->assertSame(['marketing_consent'], app(LegalAcceptanceRepository::class)->getHistoryForUser($user->id)->pluck('type')->all());
    }

    public function test_withdrawing_marketing_consent_clears_it_and_logs_the_withdrawal(): void
    {
        $user = $this->userWithPublishedMarketingDeclaration(['marketing_consent' => 1, 'privacy_policy' => 3]);

        $response = $this->actingAs($user)->delete(route('account.marketing-consent.destroy'));

        $response->assertSessionHas('success', __('account.marketing_consent_withdrawn'));
        $this->assertSame(['privacy_policy' => 3], $user->fresh()->accepted_compliance);
        $this->assertSame(['marketing_consent_withdrawal'], app(LegalAcceptanceRepository::class)->getHistoryForUser($user->id)->pluck('type')->all());
        $this->actingAs($user)->get(route('legal-compliance::history'))->assertSee(__('legal-compliance.type_marketing_consent_withdrawal'));
    }

    public function test_granting_marketing_consent_fails_without_a_published_declaration(): void
    {
        $user = User::factory()->create(['accepted_compliance' => null]);

        $this->actingAs($user)->post(route('account.marketing-consent.store'))
            ->assertSessionHas('error', __('account.marketing_consent_unavailable'));

        $this->assertNull($user->fresh()->accepted_compliance['marketing_consent'] ?? null);
    }

    /**
     * @param  array<string, mixed>|null  $acceptedCompliance
     */
    private function userWithPublishedMarketingDeclaration(?array $acceptedCompliance = null): User
    {
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $country = LegalCountry::create(['legal_region_id' => $region->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        $document = LegalDocument::create(['type' => 'marketing_consent', 'legal_region_id' => null, 'version' => 1, 'is_published' => true]);
        LegalDocumentCountry::create([
            'legal_document_id' => $document->id,
            'legal_country_id' => $country->id,
            'title' => 'Marketing',
            'content' => 'Marketing',
            'url' => 'https://example.test/marketing_consent',
        ]);

        return User::factory()->create([
            'default_country_code' => 'HU',
            'default_region_code' => 'EU',
            'accepted_compliance' => $acceptedCompliance,
        ]);
    }

    public function test_edit_page_links_to_the_legal_acceptance_history(): void
    {
        $this->actingAs(User::factory()->create())->get(route('account.edit'))
            ->assertOk()
            ->assertSee(route('legal-compliance::history'), false);
    }
}
