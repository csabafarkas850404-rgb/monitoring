<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountPhoneControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string PHONE = '+36301234567';

    /**
     * @var list<string>
     */
    private array $sentMessages = [];

    protected function setUp(): void
    {
        parent::setUp();

        // A telefonszám-útvonalak friss megerősítést kérnek (password.confirm).
        $this->withSession(['auth.password_confirmed_at' => time()]);

        config(['login.methods.sms' => true, 'login.sms.allowed_countries' => ['HU']]);

        $this->app->instance(SmsSender::class, new class($this->sentMessages) implements SmsSender
        {
            /**
             * @param  list<string>  $sentMessages
             */
            public function __construct(private array &$sentMessages) {}

            public function send(string $phoneNumber, string $message): void
            {
                $this->sentMessages[] = $message;
            }
        });
    }

    public function test_a_user_can_add_a_phone_number_verified_by_sms(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/account/phone', ['phone' => self::PHONE]);
        preg_match('/\d{6}/', $this->sentMessages[0], $matches);
        $this->actingAs($user)->post('/account/phone/verify', ['code' => $matches[0]])->assertRedirect(route('account.edit'));

        $this->assertSame(self::PHONE, $user->refresh()->phone);
    }

    /**
     * A belépett usernek a napi limitnél nem a "lépj be más módon" üzenet jár.
     */
    public function test_reaching_the_daily_limit_shows_the_account_specific_message(): void
    {
        config(['login.sms.daily_limit_per_phone_and_ip' => 1, 'login.sms.resend_seconds' => 0]);
        $user = User::factory()->create();

        $this->actingAs($user)->post('/account/phone', ['phone' => self::PHONE]);
        $response = $this->actingAs($user)->post('/account/phone', ['phone' => self::PHONE]);

        $response->assertSessionHasErrors(['code' => __('account.phone_daily_limit')]);
        $this->assertCount(1, $this->sentMessages);
    }

    public function test_a_national_format_number_invalid_in_the_visitor_country_is_read_as_an_allowed_country_number(): void
    {
        config(['legal-compliance.trust_country_header' => true]);
        $user = User::factory()->create();

        $this->actingAs($user)->withHeader('X-Country-Code', 'AT')->post('/account/phone', ['phone' => '06 30 123 4567'])->assertSessionHasNoErrors();

        $this->assertCount(1, $this->sentMessages);
        $this->assertSame(self::PHONE, session('account_phone_number'));
    }

    public function test_adding_a_phone_number_requires_a_recent_identity_confirmation(): void
    {
        $this->flushSession();
        $user = User::factory()->create();

        $this->actingAs($user)->get('/account/phone')->assertRedirect(route('password.confirm'));
        $this->actingAs($user)->post('/account/phone', ['phone' => self::PHONE])->assertRedirect(route('password.confirm'));

        $this->assertSame([], $this->sentMessages);
    }

    /**
     * A kód elküldése után lejárt megerősítés: az ellenőrzés sem megy át.
     */
    public function test_verifying_the_code_requires_a_recent_identity_confirmation(): void
    {
        $this->flushSession();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['account_phone_number' => self::PHONE])
            ->post('/account/phone/verify', ['code' => '123456'])
            ->assertRedirect(route('password.confirm'));

        $this->assertNull($user->refresh()->phone);
    }

    public function test_removing_the_phone_number_requires_a_recent_identity_confirmation(): void
    {
        $this->flushSession();
        $user = User::factory()->create();
        $user->setVerifiedPhone(self::PHONE);
        $user->save();

        $this->actingAs($user)->delete('/account/phone')->assertRedirect(route('password.confirm'));

        $this->assertSame(self::PHONE, $user->refresh()->phone);
    }

    /**
     * Hogy a szám foglalt, csak a kód ellenőrzése után derül ki - a küldésnél
     * elárulva SMS nélkül ki lehetne deríteni, kinek van fiókja a számmal.
     */
    public function test_a_phone_number_of_another_user_is_only_reported_as_taken_after_the_code_is_verified(): void
    {
        $owner = User::factory()->create();
        $owner->setVerifiedPhone(self::PHONE);
        $owner->save();
        $user = User::factory()->create();

        $this->actingAs($user)->post('/account/phone', ['phone' => self::PHONE])->assertSessionHasNoErrors();
        preg_match('/\d{6}/', $this->sentMessages[0], $matches);
        $this->actingAs($user)->post('/account/phone/verify', ['code' => $matches[0]])
            ->assertRedirect(route('account.phone.show'))
            ->assertSessionHasErrors(['phone' => __('auth.phone_login.phone_taken')]);

        $this->assertNull($user->refresh()->phone);
        $this->assertSame(self::PHONE, $owner->refresh()->phone);
    }

    public function test_a_user_can_remove_their_phone_number(): void
    {
        $user = User::factory()->create();
        $user->setVerifiedPhone(self::PHONE);
        $user->save();

        $this->actingAs($user)->delete('/account/phone')->assertRedirect(route('account.edit'));

        $user->refresh();
        $this->assertNull($user->phone);
        $this->assertNull($user->phone_hash);
    }

    /**
     * Aktiválatlan (pl. elírt) e-mail-címmel a telefonszám az egyetlen
     * belépési mód: törlése után a user végleg kizárná magát.
     */
    public function test_the_phone_number_cannot_be_removed_when_it_is_the_only_sign_in_method(): void
    {
        config(['login.methods.email_link' => true]);
        $user = User::factory()->withoutPassword()->unverified()->create();
        $user->setVerifiedPhone(self::PHONE);
        $user->save();

        $this->actingAs($user)->delete('/account/phone')
            ->assertRedirect(route('account.edit'))
            ->assertSessionHas('error', __('account.phone_remove_last_method'));

        $this->assertSame(self::PHONE, $user->refresh()->phone);
    }

    public function test_the_phone_number_can_be_removed_when_sms_login_is_switched_off(): void
    {
        config(['login.methods.sms' => false]);
        $user = User::factory()->withoutPassword()->unverified()->create();
        $user->setVerifiedPhone(self::PHONE);
        $user->save();

        $this->actingAs($user)->delete('/account/phone')->assertRedirect(route('account.edit'));

        $this->assertNull($user->refresh()->phone);
    }

    public function test_the_phone_page_first_asks_for_the_number(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/account/phone');

        $response->assertViewIs('account.phone');
        $response->assertSee('name="phone"', false);
        $response->assertDontSee('name="code"', false);
    }

    public function test_after_sending_the_code_the_page_shows_the_masked_number_and_asks_for_the_code(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/account/phone', ['phone' => self::PHONE]);

        $response = $this->actingAs($user)->get('/account/phone');

        $response->assertSee('+36 ••• ••• 567');
        $response->assertSee('name="code"', false);
        $response->assertDontSee(self::PHONE);
    }

    public function test_cancelling_forgets_the_number_so_the_code_can_no_longer_be_verified(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/account/phone', ['phone' => self::PHONE]);
        preg_match('/\d{6}/', $this->sentMessages[0], $matches);

        $this->actingAs($user)->post('/account/phone/cancel')->assertRedirect(route('account.phone.show'));

        $this->actingAs($user)->post('/account/phone/verify', ['code' => $matches[0]])->assertRedirect(route('account.phone.show'));
        $this->assertNull($user->refresh()->phone);
        $this->actingAs($user)->get('/account/phone')->assertSee('name="phone"', false);
    }

    public function test_the_phone_page_is_not_found_when_sms_login_is_switched_off(): void
    {
        config(['login.methods.sms' => false]);
        $user = User::factory()->create();

        $this->actingAs($user)->get('/account/phone')->assertNotFound();
    }
}
