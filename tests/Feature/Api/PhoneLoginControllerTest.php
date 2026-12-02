<?php

namespace Tests\Feature\Api;

use App\Contracts\SmsSender;
use App\Enums\AbuseSignalKind;
use App\Models\RefreshToken;
use App\Models\User;
use App\Notifications\LoginLinkNotification;
use App\Notifications\VerifyEmailQueued;
use App\Services\AbuseBlocklistService;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Concerns\SeedsLegalCompliance;
use Tests\TestCase;

/**
 * POST /api/v1/auth/phone/{send,resend,verify,complete} (App\Http\Controllers\
 * Api\PhoneLoginController): az SMS-es belépés a webessel azonos szabályokkal,
 * a session helyett challenge_id-hez kötve.
 */
class PhoneLoginControllerTest extends TestCase
{
    use RefreshDatabase, SeedsLegalCompliance;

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
            'login.email_link.resend_seconds' => 0,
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

    /**
     * Kódot kér, és visszaadja a challenge_id-t és az SMS-ben kapott kódot.
     *
     * @return array{0: string, 1: string}
     */
    private function requestCode(string $phone = self::PHONE): array
    {
        $challengeId = $this->postJson('/api/v1/auth/phone/send', ['phone' => $phone])->assertOk()->json('challenge_id');

        return [$challengeId, $this->lastCode()];
    }

    private function lastCode(): string
    {
        preg_match('/\d{6}/', end($this->sentSms)['message'], $matches);

        return $matches[0];
    }

    private function userWithPhone(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->setVerifiedPhone(self::PHONE);
        $user->save();

        return $user;
    }

    // ---------- send / resend ----------

    public function test_send_texts_a_code_and_returns_a_challenge_id_with_the_resend_wait(): void
    {
        $response = $this->postJson('/api/v1/auth/phone/send', ['phone' => self::PHONE]);

        $response->assertOk()
            ->assertJsonStructure(['challenge_id', 'resend_after'])
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(40, strlen($response->json('challenge_id')));
        $this->assertGreaterThan(0, $response->json('resend_after'));
        $this->assertSame(self::PHONE, $this->sentSms[0]['to']);
    }

    public function test_send_is_not_found_when_sms_login_is_disabled(): void
    {
        config(['login.methods.sms' => false]);

        $this->postJson('/api/v1/auth/phone/send', ['phone' => self::PHONE])->assertNotFound()->assertJsonPath('error', 'not_found');

        $this->assertSame([], $this->sentSms);
    }

    public function test_send_rejects_an_invalid_or_not_allowed_number_without_texting(): void
    {
        $this->postJson('/api/v1/auth/phone/send', ['phone' => '12345'])
            ->assertUnprocessable()->assertJsonValidationErrors(['phone' => __('auth.phone_login.invalid_phone')]);
        $this->postJson('/api/v1/auth/phone/send', ['phone' => '+4915123456789'])
            ->assertUnprocessable()->assertJsonValidationErrors(['phone' => __('auth.phone_login.country_not_supported')]);
        $this->postJson('/api/v1/auth/phone/send', [])->assertUnprocessable()->assertJsonValidationErrors(['phone']);

        $this->assertSame([], $this->sentSms);
    }

    public function test_send_reads_a_national_format_number_with_the_given_country(): void
    {
        $this->postJson('/api/v1/auth/phone/send', ['phone' => '06 30 123 4567', 'country_code' => 'hu'])->assertOk();

        $this->assertSame(self::PHONE, $this->sentSms[0]['to']);
    }

    public function test_resend_waits_then_texts_a_new_code_for_the_same_challenge(): void
    {
        config(['login.sms.resend_seconds' => 60]);
        [$challengeId] = $this->requestCode();

        $this->postJson('/api/v1/auth/phone/resend', ['challenge_id' => $challengeId])
            ->assertStatus(429)
            ->assertJsonPath('error', 'resend_wait')
            ->assertHeader('Retry-After');
        $this->assertCount(1, $this->sentSms);

        $this->travel(61)->seconds();

        $this->postJson('/api/v1/auth/phone/resend', ['challenge_id' => $challengeId])->assertOk()->assertJsonPath('challenge_id', $challengeId);
        $this->assertCount(2, $this->sentSms);
    }

