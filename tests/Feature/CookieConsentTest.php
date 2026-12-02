<?php

namespace Tests\Feature;

use App\Services\CookieConsent\AllowedCookieResolver;
use App\Services\CookieConsent\CookieConsentViewDataFactory;
use App\Support\CookieConsentState;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * A süti-hozzájárulás: a modal beküldése (CookieConsentController +
 * CookieConsentManager), a hozzájárulás-süti állapota (CookieConsentState),
 * a nem engedélyezett sütik törlése és a modal megjelenítése.
 */
class CookieConsentTest extends TestCase
{
    /** @return array<string, mixed> */
    private function storedConsent($response): array
    {
        $cookie = $response->getCookie(config('cookie-consent.cookie.name'));

        return $cookie === null ? [] : json_decode($cookie->getValue(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_saving_without_any_choice_stores_only_the_required_group_and_the_policy_version(): void
    {
        $response = $this->post(route('cookie-consent.store'));

        $response->assertOk();
        $this->assertSame('OK', $response->getContent());
        $this->assertSame(['required' => 'required', 'version' => config('cookie-consent.policy.version')], $this->storedConsent($response));
    }

    public function test_the_chosen_optional_groups_are_stored(): void
    {
        $response = $this->post(route('cookie-consent.store'), ['allow_cookies' => ['analytics' => '1']]);

        $consent = $this->storedConsent($response);

        $this->assertSame('analytics', $consent['analytics']);
        $this->assertArrayNotHasKey('marketing', $consent);
        $this->assertArrayHasKey('required', $consent);
    }

    public function test_unknown_groups_are_dropped_from_the_submission(): void
    {
        $response = $this->post(route('cookie-consent.store'), ['allow_cookies' => ['analytics' => '1', 'bogus' => '1']]);

        $this->assertArrayNotHasKey('bogus', $this->storedConsent($response));
    }

    /** @return Collection<int, string> a válaszban lejárttá tett (törölt) sütik nevei */
    private function forgottenCookies($response)
    {
        return collect($response->headers->getCookies())
            ->filter(fn ($cookie) => $cookie->getExpiresTime() < time())
            ->map->getName()
            ->unique()
            ->values();
    }

    public function test_only_the_cookies_of_a_declined_group_are_forgotten(): void
    {
        config(['cookie-consent.groups.analytics.cookies' => ['_ga', '_ga_*']]);

        $response = $this->withUnencryptedCookie('_ga', 'x')->withUnencryptedCookie('_ga_ABC123', 'x')
            ->withUnencryptedCookie('remember_web_abc', 'y')->withUnencryptedCookie('app_locale', 'hu')
            ->withUnencryptedCookie('XSRF-TOKEN', 'z')->withUnencryptedCookie('_stray', 'y')
            ->post(route('cookie-consent.store'));

        $forgotten = $this->forgottenCookies($response);

        $this->assertEqualsCanonicalizing(['_ga', '_ga_ABC123'], $forgotten->all());
    }

    public function test_accepting_everything_forgets_no_cookie(): void
    {
        config(['cookie-consent.groups.analytics.cookies' => ['_ga']]);

        $response = $this->withUnencryptedCookie('_ga', 'x')->withUnencryptedCookie('remember_web_abc', 'y')
            ->withUnencryptedCookie('app_locale', 'hu')
            ->post(route('cookie-consent.store'), ['allow_cookies' => ['analytics' => '1', 'marketing' => '1']]);

        $this->assertSame([], $this->forgottenCookies($response)->all());
    }

    public function test_a_declined_cookie_is_forgotten_on_the_host_and_on_its_parent_domains(): void
    {
        config(['cookie-consent.groups.analytics.cookies' => ['_ga']]);

        $response = $this->withUnencryptedCookie('_ga', 'x')
            ->post('https://app.example.com/cookie-consent/cookie-consent');

        $domains = collect($response->headers->getCookies())
            ->filter(fn ($cookie) => $cookie->getName() === '_ga')
            ->map->getDomain()
            ->values()
            ->all();

        $this->assertEqualsCanonicalizing([null, '.app.example.com', '.example.com'], $domains);
    }

    public function test_a_previously_accepted_group_that_is_withdrawn_is_forgotten(): void
    {
        config(['cookie-consent.groups.analytics.cookies' => ['_ga']]);

        $response = $this->withUnencryptedCookie('_ga', 'x')->post(route('cookie-consent.store'), ['allow_cookies' => ['marketing' => '1']]);

        $this->assertSame(['_ga'], $this->forgottenCookies($response)->all());
    }

    public function test_the_modal_marks_the_already_saved_optional_groups(): void
    {
        $saved = json_encode(['required' => 'required', 'analytics' => 'analytics', 'version' => config('cookie-consent.policy.version')]);
        $this->app->instance('request', request()->duplicate(cookies: [config('cookie-consent.cookie.name') => $saved]));
        $this->app->forgetInstance(CookieConsentState::class);

        $html = Blade::render('<x-cookie-consent-modal />');

        $this->assertStringContainsString('data-cookie-consent-saved="analytics"', $html);
    }

    public function test_the_cookie_table_lists_the_consent_the_locale_and_the_remember_cookie_in_every_language(): void
    {
        foreach (config('language-selector.locales') as $locale) {
            $names = collect(trans('cookie-consent.groups.required.table_rows', [], $locale))->pluck('name')->all();

            foreach ([config('cookie-consent.cookie.name'), 'app_locale', 'remember_web_*'] as $expected) {
                $this->assertContains($expected, $names, "Hiányzó süti a táblázatban ({$locale}): {$expected}");
            }

            $this->assertNotEmpty(trans('cookie-consent.save_failed', [], $locale));
        }
    }

    public function test_the_consent_endpoint_is_not_exempt_from_the_csrf_check(): void
    {
        $this->assertNotContains(
            'cookie-consent/cookie-consent',
            app(PreventRequestForgery::class)->getExcludedPaths()
        );
    }

    public function test_the_consent_cookie_follows_the_configuration(): void
    {
        config(['cookie-consent.cookie.name' => 'my_consent']);

        $response = $this->post(route('cookie-consent.store'));

        $this->assertNotNull($response->getCookie('my_consent'));
    }

    public function test_the_modal_is_shown_until_a_consent_of_the_current_policy_version_exists(): void
    {
        $state = fn () => app()->make(CookieConsentState::class);

        $this->assertTrue($state()->shouldShowModal());
        $this->assertFalse($state()->hasStoredConsent());

        $current = json_encode(['required' => 'required', 'analytics' => 'analytics', 'version' => config('cookie-consent.policy.version')]);
        $this->app->forgetInstance(CookieConsentState::class);
        $this->app->instance('request', request()->duplicate(cookies: [config('cookie-consent.cookie.name') => $current]));
        $this->app->forgetInstance(CookieConsentState::class);

        $this->assertFalse($state()->shouldShowModal());
        $this->assertTrue($state()->isGroupAccepted('analytics'));
        $this->assertFalse($state()->isGroupAccepted('marketing'));
    }

    public function test_an_outdated_policy_version_shows_the_modal_again(): void
    {
        $old = json_encode(['required' => 'required', 'version' => 'old']);
        $this->app->instance('request', request()->duplicate(cookies: [config('cookie-consent.cookie.name') => $old]));
        $this->app->forgetInstance(CookieConsentState::class);

        $state = $this->app->make(CookieConsentState::class);

        $this->assertTrue($state->hasStoredConsent());
        $this->assertTrue($state->shouldShowModal());
    }

    public function test_a_malformed_consent_cookie_is_treated_as_missing(): void
    {
        $this->app->instance('request', request()->duplicate(cookies: [config('cookie-consent.cookie.name') => '{not json']));
        $this->app->forgetInstance(CookieConsentState::class);

        $this->assertTrue($this->app->make(CookieConsentState::class)->shouldShowModal());
    }

    public function test_the_view_data_lists_the_groups_with_their_default_state(): void
    {
        $data = app(CookieConsentViewDataFactory::class)->make();
        $groups = collect($data['groups'])->keyBy('key');

        $this->assertSame('cookie-consent.store', $data['routeName']);
        $this->assertTrue($data['shouldShowModal']);
        $this->assertTrue($groups['required']['checked']);
        $this->assertTrue($groups['required']['disabled']);
        $this->assertFalse($groups['analytics']['checked']);
        $this->assertSame('cookie-consent-analytics', $groups['analytics']['input_id']);
        $this->assertNotSame('', $groups['analytics']['title']);
    }

    public function test_the_resolver_expands_the_groups_into_their_cookie_names(): void
    {
        config(['cookie-consent.groups.analytics.cookies' => ['_ga', '', '_gid']]);

        $this->assertSame(
            ['required' => 'required', 'analytics' => 'analytics', '_ga' => '_ga', '_gid' => '_gid'],
            app(AllowedCookieResolver::class)->resolve(['required', 'analytics', 'nope'])
        );
    }

    public function test_the_modal_component_posts_to_the_store_route(): void
    {
        $html = Blade::render('<x-cookie-consent-modal />');

        $this->assertStringContainsString('action="'.route('cookie-consent.store').'"', $html);
        $this->assertStringContainsString('data-cookie-consent-should-show', $html);
        $this->assertStringContainsString('cookie-consent-analytics', $html);
    }

    public function test_every_locale_translates_the_modal_and_every_configured_group(): void
    {
        foreach (config('language-selector.locales') as $locale) {
            $messages = trans('cookie-consent', [], $locale);

            foreach (['title', 'description', 'accept', 'close', 'accept_all', 'reject_all'] as $key) {
                $this->assertArrayHasKey($key, $messages, "Hiányzó fordítás ({$locale}): {$key}");
            }

            foreach (array_keys(config('cookie-consent.groups')) as $group) {
                $this->assertNotEmpty($messages['groups'][$group]['title'] ?? null, "Hiányzó csoportcím ({$locale}): {$group}");
            }
        }
    }
}
