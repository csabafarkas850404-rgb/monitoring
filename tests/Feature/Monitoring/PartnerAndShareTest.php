<?php

namespace Tests\Feature\Monitoring;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartnerAndShareTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_partner_page_is_public_and_in_the_sitemap(): void
    {
        config(['monitoring.contact_email' => 'partners@example.com']);

        $this->get(route('partners.show'))->assertOk()->assertSee('partners@example.com');
        $this->get(route('seo.sitemap'))->assertSee(route('partners.show'), false);
    }

    public function test_the_partner_page_exists_in_every_language(): void
    {
        foreach (['hu', 'en', 'de', 'fr', 'es', 'ar'] as $locale) {
            $this->assertNotSame('monitoring.partners.title', trans('monitoring.partners.title', [], $locale), $locale);
            $this->assertNotSame('monitoring.share.title', trans('monitoring.share.title', [], $locale), $locale);
        }
    }

    public function test_the_tool_page_without_a_result_has_no_share_block(): void
    {
        $this->get(route('tools.show', 'ssl-checker'))->assertOk()->assertDontSee('share-link');
    }

    public function test_the_share_partial_links_to_the_tool_with_utm_parameters(): void
    {
        $html = view('monitoring.tools._share', ['tool' => 'ssl-checker'])->render();

        $this->assertStringContainsString('utm_source=share', $html);
        $this->assertStringContainsString('utm_campaign=ssl-checker', $html);
        $this->assertStringContainsString(route('partners.show'), $html);
    }
}