    public function test_resend_with_an_unknown_challenge_is_gone(): void
    {
        $this->postJson('/api/v1/auth/phone/resend', ['challenge_id' => Str::random(40)])
            ->assertStatus(410)->assertJsonPath('error', 'challenge_expired');
        $this->postJson('/api/v1/auth/phone/resend', ['challenge_id' => 'rovid'])->assertUnprocessable();

        $this->assertSame([], $this->sentSms);
    }

    public function test_the_daily_limit_per_number_stops_further_texts(): void
    {
        config(['login.sms.daily_limit_per_phone_and_ip' => 5, 'login.sms.daily_limit_per_phone' => 2, 'login.sms.resend_seconds' => 0]);

        $this->postJson('/api/v1/auth/phone/send', ['phone' => self::PHONE])->assertOk();
        $this->postJson('/api/v1/auth/phone/send', ['phone' => self::PHONE])->assertOk();
        $this->postJson('/api/v1/auth/phone/send', ['phone' => self::PHONE])
            ->assertStatus(429)->assertJsonPath('error', 'sms_daily_limit');

        $this->assertCount(2, $this->sentSms);
    }

    public function test_the_global_sms_limit_answers_503_with_a_stable_code_and_sends_nothing(): void
    {
        Exceptions::fake();
        config(['login.sms.global_hourly_limit' => 1, 'login.sms.resend_seconds' => 0]);

        $this->postJson('/api/v1/auth/phone/send', ['phone' => self::PHONE])->assertOk();
        $this->postJson('/api/v1/auth/phone/send', ['phone' => '+36309999999'], ['Accept-Language' => 'hu'])
            ->assertStatus(503)
            ->assertJsonPath('error', 'sms_temporarily_unavailable')
            ->assertJsonPath('message', trans('auth.phone_login.temporarily_unavailable', [], 'hu'));

        $this->assertCount(1, $this->sentSms);
        Exceptions::assertReported(fn (\RuntimeException $e): bool => str_contains($e->getMessage(), 'globális SMS-megszakító'));
    }

    public function test_the_log_sms_driver_in_production_answers_503_and_sends_nothing(): void
    {
        Exceptions::fake();
        $this->app['env'] = 'production';
        config(['login.sms.driver' => 'log']);

        $this->postJson('/api/v1/auth/phone/send', ['phone' => self::PHONE])
            ->assertStatus(503)
            ->assertJsonPath('error', 'sms_temporarily_unavailable');

        $this->assertSame([], $this->sentSms);
        Exceptions::assertReported(fn (\RuntimeException $e): bool => str_contains($e->getMessage(), 'SMS_DRIVER'));
    }

    public function test_send_is_throttled_per_ip(): void
    {
        config(['login.sms.daily_limit_per_phone_and_ip' => 99, 'login.sms.daily_limit_per_phone' => 99, 'login.sms.resend_seconds' => 0]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/phone/send', ['phone' => self::PHONE])->assertOk();
        }

        $this->postJson('/api/v1/auth/phone/send', ['phone' => self::PHONE])->assertStatus(429)->assertJsonPath('error', 'too_many_requests');
    }

    // ---------- verify: ismert szám ----------

