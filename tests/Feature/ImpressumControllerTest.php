<?php

namespace Tests\Feature;

use Tests\TestCase;

class ImpressumControllerTest extends TestCase
{
    public function test_the_impressum_page_is_publicly_reachable(): void
    {
        $response = $this->get('/impresszum');

        $response->assertOk();
        $response->assertSee(__('impressum.page_title'));
        $response->assertSee(__('impressum.provider_name_value'));
    }

    public function test_the_dispute_card_links_support_and_no_longer_the_shut_down_odr_platform(): void
    {
        $response = $this->get('/impresszum');

        $response->assertOk();
        $response->assertSee(__('impressum.dispute_escalation'));
        $response->assertSee(route('support.report.index'), false);
        $response->assertDontSee('ec.europa.eu/consumers/odr', false);
    }
}
