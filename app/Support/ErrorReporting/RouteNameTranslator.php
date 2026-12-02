<?php

namespace App\Support\ErrorReporting;

/**
 * A `route_names` fordítási táblát (lásd resources/lang/en/messages.php)
 * korábban minden hívóhely (error-page.blade.php, user/index.blade.php,
 * user/show.blade.php) saját maga kereste ki `Lang::has('...route_names.'.$routeName)`
 * + `trans(...)` párossal. A Laravel trans()/Lang::has() a kulcsot pontokon
 * ('.') keresztül BEÁGYAZOTT tömbként értelmezi - egy ponttal tagolt route
 * névhez (pl. 'profile.edit', vagy egy vendor-névtér-prefixes 'legal-
 * compliance::region.check') tartozó, ténylegesen LAPOS tömbkulcsot ezért
 * SOSEM találta meg (route_names['profile']['edit'] útvonalon kereste
 * route_names['profile.edit'] helyett) - a végfelhasználó ilyenkor a nyers,
 * fordítatlan, technikai route nevet látta a hibaoldalon, mert a match()
 * default ágában simán visszaadtuk a $routeName-et.
 */
final class RouteNameTranslator
{
    public static function translate(?string $routeName): string
    {
        if ($routeName === null) {
            return trans('error-reporter.unknown_route');
        }

        $routeNames = trans('error-reporter.route_names');

        return is_array($routeNames) && array_key_exists($routeName, $routeNames)
            ? $routeNames[$routeName]
            : $routeName;
    }
}
