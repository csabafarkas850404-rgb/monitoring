<?php

namespace App\Services\CookieConsent;

use App\Support\CookieConsentState;

/**
 * A süti-hozzájárulás modal nézet-adatai (<x-cookie-consent-modal />): a
 * config('cookie-consent.groups') kategóriái a lang/{nyelv}/cookie-consent.php
 * fordításaival, és hogy mutatni kell-e a modalt (nincs még érvényes
 * hozzájárulás).
 */
class CookieConsentViewDataFactory
{
    public function __construct(private readonly CookieConsentState $cookieConsentState) {}

    public function make(): array
    {
        $configuredGroups = config('cookie-consent.groups', []);
        $translatedGroups = trans('cookie-consent.groups');
        $groups = [];
        $hasStoredConsent = $this->cookieConsentState->hasStoredConsent();

        foreach ($configuredGroups as $groupKey => $groupConfig) {
            if (! is_array($groupConfig)) {
                continue;
            }

            $groupTranslation = is_array($translatedGroups) ? ($translatedGroups[$groupKey] ?? []) : [];
            $defaultChecked = (bool) ($groupConfig['default_checked'] ?? false);
            $required = (bool) ($groupConfig['required'] ?? false);

            $groups[] = [
                'key' => $groupKey,
                'title' => $groupTranslation['title'] ?? $groupKey,
                'description' => $groupTranslation['description'] ?? '',
                'table_rows' => is_array($groupTranslation['table_rows'] ?? null) ? $groupTranslation['table_rows'] : [],
                'accepted' => $this->cookieConsentState->isGroupAccepted($groupKey),
                'checked' => $required
                    || $this->cookieConsentState->isGroupAccepted($groupKey)
                    || (! $hasStoredConsent && $defaultChecked),
                'disabled' => (bool) ($groupConfig['disabled'] ?? false),
                'input_id' => sprintf('cookie-consent-%s', $groupKey),
                'collapse_id' => sprintf('cookie-consent-details-%s', $groupKey),
            ];
        }

        return [
            'routeName' => 'cookie-consent.store',
            'groups' => $groups,
            'shouldShowModal' => $this->cookieConsentState->shouldShowModal(),
        ];
    }
}
