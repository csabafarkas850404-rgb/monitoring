<?php

namespace Tests\Feature;

use App\DTOs\BillingAddressData;
use App\Models\AlertChannel;
use App\Models\BillingAccount;
use App\Models\LegalCountry;
use App\Models\LegalRegion;
use App\Models\Monitor;
use App\Models\Profile;
use App\Models\StatusPage;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HomeControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get('/home')->assertRedirect(route('login'));
    }

    /**
     * Regressziós teszt: App\Http\Middleware\EnsureLegalCompliance::isCountryInRegion()
     * korábban feltétel nélkül olvasta ki a LegalCountry::getRegionsForCountries()
     * eredményét ($countriesAndRegions[$country]) - ha a kérés országkódjához
     * (alapból 'HU', lásd config('legal-compliance.test_country_code')) nincs
     * legal_countries sor, ez "Undefined array key" hibát dobott minden
     * bejelentkezett usernek a /home oldalon.
     */
    public function test_home_does_not_crash_without_a_seeded_legal_country_for_the_request_country(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/home');

        $response->assertOk();
    }

    public function test_home_renders_for_a_user_whose_country_is_seeded_and_matches_their_region(): void
    {
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        LegalCountry::create([
            'legal_region_id' => $region->id,
            'name' => 'Hungary',
            'code' => 'HU',
            'default_locale' => 'hu',
        ]);
        $user = User::factory()->create(['default_region_code' => 'EU']);

        $response = $this->actingAs($user)->get('/home');

        $response->assertOk();
    }

    public function test_home_greets_the_user_and_links_to_the_main_sections(): void
    {
        $user = User::factory()->create(['name' => 'Teszt Elek']);

        $this->actingAs($user)->get('/home')
            ->assertOk()
            ->assertSee(__('pages.home_page.greeting', ['name' => 'Teszt Elek']))
            ->assertSee(route('profile.edit'), false)
            ->assertSee(route('account.edit'), false)
            ->assertSee(route('subscription.index'), false);
    }

    public function test_the_current_navigation_item_is_marked_for_screen_readers(): void
    {
        $this->actingAs(User::factory()->create())->get('/home')
            ->assertOk()
            ->assertSee('aria-current="page"', false);
    }

    public function test_the_footer_groups_its_links_into_a_labelled_navigation(): void
    {
        $this->actingAs(User::factory()->create())->get('/home')
            ->assertOk()
            ->assertSee('aria-label="'.__('common.footer_navigation').'"', false)
            ->assertSee('aria-label="'.__('common.footer_legal').'"', false)
            ->assertSee('aria-label="'.__('common.footer_help').'"', false)
            ->assertSee('id="show-cookie-consent-modal"', false);
    }

    /**
     * A layout navbar-avatarja minden oldalbetöltésen kirajzolódik - a
     * profilt a cache-ből kell vennie, nem a User::profile relációból (SQL).
     */
    public function test_home_renders_the_navbar_avatar_from_the_profile_cache(): void
    {
        $user = User::factory()->create();
        Profile::cachedByUserId($user->id);
        $profileQueries = [];
        DB::listen(function (QueryExecuted $query) use (&$profileQueries): void {
            if (str_contains($query->sql, 'profiles')) {
                $profileQueries[] = $query->sql;
            }
        });

        $response = $this->actingAs($user)->get('/home');

        $response->assertSee('data-nav-avatar', false);
        $this->assertSame([], $profileQueries);
    }

    public function test_the_navbar_avatar_without_a_picture_shows_the_uppercase_initial(): void
    {
        $user = User::factory()->create(['name' => 'ödön Teszt']);

        $this->actingAs($user)->get('/home')->assertSee('>Ö</span>', false);
    }

    public function test_a_user_without_monitors_sees_the_first_steps_with_their_progress(): void
    {
        $user = User::factory()->create();
        StatusPage::factory()->for($user)->create();

        $this->actingAs($user)->withHeader('Accept-Language', 'en')->get('/home')
            ->assertOk()
            ->assertSee(route('monitors.create'), false)
            ->assertSee('Create your first monitor')
            ->assertSee(route('alert-channels.index'), false)
            ->assertSee(route('status-pages.index'), false)
            ->assertSee(route('billing.edit'), false)
            ->assertSeeInOrder(['More alert channels', 'Done', 'Public status page'])
            ->assertDontSee('Lorem ipsum');
    }

    public function test_the_steps_mark_channels_and_complete_billing_details_as_done(): void
    {
        $user = User::factory()->create();
        AlertChannel::factory()->for($user)->create();
        BillingAccount::create([
            'user_id' => $user->id, 'name' => 'Teszt', 'billing_address' => new BillingAddressData('HU', '1011', 'Budapest', 'Fő utca 1.'),
        ]);

        $html = $this->actingAs($user)->withHeader('Accept-Language', 'en')->get('/home')->assertOk()->getContent();

        $this->assertSame(2, substr_count((string) $html, 'badge text-bg-success'));
    }

    public function test_a_user_with_a_monitor_lands_on_the_monitor_list(): void
    {
        $user = User::factory()->create();
        Monitor::factory()->for($user)->create();

        $this->actingAs($user)->get('/home')->assertRedirect(route('monitors.index'));
        $this->actingAs(User::factory()->create())->get('/home')->assertOk();
    }
}
