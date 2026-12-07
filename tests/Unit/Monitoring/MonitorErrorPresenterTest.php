<?php

namespace Tests\Unit\Monitoring;

use App\Domain\Monitoring\Support\MonitorErrorPresenter;
use Tests\TestCase;

class MonitorErrorPresenterTest extends TestCase
{
    public function test_it_translates_error_codes_and_inserts_the_detail(): void
    {
        $presenter = new MonitorErrorPresenter;

        $this->assertSame('Timeout: the server did not respond in time.', $presenter->describe('timeout', 'en'));
        $this->assertSame('Unexpected HTTP status code: 503.', $presenter->describe('unexpected_status: 503', 'en'));
        $this->assertSame('Váratlan HTTP-státuszkód: 503.', $presenter->describe('unexpected_status: 503', 'hu'));
    }

    public function test_it_never_exposes_the_detail_of_a_blocked_target(): void
    {
        $text = (new MonitorErrorPresenter)->describe('unsafe_target: private_address', 'en');

        $this->assertStringNotContainsString('private_address', $text);
        $this->assertSame('This target cannot be monitored (internal or disallowed address).', $text);
    }

    public function test_unknown_or_missing_errors_fall_back_to_a_generic_message(): void
    {
        $presenter = new MonitorErrorPresenter;

        $this->assertSame('Unknown error.', $presenter->describe('something_new', 'en'));
        $this->assertSame('Unknown error.', $presenter->describe(null, 'en'));
        $this->assertSame('Unknown error.', $presenter->describe('', 'en'));
    }

    public function test_it_uses_the_current_locale_by_default(): void
    {
        app()->setLocale('de');

        $this->assertSame('Zu viele Weiterleitungen.', (new MonitorErrorPresenter)->describe('too_many_redirects'));
    }
}
