<?php

namespace App\Services\CookieConsent;

use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * Az elutasított süti-csoportok sütijeinek törlése a böngészőből. KIZÁRÓLAG az
 * elutasított csoportok config('cookie-consent.groups.*.cookies') listájában
 * szereplő sütiket töröljük (a név végén "*" előtag-mintát jelent, pl.
 * "_ga_*" a GA4 "_ga_<ID>" sütijére) - a többi süti (remember_web_*,
 * app_locale, XSRF-TOKEN stb.) érintetlen marad.
 *
 * A szerver nem látja, melyik domainre tette a süti a böngésző, ezért a
 * törlést a host-only változatra ÉS a szülő domainekre is sorba állítjuk: a
 * Google Analytics a regisztrálható domainre (pl. ".example.com") teszi a
 * sütiit, amit egy domain nélküli törlés nem érint.
 */
class BrowserCookieCleaner
{
    /**
     * @param  array<int, mixed>  $browserCookieNames  a kéréssel érkezett sütik nevei
     * @param  array<int, string>  $declinedCookiePatterns  elutasított csoportok sütinevei / "előtag*" mintái
     * @return array<int, SymfonyCookie> a válaszra teendő lejárt sütik - NEM a Cookie::queue()-val sorba állítva, mert
     *                                   az név+útvonal szerint kulcsol (a domaint nem), így csak az utolsó domain-változat maradna meg
     */
    public function forgetDeclined(array $browserCookieNames, array $declinedCookiePatterns, string $host = ''): array
    {
        $domains = $this->domainCandidates($host);
        $expired = [];

        foreach ($browserCookieNames as $browserCookieName) {
            if (! is_string($browserCookieName) || ! $this->matchesAny($browserCookieName, $declinedCookiePatterns)) {
                continue;
            }

            foreach ($domains as $domain) {
                $expired[] = Cookie::forget($browserCookieName, '/', $domain);
            }
        }

        return $expired;
    }

    /**
     * @param  array<int, string>  $patterns
     */
    private function matchesAny(string $cookieName, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (! is_string($pattern) || $pattern === '') {
                continue;
            }

            if (str_ends_with($pattern, '*')) {
                if (str_starts_with($cookieName, substr($pattern, 0, -1))) {
                    return true;
                }

                continue;
            }

            if ($cookieName === $pattern) {
                return true;
            }
        }

        return false;
    }

    /**
     * A host-only törlés (null) és a szülő domainek ("a.b.example.com" ->
     * ".b.example.com", ".example.com"); IP-címre és pont nélküli hostra
     * (localhost) csak a host-only változat.
     *
     * @return array<int, string|null>
     */
    private function domainCandidates(string $host): array
    {
        $domains = [null];
        $labels = explode('.', $host);

        if ($host === '' || count($labels) < 2 || filter_var($host, FILTER_VALIDATE_IP) !== false || str_contains($host, ':')) {
            return $domains;
        }

        for ($i = 0; $i <= count($labels) - 2; $i++) {
            $domains[] = '.'.implode('.', array_slice($labels, $i));
        }

        return $domains;
    }
}
