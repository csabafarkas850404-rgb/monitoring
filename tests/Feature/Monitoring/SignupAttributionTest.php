<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Models\SignupAttribution;
use App\Domain\Monitoring\Services\MarketingAttributionReport;
use App\Domain\Monitoring\Services\ReferralService;
use App\Domain\Monitoring\Support\AttributionResolver;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SignupAttributionTest extends TestCase
{
    use RefreshDatabase;

    private function register(User $user): void
    {
        event(new Registered($user));
    }

    public function test_utm_parameters_on_the_landing_page_are_saved_at_registration(): void
    {
        $this->get('/?utm_source=HUP&utm_medium=forum&utm_campaign=audit-indulas');
        $user = User::factory()->create();

        $this->register($user);

        $attribution = SignupAttribution::sole();
        $this->assertSame($user->id, $attribution->user_id);
        $this->assertSame('hup', $attribution->source);
        $this->assertSame('forum', $attribution->medium);
        $this->assertSame('audit-indulas', $attribution->campaign);
        $this->assertSame('/', $attribution->landing_path);
        $this->assertNull(session(AttributionResolver::SESSION_KEY));
    }

    public function test_the_first_touch_wins_over_a_later_visit(): void
    {
        $this->get('/?utm_source=reddit&utm_medium=social');
        $this->get('/tools/ssl-checker?utm_source=linkedin&utm_medium=dm');

        $this->register(User::factory()->create());

        $this->assertSame('reddit', SignupAttribution::sole()->source);
    }

    public function test_an_explicit_utm_source_replaces_a_direct_or_referrer_only_touch(): void
    {
        $this->get('/');
        $this->get('/tools/ssl-checker?utm_source=linkedin&utm_medium=dm');

        $this->register(User::factory()->create());

        $this->assertSame('linkedin', SignupAttribution::sole()->source);
    }

    public function test_an_external_referrer_host_is_the_source_without_utm(): void
    {
        $this->get('/', ['Referer' => 'https://www.hup.hu/node/123?x=secret']);

        $this->register(User::factory()->create());

        $attribution = SignupAttribution::sole();
        $this->assertSame('hup.hu', $attribution->source);
        $this->assertSame('referral', $attribution->medium);
        $this->assertSame('hup.hu', $attribution->referrer_host);
    }

    public function test_an_own_host_referrer_does_not_count(): void
    {
        $this->get('/', ['Referer' => url('/faq')]);

        $this->register(User::factory()->create());

        $this->assertSame('direct', SignupAttribution::sole()->source);
    }

    public function test_the_referral_link_sets_the_referral_program_source(): void
    {
        $owner = User::factory()->create();
        $code = app(ReferralService::class)->codeFor($owner);
        $this->get(route('referrals.capture', $code));

        $this->register(User::factory()->create());

        $attribution = SignupAttribution::sole();
        $this->assertSame('referral-program', $attribution->source);
        $this->assertSame('invite', $attribution->medium);
    }

    public function test_registration_without_any_touch_is_recorded_as_direct(): void
    {
        $this->register(User::factory()->create());

        $this->assertSame('direct', SignupAttribution::sole()->source);
    }

    public function test_hostile_values_are_sanitized_and_truncated(): void
    {
        $this->get('/?utm_source='.rawurlencode('<script>alert(1)</script> '.str_repeat('x', 200)).'&utm_campaign[]=a');

        $this->register(User::factory()->create());

        $attribution = SignupAttribution::sole();
        $this->assertMatchesRegularExpression('/^[a-z0-9._-]{1,64}$/', $attribution->source);
        $this->assertNull($attribution->campaign);
    }

    public function test_the_report_counts_signups_and_currently_paying_users_per_channel(): void
    {
        $paying = User::factory()->create();
        $cancelled = User::factory()->create();
        SignupAttribution::factory()->create(['user_id' => $paying->id, 'source' => 'hup', 'medium' => 'forum']);
        SignupAttribution::factory()->create(['user_id' => $cancelled->id, 'source' => 'hup', 'medium' => 'forum']);
        SignupAttribution::factory()->create(['source' => 'direct']);
        SignupAttribution::factory()->create(['source' => 'old', 'created_at' => now()->subDays(40)]);
        foreach ([[$paying, 'active', 'sub_a'], [$cancelled, 'canceled', 'sub_b']] as [$user, $status, $id]) {
            DB::table('subscriptions')->insert(['user_id' => $user->id, 'type' => 'default', 'stripe_id' => $id, 'stripe_status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }

        $rows = app(MarketingAttributionReport::class)->rows(30)->keyBy('source');

        $this->assertSame(['hup', 'direct'], $rows->keys()->all());
        $this->assertSame(2, $rows['hup']->signups);
        $this->assertSame(1, $rows['hup']->paying);
        $this->assertSame(0, $rows['direct']->paying);
        $this->assertTrue(app(MarketingAttributionReport::class)->rows(null)->contains('source', 'old'));
    }

    public function test_the_admin_page_is_admin_only_and_lists_channels(): void
    {
        SignupAttribution::factory()->create(['source' => 'linkedin', 'medium' => 'dm', 'campaign' => 'cto']);

        $this->get(route('admin.marketing.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('admin.marketing.index'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.marketing.index', ['days' => 7]))
            ->assertOk()
            ->assertSee('linkedin')
            ->assertSee('cto');
    }
}
