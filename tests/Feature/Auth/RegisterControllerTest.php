<?php

namespace Tests\Feature\Auth;

use App\Contracts\LegalAcceptanceRepository;
use App\Enums\AbuseSignalKind;
use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\User;
use App\Services\AbuseBlocklistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * A social login (App\Http\Controllers\Auth\SocialLoginController) tesztelése
 * közben derült ki, hogy a jelszavas regisztráció is ugyanazt a hibás
 * logAcceptance()-hívást használta a privacy_policy/marketing_consent
 * elfogadásokhoz (nem adta át a region_code-ot, ami NOT NULL a
 * legal_acceptances táblában) - ez a teszt ezt a javítást fedi le.
 */
class RegisterControllerTest extends TestCase
{
    use RefreshDatabase;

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

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'email' => 'teszt.elek@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'country_code' => 'HU',
            'privacy_policy' => 1,
            'terms' => 1,
        ], $overrides);
    }

    /**
     * A user és a jogi elfogadások naplója egy tranzakcióban jön létre: ha a
     * naplózás (élesben DynamoDB) elhasal, nem marad félig létrejött fiók
     * elfogadási napló nélkül - korábban a user sor megmaradt.
     */
    public function test_a_failed_acceptance_log_leaves_no_half_created_account(): void
    {
        Exceptions::fake();
        $this->seedLegalCompliance();
        $acceptances = Mockery::mock(LegalAcceptanceRepository::class);
        $acceptances->shouldReceive('logAcceptance')->andThrow(new RuntimeException('A jogi napló nem érhető el.'));
        $this->app->instance(LegalAcceptanceRepository::class, $acceptances);

        $this->post('/register', $this->validPayload())->assertServerError();

        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'A jogi napló nem érhető el.');
        $this->assertDatabaseMissing('users', ['email' => 'teszt.elek@example.com']);
        $this->assertGuest();
    }

    public function test_register_page_renders_when_the_country_has_no_legal_region(): void
    {
        Cache::flush();

        $this->get(route('register'))->assertOk();
    }

    public function test_registration_creates_the_user_and_logs_legal_acceptance(): void
    {
        $this->seedLegalCompliance();

        $response = $this->post('/register', $this->validPayload());

        $response->assertRedirect('/home');

        $user = User::where('email', 'teszt.elek@example.com')->first();
        $this->assertNotNull($user);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('legal_acceptances', [
            'user_id' => $user->id,
            'type' => 'privacy_policy',
            'region_code' => 'EU',
        ]);
        $this->assertDatabaseHas('legal_acceptances', [
            'user_id' => $user->id,
            'type' => 'terms',
            'region_code' => 'EU',
        ]);
    }

    /**
     * Regisztrációkor az adatkezelési tájékoztató nem elfogadandó dokumentum:
     * nincs hozzá checkbox, csak linkes tudnivaló, az ÁSZF-nek pedig egyetlen
     * kötelező checkbox-a van.
     */
    public function test_register_page_has_a_terms_checkbox_and_only_a_notice_for_the_privacy_policy(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedLegalCompliance();
        Cache::flush();

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('name="terms"', false)
            ->assertDontSee('name="privacy_policy"', false)
            ->assertSee(trans('legal-compliance.headings.privacy_policy'));
    }

    public function test_registration_without_the_privacy_policy_field_succeeds_and_still_logs_the_shown_version(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedLegalCompliance();

        $payload = $this->validPayload();
        unset($payload['privacy_policy']);

        $this->post('/register', $payload)->assertRedirect('/home');

        $user = User::where('email', 'teszt.elek@example.com')->first();
        $this->assertDatabaseHas('legal_acceptances', [
            'user_id' => $user->id,
            'type' => 'privacy_policy',
            'version' => 1,
        ]);
        $this->assertSame(1, $user->accepted_compliance['privacy_policy']);
    }

    public function test_registration_requires_the_terms_checkbox(): void
    {
        config(['legal-compliance.acceptance_mode' => 'checkboxes']);
        $this->seedLegalCompliance();

        $payload = $this->validPayload();
        unset($payload['terms']);

        $this->post('/register', $payload)->assertSessionHasErrors('terms');
        $this->assertDatabaseMissing('users', ['email' => 'teszt.elek@example.com']);
    }

    /**
     * Az ország (jogi dokumentumok verziója) csak a jelszavas regisztrációra
     * vonatkozik, a social/telefonos folyamat a saját oldalán kérdezi újra -
     * ezért a választó az "vagy e-maillel" elválasztó UTÁN áll, és a hintje
     * nem ígér érvényességet a közösségi bejelentkezésre.
     */
    public function test_the_country_picker_is_part_of_the_email_registration_block_after_the_social_buttons(): void
    {
        config(['login.methods.google' => true, 'services.google.client_id' => 'test-client-id']);
        $this->seedLegalCompliance();

        $this->get(route('register'))
            ->assertOk()
            ->assertSeeInOrder([
                route('social.redirect', 'google'),
                __('auth.form_aside.or_email'),
                __('legal-compliance.register_country_label'),
                '<form method="POST" action="'.route('register').'">',
            ], false)
            ->assertDontSee('közösségi bejelentkezésre');
    }

    public function test_register_page_without_country_parameter_fills_the_hidden_country_code(): void
    {
        $this->seedLegalCompliance();
        Cache::flush();

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('<input type="hidden" name="country_code" value="HU">', false);
    }

    public function test_register_page_keeps_the_chosen_country_and_shows_the_password_error_after_a_failed_submission(): void
    {
        $this->seedLegalCompliance();
        Cache::flush();

        $this->followingRedirects()
            ->from(route('register'))
            ->post('/register', $this->validPayload([
                'password_confirmation' => 'Mas-Jelszo-123!',
            ]))
            ->assertOk()
            ->assertSee('<input type="hidden" name="country_code" value="HU">', false)
            ->assertSee('id="password-error"', false);
    }

    public function test_taken_email_shows_a_hint_with_login_password_reset_and_login_link_links(): void
    {
        $this->seedLegalCompliance();
        Cache::flush();
        config(['login.methods.email_link' => true]);
        User::factory()->create(['email' => 'teszt.elek@example.com']);

        $this->followingRedirects()
            ->from(route('register'))
            ->post('/register', $this->validPayload())
            ->assertOk()
            ->assertSee(__('auth.email_taken_with_login_link'))
            ->assertSee(route('login'), false)
            ->assertSee(route('password.request'), false)
            ->assertSee(route('login.link'), false);

        $this->assertSame(1, User::where('email', 'teszt.elek@example.com')->count());
    }

    public function test_taken_email_hint_omits_the_login_link_when_that_method_is_disabled(): void
    {
        $this->seedLegalCompliance();
        Cache::flush();
        config(['login.methods.email_link' => false]);
        User::factory()->create(['email' => 'teszt.elek@example.com']);

        $this->followingRedirects()
            ->from(route('register'))
            ->post('/register', $this->validPayload())
            ->assertOk()
            ->assertSee(__('auth.email_taken'))
            ->assertDontSee(route('login.link'), false)
            ->assertSee(route('password.request'), false);
    }

    public function test_registration_is_rejected_for_a_banned_email_address(): void
    {
        $this->seedLegalCompliance();
        app(AbuseBlocklistService::class)->blockBanned(AbuseSignalKind::Email, 'teszt.elek@example.com');

        $this->post('/register', $this->validPayload(['email' => 'Teszt.Elek+uj@example.com']))
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'teszt.elek+uj@example.com']);
    }

    public function test_registration_is_allowed_for_the_email_of_a_deleted_account_with_a_purchase(): void
    {
        $this->seedLegalCompliance();
        app(AbuseBlocklistService::class)->rememberDeletedWithPurchase(AbuseSignalKind::Email, 'teszt.elek@example.com');

        $this->post('/register', $this->validPayload())->assertRedirect('/home');

        $this->assertDatabaseHas('users', ['email' => 'teszt.elek@example.com']);
    }

    /**
     * A becenév, a születési dátum és a nem már nem a regisztrációkor kérődik:
     * a user profil nélkül jön létre (az e-mail-cím helyi része a
     * helyettesítő neve), és az EnsureProfileIsComplete az onboarding első
     * lépésére irányítja.
     */
    public function test_registration_creates_the_user_without_a_profile_and_the_gate_sends_them_to_onboarding(): void
    {
        $this->seedLegalCompliance();

        $this->post('/register', $this->validPayload())->assertRedirect('/home');

        $user = User::where('email', 'teszt.elek@example.com')->first();
        $this->assertSame('teszt.elek', $user->name);
        $this->assertNull($user->profile);

        // Az e-mail megerősítése (EnsureEmailIsVerified) az onboarding előtt jön.
        $this->get('/home')->assertRedirect(route('verification.notice'));
        $user->markEmailAsVerified();
        $this->actingAs($user->fresh())->get('/home')->assertRedirect(route('onboarding.details'));
    }

    public function test_registration_ignores_submitted_name_birthdate_and_gender(): void
    {
        $this->seedLegalCompliance();

        $this->post('/register', $this->validPayload([
            'name' => 'Teszt Elek',
            'birthdate' => '1990-01-01',
            'gender' => 'female',
        ]))->assertRedirect('/home');

        $user = User::where('email', 'teszt.elek@example.com')->first();
        $this->assertSame('teszt.elek', $user->name);
        $this->assertNull($user->profile);
    }

    public function test_the_register_form_no_longer_asks_for_name_birthdate_and_gender_but_shows_the_social_data_notice(): void
    {
        $this->seedLegalCompliance();
        // A közösségi gombok (és alattuk a tájékoztató) csak beállított kliens-azonosítóval jelennek meg.
        config(['services.google.client_id' => 'teszt-google-kliens']);

        $response = $this->get(route('register'));

        $response->assertDontSee('name="name"', false);
        $response->assertDontSee('name="birthdate"', false);
        $response->assertDontSee('name="gender"', false);
        $response->assertSee('name="email"', false);
        $response->assertSee(__('auth.data_notice.details'));
    }

    /**
     * A jelszó-erősség szabálya EGYETLEN, központi helyen (App\Providers\
     * AppServiceProvider::boot(), Password::defaults()) van definiálva -
     * min. 8 karakter + kis/nagybetű + szám. Ez a teszt azt fedi le, hogy
     * egy ennek nem megfelelő jelszó (nincs benne nagybetű) ténylegesen
     * elutasításra kerül, nem csak azt, hogy egy MEGFELELŐ jelszó átmegy.
     */
    public function test_registration_rejects_a_password_without_an_uppercase_letter(): void
    {
        $this->seedLegalCompliance();

        $response = $this->post('/register', $this->validPayload([
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]));

        $response->assertSessionHasErrors('password');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'teszt.elek@example.com']);
    }

    public function test_registration_rejects_a_password_without_a_special_character(): void
    {
        $this->seedLegalCompliance();

        $response = $this->post('/register', $this->validPayload([
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ]));

        $response->assertSessionHasErrors('password');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'teszt.elek@example.com']);
    }

    public function test_registration_is_blocked_when_turnstile_is_configured_and_the_token_is_invalid(): void
    {
        config(['services.turnstile.secret_key' => 'test-secret']);
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response(['success' => false]),
        ]);
        $this->seedLegalCompliance();

        $response = $this->post('/register', [
            'email' => 'teszt.elek@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'country_code' => 'HU',
            'privacy_policy' => 1,
            'terms' => 1,
            'cf-turnstile-response' => 'invalid-token',
        ]);

        $response->assertSessionHasErrors('cf-turnstile-response');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'teszt.elek@example.com']);
    }

    public function test_registration_is_blocked_when_the_honeypot_field_is_filled(): void
    {
        $this->seedLegalCompliance();

        $response = $this->post('/register', $this->validPayload(['website' => 'https://spam.example']));

        $response->assertSessionHasErrors('website');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'teszt.elek@example.com']);
    }

    public function test_registration_is_blocked_for_a_disposable_email_domain(): void
    {
        $this->seedLegalCompliance();

        $response = $this->post('/register', $this->validPayload(['email' => 'someone@mailinator.com']));

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'someone@mailinator.com']);
    }

    public function test_registration_is_blocked_for_a_known_bot_user_agent(): void
    {
        $this->seedLegalCompliance();

        $response = $this->withHeader('User-Agent', 'curl/7.68.0')->post('/register', $this->validPayload());

        $response->assertForbidden();
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'teszt.elek@example.com']);
    }

    public function test_registration_is_rate_limited(): void
    {
        Cache::flush();
        $this->seedLegalCompliance();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/register', $this->validPayload(['email' => "teszt{$i}@example.com"]))
                ->assertRedirect('/home');

            // A guest middleware (RegisterController) a KÖVETKEZŐ /register
            // POST-ot azonnal elirányítaná, ha a kliens még be van
            // jelentkezve az imént létrehozott userként - a throttle IP
            // alapú kulcsa ettől függetlenül helyesen halmozódna, de a
            // teszt így nem jutna el a controllerig, hogy ezt le lehessen
            // ellenőrizni.
            auth()->logout();
        }

        $response = $this->post('/register', $this->validPayload(['email' => 'teszt-limit@example.com']));

        $response->assertStatus(429);
        $this->assertDatabaseMissing('users', ['email' => 'teszt-limit@example.com']);
    }
}