    public function test_verify_signs_in_the_account_of_a_known_number_with_a_token_pair(): void
    {
        $user = $this->userWithPhone();
        [$challengeId, $code] = $this->requestCode();

        $response = $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $challengeId, 'code' => $code]);

        $response->assertOk()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonStructure(['access_token', 'refresh_token', 'expires_in', 'refresh_token_expires_in', 'removed_sign_in_methods']);
        $this->assertSame(1, RefreshToken::where('user_id', $user->id)->count());
        $this->withToken($response->json('access_token'))->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_verify_uses_the_code_only_once_and_the_challenge_is_consumed(): void
    {
        $this->userWithPhone();
        [$challengeId, $code] = $this->requestCode();

        $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $challengeId, 'code' => $code])->assertOk();
        $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $challengeId, 'code' => $code])
            ->assertStatus(410)->assertJsonPath('error', 'challenge_expired');
    }

    public function test_verify_rejects_a_wrong_code_with_a_validation_error(): void
    {
        $this->userWithPhone();
        [$challengeId, $code] = $this->requestCode();
        $wrongCode = $code === '000000' ? '111111' : '000000';

        $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $challengeId, 'code' => $wrongCode])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => __('auth.phone_login.invalid_code')]);
        $this->assertSame(0, RefreshToken::count());
    }

    public function test_the_correct_code_is_rejected_after_the_maximum_number_of_attempts(): void
    {
        config(['login.sms.max_attempts' => 3]);
        $this->userWithPhone();
        [$challengeId, $code] = $this->requestCode();
        $wrongCode = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $challengeId, 'code' => $wrongCode])->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $challengeId, 'code' => $code])->assertUnprocessable();
        $this->assertSame(0, RefreshToken::count());
    }

    /**
     * A kódot a challenge_id köti a kérőhöz: egy másik challenge_id-vel (akár
     * ugyanarra a számra kért kóddal) nem ellenőrizhető.
     */
    public function test_a_code_cannot_be_verified_with_another_challenge_id(): void
    {
        $this->userWithPhone();
        [, $code] = $this->requestCode();
        $otherChallengeId = $this->postJson('/api/v1/auth/phone/send', ['phone' => self::PHONE])->assertOk()->json('challenge_id');

        // Az első kód a másik challenge kódja alatt nem él: a második küldés új kódot ad.
        $firstCode = $code;
        $secondCode = $this->lastCode();
        $wrong = $firstCode === $secondCode ? ($secondCode === '000000' ? '111111' : '000000') : $firstCode;

        $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $otherChallengeId, 'code' => $wrong])->assertUnprocessable();
        $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $otherChallengeId, 'code' => $secondCode])->assertOk();
    }

    public function test_verify_does_not_sign_in_a_suspended_account(): void
    {
        $user = $this->userWithPhone();
        $user->forceFill(['suspended_at' => now()])->save();
        [$challengeId, $code] = $this->requestCode();

        $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $challengeId, 'code' => $code])
            ->assertForbidden()->assertJsonPath('error', 'account_suspended');
        $this->assertSame(0, RefreshToken::count());
    }

    public function test_verify_does_not_sign_in_an_account_with_an_unverified_email(): void
    {
        $this->userWithPhone(['email_verified_at' => null]);
        [$challengeId, $code] = $this->requestCode();

        $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $challengeId, 'code' => $code])
            ->assertForbidden()->assertJsonPath('error', 'email_not_verified');
        $this->assertSame(0, RefreshToken::count());
    }

    // ---------- verify: régóta nem igazolt szám ----------

    private function userWithStalePhone(array $attributes = []): User
    {
        $user = $this->userWithPhone($attributes);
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

    public function test_a_stale_number_needs_the_emailed_login_link_instead_of_signing_in(): void
    {
        Notification::fake();
        $user = $this->userWithStalePhone(['email' => 'regi.tulajdonos@example.com']);
        [$challengeId, $code] = $this->requestCode();

        $response = $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $challengeId, 'code' => $code]);

        $response->assertOk()
            ->assertJsonPath('status', 'email_confirmation_required')
            ->assertJsonMissingPath('access_token');
        $this->assertStringNotContainsString('regi.tulajdonos', $response->getContent());
        Notification::assertSentTo($user, LoginLinkNotification::class);
        $this->assertSame(0, RefreshToken::count());
    }

    public function test_a_stale_number_is_denied_when_the_login_link_is_disabled(): void
    {
        Notification::fake();
        config(['login.methods.email_link' => false]);
        $this->userWithStalePhone();
        [$challengeId, $code] = $this->requestCode();

        $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $challengeId, 'code' => $code])
            ->assertForbidden()->assertJsonPath('error', 'phone_reconfirm_unavailable');
        Notification::assertNothingSent();
    }

    public function test_the_login_link_consumed_with_the_same_challenge_id_refreshes_the_phone_confirmation(): void
    {
        Notification::fake();
        $user = $this->userWithStalePhone();
        [$challengeId, $code] = $this->requestCode();
        $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $challengeId, 'code' => $code]);

        $this->postJson('/api/v1/auth/link/consume', ['token' => $this->loginLinkTokenFor($user), 'challenge_id' => $challengeId])
            ->assertOk()->assertJsonPath('status', 'authenticated');

        $this->assertTrue($user->fresh()->phone_verified_at->isToday());
    }

    public function test_the_login_link_consumed_without_the_challenge_id_signs_in_but_does_not_refresh_the_phone(): void
    {
        Notification::fake();
        $user = $this->userWithStalePhone();
        [$challengeId, $code] = $this->requestCode();
        $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $challengeId, 'code' => $code]);

        $this->postJson('/api/v1/auth/link/consume', ['token' => $this->loginLinkTokenFor($user)])
            ->assertOk()->assertJsonPath('status', 'authenticated');

        $this->assertFalse($user->fresh()->phone_verified_at->isToday());
    }

    // ---------- verify: új szám, regisztráció ----------

    /**
     * @return string a registration_token
     */
    private function registrationToken(): string
    {
        [$challengeId, $code] = $this->requestCode();

        $response = $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $challengeId, 'code' => $code])->assertOk();
        $response->assertJsonPath('status', 'registration_incomplete')->assertJsonMissingPath('access_token');

        return $response->json('registration_token');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function completePayload(string $registrationToken, array $overrides = []): array
    {
        return array_merge([
            'registration_token' => $registrationToken,
            'name' => 'Teszt Elek',
            'email' => 'teszt.elek@example.com',
            'birthdate' => '1990-01-01',
            'gender' => 'male',
            'country_code' => 'HU',
            'privacy_policy' => 1,
            'terms' => 1,
        ], $overrides);
    }

    public function test_an_unknown_number_leads_to_a_registration_token_without_creating_a_user(): void
    {
        $response = $this->postJson('/api/v1/auth/phone/send', ['phone' => self::PHONE]);
        $this->postJson('/api/v1/auth/phone/verify', ['challenge_id' => $response->json('challenge_id'), 'code' => $this->lastCode()])
            ->assertOk()
            ->assertJsonPath('status', 'registration_incomplete')
            ->assertJsonPath('phone_masked', PhoneNumber::mask(self::PHONE))
            ->assertJsonStructure(['registration_token', 'registration_token_expires_in']);

        $this->assertSame(0, User::count());
    }

    public function test_completing_the_registration_creates_an_unverified_user_with_the_phone_and_no_token(): void
    {
        Notification::fake();
        $this->seedLegalCompliance();

        $response = $this->postJson('/api/v1/auth/phone/complete', $this->completePayload($this->registrationToken()));

        $response->assertCreated()
            ->assertJsonPath('status', 'verification_required')
            ->assertJsonPath('email', 'teszt.elek@example.com')
            ->assertJsonMissingPath('access_token')
            ->assertJsonStructure(['activation_token']);
        $user = User::where('email', 'teszt.elek@example.com')->firstOrFail();
        $this->assertSame(self::PHONE, $user->phone);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->password);
        $this->assertSame('male', $user->profile->gender->value);
        Notification::assertSentToTimes($user, VerifyEmailQueued::class, 1);
    }

    public function test_the_registration_token_can_only_be_used_once(): void
    {
        Notification::fake();
        $this->seedLegalCompliance();
        $token = $this->registrationToken();

        $this->postJson('/api/v1/auth/phone/complete', $this->completePayload($token))->assertCreated();
        $this->postJson('/api/v1/auth/phone/complete', $this->completePayload($token, ['email' => 'masik@example.com']))
            ->assertStatus(410)->assertJsonPath('error', 'registration_expired');

        $this->assertSame(1, User::count());
    }

    public function test_completing_with_an_unknown_registration_token_is_gone(): void
    {
        $this->seedLegalCompliance();

        $this->postJson('/api/v1/auth/phone/complete', $this->completePayload(Str::random(64)))
            ->assertStatus(410)->assertJsonPath('error', 'registration_expired');
    }

    public function test_completing_validates_the_form_and_keeps_the_token(): void
    {
        $this->seedLegalCompliance();
        $token = $this->registrationToken();
        User::factory()->create(['email' => 'foglalt@example.com']);

        $this->postJson('/api/v1/auth/phone/complete', $this->completePayload($token, ['email' => 'foglalt@example.com']))
            ->assertUnprocessable()->assertJsonValidationErrors(['email' => __('auth.phone_login.email_exists')]);
        $this->postJson('/api/v1/auth/phone/complete', $this->completePayload($token, ['birthdate' => now()->subYears(10)->toDateString()]))
            ->assertUnprocessable()->assertJsonValidationErrors(['birthdate']);
        $this->postJson('/api/v1/auth/phone/complete', ['registration_token' => $token])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'birthdate', 'gender', 'country_code']);

        $this->postJson('/api/v1/auth/phone/complete', $this->completePayload($token))->assertCreated();
    }

    public function test_completing_fails_when_the_number_was_registered_in_the_meantime(): void
    {
        $this->seedLegalCompliance();
        $token = $this->registrationToken();
        $this->userWithPhone();

        $this->postJson('/api/v1/auth/phone/complete', $this->completePayload($token))
            ->assertStatus(409)->assertJsonPath('error', 'phone_taken');
    }

    public function test_a_banned_number_registers_a_restricted_account(): void
    {
        Notification::fake();
        $this->seedLegalCompliance();
        app(AbuseBlocklistService::class)->blockBanned(AbuseSignalKind::Phone, self::PHONE);

        $this->postJson('/api/v1/auth/phone/complete', $this->completePayload($this->registrationToken()))->assertCreated();

        $user = User::where('email', 'teszt.elek@example.com')->firstOrFail();
        $this->assertNotNull($user->restricted_at);
        $this->assertNull($user->suspended_at);
    }

    public function test_the_registrant_activates_with_the_activation_token_and_keeps_the_phone(): void
    {
        Notification::fake();
        $this->seedLegalCompliance();
        $response = $this->postJson('/api/v1/auth/phone/complete', $this->completePayload($this->registrationToken()))->assertCreated();
        $user = User::where('email', 'teszt.elek@example.com')->firstOrFail();

        $this->postJson('/api/v1/auth/email/verify', [
            ...$this->verificationLinkParameters($user),
            'activation_token' => $response->json('activation_token'),
        ])->assertOk();

        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame(self::PHONE, $user->phone);
    }

    public function test_an_activation_from_another_device_claims_the_account_and_removes_the_phone(): void
    {
        Notification::fake();
        $this->seedLegalCompliance();
        $this->postJson('/api/v1/auth/phone/complete', $this->completePayload($this->registrationToken()))->assertCreated();
        $user = User::where('email', 'teszt.elek@example.com')->firstOrFail();

        $this->postJson('/api/v1/auth/email/verify', $this->verificationLinkParameters($user))->assertOk();

        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->phone_hash);
    }

    public function test_a_wrong_activation_token_is_treated_as_another_device(): void
    {
        Notification::fake();
        $this->seedLegalCompliance();
        $this->postJson('/api/v1/auth/phone/complete', $this->completePayload($this->registrationToken()))->assertCreated();
        $user = User::where('email', 'teszt.elek@example.com')->firstOrFail();

        $this->postJson('/api/v1/auth/email/verify', [...$this->verificationLinkParameters($user), 'activation_token' => Str::random(64)])->assertOk();

        $this->assertNull($user->fresh()->phone_hash);
    }

    /**
     * @return array{id: int, hash: string, expires: string, signature: string}
     */
    private function verificationLinkParameters(User $user): array
    {
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ]);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification()), 'expires' => $query['expires'], 'signature' => $query['signature']];
    }
}
