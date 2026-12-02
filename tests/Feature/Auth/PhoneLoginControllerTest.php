<?php

namespace Tests\Feature\Auth;

use App\Contracts\SmsSender;
use App\Enums\AbuseSignalKind;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\User;
use App\Models\UserAbuseSignal;
use App\Notifications\LoginLinkNotification;
use App\Notifications\VerifyEmailQueued;
use App\Services\AbuseBlocklistService;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class PhoneLoginControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string PHONE = '+36301234567';

    /**
     * @var list<array{to: string, message: string}>
     */
    private array $sentSms = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'login.methods.sms' => true,
            'login.sms.allowed_countries' => ['HU'],
        ]);

        $this->app->instance(SmsSender::class, new class($this->sentSms) implements SmsSender
        {
            /**
             * @param  list<array{to: string, message: string}>  $sentSms
             */
            public function __construct(private array &$sentSms) {}

            public function send(string $phoneNumber, string $message): void
            {
                $this->sentSms[] = ['to' => $phoneNumber, 'message' => $message];
            }
        });
    }

    public function test_an_invalid_phone_number_is_rejected_without_sending_an_sms(): void
    {
        $this->post('/login/phone', ['phone' => '12345'])->assertSessionHasErrors('phone');

        $this->assertSame([], $this->sentSms);
    }

    public function test_a_number_from_a_not_allowed_country_is_rejected_without_sending_an_sms(): void
    {
        $this->post('/login/phone', ['phone' => '+4915123456789'])->assertSessionHasErrors('phone');

        $this->assertSame([], $this->sentSms);
    }

    public function test_a_national_format_number_is_normalized_to_e164(): void
    {
        config(['legal-compliance.test_country_code' => 'HU']);

        $this->post('/login/phone', ['phone' => '06 30 123 4567']);

        $this->assertSame(self::PHONE, $this->sentSms[0]['to']);
    }

    /**
     * Külföldről (az IP-ország szerint) belépő magyar user "06 30 ..."
     * formában is megadhatja a számát, ha az ott nem érvényes.
     */
    public function test_a_national_format_number_invalid_in_the_visitor_country_is_read_as_an_allowed_country_number(): void
    {
        config(['legal-compliance.trust_country_header' => true]);

        $this->withHeader('X-Country-Code', 'AT')->post('/login/phone', ['phone' => '06 30 123 4567'])->assertSessionHasNoErrors();

        $this->assertSame(self::PHONE, $this->sentSms[0]['to']);
    }

    /**
     * A látogató országában is érvényes szám ottani olvasata marad, hogy az
     * SMS ne egy idegen (pl. magyar) számra menjen.
     */
    public function test_a_national_format_number_valid_in_the_visitor_country_keeps_that_reading(): void
    {
        config(['legal-compliance.trust_country_header' => true]);

        $this->withHeader('X-Country-Code', 'AT')->post('/login/phone', ['phone' => '06 50 123 4567'])
            ->assertSessionHasErrors(['phone' => __('auth.phone_login.country_not_supported')]);

        $this->assertSame([], $this->sentSms);
    }

    public function test_a_valid_code_logs_in_the_owner_of_the_phone_number(): void
    {
        $user = User::factory()->create();
        $user->setVerifiedPhone(self::PHONE);
        $user->save();

        $code = $this->requestCode();

        $this->post('/login/phone/verify', ['code' => $code])->assertRedirect('/home');

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_successful_sms_login_refreshes_the_phone_confirmation(): void
    {
        $user = User::factory()->create();
        $user->setVerifiedPhone(self::PHONE);
        $user->save();
        $this->travel(60)->days();

        $this->post('/login/phone/verify', ['code' => $this->requestCode()])->assertRedirect('/home');

        $this->assertTrue($user->fresh()->phone_verified_at->isToday());
    }

    private function userWithStalePhone(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->setVerifiedPhone(self::PHONE);
        $user->save();
        $this->travel(91)->days();

        return $user;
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
     * Újrakiosztott szám: ha a fiók számát régóta nem igazolta senki, az
     * SMS-kód nem léptet be, a fiók e-mail-címére belépő link megy - a cím
     * nem jelenik meg a szám (esetleg új) tulajdonosának.
     */
    public function test_an_sms_login_to_an_account_with_a_stale_phone_sends_a_login_link_instead(): void
    {
        Notification::fake();
        $user = $this->userWithStalePhone(['email' => 'regi.tulajdonos@example.com']);

        $response = $this->post('/login/phone/verify', ['code' => $this->requestCode()]);

        $response->assertRedirect(route('login.phone'));
        $response->assertSessionHas('status', __('auth.phone_login.reconfirm_by_email'));
        $this->assertGuest();
        Notification::assertSentTo($user, LoginLinkNotification::class);
        $this->followRedirects($response)->assertDontSee('regi.tulajdonos@example.com');
    }

    public function test_the_login_link_opened_in_the_same_browser_completes_the_stale_phone_login(): void
    {
        Notification::fake();
        $user = $this->userWithStalePhone();
        $this->post('/login/phone/verify', ['code' => $this->requestCode()]);

        $this->post(route('login.link.consume', ['token' => $this->loginLinkTokenFor($user)]))->assertRedirect('/home');

        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->fresh()->phone_verified_at->isToday());
    }

    /**
     * Aktiválatlan címnél a belépő link egyébként átvétel (a szám törlődne),
     * de itt ugyanaz a session igazolta a számot és a címet is.
     */
    public function test_the_stale_phone_confirmation_activates_an_unverified_account_without_removing_the_phone(): void
    {
        Notification::fake();
        $user = $this->userWithStalePhone(['email_verified_at' => null]);
        $this->post('/login/phone/verify', ['code' => $this->requestCode()]);

        $this->post(route('login.link.consume', ['token' => $this->loginLinkTokenFor($user)]))->assertRedirect('/home');

        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame(PhoneNumber::hash(self::PHONE), $user->phone_hash);
    }

    public function test_the_login_link_opened_in_another_browser_does_not_refresh_the_stale_phone(): void
    {
        Notification::fake();
        $user = $this->userWithStalePhone();
        $this->post('/login/phone/verify', ['code' => $this->requestCode()]);
        $token = $this->loginLinkTokenFor($user);
        $this->flushSession();

        $this->post(route('login.link.consume', ['token' => $token]))->assertRedirect('/home');

        $this->assertFalse($user->fresh()->phone_verified_at->isToday());
    }

    public function test_a_stale_phone_without_login_links_asks_for_an_email_login(): void
    {
        Notification::fake();
        config(['login.methods.email_link' => false]);
        $this->userWithStalePhone();

        $this->post('/login/phone/verify', ['code' => $this->requestCode()])
            ->assertRedirect(route('login.phone'))
            ->assertSessionHasErrors(['phone' => __('auth.phone_login.reconfirm_unavailable')]);

        $this->assertGuest();
        Notification::assertNothingSent();
    }

    public function test_a_wrong_code_does_not_log_in(): void
    {
        $user = User::factory()->create();
        $user->setVerifiedPhone(self::PHONE);
        $user->save();
        $this->requestCode();

        $this->post('/login/phone/verify', ['code' => '000000x'])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_the_daily_limit_stops_further_sms(): void
    {
        config(['login.sms.daily_limit_per_phone_and_ip' => 1, 'login.sms.resend_seconds' => 0]);

        $this->post('/login/phone', ['phone' => self::PHONE]);
        $this->post('/login/phone', ['phone' => self::PHONE])->assertSessionHasErrors(['code' => __('auth.phone_login.daily_limit')]);

        $this->assertCount(1, $this->sentSms);
    }

    public function test_the_global_sms_limit_shows_a_translated_message_and_sends_nothing(): void
    {
        Exceptions::fake();
        config(['login.sms.global_hourly_limit' => 1, 'login.sms.resend_seconds' => 0]);

        $this->post('/login/phone', ['phone' => self::PHONE]);
        $this->flushSession();
        $this->post('/login/phone', ['phone' => '+36309999999'])->assertSessionHasErrors(['code' => __('auth.phone_login.temporarily_unavailable')]);

        $this->assertCount(1, $this->sentSms);
    }

    public function test_the_log_sms_driver_in_production_shows_the_unavailable_message_and_sends_nothing(): void
    {
        Exceptions::fake();
        $this->app['env'] = 'production';
        // Élesben a CSRF-védelem a tesztekben sem kerülhető meg, ezért kikapcsoljuk (nem ezt teszteljük).
        $this->withoutMiddleware(PreventRequestForgery::class);
        config(['login.sms.driver' => 'log']);

        $this->post('/login/phone', ['phone' => self::PHONE])
            ->assertSessionHasErrors(['code' => __('auth.phone_login.temporarily_unavailable')]);

        $this->assertSame([], $this->sentSms);
    }

    /**
     * Egy idegen a szám napi keretét egy IP-ről nem merítheti ki: a szám
     * tulajdonosa a saját IP-jéről ugyanúgy kaphat kódot.
     */
    public function test_reaching_the_daily_limit_from_one_ip_does_not_block_the_number_from_another_ip(): void
    {
        config(['login.sms.daily_limit_per_phone_and_ip' => 2, 'login.sms.daily_limit_per_phone' => 10]);

        for ($session = 0; $session < 3; $session++) {
            $this->flushSession();
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])->post('/login/phone', ['phone' => self::PHONE]);
        }
        $this->flushSession();
        $response = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])->post('/login/phone', ['phone' => self::PHONE]);

        $response->assertSessionHas('status', __('auth.phone_login.sent'));
        $this->assertCount(3, $this->sentSms);
    }

    public function test_the_number_has_an_overall_daily_limit_across_ips(): void
    {
        config(['login.sms.daily_limit_per_phone_and_ip' => 5, 'login.sms.daily_limit_per_phone' => 2]);

        foreach (['203.0.113.10', '203.0.113.11', '203.0.113.12'] as $ip) {
            $this->flushSession();
            $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/login/phone', ['phone' => self::PHONE]);
        }

        $response->assertSessionHasErrors(['code' => __('auth.phone_login.daily_limit')]);
        $this->assertCount(2, $this->sentSms);
    }

    public function test_an_unknown_number_leads_to_the_registration_form_without_creating_a_user(): void
    {
        $code = $this->requestCode();

        $this->post('/login/phone/verify', ['code' => $code])->assertRedirect(route('phone.complete'));

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_completing_registration_creates_the_user_with_an_encrypted_phone_and_sends_email_verification(): void
    {
        Notification::fake();
        $this->seedLegalCompliance();
        $this->post('/login/phone/verify', ['code' => $this->requestCode()]);

        $this->submitCompleteRegistration()->assertRedirect('/home');

        $user = User::where('email', 'teszt.elek@example.com')->first();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(self::PHONE, $user->phone);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertNull($user->email_verified_at);
        $this->assertNotSame(self::PHONE, DB::table('users')->where('id', $user->id)->value('phone'));
        $this->assertSame(PhoneNumber::hash(self::PHONE), DB::table('users')->where('id', $user->id)->value('phone_hash'));
        Notification::assertSentToTimes($user, VerifyEmailQueued::class, 1);
        $this->assertTrue(session('ga_sign_up'));
    }

    public function test_completing_registration_is_audited_as_a_registration_by_sms(): void
    {
        $this->seedLegalCompliance();
        $this->post('/login/phone/verify', ['code' => $this->requestCode()]);
        Bus::fake([RecordHybridAuditLogJob::class]);

        $this->submitCompleteRegistration();

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->event === 'login'
            && $job->newValues['method'] === 'registration'
            && $job->newValues['provider'] === 'sms');
    }

    public function test_completing_registration_keeps_the_unchecked_remember_me_choice_of_the_code_step(): void
    {
        $this->seedLegalCompliance();
        $this->post('/login/phone/verify', ['code' => $this->requestCode()]);

        $this->submitCompleteRegistration()->assertCookieMissing(Auth::guard()->getRecallerName());
    }

    public function test_completing_registration_keeps_the_checked_remember_me_choice_of_the_code_step(): void
    {
        $this->seedLegalCompliance();
        $this->post('/login/phone/verify', ['code' => $this->requestCode(), 'remember' => '1']);

        $this->submitCompleteRegistration()->assertCookie(Auth::guard()->getRecallerName());
    }

    public function test_completing_registration_with_a_disposable_email_is_rejected(): void
    {
        $this->seedLegalCompliance();
        $this->post('/login/phone/verify', ['code' => $this->requestCode()]);

        $this->submitCompleteRegistration(['email' => 'eldobhato@mailinator.com'])
            ->assertSessionHasErrors(['email' => __('auth.disposable_email')]);

        $this->assertGuest();
    }

    public function test_completing_registration_with_an_existing_email_is_rejected(): void
    {
        $this->seedLegalCompliance();
        User::factory()->create(['email' => 'teszt.elek@example.com']);
        $this->post('/login/phone/verify', ['code' => $this->requestCode()]);

        $this->submitCompleteRegistration()->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_completing_registration_with_a_banned_email_is_rejected(): void
    {
        $this->seedLegalCompliance();
        app(AbuseBlocklistService::class)->blockBanned(AbuseSignalKind::Email, 'teszt.elek@example.com');
        $this->post('/login/phone/verify', ['code' => $this->requestCode()]);

        $this->submitCompleteRegistration()->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'teszt.elek@example.com']);
    }

    public function test_registering_with_a_banned_phone_number_restricts_the_new_account(): void
    {
        $this->seedLegalCompliance();
        app(AbuseBlocklistService::class)->blockBanned(AbuseSignalKind::Phone, self::PHONE);
        $this->post('/login/phone/verify', ['code' => $this->requestCode()]);

        $this->submitCompleteRegistration()->assertRedirect('/home');

        $user = User::where('email', 'teszt.elek@example.com')->firstOrFail();
        $this->assertNotNull($user->restricted_at);
        $this->assertNull($user->suspended_at);
    }

    /**
     * A tiltott számok ellenőrzése a userrel egy tranzakcióban fut: ha
     * elhasal, nem marad korlátozás nélküli, SMS-sel elérhető fiók.
     */
    public function test_a_failed_abuse_check_leaves_no_half_created_account(): void
    {
        Exceptions::fake();
        $this->seedLegalCompliance();
        $this->post('/login/phone/verify', ['code' => $this->requestCode()]);
        UserAbuseSignal::creating(function (): never {
            throw new RuntimeException('A visszaélés-jel nem menthető.');
        });

        $this->submitCompleteRegistration()->assertServerError();

        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'A visszaélés-jel nem menthető.');
        $this->assertDatabaseMissing('users', ['email' => 'teszt.elek@example.com']);
        $this->assertNull(User::findByPhone(self::PHONE));
        $this->assertGuest();
    }

    public function test_the_registration_form_requires_a_verified_phone_in_the_session(): void
    {
        $this->get(route('phone.complete'))->assertRedirect(route('login.phone'));
    }

    public function test_the_page_explains_how_data_is_handled_before_registration(): void
    {
        config(['session.lifetime' => 95]);

        $this->get('/login/phone')
            ->assertOk()
            ->assertSee(__('auth.data_notice.title'))
            ->assertSee(str_replace(':session', '95', __('auth.data_notice.sms')[1]));
    }

    public function test_the_endpoints_return_404_when_the_method_is_switched_off(): void
    {
        config(['login.methods.sms' => false]);

        $this->get('/login/phone')->assertNotFound();
        $this->post('/login/phone', ['phone' => self::PHONE])->assertNotFound();
        $this->assertSame([], $this->sentSms);
    }

    public function test_resending_sends_a_new_code_to_the_same_number_after_the_wait(): void
    {
        config(['login.sms.resend_seconds' => 0]);
        $this->requestCode();

        $response = $this->post('/login/phone/resend');

        $response->assertRedirect(route('login.phone'));
        $response->assertSessionHas('status', __('auth.phone_login.sent'));
        $this->assertCount(2, $this->sentSms);
        $this->assertSame(self::PHONE, $this->sentSms[1]['to']);
    }

    public function test_resending_within_the_wait_shows_the_remaining_seconds_without_sending(): void
    {
        config(['login.sms.resend_seconds' => 60]);
        $this->freezeTime();
        $this->requestCode();

        $response = $this->post('/login/phone/resend');

        $response->assertSessionHasErrors(['code' => __('auth.phone_login.resend_wait', ['seconds' => 60])]);
        $this->assertCount(1, $this->sentSms);
    }

    public function test_resending_needs_a_valid_captcha_when_turnstile_is_configured(): void
    {
        config(['login.sms.resend_seconds' => 0]);
        $this->requestCode();
        config(['services.turnstile.secret_key' => 'test-secret']);
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);

        $response = $this->post('/login/phone/resend', ['cf-turnstile-response' => 'invalid-token']);

        $response->assertSessionHasErrors('cf-turnstile-response');
        $this->assertCount(1, $this->sentSms);
    }

    public function test_resending_without_a_requested_number_returns_to_the_form(): void
    {
        $response = $this->post('/login/phone/resend');

        $response->assertRedirect(route('login.phone'));
        $this->assertSame([], $this->sentSms);
    }

    public function test_changing_the_number_forgets_it_so_the_code_can_no_longer_be_used(): void
    {
        $user = User::factory()->create();
        $user->setVerifiedPhone(self::PHONE);
        $user->save();
        $code = $this->requestCode();

        $this->post('/login/phone/reset')->assertRedirect(route('login.phone'));

        $this->post('/login/phone/verify', ['code' => $code])->assertRedirect(route('login.phone'));
        $this->assertGuest();
        $this->get('/login/phone')->assertSee('name="phone"', false);
    }

    private function requestCode(): string
    {
        $this->post('/login/phone', ['phone' => self::PHONE]);

        preg_match('/\d{6}/', end($this->sentSms)['message'], $matches);

        return $matches[0];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function submitCompleteRegistration(array $overrides = []): TestResponse
    {
        return $this->post(route('phone.complete.store'), array_merge([
            'name' => 'Teszt Elek',
            'email' => 'teszt.elek@example.com',
            'birthdate' => '1990-01-01',
            'gender' => 'male',
            'country_code' => 'HU',
            'privacy_policy' => 1,
            'terms' => 1,
        ], $overrides));
    }

    /**
     * Lásd SocialLoginControllerTest::seedLegalCompliance().
     */
    private function seedLegalCompliance(): void
    {
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);

        $country = LegalCountry::create([
            'legal_region_id' => $region->id,
            'name' => 'Hungary',
            'code' => 'HU',
            'default_locale' => 'hu',
        ]);

        foreach (['privacy_policy' => null, 'terms' => $region->id] as $type => $regionId) {
            $document = LegalDocument::create([
                'type' => $type,
                'legal_region_id' => $regionId,
                'version' => 1,
                'is_published' => true,
            ]);

            LegalDocumentCountry::create([
                'legal_document_id' => $document->id,
                'legal_country_id' => $country->id,
                'title' => 'Test document',
                'content' => 'Test content',
                'url' => 'https://example.test/'.$type,
            ]);
        }
    }
}
