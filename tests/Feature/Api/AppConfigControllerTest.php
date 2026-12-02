<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A publikus GET /api/v1/app/config.
 */
class AppConfigControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_the_app_configuration_without_authentication(): void
    {
        config([
            'mobile.platforms.ios' => ['minimum_version' => '1.2.0', 'latest_version' => '1.5.0', 'store_url' => 'https://apps.apple.com/app/booker'],
            'mobile.platforms.android' => ['minimum_version' => null, 'latest_version' => '', 'store_url' => null],
        ]);

        $this->getJson('/api/v1/app/config')
            ->assertOk()
            ->assertJsonPath('data.platforms.ios', ['minimum_version' => '1.2.0', 'latest_version' => '1.5.0', 'store_url' => 'https://apps.apple.com/app/booker'])
            ->assertJsonPath('data.platforms.android', ['minimum_version' => null, 'latest_version' => null, 'store_url' => null])
            ->assertJsonPath('data.locales', ['en', 'hu', 'de', 'fr', 'es'])
            ->assertJsonPath('data.default_locale', 'hu')
            ->assertJsonPath('data.urls.terms', route('legal-compliance::documents.list', ['type' => 'terms']))
            ->assertJsonPath('data.urls.privacy_policy', route('legal-compliance::documents.list', ['type' => 'privacy_policy']))
            ->assertJsonPath('data.urls.support', route('support.report.index'))
            ->assertJsonPath('data.urls.appeal', route('appeal.show'))
            ->assertJsonPath('data.urls.impressum', route('impressum.index'));
    }

    public function test_it_lists_the_enabled_login_methods_from_the_config(): void
    {
        config([
            'login.methods' => ['google' => true, 'facebook' => true, 'apple' => true, 'email_link' => true, 'sms' => false],
            'services.google.client_id' => 'google-client',
            'services.facebook.client_id' => '',
            'services.facebook.client_secret' => 'fb-secret',
            'services.apple.bundle_ids' => [],
        ]);

        $this->getJson('/api/v1/app/config')
            ->assertJsonPath('data.login_methods', ['password', 'email_link', 'google']);

        config(['login.methods.sms' => true, 'login.methods.email_link' => false, 'services.facebook.client_id' => 'fb-client']);

        $this->getJson('/api/v1/app/config')
            ->assertJsonPath('data.login_methods', ['password', 'sms', 'google', 'facebook']);
    }

    /**
     * A közösségi módok a mobilappra érvényes feltétellel jelennek meg (natív kliens-
     * azonosítók, Apple: Bundle ID + aláíró kulcs), nem a webes OAuth-kliensével.
     */
    public function test_the_social_methods_follow_the_native_client_configuration(): void
    {
        config([
            'login.methods' => ['google' => true, 'facebook' => true, 'apple' => true, 'email_link' => false, 'sms' => false],
            'services.google.client_id' => null,
            'services.google.mobile_client_ids' => ['google-ios-client'],
            'services.facebook.client_id' => 'fb-client',
            'services.facebook.client_secret' => null,
            'services.apple.client_id' => null,
            'services.apple.bundle_ids' => ['hu.booker.app'],
            'services.apple.team_id' => 'TEAM123456',
            'services.apple.key_id' => 'KEY1234567',
            'services.apple.private_key' => null,
            'services.apple.private_key_path' => null,
        ]);

        // Google: elég a natív kliens-azonosító; Facebook: titok nélkül nem ellenőrizhető a token; Apple: aláíró kulcs nélkül nincs kód-beváltás.
        $this->getJson('/api/v1/app/config')->assertJsonPath('data.login_methods', ['password', 'google']);

        config(['services.facebook.client_secret' => 'fb-secret', 'services.apple.private_key' => 'key']);
        $this->getJson('/api/v1/app/config')->assertJsonPath('data.login_methods', ['password', 'google', 'facebook', 'apple']);

        config(['login.methods.apple' => false]);
        $this->getJson('/api/v1/app/config')->assertJsonPath('data.login_methods', ['password', 'google', 'facebook']);
    }

    public function test_it_contains_no_prices_or_purchase_links(): void
    {
        $content = $this->getJson('/api/v1/app/config')->assertOk()->getContent();

        foreach (['price', 'checkout', 'stripe', 'subscription', 'billing', 'portal'] as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, $content);
        }
    }

    public function test_it_is_publicly_cacheable_for_a_short_time(): void
    {
        $this->getJson('/api/v1/app/config')
            ->assertHeader('Cache-Control', 'max-age=60, public');
    }
}
