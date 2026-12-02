<?php

namespace App\Support;

/**
 * A kézi helyzet-választó városlistája (database/data/cities.php, a
 * LocationsBuildCityList parancs generálja a GeoNames adataiból) - a
 * Platinum csomaggal a user egy listás város koordinátáját állíthatja be
 * a saját helyzetének (lásd App\Services\UserLocationService::
 * setManualLocation()).
 *
 * Szándékosan nem config-fájl: a config minden kérésnél betöltődik (és a
 * config:cache-be is bekerülne), ez a több ezer elemes lista csak a
 * választónál és a beállításnál kell. A PHP-fájlt az OPcache tartja.
 */
class Cities
{
    /**
     * @var array<string, list<array{0: int, 1: string, 2: float, 3: float}>>|null
     */
    private static ?array $list = null;

    /**
     * @var array<int, array{id: int, name: string, country: string, latitude: float, longitude: float}>|null
     */
    private static ?array $byId = null;

    public static function dataPath(): string
    {
        return database_path('data/cities.php');
    }

    /**
     * Egy ország városai név szerint rendezve.
     *
     * @return list<array{id: int, name: string}>
     */
    public static function forCountry(string $countryCode): array
    {
        return array_map(
            fn (array $city) => ['id' => $city[0], 'name' => $city[1]],
            self::list()[$countryCode] ?? [],
        );
    }

    /**
     * @return array{id: int, name: string, country: string, latitude: float, longitude: float}|null
     */
    public static function find(int $id): ?array
    {
        if (self::$byId === null) {
            self::$byId = [];
            foreach (self::list() as $country => $cities) {
                foreach ($cities as [$cityId, $name, $latitude, $longitude]) {
                    self::$byId[$cityId] = [
                        'id' => $cityId,
                        'name' => $name,
                        'country' => $country,
                        'latitude' => $latitude,
                        'longitude' => $longitude,
                    ];
                }
            }
        }

        return self::$byId[$id] ?? null;
    }

    /**
     * @return array<string, list<array{0: int, 1: string, 2: float, 3: float}>>
     */
    private static function list(): array
    {
        return self::$list ??= require self::dataPath();
    }
}
