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
     * oldalról az onboarding első lépésére irányít az EnsureProfileIsComplete,
     * a személyes adatok után a (kötelező) profilkép következik, és csak a
     * kép elmentése után lehet továbblépni.
     */
    public function test_a_new_user_is_walked_through_both_steps_before_reaching_the_site(): void
    {
        $user = User::factory()->compliant()->withoutProfile()->create(['name' => 'uj.felhasznalo']);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/home');
            $this->acceptCookies($browser);

            $browser->waitForLocation('/onboarding/details');
            $this->completeOnboarding($browser, 'Új Felhasználó', 'female');

            $browser->waitForLocation('/home')->waitFor('nav');
        });

        $profile = Profile::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('female', $profile->gender->value);
        $this->assertSame('1990-05-15', $profile->birthdate->toDateString());
        $this->assertTrue($profile->hasAvatar());
        $this->assertSame('Új Felhasználó', $user->fresh()->name);
    }

    public function test_the_avatar_step_cannot_be_skipped(): void
    {
        $user = User::factory()->compliant()->withoutProfile()->create();
        Profile::factory()->for($user)->withoutAvatar()->create();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/home');
            $this->acceptCookies($browser);

            $browser->waitForLocation('/onboarding/avatar')
                ->assertPresent('[data-enable-on-avatar].disabled')
                ->visit('/discover')
                ->waitForLocation('/onboarding/avatar');
        });
    }

    public function test_an_underage_birthdate_is_rejected_in_the_first_step(): void
    {
        $user = User::factory()->compliant()->withoutProfile()->create();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/onboarding/details');
            $this->acceptCookies($browser);

            $browser->type('name', 'Kiskorú')
                // A natív <input type="date"> kitöltéséhez lásd fillDate().
                ->tap(fn (Browser $browser) => $this->fillDate($browser, 'birthdate', now()->subYears(15)->toDateString()))
                ->radio('gender', 'male')
                // A max attribútum és a natív required elé kerülne a szerveroldali üzenet.
                ->script("document.getElementById('birthdate').removeAttribute('max');");

            $browser->press(__('onboarding.details_submit'))
                ->waitForText(__('auth.minimum_age', ['years' => app(AdultAgeService::class)->minimumAge('HU')]))
                ->assertPathIs('/onboarding/details');
        });

        $this->assertNull($user->fresh()->profile);
    }
}
