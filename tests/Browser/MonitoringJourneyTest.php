<?php

namespace Tests\Browser;

use App\Enums\SubscriptionPlan;
use App\Models\AlertChannel;
use App\Models\Monitor;
use Illuminate\Support\Facades\Cache;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A monitoring termék fő útvonala böngészőben: monitor létrehozása az
 * űrlapon (típusfüggő mezőkkel), megjelenés a dashboardon és a
 * részletoldalon, valamint e-mail riasztási csatorna felvétele.
 */
class MonitoringJourneyTest extends DuskTestCase
{
    public function test_a_user_creates_a_monitor_and_finds_it_on_the_dashboard(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/monitors');
            $this->acceptCookies($browser);

            $browser->assertSee(__('monitoring.dashboard.empty_title'))
                ->clickLink(__('monitoring.dashboard.add_button'))
                ->waitForText(__('monitoring.form.create_title'))
                // A Turbo-oldalcsere után a mező egy pillanatra még hiányozhat (a cím a régi oldalon is szerepelhet).
                ->waitFor('input[name="name"]')
                ->type('name', 'Dusk Shop')
                ->type('url', 'https://example.com/')
                ->assertMissing('option[value="60"]')
                ->select('check_interval_seconds', '300')
                ->press(__('monitoring.form.save_create'))
                ->waitForText(__('monitoring.flash.created'))
                // A cím belépő animációja alatt a Selenium még rejtettnek látja a szöveget.
                ->waitForText('Dusk Shop')
                ->assertSee('https://example.com/')
                ->visit('/monitors')
                ->waitForText('Dusk Shop')
                ->assertDontSee(__('monitoring.dashboard.empty_title'));
        });

        $monitor = Monitor::where('name', 'Dusk Shop')->sole();
        $this->assertSame($user->id, $monitor->user_id);
        $this->assertSame(300, $monitor->check_interval_seconds);
    }

    public function test_the_form_shows_only_the_fields_of_the_selected_type(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/monitors/create');
            $this->acceptCookies($browser);

            $browser->waitFor('#monitor-form')
                ->assertVisible('#url')
                ->assertMissing('#host')
                ->assertMissing('#keyword')
                ->select('type', 'tcp_port')
                ->waitFor('#host')
                ->assertVisible('#port')
                ->assertMissing('#url')
                ->select('type', 'keyword')
                ->waitFor('#keyword')
                ->assertVisible('#url')
                ->assertMissing('#host');
        });
    }

    public function test_a_user_cannot_save_an_internal_address_and_sees_why(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/monitors/create');
            $this->acceptCookies($browser);

            $browser->type('name', 'Internal')
                ->type('url', 'http://169.254.169.254/latest/meta-data/')
                ->press(__('monitoring.form.save_create'))
                ->waitForText(__('monitoring.validation.public_url.private'));
        });

        $this->assertDatabaseCount('monitors', 0);
    }

    public function test_a_user_adds_an_email_alert_channel_that_waits_for_verification(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/alert-channels');
            $this->acceptCookies($browser);

            $browser->waitForText(__('monitoring.channels.empty_title'))
                ->type('name', 'Ops team')
                ->type('address', 'ops@example.com')
                ->press(__('monitoring.channels.add_button'))
                ->waitForText(__('monitoring.channels.pending'))
                ->assertSee('Ops team')
                ->assertSee('ops@example.com');
        });

        $this->assertFalse(AlertChannel::sole()->is_verified);
    }

    public function test_the_channel_form_shows_only_the_fields_of_the_selected_type(): void
    {
        $user = $this->createCompliantUser();
        // A Slack csatorna Standard csomagtól érhető el (a csomag-gyorsítótár a Redisben közös az alkalmazással).
        Cache::memo()->put(SubscriptionPlan::planCacheKey($user->id), SubscriptionPlan::Standard, 3600);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/alert-channels');
            $this->acceptCookies($browser);

            $browser->waitFor('#channel-form')
                ->assertVisible('#channel-address')
                ->assertMissing('#channel-url')
                ->select('type', 'slack')
                ->waitFor('#channel-url')
                ->assertMissing('#channel-address')
                ->select('type', 'email')
                ->waitFor('#channel-address')
                ->assertMissing('#channel-url');
        });
    }

    /**
     * Egyetlen böngésző: a Selenium konténer egyszerre egy munkamenetet enged, egy második
     * böngésző (browse(fn ($a, $b))) ezért a végtelenségig várna. A vendég-nézethez kilépünk.
     */
    public function test_an_owner_publishes_a_status_page_that_a_visitor_can_open(): void
    {
        $user = $this->createCompliantUser();
        Monitor::factory()->for($user)->up()->create(['name' => 'Dusk Webshop', 'url' => 'https://shop.example.com/']);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/status-pages/create');
            $this->acceptCookies($browser);

            $browser->waitFor('#title')
                ->type('title', 'Dusk status')
                ->type('slug', 'dusk-status')
                ->check('monitors[]')
                ->press(__('monitoring.status_page.save_create'))
                ->waitForText(__('monitoring.status_page.flash.created'))
                ->assertSee('dusk-status')
                ->logout()
                ->visit('/status/dusk-status')
                ->waitForText('Dusk status')
                ->assertSee('Dusk Webshop')
                ->assertSee(__('monitoring.status_page.overall.operational'));
        });
    }
}
