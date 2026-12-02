<?php

namespace App\Support;

use App\DTOs\ResolvedLocale;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Cookie\QueueingFactory;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * A weboldal nyelvének meghatározása és a nyelvválasztó sütije: a támogatott
 * nyelvek (config('language-selector.locales')), a süti-, majd a böngésző-
 * alapú feloldás (ApplyWebLocale middleware), a választott nyelv sütibe
 * írása (SwitchLanguageController). Az API-kérések nyelvét az ApiLocale
 * kezeli, ugyanerre a támogatott nyelv-listára támaszkodva.
 */
class LocaleManager
{
    public function __construct(
        private readonly Repository $config,
        private readonly QueueingFactory $cookies
    ) {}

    /**
     * Ha van locale-süti beállítva, akkor visszaadja annak értékét.
     * Ha nincs, akkor a böngésző beállításai (majd az alapértelmezett nyelv)
     * alapján adja vissza a nyelvet, és a visszatérésben megjelöli, hogy
     * sütiben is el kell tárolni.
     */
    public function resolveWeb(Request $request): ResolvedLocale
    {
        $explicitLocale = $this->resolveSupportedLocale($request->cookie($this->cookieName()));

        if ($explicitLocale !== null) {
            return new ResolvedLocale($explicitLocale);
        }

        $browserLocale = $this->resolveBrowserLocale($request);

        if ($browserLocale !== null) {
            return new ResolvedLocale($browserLocale, true);
        }

        return new ResolvedLocale($this->defaultLocale(), true);
    }

    public function resolveSubmittedLocale(?string $locale): ?string
    {
        return $this->resolveSupportedLocale($locale);
    }

    public function resolveBrowserLocale(Request $request): ?string
    {
        foreach ($request->getLanguages() as $language) {
            $locale = $this->resolveSupportedLocale($language);

            if ($locale !== null) {
                return $locale;
            }
        }

        return null;
    }

    /**
     * Az alkalmazás nyelvének beállítása (app()->setLocale()).
     */
    public function setApplicationLocale(string $locale): void
    {
        app()->setLocale($locale);
    }

    public function queueCookie(string $locale): void
    {
        $this->cookies->queue($this->makeCookie($locale));
    }

    public function makeCookie(string $locale): Cookie
    {
        return new Cookie(
            $this->cookieName(),
            $locale,
            now()->addMinutes($this->cookieMinutes()),
            $this->config->get('language-selector.cookie_path', '/'),
            $this->config->get('language-selector.cookie_domain'),
            $this->resolveCookieSecure(),
            false,
            false,
            $this->config->get('language-selector.cookie_same_site', 'lax'),
        );
    }

    public function cookieName(): string
    {
        return (string) $this->config->get('language-selector.cookie_name', 'app_locale');
    }

    public function defaultLocale(): string
    {
        $configured = (string) $this->config->get('language-selector.default_locale', 'en');

        return $this->resolveSupportedLocale($configured)
            ?? $this->resolveFallbackLocale()
            ?? 'en';
    }

    public function supportedLocales(): array
    {
        $configured = $this->config->get('language-selector.locales', []);

        if (is_array($configured) && $configured !== []) {
            return $this->normalizeLocales($configured);
        }

        foreach (['app.supported_locales', 'app.available_locales'] as $key) {
            $locales = $this->config->get($key);

            if (is_array($locales) && $locales !== []) {
                return $this->normalizeLocales($locales);
            }
        }

        $fallback = array_values(array_unique(array_filter([
            $this->config->get('app.locale'),
            $this->config->get('app.fallback_locale'),
            'en',
        ])));

        return $this->normalizeLocales($fallback);
    }

    private function resolveSupportedLocale(null|string|array $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        $normalizedInput = strtolower(str_replace('_', '-', trim($value)));
        $supported = array_keys($this->supportedLocales());

        foreach ($supported as $locale) {
            if (strtolower($locale) === $normalizedInput) {
                return $locale;
            }
        }

        $primary = explode('-', $normalizedInput)[0];

        foreach ($supported as $locale) {
            if (strtolower($locale) === $primary) {
                return $locale;
            }
        }

        return null;
    }

    private function normalizeLocales(array $locales): array
    {
        $normalized = [];

        foreach ($locales as $key => $value) {
            if (is_int($key)) {
                $code = (string) $value;
                $label = $this->defaultLabel($code);
            } else {
                $code = (string) $key;
                $label = (string) $value;
            }

            if ($code === '') {
                continue;
            }

            $normalized[$code] = $label;
        }

        return $normalized;
    }

    private function defaultLabel(string $locale): string
    {
        $label = $this->config->get('language-selector.labels.'.$locale);

        return is_string($label) && $label !== '' ? $label : strtoupper(str_replace('-', ' ', $locale));
    }

    private function resolveFallbackLocale(): ?string
    {
        $locales = array_keys($this->supportedLocales());

        return $locales[0] ?? null;
    }

    private function cookieMinutes(): int
    {
        return (int) $this->config->get('language-selector.cookie_minutes', 60 * 24 * 365);
    }

    private function resolveCookieSecure(): ?bool
    {
        $configured = $this->config->get('language-selector.cookie_secure');

        return is_bool($configured) ? $configured : null;
    }
}
