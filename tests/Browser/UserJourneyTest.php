<?php

namespace Tests\Browser;

use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Services\ChatService;
use App\Services\UserLocationService;
use Illuminate\Support\Facades\URL;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Végigvitt folyamatok több felhasználóval, úgy, ahogy valós userek használnák
 * az oldalt: regisztráció, profil, ismerkedés, match, chat, leválasztás.
 * Az emailek nem érhetők el a böngészőfolyamatból (lásd GuestAuthPagesTest),
 * ezért az email-igazító linket a teszt maga állítja elő; a helyzetet (a
 * böngésző geolocation-engedélye headless módban nem adható) a
 * UserLocationService rögzíti.
 */
class UserJourneyTest extends DuskTestCase
{
    private const string PASSWORD = 'Teszt-Jelszo123!';

    public function test_two_new_people_register_meet_match_chat_and_unmatch(): void
    {
        $this->browse(fn (Browser $anna) => $this->registerAndCompleteProfile($anna, 'Teszt Anna', 'anna@example.com', 'female'));
        $this->browse(fn (Browser $bela) => $this->registerAndCompleteProfile($bela, 'Teszt Béla', 'bela@example.com', 'male'));

        $annaUser = User::where('email', 'anna@example.com')->firstOrFail();
        $belaUser = User::where('email', 'bela@example.com')->firstOrFail();
        $locations = app(UserLocationService::class);
        $locations->recordLocation($annaUser, 47.4979, 19.0402);
        $locations->recordLocation($belaUser, 47.5050, 19.0450);

        // Anna lájkolja Bélát: még nincs match.
        $this->browse(function (Browser $anna) use ($annaUser) {
            $anna->loginAs($annaUser)->visit('/discover');
            $this->acceptCookies($anna);
            $this->saveDiscoverFilter($anna, 'male');

            $anna->waitFor('.discover-card')
                ->assertSeeIn('.discover-card', 'Teszt Béla')
                ->click('.discover-card')
                ->waitForText(__('discover.liked_toast_title'))
                ->visit('/matches')
                ->waitForText(__('matches.empty_state'));
        });

        // Béla viszonozza: ő azonnal match-et kap.
        $this->browse(function (Browser $bela) use ($belaUser) {
            $bela->loginAs($belaUser)->visit('/discover');
            $this->acceptCookies($bela);
            $this->saveDiscoverFilter($bela, 'female');

            $bela->waitFor('.discover-card')
                ->assertSeeIn('.discover-card', 'Teszt Anna')
                ->click('.discover-card')
                ->waitForText(__('discover.matched_toast_title'));
        });

        // Anna az értesítések között és a matchek között is látja az újat.
        $this->browse(function (Browser $anna) use ($annaUser, $belaUser) {
            $anna->loginAs($annaUser)->visit('/home');
            $this->acceptCookies($anna);

            // A harang jelvénye a localStorage-ban cache-elt számot használja
            // (lásd resources/js/app.js initNotificationsBadge) - valós
            // userre ezt a realtime réteg frissíti, ami Dusk alatt nincs.
            $anna->script('localStorage.clear();');
            $anna->refresh();

            $anna->waitUsing(10, 250, fn () => (bool) $anna->script("return !document.getElementById('notifications-unread-badge').classList.contains('d-none');")[0], 'Annánál nem jelent meg az értesítés-jelvény.');

            $anna->visit('/matches')
                ->waitFor('.match-card')
                ->assertSeeIn('.match-card', 'Teszt Béla')
                ->assertSeeIn('.match-card .match-card__badge', __('matches.new_badge'));

            $anna->visit('/chat?user='.$belaUser->id)
                ->waitForTextIn('#chat-main-name', 'Teszt Béla')
                ->waitUntilMissing('#chat-composer.d-none')
                ->type('#chat-input', 'Szia Béla!')
                ->click('#chat-send-btn')
                ->waitForTextIn('#chat-history .chat-bubble-row.is-own', 'Szia Béla!');

            $this->assertSame([], $this->javascriptErrors($anna));
        });

        // Béla látja az üzenetet, és válaszol.
        $this->browse(function (Browser $bela) use ($belaUser, $annaUser) {
            $bela->loginAs($belaUser)->visit('/chat?user='.$annaUser->id);
            $this->acceptCookies($bela);

            $bela->waitForTextIn('#chat-history', 'Szia Béla!')
                ->waitUntilMissing('#chat-composer.d-none')
                ->type('#chat-input', 'Szia Anna, örülök!')
                ->click('#chat-send-btn')
                ->waitForTextIn('#chat-history .chat-bubble-row.is-own', 'Szia Anna, örülök!');

            $this->assertSame([], $this->javascriptErrors($bela));
        });

        $bodies = app(ChatService::class)->getConversation($annaUser->id, $belaUser->id)['messages']->pluck('body')->all();
        $this->assertSame(['Szia Béla!', 'Szia Anna, örülök!'], $bodies);

        // Anna leválasztja Bélát: mindkettejüknél eltűnik a match.
        $this->browse(function (Browser $anna) use ($annaUser) {
            $anna->loginAs($annaUser)->visit('/matches');
            $this->acceptCookies($anna);

            $anna->waitFor('.match-card')
                ->click('.match-card__menu-btn')
                ->waitFor('.match-card [data-action="unmatch"]')
                ->click('.match-card [data-action="unmatch"]')
                ->waitFor('#matches-confirm-modal.show')
                ->click('#matches-confirm-submit-btn')
                ->waitForText(__('matches.empty_state'));
        });

        $this->browse(function (Browser $bela) use ($belaUser) {
            $bela->loginAs($belaUser)->visit('/matches');
            $this->acceptCookies($bela);

            $bela->waitForText(__('matches.empty_state'));
        });

        $this->assertNull(DynamoUserMatch::find(['user_id' => $belaUser->id, 'matched_user_id' => $annaUser->id]));
    }

    /**
     * Valós regisztráció az űrlapon, az email-igazítás (a levélben kapott
     * linkkel) és az onboarding (személyes adatok, profilkép).
     */
    private function registerAndCompleteProfile(Browser $browser, string $name, string $email, string $gender): void
    {
        // A Dusk ugyanazt a böngészőt használja a teszt minden browse()
        // hívásához - az előző szereplő munkamenete nélkül kezdünk.
        $browser->logout()->visit('/register?country_code=HU');
        $this->acceptCookies($browser);

        $browser->type('email', $email)
            ->type('password', self::PASSWORD)
            ->type('password_confirmation', self::PASSWORD)
            ->check('terms')
            ->press(__('auth.Register'))
            ->waitForLocation('/email/verify');

        $user = User::where('email', $email)->firstOrFail();
        $browser->visit(URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]));

        // Az email-igazítás után az onboarding jön (becenév, születési dátum, nem, profilkép).
        $this->completeOnboarding($browser, $name, $gender);

        $browser->waitForLocation('/home')->waitFor('nav');
    }

    /**
     * A Felfedezés szűrője (kit keresel, kor, távolság) az első látogatáskor
     * magától nyitva van; a mentés után töltődik be a lista.
     */
    private function saveDiscoverFilter(Browser $browser, string $lookingFor): void
    {
        $browser->waitFor('#discover-filter-form')
            ->click("label[for='discover-filter-looking-for-{$lookingFor}']")
            ->press(__('discover.filter_save'));
    }
}
