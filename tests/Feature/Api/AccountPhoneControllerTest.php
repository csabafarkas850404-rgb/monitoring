<?php

namespace Tests\Feature\Api;

use App\Contracts\SmsSender;
use App\Enums\AbuseSignalKind;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\AbuseBlocklistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * POST /api/v1/account/phone, /resend, /verify és DELETE /api/v1/account/phone
 * (App\Http\Controllers\Api\AccountPhoneController): a webes AccountPhoneController
 * szabályai, challenge_id-vel és megerősítéssel.
 */
class AccountPhoneControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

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
            'login.sms.resend_seconds' => 0,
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

    private function lastCode(): string
    {
        preg_match('/\d{6}/', end($this->sentSms)['message'], $matches);

        return $matches[0];
    }

    /**
     * @return array{0: string, 1: string} a challenge_id és az SMS-ben kapott kód
     */
    private function requestCode(array $headers, string $phone = self::PHONE): array
    {
        $challengeId = $this->withHeaders($headers)->postJson('/api/v1/account/phone', ['phone' => $phone])->assertOk()->json('challenge_id');

        return [$challengeId, $this->lastCode()];
    }

    // ---------- hozzáadás ----------

    public function test_the_user_adds_a_verified_phone_number(): void
    {
        $user = User::factory()->create();
        $headers = $this->confirmedHeadersFor($user);

        [$challengeId, $code] = $this->requestCode($headers);
        $this->withHeaders($headers)->postJson('/api/v1/account/phone/verify', ['challenge_id' => $challengeId, 'code' => $code])
            ->assertOk()->assertJsonPath('status', 'phone_added');

        $user->refresh();
        $this->assertSame(self::PHONE, $user->phone);
        $this->assertNotNull($user->phone_verified_at);
    }

    public function test_the_send_returns_a_challenge_id_and_texts_the_normalized_number(): void
    {
        $headers = $this->confirmedHeadersFor(User::factory()->create());

        $this->withHeaders($headers)->postJson('/api/v1/account/phone', ['phone' => '06 30 123 4567', 'country_code' => 'HU'])
            ->assertOk()->assertJsonStructure(['challenge_id', 'resend_after']);

        $this->assertSame(self::PHONE, $this->sentSms[0]['to']);
    }

    public function test_the_send_rejects_invalid_numbers_and_respects_the_disabled_sms_login(): void
    {
        $headers = $this->confirmedHeadersFor(User::factory()->create());

        $this->withHeaders($headers)->postJson('/api/v1/account/phone', ['phone' => '12345'])->assertUnprocessable()->assertJsonValidationErrors(['phone']);
        $this->withHeaders($headers)->postJson('/api/v1/account/phone', ['phone' => '+4915123456789'])->assertUnprocessable()->assertJsonValidationErrors(['phone']);

        config(['login.methods.sms' => false]);
        $this->withHeaders($headers)->postJson('/api/v1/account/phone', ['phone' => self::PHONE])->assertNotFound();
        $this->assertSame([], $this->sentSms);
    }

    public function test_the_daily_limit_stops_further_texts(): void
    {
        config(['login.sms.daily_limit_per_phone' => 1]);
        $headers = $this->confirmedHeadersFor(User::factory()->create());
        $this->withHeaders($headers)->postJson('/api/v1/account/phone', ['phone' => self::PHONE])->assertOk();

        $this->withHeaders($headers)->postJson('/api/v1/account/phone', ['phone' => self::PHONE])
            ->assertStatus(429)->assertJsonPath('error', 'sms_daily_limit');
    }

    public function test_the_resend_waits_and_then_texts_again_with_the_same_challenge(): void
    {
        config(['login.sms.resend_seconds' => 60]);
        $headers = $this->confirmedHeadersFor(User::factory()->create());
        [$challengeId] = $this->requestCode($headers);

        $this->withHeaders($headers)->postJson('/api/v1/account/phone/resend', ['challenge_id' => $challengeId])
            ->assertStatus(429)->assertJsonPath('error', 'resend_wait');

        $this->travel(61)->seconds();

        $this->withHeaders($headers)->postJson('/api/v1/account/phone/resend', ['challenge_id' => $challengeId])
            ->assertOk()->assertJsonPath('challenge_id', $challengeId);
        $this->assertCount(2, $this->sentSms);
    }

    public function test_a_wrong_code_is_rejected_and_the_challenge_stays_usable(): void
    {
        $user = User::factory()->create();
        $headers = $this->confirmedHeadersFor($user);
        [$challengeId, $code] = $this->requestCode($headers);
        $wrongCode = $code === '000000' ? '111111' : '000000';

        $this->withHeaders($headers)->postJson('/api/v1/account/phone/verify', ['challenge_id' => $challengeId, 'code' => $wrongCode])
            ->assertUnprocessable()->assertJsonValidationErrors(['code']);
        $this->assertNull($user->fresh()->phone);

        $this->withHeaders($headers)->postJson('/api/v1/account/phone/verify', ['challenge_id' => $challengeId, 'code' => $code])->assertOk();
    }

    public function test_an_unknown_challenge_is_gone(): void
    {
        $headers = $this->confirmedHeadersFor(User::factory()->create());

        $this->withHeaders($headers)->postJson('/api/v1/account/phone/verify', ['challenge_id' => Str::random(40), 'code' => '123456'])
            ->assertStatus(410)->assertJsonPath('error', 'challenge_expired');
        $this->withHeaders($headers)->postJson('/api/v1/account/phone/resend', ['challenge_id' => Str::random(40)])
            ->assertStatus(410);
    }

    /**
     * A challenge_id a kérő userhez kötött: egy másik user nem ellenőrizhet vele.
     */
    public function test_another_users_challenge_id_cannot_be_used(): void
    {
        $owner = $this->confirmedHeadersFor(User::factory()->create());
        $intruder = User::factory()->create();
        [$challengeId, $code] = $this->requestCode($owner);

        $this->withHeaders($this->confirmedHeadersFor($intruder))->postJson('/api/v1/account/phone/verify', ['challenge_id' => $challengeId, 'code' => $code])
            ->assertStatus(410)->assertJsonPath('error', 'challenge_expired');

        $this->assertNull($intruder->fresh()->phone);
    }

    /**
     * Az SMS-es belépés challenge_id-je nem használható a fiókhoz adásra (és fordítva).
     */
    public function test_a_login_challenge_id_cannot_be_used_to_add_a_number(): void
    {
        $user = User::factory()->create();
        $loginChallenge = $this->postJson('/api/v1/auth/phone/send', ['phone' => self::PHONE])->assertOk()->json('challenge_id');

        $this->withHeaders($this->confirmedHeadersFor($user))->postJson('/api/v1/account/phone/verify', ['challenge_id' => $loginChallenge, 'code' => $this->lastCode()])
            ->assertStatus(410);

        $this->assertNull($user->fresh()->phone);
    }

    public function test_a_number_of_another_account_is_only_reported_after_the_code_check(): void
    {
        $owner = User::factory()->create();
        $owner->setVerifiedPhone(self::PHONE);
        $owner->save();
        $user = User::factory()->create();
        $headers = $this->confirmedHeadersFor($user);

        [$challengeId, $code] = $this->requestCode($headers);
        $this->withHeaders($headers)->postJson('/api/v1/account/phone/verify', ['challenge_id' => $challengeId, 'code' => $code])
            ->assertStatus(409)->assertJsonPath('error', 'phone_taken');

        $this->assertNull($user->fresh()->phone);
        $this->assertSame(self::PHONE, $owner->fresh()->phone);
    }

    public function test_adding_a_banned_number_restricts_the_account(): void
    {
        app(AbuseBlocklistService::class)->blockBanned(AbuseSignalKind::Phone, self::PHONE);
        $user = User::factory()->create();
        $headers = $this->confirmedHeadersFor($user);

        [$challengeId, $code] = $this->requestCode($headers);
        $this->withHeaders($headers)->postJson('/api/v1/account/phone/verify', ['challenge_id' => $challengeId, 'code' => $code])->assertOk();

        $this->assertNotNull($user->fresh()->restricted_at);
    }

    public function test_every_phone_endpoint_needs_a_confirmation_and_authentication(): void
    {
        $accessToken = $this->accessTokenFor(User::factory()->create())['token'];

        foreach ([['postJson', '/api/v1/account/phone'], ['postJson', '/api/v1/account/phone/resend'], ['postJson', '/api/v1/account/phone/verify'], ['deleteJson', '/api/v1/account/phone']] as [$method, $url]) {
            $this->withToken($accessToken)->{$method}($url, [])->assertForbidden()->assertJsonPath('error', 'confirmation_required');
            $this->withoutToken()->{$method}($url, [])->assertUnauthorized();
        }

        $this->assertSame([], $this->sentSms);
    }

    // ---------- eltávolítás ----------

    public function test_the_phone_number_is_removed_when_another_sign_in_method_remains(): void
    {
        $user = User::factory()->create(['password' => Hash::make('Jelszo123!')]);
        $user->setVerifiedPhone(self::PHONE);
        $user->save();

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson('/api/v1/account/phone')->assertNoContent();

        $user->refresh();
        $this->assertNull($user->phone);
        $this->assertNull($user->phone_hash);
        $this->assertNull($user->phone_verified_at);
    }

    public function test_the_last_sign_in_method_cannot_be_removed(): void
    {
        // Jelszó nélküli, e-mail nélküli belépés (aktiválatlan cím): a szám az egyetlen mód.
        $user = User::factory()->withoutPassword()->unverified()->create();
        $user->setVerifiedPhone(self::PHONE);
        $user->save();

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson('/api/v1/account/phone')
            ->assertStatus(409)->assertJsonPath('error', 'last_sign_in_method');

        $this->assertSame(self::PHONE, $user->fresh()->phone);
    }

    public function test_a_google_link_counts_as_another_sign_in_method(): void
    {
        $user = User::factory()->withoutPassword()->unverified()->create();
        $user->setVerifiedPhone(self::PHONE);
        $user->save();
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-1']);

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson('/api/v1/account/phone')->assertNoContent();

        $this->assertNull($user->fresh()->phone);
    }

    public function test_the_number_can_be_removed_even_when_sms_login_is_disabled(): void
    {
        config(['login.methods.sms' => false]);
        $user = User::factory()->withoutPassword()->unverified()->create();
        $user->setVerifiedPhone(self::PHONE);
        $user->save();

        $this->withHeaders($this->confirmedHeadersFor($user))->deleteJson('/api/v1/account/phone')->assertNoContent();

        $this->assertNull($user->fresh()->phone);
    }
}
