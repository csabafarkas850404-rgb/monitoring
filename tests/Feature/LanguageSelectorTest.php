<?php

namespace Tests\Feature;

use App\Support\LocaleManager;
use App\View\Components\LanguageSelector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A nyelvválasztó: a web kérés nyelve (süti, böngésző, alapértelmezés) az
 * ApplyWebLocale middleware-ből, a választás beküldése
 * (SwitchLanguageController), a <x-language-selector /> komponens és a
 * LocaleManager nyelv-feloldása. A tests/TestCase alapból 'hu' Accept-
 * Language fejlécet küld, ezt egyes tesztek felülírják.
 */
class LanguageSelectorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/__test/web-locale', fn () => response()->json(['locale' => app()->getLocale()]));
    }

    private function localeCookie($response): ?string
    {
        $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === 'app_locale');

        return $cookie?->getValue();
    }

    public function test_the_locale_cookie_decides_the_web_locale_and_is_not_rewritten(): void
    {
        $response = $this->withUnencryptedCookie('app_locale', 'en')->withCredentials()->getJson('/__test/web-locale');

        $response->assertOk()->assertJson(['locale' => 'en']);
        $this->assertNull($this->localeCookie($response));
    }

    public function test_the_browser_locale_is_used_and_persisted_as_a_plain_locale_code(): void
    {
        $response = $this->withHeader('Accept-Language', 'de-DE,de;q=0.9,en;q=0.8')->getJson('/__test/web-locale');

        $response->assertOk()->assertJson(['locale' => 'de']);
        $this->assertSame('de', $this->localeCookie($response));
    }

    public function test_an_unsupported_browser_locale_falls_back_to_the_default_locale_and_persists_it(): void
    {
        $response = $this->withHeader('Accept-Language', 'ja-JP,ja;q=0.9')->getJson('/__test/web-locale');

        $response->assertOk()->assertJson(['locale' => config('language-selector.default_locale')]);
        $this->assertSame(config('language-selector.default_locale'), $this->localeCookie($response));
    }

    public function test_a_persisted_locale_cookie_is_read_back_on_the_next_request(): void
    {
        $first = $this->withHeader('Accept-Language', 'de-DE,de')->getJson('/__test/web-locale');
        $cookieValue = $this->localeCookie($first);

        $second = $this->withUnencryptedCookie('app_locale', $cookieValue)->withCredentials()
            ->withHeader('Accept-Language', 'fr')->getJson('/__test/web-locale');

        $second->assertJson(['locale' => 'de']);
        $this->assertNull($this->localeCookie($second));
    }

    public function test_only_a_locale_that_did_not_come_from_the_cookie_is_marked_for_persisting(): void
    {
        $manager = app(LocaleManager::class);

        $fromCookie = $manager->resolveWeb(Request::create('/', cookies: ['app_locale' => 'en']));
        $fromBrowser = $manager->resolveWeb(Request::create('/', server: ['HTTP_ACCEPT_LANGUAGE' => 'de-DE,de;q=0.9']));
        $fallback = $manager->resolveWeb(Request::create('/', server: ['HTTP_ACCEPT_LANGUAGE' => 'ja']));

        $this->assertSame(['en', false], [$fromCookie->locale, $fromCookie->shouldPersistCookie]);
        $this->assertSame(['de', true], [$fromBrowser->locale, $fromBrowser->shouldPersistCookie]);
        $this->assertSame([config('language-selector.default_locale'), true], [$fallback->locale, $fallback->shouldPersistCookie]);
    }

    public function test_an_unsupported_cookie_value_is_ignored(): void
    {
        $response = $this->withUnencryptedCookie('app_locale', 'xx')->withCredentials()->withHeader('Accept-Language', 'fr')->getJson('/__test/web-locale');

        $response->assertJson(['locale' => 'fr']);
    }

    public function test_submitting_a_locale_stores_it_in_the_cookie_and_goes_back(): void
    {
        $response = $this->from('/selector-host')->post(route('language.update'), ['locale' => 'es']);

        $response->assertRedirect('/selector-host');
        $this->assertSame('es', $this->localeCookie($response));
        $this->assertCount(1, array_filter($response->headers->getCookies(), fn ($cookie) => $cookie->getName() === 'app_locale'));
    }

    public function test_submitting_an_unsupported_locale_is_a_validation_error(): void
    {
        $response = $this->from('/selector-host')->post(route('language.update'), ['locale' => 'xx']);

        $response->assertRedirect('/selector-host')->assertSessionHasErrors('locale');
        $this->assertNotSame('xx', $this->localeCookie($response));
    }

    public function test_the_selector_renders_the_supported_locales_with_the_current_one_selected(): void
    {
        app()->setLocale('de');

        $html = Blade::render('<x-language-selector />');

        $this->assertStringContainsString('name="locale"', $html);
        $this->assertStringContainsString('value="de" selected', $html);
        $this->assertStringContainsString(route('language.update'), $html);
        $this->assertStringContainsString('value="es"', $html);
        $this->assertStringNotContainsString('value="ar"', $html);
    }

    public function test_the_compact_selector_uses_the_given_select_id(): void
    {
        $html = Blade::render('<x-language-selector compact select-id="footer-language-selector" />');

        $this->assertStringContainsString('id="footer-language-selector"', $html);
        $this->assertStringContainsString('form-select-sm', $html);
    }

    public function test_the_component_falls_back_to_the_supported_locales_for_an_empty_list(): void
    {
        $component = new LanguageSelector(locales: []);

        $this->assertSame(array_keys($component->locales), config('language-selector.locales'));
    }

    public function test_the_locale_manager_resolves_regional_variants_to_the_supported_locale(): void
    {
        $manager = app(LocaleManager::class);

        $this->assertSame('en', $manager->resolveSubmittedLocale('en_GB'));
        $this->assertSame('hu', $manager->resolveSubmittedLocale(' HU '));
        $this->assertNull($manager->resolveSubmittedLocale('pt-BR'));
        $this->assertNull($manager->resolveSubmittedLocale(''));
        $this->assertNull($manager->resolveSubmittedLocale(null));
    }

    public function test_the_locale_manager_normalizes_the_configured_locales(): void
    {
        config(['language-selector.locales' => ['en' => 'English', 'hu']]);

        $this->assertSame(['en' => 'English', 'hu' => 'Magyar'], app(LocaleManager::class)->supportedLocales());
    }

    public function test_the_default_locale_falls_back_to_the_first_supported_one(): void
    {
        config(['language-selector.default_locale' => 'zz', 'language-selector.locales' => ['de', 'fr']]);

        $this->assertSame('de', app(LocaleManager::class)->defaultLocale());
    }

    public function test_the_locale_cookie_follows_the_configuration(): void
    {
        config(['language-selector.cookie_name' => 'frontend_locale', 'language-selector.cookie_minutes' => 10]);

        $cookie = app(LocaleManager::class)->makeCookie('hu');

        $this->assertSame('frontend_locale', $cookie->getName());
        $this->assertSame('hu', $cookie->getValue());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertFalse($cookie->isHttpOnly());
    }

    public function test_every_supported_locale_has_the_selector_texts(): void
    {
        foreach (config('language-selector.locales') as $locale) {
            foreach (['language', 'change_hint', 'apply', 'validation.invalid_locale'] as $key) {
                $this->assertNotSame("language-selector.{$key}", trans("language-selector.{$key}", [], $locale), "Hiányzó fordítás ({$locale}): {$key}");
            }
        }
    }
}
