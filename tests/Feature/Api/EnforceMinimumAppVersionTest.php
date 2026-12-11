<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Az X-App-Platform / X-App-Version fejlécek alapján kikényszerített minimum
 * appverzió (426 app_update_required).
 */
class EnforceMinimumAppVersionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'mobile.platforms.ios.minimum_version' => '1.4.0',
            'mobile.platforms.ios.store_url' => 'https://apps.apple.com/app/booker',
            'mobile.platforms.android.minimum_version' => '2.0.0',
            'mobile.platforms.android.store_url' => 'https://play.google.com/store/apps/details?id=monitoring',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function app(string $platform, string $version): array
    {
        return ['X-App-Platform' => $platform, 'X-App-Version' => $version];
    }

    public function test_an_outdated_version_gets_426_with_the_store_url(): void
    {
        $this->postJson('/api/v1/auth/login', [], $this->app('ios', '1.3.9'))
            ->assertStatus(426)
            ->assertExactJson([
                'message' => __('api-errors.app_update_required'),
                'error' => 'app_update_required',
                'minimum_version' => '1.4.0',
                'store_url' => 'https://apps.apple.com/app/booker',
            ]);
    }

    public function test_the_minimum_is_per_platform(): void
    {
        $this->postJson('/api/v1/auth/login', [], $this->app('android', '1.9.0'))
            ->assertStatus(426)
            ->assertJsonPath('store_url', 'https://play.google.com/store/apps/details?id=monitoring');
        $this->postJson('/api/v1/auth/login', [], $this->app('android', '2.0.0'))->assertUnprocessable();
    }

    public function test_versions_are_compared_as_semver_not_as_strings(): void
    {
        $this->postJson('/api/v1/auth/login', [], $this->app('ios', '1.10.0'))->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', [], $this->app('ios', '1.4.0+245'))->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', [], $this->app('ios', '1.4.0-beta.1'))->assertStatus(426);
    }

    public function test_a_request_without_the_headers_passes(): void
    {
        $this->postJson('/api/v1/auth/login', [])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', [], ['X-App-Platform' => 'ios'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', [], ['X-App-Version' => '0.0.1'])->assertUnprocessable();
    }

    public function test_unintelligible_headers_pass(): void
    {
        $this->postJson('/api/v1/auth/login', [], $this->app('windows', '0.0.1'))->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', [], $this->app('ios', 'abc'))->assertUnprocessable();
    }

    public function test_a_platform_without_a_configured_minimum_is_not_enforced(): void
    {
        config(['mobile.platforms.ios.minimum_version' => '']);

        $this->postJson('/api/v1/auth/login', [], $this->app('ios', '0.0.1'))->assertUnprocessable();
    }

    public function test_the_message_follows_the_request_language(): void
    {
        $this->postJson('/api/v1/auth/login', [], [...$this->app('ios', '1.0.0'), 'Accept-Language' => 'de'])
            ->assertStatus(426)
            ->assertJsonPath('message', trans('api-errors.app_update_required', [], 'de'));
    }

    public function test_the_app_config_endpoint_is_exempt_so_an_outdated_app_can_read_the_store_url(): void
    {
        $this->getJson('/api/v1/app/config', $this->app('ios', '1.0.0'))
            ->assertOk()
            ->assertJsonPath('data.platforms.ios.store_url', 'https://apps.apple.com/app/booker');
    }
}
