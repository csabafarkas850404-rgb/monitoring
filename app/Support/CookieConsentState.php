<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * A süti-hozzájárulás aktuális állapota a kérés sütijéből (config('cookie-
 * consent.cookie.name')): van-e még érvényes (az aktuális policy-verziójú)
 * hozzájárulás, és melyik kategória elfogadott.
 */
class CookieConsentState
{
    public function __construct(private readonly Request $request) {}

    public function shouldShowModal(): bool
    {
        $consent = $this->consentPayload();

        if ($consent === []) {
            return true;
        }

        return ($consent['version'] ?? null) !== (string) config('cookie-consent.policy.version', '1');
    }

    public function hasStoredConsent(): bool
    {
        return $this->consentPayload() !== [];
    }

    public function isGroupAccepted(string $groupKey): bool
    {
        $consent = $this->consentPayload();

        return (bool) ($consent[$groupKey] ?? false);
    }

    private function consentPayload(): array
    {
        $rawConsent = $this->request->cookie(config('cookie-consent.cookie.name'));

        if (! is_string($rawConsent) || $rawConsent === '') {
            return [];
        }

        $decoded = json_decode($rawConsent, true);

        return is_array($decoded) ? $decoded : [];
    }
}
