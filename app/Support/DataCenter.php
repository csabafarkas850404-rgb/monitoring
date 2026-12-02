<?php

namespace App\Support;

/**
 * Jogi régiókód (users.default_region_code, legal_regions) -> datacenter
 * feloldás. A két fogalom különbözik: a jogi régió (pl. "UK") nem feltétlenül
 * saját datacenter. Mindenhol, ahol egy jogi régiókódból datacenter-kulcs lesz
 * (DynamoDB "messages" kapcsolat, same-region/cross-region döntés), ezt a
 * feloldót kell használni - lásd config/region-guard.php
 * "data_center_by_legal_region".
 *
 * Single-region telepítésben (APP_REGION üres) a feloldás no-op: a kód
 * változatlanul jön vissza, és minden kapcsolat a helyi marad.
 */
class DataCenter
{
    /**
     * A jogi régió otthoni datacentere. Null: üres kód, vagy nincs
     * térkép-bejegyzés és nincs primary régió sem (ilyenkor a helyi
     * datacenter dolgozik).
     */
    public static function forLegalRegion(?string $legalRegionCode): ?string
    {
        if (! $legalRegionCode) {
            return null;
        }

        if (! config('region-guard.region')) {
            return $legalRegionCode;
        }

        return config("region-guard.data_center_by_legal_region.{$legalRegionCode}")
            ?: (config('region-guard.primary_region') ?: null);
    }

    /**
     * Ugyanabban a datacenterben élő jogi régiók-e (a cross-region dual-write
     * csak ha ez hamis).
     */
    public static function isSameForLegalRegions(?string $legalRegionA, ?string $legalRegionB): bool
    {
        return self::forLegalRegion($legalRegionA) === self::forLegalRegion($legalRegionB);
    }

    /**
     * Ez a deployment az elsődleges datacenter-e. Igaz, ha nincs APP_REGION
     * (single-region), nincs kijelölt primary, vagy a kettő megegyezik.
     */
    public static function isPrimary(): bool
    {
        $region = config('region-guard.region');
        $primary = config('region-guard.primary_region');

        return ! $region || ! $primary || $region === $primary;
    }
}
