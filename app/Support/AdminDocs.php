<?php

namespace App\Support;

/**
 * Az admin oldalak részletes leírásának (üzleti + programozói leírás,
 * figyelmeztetések) megkeresése - lásd config/admin-docs.php: a
 * 'nav_group' => 'features' oldalak 'routes' mintái mondják meg, melyik admin
 * route melyik leíráshoz tartozik. Ezt használja az
 * resources/views/components/admin-guide.blade.php (minden admin oldalon, a
 * breadcrumb alatt, összecsukható kártyaként).
 */
class AdminDocs
{
    /**
     * A route névhez tartozó leírás-oldal slugja (config('admin-docs.pages')
     * kulcsa), vagy null, ha ehhez a route-hoz nincs leírás (pl. maga a
     * dokumentáció). Több illeszkedő minta közül a leghosszabb nyer, így egy
     * általánosabb minta (pl. 'admin.error-reporter.*') nem nyeli el a
     * specifikusabbat (pl. 'admin.logged-events.*').
     */
    public static function pageForRoute(?string $routeName): ?string
    {
        if ($routeName === null) {
            return null;
        }

        $best = null;
        $bestLength = -1;

        foreach (config('admin-docs.pages') as $slug => $page) {
            foreach ($page['routes'] ?? [] as $pattern) {
                if (fnmatch($pattern, $routeName) && strlen($pattern) > $bestLength) {
                    $best = $slug;
                    $bestLength = strlen($pattern);
                }
            }
        }

        return $best;
    }
}
