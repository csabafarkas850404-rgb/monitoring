<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorReporterRouteNamesTest extends TestCase
{
    /**
     * Az admin route-ok hibaoldalán elég a technikai route név, a
     * fejlesztői (boost/dusk) route-ok élesben nem is léteznek.
     *
     * @var list<string>
     */
    private const EXCLUDED_PREFIXES = ['admin.', 'legal-compliance.admin::', 'boost.', 'dusk.'];

    public function test_every_user_facing_route_has_a_page_name_in_every_locale(): void
    {
        $routeNames = collect(Route::getRoutes()->getRoutes())
            ->map->getName()
            ->filter()
            ->reject(fn (string $routeName): bool => str_starts_with($routeName, 'generated::'))
            ->reject(fn (string $routeName): bool => collect(self::EXCLUDED_PREFIXES)->contains(fn (string $prefix): bool => str_starts_with($routeName, $prefix)));

        foreach (config('language-selector.locales') as $locale) {
            $translated = trans('error-reporter.route_names', [], $locale);
            $missing = $routeNames->reject(fn (string $routeName): bool => array_key_exists($routeName, $translated))->values()->all();

            $this->assertSame([], $missing, "Hiányzó oldalnév ({$locale}) - lásd lang/{$locale}/route_names.php");
        }
    }
}
