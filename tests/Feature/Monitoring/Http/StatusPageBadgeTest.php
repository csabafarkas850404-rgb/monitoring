<?php

namespace Tests\Feature\Monitoring\Http;

use App\Models\MaintenanceWindow;
use App\Models\Monitor;
use App\Models\MonitorDailyStat;
use App\Models\StatusPage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class StatusPageBadgeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->travelTo(CarbonImmutable::parse('2026-12-12 12:00:00'));
    }

    private function page(Monitor $monitor, array $attributes = []): StatusPage
    {
        $page = StatusPage::factory()->create(['slug' => 'acme', ...$attributes]);
        $page->monitors()->attach($monitor);

        return $page;
    }

    public function test_the_status_badge_is_a_cacheable_svg_without_cookies(): void
    {
        $this->page(Monitor::factory()->up()->create());

        $response = $this->get(route('status-page.badge', 'acme'))->assertOk();

        $this->assertStringStartsWith('image/svg+xml', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('max-age=300', (string) $response->headers->get('Cache-Control'));
        $response->assertHeaderMissing('Set-Cookie');
        $response->assertSee('<svg', false)->assertSee('#2e7d32', false);
    }

    public function test_the_status_badge_follows_the_overall_state(): void
    {
        $this->page(Monitor::factory()->down()->create());

        $this->get(route('status-page.badge', 'acme'))->assertOk()->assertSee('#c62828', false);
    }

    public function test_the_status_badge_shows_maintenance(): void
    {
        $monitor = Monitor::factory()->up()->create();
        MaintenanceWindow::factory()->forMonitor($monitor)->create();
        $this->page($monitor);

        $this->get(route('status-page.badge', 'acme'))->assertOk()->assertSee('#1565c0', false);
    }

    public function test_the_uptime_badge_averages_the_monitors(): void
    {
        $user = User::factory()->create();
        $first = Monitor::factory()->up()->for($user)->create();
        $second = Monitor::factory()->up()->for($user)->create();
        foreach ([[$first, 0], [$second, 10]] as [$monitor, $failures]) {
            MonitorDailyStat::query()->forceCreate(['monitor_id' => $monitor->id, 'date' => now()->subDay()->toDateString(), 'checks' => 1000, 'failures' => $failures]);
        }
        $page = StatusPage::factory()->create(['slug' => 'acme', 'user_id' => $user->id]);
        $page->monitors()->attach([$first->id, $second->id]);

        // (100 + 99) / 2 = 99,5 %
        $this->get(route('status-page.uptime-badge', 'acme'))->assertOk()->assertSee('99.5%', false);
    }

    public function test_the_uptime_badge_without_data_says_so(): void
    {
        $this->page(Monitor::factory()->create());

        $this->withHeader('Accept-Language', 'en')->get(route('status-page.uptime-badge', 'acme'))->assertOk()->assertSee('#616161', false);
    }

    public function test_password_protected_draft_and_unknown_pages_have_no_badge(): void
    {
        $monitor = Monitor::factory()->up()->create();
        $this->page($monitor, ['slug' => 'locked', 'password_hash' => 'secret-password']);
        $this->page($monitor, ['slug' => 'draft', 'is_public' => false]);

        foreach (['locked', 'draft', 'missing'] as $slug) {
            $this->get(route('status-page.badge', $slug))->assertNotFound();
            $this->get(route('status-page.uptime-badge', $slug))->assertNotFound();
        }
    }

    public function test_the_edit_form_offers_the_embed_snippets_for_a_public_page_only(): void
    {
        $owner = User::factory()->create();
        $public = StatusPage::factory()->create(['user_id' => $owner->id, 'slug' => 'open-page']);
        $locked = StatusPage::factory()->passwordProtected()->create(['user_id' => $owner->id, 'slug' => 'locked-page']);

        $this->actingAs($owner)->get(route('status-pages.edit', $public))->assertOk()->assertSee(route('status-page.badge', 'open-page'), false);
        $this->actingAs($owner)->get(route('status-pages.edit', $locked))->assertOk()->assertDontSee('badge.svg', false);
    }
}
