<?php

namespace App\Services\CookieConsent;

class AllowedCookieResolver
{
    public function resolve(array $acceptedGroupKeys): array
    {
        $configuredGroups = config('cookie-consent.groups', []);
        $allowedCookies = [];

        foreach ($acceptedGroupKeys as $groupKey) {
            $group = $configuredGroups[$groupKey] ?? null;

            if (! is_array($group)) {
                continue;
            }

            $allowedCookies[$groupKey] = $groupKey;

            foreach ((array) ($group['cookies'] ?? []) as $cookieName) {
                if (! is_string($cookieName) || $cookieName === '') {
                    continue;
                }

                $allowedCookies[$cookieName] = $cookieName;
            }
        }

        return $allowedCookies;
    }
}
