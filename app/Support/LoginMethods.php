<?php

namespace App\Support;

/**
 * Az email + jelszón kívüli belépési módok be/kikapcsolt állapotának
 * EGYETLEN forrása - lásd config/login.php.
 */
class LoginMethods
{
    public const array SOCIAL_PROVIDERS = ['google', 'facebook', 'apple'];

    public static function isEnabled(string $method): bool
    {
        if (! config("login.methods.{$method}", false)) {
            return false;
        }

        if ($method === 'apple') {
            return filled(config('services.apple.client_id')) && self::appleSigningConfigured();
        }

        if (in_array($method, self::SOCIAL_PROVIDERS, true)) {
            return filled(config("services.{$method}.client_id"));
        }

        return true;
    }

    /**
     * A mobilapp natív közösségi belépése (POST /api/v1/auth/social/{provider})
     * más kliens-azonosítókat használ, mint a webes OAuth-kör, ezért külön
     * feltétel: Google - van legalább egy elfogadott (iOS/Android/web) kliens-
     * azonosító; Facebook - app-azonosító és -titok (a token ellenőrzéséhez);
     * Apple - az iOS Bundle ID és az aláíró kulcs (a kód beváltásához).
     * A többi módnál (jelszó, belépő link, SMS) ugyanaz, mint az isEnabled().
     */
    public static function isEnabledForApp(string $method): bool
    {
        if (! in_array($method, self::SOCIAL_PROVIDERS, true)) {
            return self::isEnabled($method);
        }

        if (! config("login.methods.{$method}", false)) {
            return false;
        }

        return match ($method) {
            'google' => self::googleAudiences() !== [],
            'facebook' => filled(config('services.facebook.client_id')) && filled(config('services.facebook.client_secret')),
            'apple' => self::appleBundleIds() !== [] && self::appleSigningConfigured(),
        };
    }

    /**
     * Az elfogadott Google OAuth kliens-azonosítók (a natívak és a webes).
     *
     * @return list<string>
     */
    public static function googleAudiences(): array
    {
        return array_values(array_unique(array_filter(
            [...(array) config('services.google.mobile_client_ids', []), (string) config('services.google.client_id')],
            filled(...),
        )));
    }

    /**
     * @return list<string>
     */
    public static function appleBundleIds(): array
    {
        return array_values(array_filter((array) config('services.apple.bundle_ids', []), filled(...)));
    }

    /**
     * Megvan-e minden adat az Apple kliens-titkot adó JWT aláírásához.
     */
    public static function appleSigningConfigured(): bool
    {
        return filled(config('services.apple.team_id'))
            && filled(config('services.apple.key_id'))
            && (filled(config('services.apple.private_key')) || filled(config('services.apple.private_key_path')));
    }

    /**
     * @return list<string>
     */
    public static function enabledSocialProviders(): array
    {
        return array_values(array_filter(self::SOCIAL_PROVIDERS, self::isEnabled(...)));
    }

    public static function hasSocial(): bool
    {
        return self::enabledSocialProviders() !== [];
    }
}
