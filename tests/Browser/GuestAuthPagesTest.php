<?php

namespace Tests\Browser;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A belépés/regisztráció vendég-oldalai a LoginTest, RegisterTest és
 * PasswordResetRequestTest által le nem fedett útvonalakon: belépő link,
 * jelszó-visszaállítás tokennel, SMS-es belépés/regisztráció, email-igazolás.
 * Az emailek (MAIL_MAILER=array) és az SMS-ek nem érhetők el a
 * böngészőfolyamatból, ezért a belépő link tokenjét a teszt a közös
 * Redis-cache-be írja (lásd LoginLinkService), az SMS-kódot pedig onnan
 * olvassa ki (lásd DuskTestCase::sentPhoneCode()).
 */
class GuestAuthPagesTest extends DuskTestCase
{
    private const string PHONE = '+36301234567';

    public function test_a_guest_can_request_a_login_link(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->visit('/login/link');
            $this->acceptCookies($browser);

            $browser->type('email', $user->email)
                ->press(__('auth.login_link.send_button'))
                ->waitForText(__('auth.login_link.check_inbox_title'))
                ->assertSee($user->email)
                ->assertPathIs('/login/link')
                ->assertGuest();
        });
    }

    public function test_a_login_link_signs_the_user_in_once(): void
    {
        $user = $this->createCompliantUser();
        $token = Str::random(64);
        Cache::put('login_link:'.hash('sha256', $token), $user->id, now()->addMinutes(15));

        $this->browse(function (Browser $browser) use ($user, $token) {
            $browser->visit("/login/link/{$token}");
            $this->acceptCookies($browser);

            $browser->assertSee($user->email)
                ->press(__('auth.login_link.confirm_button'))
                ->waitForLocation('/home')
                ->assertAuthenticatedAs($user);

            $browser->visit('/logout');
        });

        $this->assertNull(Cache::get('login_link:'.hash('sha256', $token)));
    }

    public function test_an_unknown_login_link_offers_a_new_one(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/login/link/'.str_repeat('a', 64));
            $this->acceptCookies($browser);

            $browser->waitForText(__('auth.login_link.invalid'))
                ->clickLink(__('auth.login_link.request_new'))
                ->waitForLocation('/login/link')
                ->assertGuest();
        });
    }

    public function test_a_user_can_set_a_new_password_with_a_reset_token(): void
    {
        $user = $this->createCompliantUser();
        $token = Password::broker()->createToken($user);

        $this->browse(function (Browser $browser) use ($user, $token) {
            $browser->visit("/password/reset/{$token}?encrypted_email=".urlencode(Crypt::encryptString($user->email)));
            $this->acceptCookies($browser);

            $browser->type('password', 'Uj-Jelszo-123!')
                ->type('password_confirmation', 'Uj-Jelszo-123!')
                ->press(__('auth.reset_password'))
                ->waitForLocation('/home')
                ->assertAuthenticatedAs($user);
        });

        $this->assertTrue(password_verify('Uj-Jelszo-123!', $user->fresh()->password));
    }

    public function test_a_reset_token_for_another_email_is_rejected(): void
    {
        $user = $this->createCompliantUser();
        $other = $this->createCompliantUser();
        $token = Password::broker()->createToken($user);

        $this->browse(function (Browser $browser) use ($other, $token) {
            $browser->visit("/password/reset/{$token}?encrypted_email=".urlencode(Crypt::encryptString($other->email)));
            $this->acceptCookies($browser);

            $browser->type('password', 'Uj-Jelszo-123!')
                ->type('password_confirmation', 'Uj-Jelszo-123!')
                ->press(__('auth.reset_password'))
                ->waitForText(__('passwords.token'))
                ->assertGuest();
        });
    }

    public function test_an_unverified_user_sees_the_verification_notice_and_can_resend(): void
    {
        $user = $this->createCompliantUser(['email_verified_at' => null]);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/email/verify');
            $this->acceptCookies($browser);

            $browser->assertSee(__('auth.verify_email.check_inbox'))
                ->press(__('auth.form_aside.verify_resend_button'))
                ->waitForText(__('auth.verify_email.resent'))
                ->assertPathIs('/email/verify');
        });
    }

    public function test_an_existing_user_can_log_in_with_an_sms_code(): void
    {
        $user = $this->createCompliantUser();
        $user->setVerifiedPhone(self::PHONE);
        $user->save();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->visit('/login/phone');
            $this->acceptCookies($browser);

            $browser->type('phone', self::PHONE)
                ->press(__('auth.phone_login.send_button'))
                ->waitFor('input[name="code"]');

            $browser->type('code', $this->sentPhoneCode(self::PHONE))
                ->press(__('auth.phone_login.continue_button'))
                ->waitForLocation('/home')
                ->assertAuthenticatedAs($user);
        });
    }

    public function test_a_wrong_sms_code_is_rejected(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/login/phone');
            $this->acceptCookies($browser);

            $browser->type('phone', self::PHONE)
                ->press(__('auth.phone_login.send_button'))
                ->waitFor('input[name="code"]');

            $wrongCode = $this->sentPhoneCode(self::PHONE) === '000000' ? '111111' : '000000';

            $browser->type('code', $wrongCode)
                ->press(__('auth.phone_login.continue_button'))
                ->waitForText(__('auth.phone_login.invalid_code'))
                ->assertPathIs('/login/phone')
                ->assertGuest();
        });
    }

    public function test_a_new_phone_number_completes_the_registration(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/login/phone?country_code=HU');
            $this->acceptCookies($browser);

            $browser->type('phone', self::PHONE)
                ->press(__('auth.phone_login.send_button'))
                ->waitFor('input[name="code"]');

            $browser->type('code', $this->sentPhoneCode(self::PHONE))
                ->press(__('auth.phone_login.continue_button'))
                ->waitForLocation('/register/phone/complete');

            $browser->type('name', 'Telefonos Teszt')
                ->type('email', 'dusk-phone-1@example.com')
                ->tap(fn (Browser $browser) => $this->fillDate($browser, 'birthdate', '1990-05-15'))
                ->radio('gender', 'male')
                ->check('terms')
                ->press(__('auth.social_complete.heading'))
                // A megadott email cím még nincs igazolva (lásd PhoneLoginController::
                // completeRegistration), ezért az email-igazolás oldalra érkezik.
                ->waitForLocation('/email/verify')
                ->waitForText('dusk-phone-1@example.com')
                ->assertSeeIn('nav', 'Telefonos Teszt');
        });

        $user = User::where('email', 'dusk-phone-1@example.com')->firstOrFail();
        $this->assertSame(self::PHONE, $user->phone);
    }

    public function test_the_phone_registration_page_needs_a_verified_code_first(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/register/phone/complete')
                ->assertPathIs('/login/phone')
                ->assertGuest();
        });
    }
}
