<?php

namespace App\Services\CookieConsent;

use App\Http\Requests\StoreCookieConsentRequest;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

class CookieConsentManager
{
    public function __construct(
        private readonly AllowedCookieResolver $allowedCookieResolver,
        private readonly BrowserCookieCleaner $browserCookieCleaner,
        private readonly ConsentCookieFactory $consentCookieFactory,
    ) {}

    /**
     * @return array<int, SymfonyCookie> a böngészőből törlendő (az elutasított csoportok) sütik, a válaszra teendők
     */
    public function storeConsent(StoreCookieConsentRequest $request): array
    {
        $acceptedGroupKeys = array_unique(array_merge(
            $this->requiredGroupKeys(),
            array_keys((array) $request->input('allow_cookies', [])),
        ));

        $allowedCookies = $this->allowedCookieResolver->resolve($acceptedGroupKeys);
        $consentPayload = json_encode(
            array_merge($allowedCookies, ['version' => (string) config('cookie-consent.policy.version', '1')]),
            JSON_THROW_ON_ERROR
        );

        Cookie::queue($this->consentCookieFactory->make($consentPayload));

        return $this->browserCookieCleaner->forgetDeclined(
            array_keys($request->cookies->all()),
            $this->declinedCookiePatterns($acceptedGroupKeys),
            $request->getHost()
        );
    }

    /**
     * Az elutasított (nem elfogadott) csoportok sütinevei / előtag-mintái.
     * Más sütihez (session, remember, nyelv, CSRF) nem nyúlunk.
     *
     * @param  array<int, string>  $acceptedGroupKeys
     * @return array<int, string>
     */
    private function declinedCookiePatterns(array $acceptedGroupKeys): array
    {
        $patterns = [];

        foreach ((array) config('cookie-consent.groups', []) as $groupKey => $group) {
            if (! is_array($group) || in_array($groupKey, $acceptedGroupKeys, true)) {
                continue;
            }

            foreach ((array) ($group['cookies'] ?? []) as $cookieName) {
                if (is_string($cookieName) && $cookieName !== '') {
                    $patterns[] = $cookieName;
                }
            }
        }

        return array_values(array_unique($patterns));
    }

    private function requiredGroupKeys(): array
    {
        $groups = config('cookie-consent.groups', []);

        return array_keys(array_filter(
            $groups,
            static fn (mixed $group): bool => is_array($group) && (bool) ($group['required'] ?? false)
        ));
    }
}
