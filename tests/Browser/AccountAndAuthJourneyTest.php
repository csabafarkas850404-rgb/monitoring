<?php

namespace Tests\Browser;

use App\Models\User;
use App\Services\MatchesService;
use Illuminate\Support\Facades\URL;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Egy valós user hétköznapi fiókkezelése és a belépés/regisztráció
 * "kellemetlen" esetei: jelszó- és emailcsere, ismételt hibás belépés,
 * kijelentkezés, védett oldalak vendégként, nem igazolt fiók.
 */
class AccountAndAuthJourneyTest extends DuskTestCase
{
    public function test_a_user_changes_their_password_and_can_only_log_in_with_the_new_one(): void
    {
        $user = $this->createCompliantUser(['email' => 'jelszo@example.com']);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user);
            $this->confirmPassword($browser);

            // Rossz jelenlegi jelszó.
            $browser->visit('/account')->type('#current_password', 'nem-ez-a-jelszo')
                ->type('#password', 'Uj-Jelszo-123!')
                ->type('#password_confirmation', 'Uj-Jelszo-123!')
                ->press(__('account.password_save_button'))
                ->waitForText(__('validation.current_password'));

            // A megerősítés nem egyezik.
            $browser->type('#current_password', 'password')
                ->type('#password', 'Uj-Jelszo-123!')
                ->type('#password_confirmation', 'Mas-Jelszo-123!')
                ->press(__('account.password_save_button'))
                ->waitForText($this->validationMessage('password', 'validation.confirmed'));

            // Túl gyenge új jelszó.
            $browser->type('#current_password', 'password')
                ->type('#password', 'gyenge')
                ->type('#password_confirmation', 'gyenge')
                ->press(__('account.password_save_button'));
            $browser->waitUsing(5, 250, fn () => str_contains($browser->text(''), 'legalább') || str_contains($browser->text(''), 'karakter'), 'Nem jelent meg hibaüzenet a gyenge jelszóra.');
            $this->assertTrue(password_verify('password', $user->fresh()->password));

