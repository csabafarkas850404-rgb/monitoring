<?php

namespace Tests\Feature\Auth;

use App\Enums\AbuseSignalKind;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\LoginLinkNotification;
use App\Notifications\VerifyEmailQueued;
use App\Services\AbuseBlocklistService;
use App\Services\UnverifiedAccountClaimService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use RuntimeException;
use Tests\TestCase;

class SocialLoginControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'test-google-client-id',
            'services.google.client_secret' => 'test-google-client-secret',
            'services.facebook.client_id' => 'test-facebook-client-id',
            'services.facebook.client_secret' => 'test-facebook-client-secret',
        ]);
    }

    /**
     * Egy 'HU' országot (EU régióban) és egy-egy publikált privacy_policy /
     * terms dokumentumot hoz létre - ez a minimum, ami a
     * LegalComplianceService::getCheckboxRulesForValidation()-höz és a
     * completeRegistration()-höz kell.
     */
    private function seedLegalCompliance(): void
    {
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);

        LegalCountry::create([
            'legal_region_id' => $region->id,
            'name' => 'Hungary',
            'code' => 'HU',
            'default_locale' => 'hu',
        ]);

        $privacyPolicy = LegalDocument::create([
            'type' => 'privacy_policy',
            'legal_region_id' => null,
            'version' => 1,
            'is_published' => true,
        ]);

        $terms = LegalDocument::create([
            'type' => 'terms',
            'legal_region_id' => $region->id,
            'version' => 1,
            'is_published' => true,
        ]);

        foreach ([$privacyPolicy, $terms] as $document) {
            LegalDocumentCountry::create([
                'legal_document_id' => $document->id,
                'legal_country_id' => LegalCountry::where('code', 'HU')->first()->id,
                'title' => 'Test document',
                'content' => 'Test content',
                'url' => 'https://example.test/'.$document->type,
            ]);
        }
    }

    private function fakeGoogleUser(array $overrides = []): SocialiteUser
    {
        return SocialiteUser::fake(array_merge([
            'id' => 'google-123',
            'name' => 'Teszt Elek',
            'email' => 'teszt.elek@example.com',
            'avatar' => 'https://example.test/avatar.jpg',
            'email_verified' => true,
        ], $overrides));
    }

    // ---------- redirect() ----------

    public function test_redirect_returns_404_when_the_provider_is_not_configured(): void
    {
        config(['services.google.client_id' => null]);

        $this->get('/login/google')->assertNotFound();
    }

    public function test_redirect_returns_404_when_the_provider_is_switched_off(): void
    {
        config(['login.methods.google' => false]);

        $this->get('/login/google')->assertNotFound();
    }

    public function test_redirect_returns_404_for_an_unsupported_provider(): void
    {
        $this->get('/login/twitter')->assertNotFound();
    }

    public function test_redirect_sends_the_user_to_the_provider(): void
    {
        $response = $this->get('/login/google');

        $response->assertRedirect();
        $this->assertStringContainsString('google', $response->headers->get('Location'));
    }

    public function test_redirect_is_unavailable_to_already_authenticated_users(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/login/google');

        $response->assertRedirect('/home');
    }

    // ---------- callback(): meglévő fiókokhoz kötés ----------

    public function test_callback_logs_in_the_user_for_an_already_linked_social_account(): void
    {
        $user = User::factory()->create();
        SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'google-123',
        ]);

        Socialite::fake('google', $this->fakeGoogleUser());

        $response = $this->get('/login/google/callback');

        $response->assertRedirect('/home');
        $this->assertAuthenticatedAs($user);
    }

    public function test_callback_auto_links_to_an_existing_verified_user_with_the_same_email(): void
    {
        $user = User::factory()->create([
            'email' => 'teszt.elek@example.com',
            'email_verified_at' => now(),
        ]);

        Socialite::fake('google', $this->fakeGoogleUser());

        $response = $this->get('/login/google/callback');

        $response->assertRedirect('/home');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'google-123',
        ]);
    }

    public function test_a_double_callback_race_on_auto_linking_still_logs_the_same_user_in(): void
    {
        $user = User::factory()->create(['email' => 'teszt.elek@example.com', 'email_verified_at' => now()]);
        Socialite::fake('google', $this->fakeGoogleUser());
        SocialAccount::creating(function () use ($user): void {
            DB::table('social_accounts')->insert(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-123', 'created_at' => now(), 'updated_at' => now()]);
        });

        $response = $this->get('/login/google/callback');

        $response->assertRedirect('/home');
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_race_on_auto_linking_won_by_another_user_does_not_log_in(): void
    {
        User::factory()->create(['email' => 'teszt.elek@example.com', 'email_verified_at' => now()]);
        $other = User::factory()->create();
        Socialite::fake('google', $this->fakeGoogleUser());
        SocialAccount::creating(function () use ($other): void {
            DB::table('social_accounts')->insert(['user_id' => $other->id, 'provider' => 'google', 'provider_user_id' => 'google-123', 'created_at' => now(), 'updated_at' => now()]);
        });

        $response = $this->get('/login/google/callback');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors(['social' => __('auth.social.login_failed')]);
        $this->assertGuest();
    }

    public function test_a_race_on_the_email_during_registration_completion_is_a_validation_error(): void
    {
        $this->seedLegalCompliance();
        Socialite::fake('google', $this->fakeGoogleUser());
        $this->get('/login/google/callback');
        User::creating(function (): void {
            DB::table('users')->insert([...User::factory()->make(['email' => 'teszt.elek@example.com'])->getAttributes(), 'created_at' => now(), 'updated_at' => now()]);
        });

        $response = $this->submitCompleteRegistration();

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseCount('social_accounts', 0);
    }

    /**
     * Aktiválatlan fióknál a provider által igazolt cím átvétel: a fiók
     * többi belépési módja törlődik (lásd UnverifiedAccountClaimService).
     */
    public function test_callback_claims_an_existing_unverified_user_with_the_same_email(): void
    {
        $user = User::factory()->unverified()->create([
            'email' => 'teszt.elek@example.com',
        ]);
        $user->setVerifiedPhone('+36301234567');
        $user->save();

        Socialite::fake('google', $this->fakeGoogleUser());

        $response = $this->get('/login/google/callback');

        $response->assertRedirect('/home');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(__('auth.claim.sign_in_methods_removed'), session(UnverifiedAccountClaimService::NOTICE_SESSION_KEY));
        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->password);
        $this->assertNull($user->phone_hash);
        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'google-123',
        ]);
    }

    private function fakeFacebookUser(): SocialiteUser
    {
        return SocialiteUser::fake(['id' => 'facebook-123', 'email' => 'teszt.elek@example.com']);
    }

    private function loginLinkTokenFor(User $user): string
    {
        $token = null;
        Notification::assertSentTo($user, LoginLinkNotification::class, function (LoginLinkNotification $notification) use (&$token): bool {
            $token = Str::afterLast($notification->url, '/');

            return true;
        });

        return $token;
    }

    /**
     * A Facebook nem jelzi külön, hogy a cím igazolt - egy meglévő fiókhoz
     * csak a cím tulajdonosának belépő linkes megerősítése után köthető.
     */
    public function test_a_facebook_login_matching_an_existing_account_sends_a_login_link_instead_of_logging_in(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'teszt.elek@example.com', 'email_verified_at' => now()]);
        Socialite::fake('facebook', $this->fakeFacebookUser());

        $response = $this->get('/login/facebook/callback');

        $response->assertRedirect(route('login.link'));
        $response->assertSessionHas('status', __('auth.social.confirm_link_by_email', ['provider' => __('account.sign_in_method_facebook')]));
        $this->assertGuest();
        $this->assertDatabaseMissing('social_accounts', ['provider' => 'facebook']);
        Notification::assertSentTo($user, LoginLinkNotification::class);
    }

    public function test_the_login_link_opened_in_the_same_browser_connects_the_facebook_account(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'teszt.elek@example.com', 'email_verified_at' => now()]);
        Socialite::fake('facebook', $this->fakeFacebookUser());
        $this->get('/login/facebook/callback');

        $this->post(route('login.link.consume', ['token' => $this->loginLinkTokenFor($user)]))->assertRedirect('/home');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'facebook', 'provider_user_id' => 'facebook-123']);
    }

    /**
     * Ha a linket a cím tulajdonosa egy másik böngészőben nyitja meg (pl.
     * mert nem ő indította a Facebook-belépést), csak belép, összekötés nélkül.
     */
    public function test_the_login_link_opened_in_another_browser_does_not_connect_the_facebook_account(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'teszt.elek@example.com', 'email_verified_at' => now()]);
        Socialite::fake('facebook', $this->fakeFacebookUser());
        $this->get('/login/facebook/callback');
        $token = $this->loginLinkTokenFor($user);
        $this->flushSession();

        $this->post(route('login.link.consume', ['token' => $token]))->assertRedirect('/home');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseMissing('social_accounts', ['provider' => 'facebook']);
    }

    public function test_a_facebook_login_matching_an_existing_account_without_login_links_explains_how_to_connect(): void
    {
        Notification::fake();
        config(['login.methods.email_link' => false]);
        User::factory()->create(['email' => 'teszt.elek@example.com', 'email_verified_at' => now()]);
        Socialite::fake('facebook', $this->fakeFacebookUser());

        $this->get('/login/facebook/callback')->assertRedirect(route('login'))->assertSessionHasErrors(['social' => __('auth.social.email_exists')]);

        $this->assertGuest();
        Notification::assertNothingSent();
    }

    public function test_callback_rejects_an_existing_email_that_the_provider_did_not_verify_before_the_registration_form(): void
    {
        User::factory()->create([
            'email' => 'teszt.elek@example.com',
            'email_verified_at' => now(),
        ]);

        Socialite::fake('google', $this->fakeGoogleUser(['email_verified' => false]));

        $response = $this->get('/login/google/callback');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors(['social' => __('auth.social.email_exists')]);
        $this->assertGuest();
        $this->assertNull(session('social_pending_registration'));
        $this->assertDatabaseMissing('social_accounts', ['provider' => 'google']);
    }

    public function test_callback_rejects_a_banned_provider_email_before_the_registration_form(): void
    {
        app(AbuseBlocklistService::class)->blockBanned(AbuseSignalKind::Email, 'teszt.elek@example.com');
        Socialite::fake('google', $this->fakeGoogleUser());

        $response = $this->get('/login/google/callback');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors(['social' => __('auth.email_not_allowed')]);
        $this->assertNull(session('social_pending_registration'));
    }

    public function test_callback_redirects_new_users_to_the_complete_profile_page_and_stores_pending_data(): void
    {
        Socialite::fake('google', $this->fakeGoogleUser());

        $response = $this->get('/login/google/callback');

        $response->assertRedirect(route('social.complete'));
        $this->assertGuest();
        $this->assertSame(
            'teszt.elek@example.com',
            session('social_pending_registration')['email']
        );
        $this->assertSame('google-123', session('social_pending_registration')['provider_user_id']);
    }

    public function test_callback_handles_socialite_failures_gracefully(): void
    {
        Socialite::fake('google', function () {
            throw new \Exception('provider unavailable');
        });

        $response = $this->get('/login/google/callback');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('social');
        $this->assertGuest();
    }

    public function test_a_failed_social_login_is_audited_without_the_provider_error(): void
    {
        Socialite::fake('google', function () {
            throw new \Exception('provider unavailable: code=secret-oauth-code');
        });
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->get('/login/google/callback');

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'social_login_failed'
            && $job->auditableId === 'social:google'
            && $job->newValues === []);
    }

    // ---------- showComplete() ----------

    public function test_show_complete_redirects_to_register_without_a_pending_session(): void
    {
        $this->get(route('social.complete'))->assertRedirect(route('register'));
    }

    public function test_show_complete_renders_the_form_with_a_pending_session(): void
    {
        $this->seedLegalCompliance();

        Socialite::fake('google', $this->fakeGoogleUser());
        $this->get('/login/google/callback');

        $response = $this->get(route('social.complete'));

        $response->assertOk();
        $response->assertSee('teszt.elek@example.com');
    }

    public function test_show_complete_names_countries_missing_from_the_translation_files(): void
    {
        $this->seedLegalCompliance();
        LegalCountry::create([
            'legal_region_id' => LegalRegion::first()->id,
            'name' => 'Austria',
            'code' => 'AT',
            'default_locale' => 'de',
        ]);

        Socialite::fake('google', $this->fakeGoogleUser());
        $this->get('/login/google/callback');

        $this->withHeader('Accept-Language', 'hu')
            ->get(route('social.complete'))
            ->assertOk()
            ->assertSee('Ausztria');
    }

    // ---------- completeRegistration() ----------

    private function submitCompleteRegistration(array $overrides = []): TestResponse
    {
        return $this->post(route('social.complete.store'), array_merge([
            'name' => 'Teszt Elek',
            'birthdate' => '1990-01-01',
            'gender' => 'male',
            'country_code' => 'HU',
            'privacy_policy' => 1,
            'terms' => 1,
        ], $overrides));
    }

    public function test_complete_registration_redirects_to_register_without_a_pending_session(): void
    {
        $this->submitCompleteRegistration()->assertRedirect(route('register'));
    }

    public function test_complete_registration_creates_the_user_and_logs_them_in(): void
    {
        $this->seedLegalCompliance();
        Socialite::fake('google', $this->fakeGoogleUser());
        $this->get('/login/google/callback');

        $response = $this->submitCompleteRegistration();

        $response->assertRedirect('/home');

        $user = User::where('email', 'teszt.elek@example.com')->first();
        $this->assertNotNull($user);
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('HU', $user->default_country_code);
        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'google-123',
        ]);
        $this->assertNull(session('social_pending_registration'));
    }

    /**
     * A user, a profil, a jogi elfogadások és a social kötés egy tranzakcióban
     * jön létre: ha a kötés elhasal (pl. egy dupla beküldés már összekötötte a
     * provider-fiókot), nem marad belépési mód nélküli fiók.
     */
    public function test_a_failed_social_link_leaves_no_half_created_account(): void
    {
        Exceptions::fake();
        $this->seedLegalCompliance();
        Socialite::fake('google', $this->fakeGoogleUser());
        $this->get('/login/google/callback');
        SocialAccount::creating(function (): never {
            throw new RuntimeException('A social kötés nem jött létre.');
        });

        $this->submitCompleteRegistration()->assertServerError();

        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'A social kötés nem jött létre.');
        $this->assertDatabaseMissing('users', ['email' => 'teszt.elek@example.com']);
        $this->assertDatabaseCount('profiles', 0);
        $this->assertDatabaseCount('legal_acceptances', 0);
        $this->assertGuest();
    }

    /**
     * Az aktiválás kötelező (lásd EnsureEmailIsVerified): ha a provider nem
     * igazolta a címet, megerősítő levelet kap a user - ha igazolta, nem.
     */
    public function test_complete_registration_sends_a_verification_email_when_the_provider_did_not_verify_it(): void
    {
        Notification::fake();
        $this->seedLegalCompliance();
        Socialite::fake('google', $this->fakeGoogleUser(['email_verified' => false]));
        $this->get('/login/google/callback');

        $response = $this->submitCompleteRegistration();

        $response->assertRedirect('/home');

        $user = User::where('email', 'teszt.elek@example.com')->first();
        $this->assertNull($user->email_verified_at);
        Notification::assertSentToTimes($user, VerifyEmailQueued::class, 1);
    }

    public function test_complete_registration_marks_the_sign_up_and_is_audited_as_a_registration_with_the_provider(): void
    {
        $this->seedLegalCompliance();
        Socialite::fake('google', $this->fakeGoogleUser());
        $this->get('/login/google/callback');
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->submitCompleteRegistration();

        $this->assertTrue(session('ga_sign_up'));
        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'login'
            && $job->newValues['method'] === 'registration'
            && $job->newValues['provider'] === 'google');
    }

    public function test_a_pending_registration_cannot_be_completed_after_the_provider_was_switched_off(): void
    {
        $this->seedLegalCompliance();
        Socialite::fake('google', $this->fakeGoogleUser());
        $this->get('/login/google/callback');
        config(['login.methods.google' => false]);

        $this->get(route('social.complete'))->assertNotFound();
        $this->submitCompleteRegistration()->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => 'teszt.elek@example.com']);
    }

    public function test_complete_registration_rejects_a_disposable_manually_entered_email(): void
    {
        $this->seedLegalCompliance();
        Socialite::fake('facebook', SocialiteUser::fake(['id' => 'fb-1', 'name' => 'Teszt Elek', 'email' => null]));
        $this->get('/login/facebook/callback');

        $this->submitCompleteRegistration(['email' => 'eldobhato@mailinator.com'])
            ->assertSessionHasErrors(['email' => __('auth.disposable_email')]);

        $this->assertGuest();
    }

    public function test_complete_registration_does_not_send_a_verification_email_when_the_provider_verified_it(): void
    {
        Notification::fake();
        $this->seedLegalCompliance();
        Socialite::fake('google', $this->fakeGoogleUser(['email_verified' => true]));
        $this->get('/login/google/callback');

        $this->submitCompleteRegistration()->assertRedirect('/home');

        $user = User::where('email', 'teszt.elek@example.com')->first();
        $this->assertNotNull($user->email_verified_at);
        Notification::assertNotSentTo($user, VerifyEmailQueued::class);
    }

    public function test_complete_registration_requires_email_when_the_provider_did_not_supply_one(): void
    {
        $this->seedLegalCompliance();
        Socialite::fake('facebook', SocialiteUser::fake([
            'id' => 'fb-1',
            'name' => 'Teszt Elek',
            'email' => null,
        ]));
        $this->get('/login/facebook/callback');

        $response = $this->submitCompleteRegistration();

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_complete_registration_accepts_a_manually_entered_email_when_the_provider_gave_none(): void
    {
        $this->seedLegalCompliance();
        Socialite::fake('facebook', SocialiteUser::fake([
            'id' => 'fb-1',
            'name' => 'Teszt Elek',
            'email' => null,
        ]));
        $this->get('/login/facebook/callback');

        $response = $this->submitCompleteRegistration(['email' => 'manual@example.com']);

        $response->assertRedirect('/home');
        $this->assertDatabaseHas('users', ['email' => 'manual@example.com']);
    }

    public function test_complete_registration_explains_an_already_registered_manually_entered_email(): void
    {
        $this->seedLegalCompliance();
        User::factory()->create(['email' => 'manual@example.com']);
        Socialite::fake('facebook', SocialiteUser::fake([
            'id' => 'fb-1',
            'name' => 'Teszt Elek',
            'email' => null,
        ]));
        $this->get('/login/facebook/callback');

        $response = $this->submitCompleteRegistration(['email' => 'manual@example.com']);

        $response->assertSessionHasErrors(['email' => __('auth.social.email_exists')]);
        $this->assertGuest();
    }

    /**
     * Az ÁSZF checkbox kötelezősége csak 'checkboxes' módban áll fenn (lásd
     * config('legal-compliance.acceptance_mode')) - explicit beállítjuk,
     * hogy a teszt ne a helyi .env aktuális (bármelyik) módjától függjön.
     * Az adatkezelési tájékoztatóhoz nincs checkbox (csak tájékoztatás).
     */
    public function test_complete_registration_requires_the_terms_checkbox_but_not_the_privacy_policy(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedLegalCompliance();
        Socialite::fake('google', $this->fakeGoogleUser());
        $this->get('/login/google/callback');

        $response = $this->submitCompleteRegistration(['privacy_policy' => null, 'terms' => null]);

        $response->assertSessionHasErrors('terms');
        $response->assertSessionDoesntHaveErrors('privacy_policy');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'teszt.elek@example.com']);
    }

    public function test_complete_registration_rejects_an_email_that_was_taken_after_the_callback(): void
    {
        $this->seedLegalCompliance();
        Socialite::fake('google', $this->fakeGoogleUser());
        $this->get('/login/google/callback');

        // Valaki más időközben, ugyanezzel az e-maillel regisztrált.
        User::factory()->create(['email' => 'teszt.elek@example.com']);

        $response = $this->submitCompleteRegistration();

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_complete_registration_rejects_a_provider_email_banned_after_the_callback(): void
    {
        $this->seedLegalCompliance();
        Socialite::fake('google', $this->fakeGoogleUser());
        $this->get('/login/google/callback');
        app(AbuseBlocklistService::class)->blockBanned(AbuseSignalKind::Email, 'teszt.elek@example.com');

        $this->submitCompleteRegistration()->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'teszt.elek@example.com']);
    }

    public function test_complete_registration_rejects_a_banned_manually_entered_email(): void
    {
        $this->seedLegalCompliance();
        app(AbuseBlocklistService::class)->blockBanned(AbuseSignalKind::Email, 'kezi@example.com');
        Socialite::fake('google', $this->fakeGoogleUser(['email' => null]));
        $this->get('/login/google/callback');

        $this->submitCompleteRegistration(['email' => 'kezi@example.com'])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_complete_registration_rejects_an_underage_birthdate(): void
    {
        $this->seedLegalCompliance();
        Socialite::fake('google', $this->fakeGoogleUser());
        $this->get('/login/google/callback');

        $response = $this->submitCompleteRegistration(['birthdate' => now()->subYears(17)->toDateString()]);

        $response->assertSessionHasErrors('birthdate');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'teszt.elek@example.com']);
    }
}
