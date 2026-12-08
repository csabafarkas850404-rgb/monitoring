<?php

namespace Tests\Feature\Monitoring\Http;

use App\Domain\Monitoring\Services\FreeAuditService;
use App\Enums\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_landing_page_explains_the_product_in_english(): void
    {
        $this->withHeader('Accept-Language', 'en')->get('/')
            ->assertOk()
            ->assertSee('Be the first to know when your website goes down')
            ->assertSee('More than an uptime monitor')
            ->assertSee('Instant alerts')
            ->assertSee('Agency view: all your clients on one dashboard')
            ->assertSee('Illustration with sample data')
            ->assertSee('Frequently asked questions')
            ->assertSee(route('register'), false);
    }

    public function test_the_landing_page_links_every_free_tool(): void
    {
        $response = $this->get('/')->assertOk();

        foreach (FreeAuditService::TOOLS as $tool) {
            $response->assertSee(route('tools.show', $tool), false);
        }
    }

    public function test_the_pricing_comes_from_the_plan_limits_and_the_configured_prices(): void
    {
        config()->set('stripe-products.ladders.subscription.tiers.premium.amount_huf', 12900);

        $this->withHeader('Accept-Language', 'en')->get('/')
            ->assertOk()
            ->assertSee('12 900')
            ->assertSee(SubscriptionPlan::Premium->monitorLimit().' monitors')
            ->assertSee(SubscriptionPlan::Platinum->monitorLimit().' monitors')
            ->assertSee('Unlimited status pages')
            ->assertSee('Free');
    }

    public function test_the_faq_is_available_without_javascript_and_in_every_language(): void
    {
        foreach (config('language-selector.locales') as $locale) {
            $this->withHeader('Accept-Language', $locale)->get('/')
                ->assertOk()
                ->assertSee('<details', false)
                ->assertSee(__('monitoring.landing.faq.q1', [], $locale))
                ->assertSee(__('monitoring.landing.faq.a5', [], $locale));
        }
    }

    public function test_the_seo_markup_is_complete_and_the_structured_data_is_valid(): void
    {
        $html = $this->withHeader('Accept-Language', 'en')->get('/')->assertOk()
            ->assertSee('<title>', false)
            ->assertSee('Website monitoring: uptime, SSL, SEO and a status page')
            ->assertSee('name="description"', false)
            ->assertSee('rel="canonical" href="'.url('/').'"', false)
            ->assertSee('property="og:title"', false)
            ->getContent();

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);
        $data = collect($matches[1])->map(fn (string $json): mixed => json_decode($json, true))->first(fn (mixed $decoded): bool => is_array($decoded) && isset($decoded['@graph']));

        $this->assertIsArray($data);
        $this->assertSame('https://schema.org', $data['@context']);
        $this->assertSame('SoftwareApplication', $data['@graph'][0]['@type']);
        $this->assertSame('FAQPage', $data['@graph'][1]['@type']);
        $this->assertCount(5, $data['@graph'][1]['mainEntity']);
    }

    public function test_a_logged_in_user_still_gets_the_home_link_and_no_signup_banner(): void
    {
        $this->actingAs(User::factory()->create())->get('/')
            ->assertOk()
            ->assertSee(route('home'), false)
            ->assertDontSee(__('pages.welcome.cta_title'));
    }

    public function test_the_sitemap_lists_the_public_pages_as_valid_xml(): void
    {
        $response = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringStartsWith('application/xml', $response->headers->get('Content-Type'));

        $xml = simplexml_load_string($response->getContent());
        $all = [];
        foreach ($xml->url as $url) {
            $all[] = (string) $url->loc;
        }

        $this->assertContains(url('/'), $all);
        $this->assertContains(route('register'), $all);
        $this->assertContains(route('faq.index'), $all);
        foreach (FreeAuditService::TOOLS as $tool) {
            $this->assertContains(route('tools.show', $tool), $all);
        }
        $this->assertNotContains(route('monitors.index'), $all);
        $this->assertSame($all, array_values(array_unique($all)));
    }

    public function test_robots_txt_hides_the_private_areas_and_points_to_the_sitemap(): void
    {
        $response = $this->get('/robots.txt')->assertOk();

        $this->assertStringStartsWith('text/plain', $response->headers->get('Content-Type'));
        $body = $response->getContent();
        $this->assertStringContainsString("User-agent: *\nAllow: /", $body);
        foreach (['/admin', '/account', '/monitors', '/payment', '/api'] as $path) {
            $this->assertStringContainsString('Disallow: '.$path."\n", $body);
        }
        $this->assertStringNotContainsString('Disallow: /tools', $body);
        $this->assertStringNotContainsString("Disallow: /status\n", $body);
        $this->assertStringContainsString('Sitemap: '.route('seo.sitemap'), $body);
    }
}