            // Sikeres csere.
            $browser->type('#current_password', 'password')
                ->type('#password', 'Uj-Jelszo-123!')
                ->type('#password_confirmation', 'Uj-Jelszo-123!')
                ->press(__('account.password_save_button'))
                ->waitForText(__('account.password_updated'));
        });

        $this->assertTrue(password_verify('Uj-Jelszo-123!', $user->fresh()->password));

        $this->browse(function (Browser $browser) {
            $this->logOutThroughTheMenu($browser);

            $this->logIn($browser, 'jelszo@example.com', 'password')
                ->waitForText(__('auth.failed'))
                ->assertGuest();

            $this->logIn($browser, 'jelszo@example.com', 'Uj-Jelszo-123!')
                ->waitForLocation('/home')
                ->assertAuthenticated();
        });
    }

    public function test_a_user_changes_their_email_only_after_confirming_the_new_address(): void
    {
        $user = $this->createCompliantUser(['email' => 'regi@example.com']);
        $this->createCompliantUser(['email' => 'foglalt@example.com']);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user);
            $this->confirmPassword($browser);
            $browser->visit('/account');

            // Már foglalt cím.
            $this->submitEmailChange($browser, 'foglalt@example.com');
            $browser->waitForText($this->validationMessage('email', 'validation.unique'));
            $this->assertSame('regi@example.com', $user->fresh()->email);

            // Szabad cím: csak függőben van, a belépési cím nem változik.
            $this->submitEmailChange($browser, 'uj@example.com');
            $browser->waitForText(__('account.email_change_requested', ['email' => 'uj@example.com']));
            $this->assertSame('regi@example.com', $user->fresh()->email);
            $this->assertSame('uj@example.com', $user->fresh()->pending_email);

            // Mégsem: a függő módosítás törlődik.
            $browser->press(__('account.email_cancel_pending_button'))
                ->waitForText(__('account.email_change_cancelled'));
            $this->assertNull($user->fresh()->pending_email);

            // Újra kéri, és most megerősíti a levélben kapott linkkel.
            $this->submitEmailChange($browser, 'uj@example.com');
            $browser->waitForText(__('account.email_change_requested', ['email' => 'uj@example.com']));

            $browser->visit(URL::temporarySignedRoute('account.email.confirm', now()->addHour(), [
                'id' => $user->id,
                'hash' => sha1('uj@example.com'),
            ]));
        });

        $this->assertSame('uj@example.com', $user->fresh()->email);
        $this->assertNull($user->fresh()->pending_email);

        $this->browse(function (Browser $browser) {
            $this->logOutThroughTheMenu($browser);

            $this->logIn($browser, 'regi@example.com', 'password')->waitForText(__('auth.failed'));
            $this->logIn($browser, 'uj@example.com', 'password')->waitForLocation('/home');
        });
    }

    public function test_an_email_change_link_for_someone_elses_address_does_nothing(): void
    {
        $user = $this->createCompliantUser(['email' => 'sajat@example.com']);
        $other = $this->createCompliantUser(['email' => 'masik@example.com']);
        $other->update(['pending_email' => 'cel@example.com']);

        $this->browse(function (Browser $browser) use ($user, $other) {
            $browser->loginAs($user)->visit(URL::temporarySignedRoute('account.email.confirm', now()->addHour(), [
                'id' => $other->id,
                'hash' => sha1('cel@example.com'),
            ]));
        });

        $this->assertSame('masik@example.com', $other->fresh()->email);
    }

    public function test_repeated_wrong_passwords_lock_the_login_for_a_while(): void
    {
        $this->createCompliantUser(['email' => 'zarolt@example.com']);

        $this->browse(function (Browser $browser) {
            $browser->logout();

            foreach (range(1, 6) as $attempt) {
                $this->logIn($browser, 'zarolt@example.com', 'rossz-jelszo-'.$attempt);
                $browser->waitUsing(5, 200, fn () => str_contains($browser->text(''), __('auth.failed')) || str_contains($browser->text(''), 'Túl sok'));
            }

            // A hatodik kísérlet már a korlátozó üzenetet kapja, és a helyes jelszó sem enged be.
            $browser->assertSee('Túl sok bejelentkezési kísérlet');
            $this->logIn($browser, 'zarolt@example.com', 'password')
                ->waitForText('Túl sok bejelentkezési kísérlet')
                ->assertGuest();
        });
    }

    public function test_the_login_email_is_case_insensitive_and_returns_to_the_requested_page(): void
    {
        $this->createCompliantUser(['email' => 'nagybetu@example.com']);

        $this->browse(function (Browser $browser) {
            $browser->logout()->visit('/matches');
            $this->acceptCookies($browser);

            // A védett oldal a belépésre irányít, belépés után vissza.
            $browser->waitForLocation('/login');
            $this->logIn($browser, 'NagyBetu@Example.com', 'password')
                ->waitForLocation('/matches')
                ->assertAuthenticated();
        });
    }

    public function test_guests_are_sent_to_the_login_page_from_every_protected_page(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->logout();

            foreach (['/home', '/discover', '/matches', '/chat', '/profile', '/account', '/billing', '/payment', '/subscription', '/notifications', '/support/my-tickets', '/qr/invite'] as $path) {
                $browser->visit($path)->assertPathIs('/login');
            }

            // A nyilvános oldalak vendégként is elérhetők.
            foreach (['/faq', '/impresszum', '/support/report', '/compliance', '/register', '/password/reset'] as $path) {
                $browser->visit($path)->assertPathIs($path);
            }
        });
    }

    public function test_an_unverified_user_cannot_use_the_site_until_verifying_the_email(): void
    {
        $user = $this->createCompliantUser(['email_verified_at' => null]);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user);

            foreach (['/discover', '/matches', '/chat', '/profile', '/billing'] as $path) {
                $browser->visit($path)->assertPathIs('/email/verify');
            }

            // A fiókbeállítás szándékosan elérhető (elírt email javítása, törlés).
            $browser->visit('/account')->assertPathIs('/account');

            $browser->visit(URL::temporarySignedRoute('verification.verify', now()->addHour(), [
                'id' => $user->id,
                'hash' => sha1($user->getEmailForVerification()),
            ]))->waitForLocation('/home');

            $browser->visit('/discover')->assertPathIs('/discover');
        });

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_registration_rejects_a_taken_email_and_a_weak_password_and_unchecked_terms(): void
    {
        $this->createCompliantUser(['email' => 'foglalt@example.com']);

        $this->browse(function (Browser $browser) {
            $browser->logout()->visit('/register?country_code=HU');
            $this->acceptCookies($browser);

            // Foglalt email.
            $this->fillRegistration($browser, 'foglalt@example.com', 'Teszt-Jelszo123!', 'Teszt-Jelszo123!')
                ->press(__('auth.Register'))
                ->waitUsing(5, 250, fn () => $browser->element('.invalid-feedback') !== null || str_contains($browser->text(''), 'foglalt'), 'Foglalt emailre nem jelent meg hiba.');
            $browser->assertPathIs('/register')->assertGuest();

            // Gyenge jelszó.
            $browser->visit('/register?country_code=HU');
            $this->fillRegistration($browser, 'uj-ember@example.com', 'gyenge', 'gyenge')
                ->press(__('auth.Register'))
                ->waitUsing(5, 250, fn () => $browser->element('.invalid-feedback') !== null, 'Gyenge jelszóra nem jelent meg hiba.');
            $browser->assertPathIs('/register')->assertGuest();

            // Eltérő jelszó-megerősítés.
            $browser->visit('/register?country_code=HU');
            $this->fillRegistration($browser, 'uj-ember@example.com', 'Teszt-Jelszo123!', 'Mas-Jelszo-123!')
                ->press(__('auth.Register'))
                ->waitUsing(5, 250, fn () => $browser->element('.invalid-feedback') !== null, 'Eltérő jelszóra nem jelent meg hiba.');
            $browser->assertPathIs('/register')->assertGuest();

            // Elfogadás nélkül (a natív required-et kivesszük, a szerver-oldali ellenőrzést nézzük).
            $browser->visit('/register?country_code=HU');
            $this->fillRegistration($browser, 'uj-ember@example.com', 'Teszt-Jelszo123!', 'Teszt-Jelszo123!', acceptTerms: false);
            $browser->script("document.querySelectorAll('input[type=checkbox]').forEach(function (c) { c.removeAttribute('required'); });");
            $browser->press(__('auth.Register'))
                ->waitUsing(5, 250, fn () => $browser->element('.invalid-feedback') !== null, 'Elfogadás nélkül nem jelent meg hiba.');
            $browser->assertPathIs('/register')->assertGuest();
        });

        $this->assertDatabaseMissing('users', ['email' => 'uj-ember@example.com']);
    }

    public function test_a_name_with_html_is_shown_as_plain_text_everywhere(): void
    {
        $hostile = '<b>Félkövér</b><script>window.xss=1</script>';
        $user = $this->createCompliantUser(['name' => $hostile]);
        $partner = $this->createCompliantUser(['name' => 'Partner Pál']);
        app(MatchesService::class)->createMatch($user->id, $partner->id);

        $this->browse(function (Browser $browser) use ($user, $partner, $hostile) {
            $browser->loginAs($partner)->visit('/matches');
            $this->acceptCookies($browser);

            $browser->waitFor('.match-card')
                ->assertSeeIn('.match-card', $hostile);
            $this->assertNull($browser->script('return window.xss;')[0]);

            $browser->visit('/chat?user='.$user->id)
                ->waitForTextIn('#chat-main-name', $hostile);
            $this->assertNull($browser->script('return window.xss;')[0]);

            $browser->loginAs($user)->visit('/profile');
            $this->assertNull($browser->script('return window.xss;')[0]);
            $browser->assertSeeIn('nav', $hostile);
        });
    }

    private function confirmPassword(Browser $browser): void
    {
        $browser->visit('/password/confirm');
        $this->acceptCookies($browser);

        $browser->type('password', 'password')
            ->press(__('validation.attributes.password_confirmation'))
            ->waitForLocation('/home');
    }

    private function logIn(Browser $browser, string $email, string $password): Browser
    {
        $browser->visit('/login');
        $this->acceptCookies($browser);

        return $browser->type('email', $email)
            ->type('password', $password)
            ->press(__('auth.Login'));
    }

    private function logOutThroughTheMenu(Browser $browser): void
    {
        $browser->visit('/home');
        $this->acceptCookies($browser);

        $browser->click('#navbarDropdown')
            ->waitFor('.dropdown-menu.show')
            ->press(__('auth.logout'))
            // A kijelentkezés a nyitóoldalra visz.
            ->waitForLocation('/')
            ->assertGuest();
    }

    private function submitEmailChange(Browser $browser, string $email): void
    {
        $browser->type('#email', $email)
            ->type('#email_confirmation', $email)
            ->type('#email_current_password', 'password')
            ->press(__('account.email_save_button'));
    }

    private function fillRegistration(Browser $browser, string $email, string $password, string $confirmation, bool $acceptTerms = true): Browser
    {
        $browser->type('email', $email)
            ->type('password', $password)
            ->type('password_confirmation', $confirmation);

        if ($acceptTerms) {
            $browser->check('terms');
        }

        return $browser;
    }
}
