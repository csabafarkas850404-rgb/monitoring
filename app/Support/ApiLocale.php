<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Az API-kérések nyelvének beállítása. A web nyelvválasztójának
 * LocaleManager-ét használja a támogatott nyelvek
 * és az Accept-Language feldolgozásához, de a webes süti helyett:
 *
 * 1. az Accept-Language fejléc, ha a támogatott nyelvek
 *    (config('language-selector.locales')) valamelyikét tartalmazza,
 * 2. hitelesített kérésnél a JWT locale claimje (a JwtAuthMiddleware hívja
 *    applyClaimLocale()-lal, a token ellenőrzése után),
 * 3. különben az alapértelmezett nyelv (config('language-selector.default_locale')).
 *
 * A user MENTETT nyelvét (users.locale, ezen megy az e-mail és a push) ez
 * SOSEM írja át: a webes nyelvválasztó sütije itt nem létezik, a mentésre
 * a PUT /api/v1/account/locale szolgál.
 */
class ApiLocale
{
    /**
     * A request attribútuma: a nyelvet már beállítottuk-e, és honnan (a
     * hibaválasz-renderelő a middleware-lánc előtti hibáknál (404, 405) is
     * beállítja).
     */
    private const string SOURCE_ATTRIBUTE = 'api_locale_source';

    private const string SOURCE_HEADER = 'header';

    private const string SOURCE_DEFAULT = 'default';

    public function __construct(private readonly LocaleManager $locales) {}

    /**
     * Beállítja a nyelvet az Accept-Language (vagy az alapértelmezés)
     * alapján. Kérésenként egyszer fut le.
     */
    public function apply(Request $request): void
    {
        if ($request->attributes->has(self::SOURCE_ATTRIBUTE)) {
            return;
        }

        $headerLocale = $this->locales->resolveBrowserLocale($request);

        $request->attributes->set(self::SOURCE_ATTRIBUTE, $headerLocale === null ? self::SOURCE_DEFAULT : self::SOURCE_HEADER);
        $this->locales->setApplicationLocale($headerLocale ?? $this->locales->defaultLocale());
    }

    /**
     * Hitelesített kérésnél, ha az Accept-Language nem adott támogatott
     * nyelvet, a token locale claimjét használja.
     */
    public function applyClaimLocale(Request $request, ?string $claimLocale): void
    {
        $this->apply($request);

        if ($request->attributes->get(self::SOURCE_ATTRIBUTE) === self::SOURCE_HEADER) {
            return;
        }

        $locale = $this->locales->resolveSubmittedLocale($claimLocale);

        if ($locale !== null) {
            $this->locales->setApplicationLocale($locale);
        }
    }
}
