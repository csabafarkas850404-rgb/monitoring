<?php

namespace Tests\Browser;

use App\Models\Profile;
use App\Models\User;
use App\Services\AdultAgeService;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class OnboardingTest extends DuskTestCase
{
    /**
     * A jelszavas regisztráció után a user profil nélkül jön létre: minden
     * oldalról az onboardingra irányít az EnsureProfileIsComplete, és csak a
     * személyes adatok (becenév, születési dátum) megadása után lehet
     * továbblépni.
     */
    public function test_a_new_user_is_walked_through_the_onboarding_before_reaching_the_site(): void
    {
        $user = User::factory()->compliant()->withoutProfile()->create(['name' => 'uj.felhasznalo']);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/home');
            $this->acceptCookies($browser);

            $browser->waitForLocation('/onboarding/details');
            $this->completeOnboarding($browser, 'Új Felhasználó');

            $browser->waitForLocation('/home')->waitFor('nav');
        });

        $profile = Profile::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('1990-05-15', $profile->birthdate->toDateString());
        $this->assertSame('Új Felhasználó', $user->fresh()->name);
    }

    public function test_an_underage_birthdate_is_rejected(): void
    {
        $user = User::factory()->compliant()->withoutProfile()->create();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/onboarding/details');
            $this->acceptCookies($browser);

            $browser->type('name', 'Kiskorú')
                // A natív <input type="date"> kitöltéséhez lásd fillDate().
                ->tap(fn (Browser $browser) => $this->fillDate($browser, 'birthdate', now()->subYears(15)->toDateString()))
                // A max attribútum és a natív required elé kerülne a szerveroldali üzenet.
                ->script("document.getElementById('birthdate').removeAttribute('max');");

            $browser->press(__('onboarding.details_submit'))
                ->waitForText(__('auth.minimum_age', ['years' => app(AdultAgeService::class)->minimumAge('HU')]))
                ->assertPathIs('/onboarding/details');
        });

        $this->assertNull($user->fresh()->profile);
    }
}
