<?php

namespace Tests\Browser;

use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A fiókhoz tartozó, a AccountDeletionTest/BillingFormTest által le nem
 * fedett oldalak: letiltott userek, telefonszám hozzáadása, jelszó-
 * megerősítés és a kétlépcsős azonosítás (admin userekre).
 */
class AccountPagesTest extends DuskTestCase
{
    private const string PHONE = '+36301234567';

    public function test_a_user_can_unblock_someone_from_the_blocked_users_page(): void
    {
        $user = $this->createCompliantUser();
        $blocked = $this->createCompliantUser(['name' => 'Letiltott Lajos']);
        UserBlock::create(['blocker_id' => $user->id, 'blocked_id' => $blocked->id]);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/account/blocked-users');
            $this->acceptCookies($browser);

            $browser->assertSee('Letiltott Lajos')
                ->press(__('account.blocked_users_unblock_button'))
                // A gomb form-ja egy natív confirm() párbeszédet kér.
                ->acceptDialog()
                ->waitForText(__('safety.unblocked'))
                ->assertSee(__('account.blocked_users_empty'))
                ->assertDontSee('Letiltott Lajos');
        });

        $this->assertDatabaseMissing('user_blocks', ['blocker_id' => $user->id]);
    }

    public function test_the_blocked_users_page_is_empty_for_a_user_who_blocked_nobody(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/account/blocked-users');
            $this->acceptCookies($browser);

            $browser->waitForText(__('account.blocked_users_empty'));
        });
    }

    public function test_a_user_can_add_a_phone_number_with_an_sms_code(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/account/phone');
            $this->acceptCookies($browser);

            $browser->type('phone', self::PHONE)
                ->press(__('auth.phone_login.send_button'))
                ->waitFor('input[name="code"]');

            $browser->type('code', $this->sentPhoneCode(self::PHONE))
                ->press(__('account.phone_save_button'))
                ->waitForLocation('/account')
                ->waitForText(__('account.phone_added'));
        });

        $this->assertSame(self::PHONE, $user->fresh()->phone);
    }

    public function test_a_phone_number_of_another_user_cannot_be_added(): void
    {
        $other = $this->createCompliantUser();
        $other->setVerifiedPhone(self::PHONE);
        $other->save();
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/account/phone');
            $this->acceptCookies($browser);

            // A foglaltság csak a kód igazolása után derül ki (lásd
            // AccountPhoneController::send()).
            $browser->type('phone', self::PHONE)
                ->press(__('auth.phone_login.send_button'))
                ->waitFor('input[name="code"]');

            $browser->type('code', $this->sentPhoneCode(self::PHONE))
                ->press(__('account.phone_save_button'))
                ->waitForText(__('auth.phone_login.phone_taken'))
                ->assertPathIs('/account/phone');
        });

        $this->assertNull($user->fresh()->phone);
    }

    public function test_confirming_the_password_returns_to_the_requested_page(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/password/confirm');
            $this->acceptCookies($browser);

            $browser->type('password', 'password')
                ->press(__('validation.attributes.password_confirmation'))
                ->waitForLocation('/home')
                ->assertAuthenticatedAs($user);
        });
    }

    public function test_a_wrong_password_is_not_accepted_on_the_confirmation_page(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/password/confirm');
            $this->acceptCookies($browser);

            $browser->type('password', 'rossz-jelszo')
                ->press(__('validation.attributes.password_confirmation'))
                ->waitForText(__('auth.password'))
                ->assertPathIs('/password/confirm');
        });
    }

    public function test_an_admin_passes_the_second_factor_with_an_email_code(): void
    {
        $admin = User::factory()->compliant()->admin()->create();

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)->visit('/mfa');
            $this->acceptCookies($browser);

            $browser->assertSee(__('mfa.title'))
                ->press(__('mfa.send_email'))
                ->waitForText(__('mfa.email_sent', ['email' => $admin->email]));

            // Az email nem érhető el a böngészőfolyamatból (lásd
            // GuestAuthPagesTest) - a kód hash-ét a teszt cseréli ismertre.
            Cache::put('mfa:email_code:'.$admin->id, Hash::make('123456'), now()->addMinutes(10));

            $browser->type('code', '123456')
                ->press(__('mfa.verify'))
                ->waitForLocation('/home');
        });
    }

    public function test_a_wrong_second_factor_code_is_rejected(): void
    {
        $admin = User::factory()->compliant()->admin()->create();

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)->visit('/mfa');
            $this->acceptCookies($browser);

            $browser->press(__('mfa.send_email'))
                ->waitForText(__('mfa.email_sent', ['email' => $admin->email]));

            Cache::put('mfa:email_code:'.$admin->id, Hash::make('123456'), now()->addMinutes(10));

            $browser->type('code', '000000')
                ->press(__('mfa.verify'))
                ->waitForText(__('mfa.invalid_code'))
                ->assertPathBeginsWith('/mfa');
        });
    }

    public function test_a_regular_user_is_not_asked_for_a_second_factor(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/mfa')
                ->assertPathIs('/home');
        });
    }
}
