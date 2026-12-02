<?php

namespace App\Support;

/**
 * A mobilappok verzió-kezelésének segédje - lásd config/mobile.php és az
 * App\Http\Middleware\EnforceMinimumAppVersion.
 */
final class MobileApp
{
    public const array PLATFORMS = ['ios', 'android'];

    /**
     * Semver: major.minor.patch, opcionális -előverzió és +build rész.
     */
    private const string SEMVER_PATTERN = '/^(\d+\.\d+\.\d+)(-[0-9A-Za-z.-]+)?(\+[0-9A-Za-z.-]+)?$/';

    public static function isPlatform(?string $platform): bool
    {
        return is_string($platform) && in_array($platform, self::PLATFORMS, true);
    }

    public static function isValidVersion(?string $version): bool
    {
        return is_string($version) && preg_match(self::SEMVER_PATTERN, $version) === 1;
    }

    /**
     * Kisebb-e az $version a $minimum-nál (semver szerint: az előverzió kisebb
     * a kiadásnál, a +build rész nem számít). Érvénytelen bemenetnél false.
     */
    public static function isOlderThan(string $version, string $minimum): bool
    {
        if (! self::isValidVersion($version) || ! self::isValidVersion($minimum)) {
            return false;
        }

        return version_compare(self::withoutBuildMetadata($version), self::withoutBuildMetadata($minimum), '<');
    }

    public static function minimumVersion(string $platform): ?string
    {
        return self::setting($platform, 'minimum_version');
    }

    public static function latestVersion(string $platform): ?string
    {
        return self::setting($platform, 'latest_version');
    }

    public static function storeUrl(string $platform): ?string
    {
        return self::setting($platform, 'store_url');
    }

    private static function setting(string $platform, string $key): ?string
    {
        $value = config("mobile.platforms.{$platform}.{$key}");

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function withoutBuildMetadata(string $version): string
    {
        return explode('+', $version, 2)[0];
    }
}
