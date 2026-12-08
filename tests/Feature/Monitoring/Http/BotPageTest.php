<?php

namespace Tests\Feature\Monitoring\Http;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BotPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_bot_page_is_public_and_shows_the_user_agent_that_links_to_it(): void
    {
        $this->get(route('bot.show'))
            ->assertOk()
            ->assertSee('MonitoringBot/1.0')
            ->assertSee(route('bot.show'), false);
        $this->assertStringEndsWith('/bot)', (string) config('monitoring.user_agent'));
    }

    public function test_the_ip_list_is_shown_on_the_page_and_as_plain_text(): void
    {
        config(['monitoring.outbound_ips' => ['203.0.113.10', '203.0.113.11'], 'monitoring.contact_email' => 'bot@example.com']);

        $this->get(route('bot.show'))->assertOk()->assertSee('203.0.113.10')->assertSee('203.0.113.11')->assertSee('bot@example.com');
        $this->get(route('bot.ips'))->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertSeeText("203.0.113.10\n203.0.113.11");
    }

    public function test_the_page_says_the_list_is_not_published_yet_when_no_ips_are_configured(): void
    {
        config(['monitoring.outbound_ips' => []]);

        $this->withHeader('Accept-Language', 'en')->get(route('bot.show'))->assertOk()->assertSee('will appear here before launch');
    }
}
