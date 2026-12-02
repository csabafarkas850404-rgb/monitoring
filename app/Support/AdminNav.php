<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;

/**
 * config/admin-nav.php kiértékelése - lásd ott a fájl tetején lévő
 * dokumentációt az egyetlen-forrás indoklásról. Ezt használja a
 * resources/views/components/admin-breadcrumb.blade.php (h1 + breadcrumb
 * MINDEN admin oldalon) és a resources/views/admin/group/show.blade.php
 * (egy csoport csempéi).
 */
class AdminNav
{
    /**
     * @return array<string, array{label: string, desc: string, icon: string, color: int, items: list<array<string, mixed>>}>
     */
    public static function groups(): array
    {
        $groups = config('admin-nav', []);

        // A teszt-szimulátorok (social login, Stripe) élesben 404-et adnak
        // (lásd AdminTestSocialLoginController), a menüből ezért ott el is
        // tűnnek, nehogy halott linkek maradjanak.
        if (app()->isProduction()) {
            unset($groups['test']);
        }

        // 'only_env': az item csak az adott APP_ENV-ben létezik (pl. a
        // lokális reset csak 'local'-ban) - máshol a route 404-et ad.
        foreach ($groups as $key => $group) {
            $groups[$key]['items'] = array_values(array_filter(
                $group['items'],
                fn (array $item) => ! isset($item['only_env']) || app()->environment($item['only_env'])
            ));
        }

        return $groups;
    }

    public static function userCanAccessGate(?User $user, string $gate): bool
    {
        if (! $user) {
            return false;
        }

        if ($gate === 'superadmin') {
            return $user->role === Role::Superadmin;
        }

        if (str_starts_with($gate, 'permission:')) {
            $key = substr($gate, strlen('permission:'));

            return (bool) $user->role?->canAccessAdminPermission($key);
        }

        return false;
    }

    /**
     * Egy csoport azon itemjei, amikhez a usernek ténylegesen hozzáférése
     * van - a group-oldal (AdminGroupController::show()) ezzel dönti el,
     * mit mutasson, és hogy egyáltalán van-e mit mutatnia (üres lista ->
     * 403, lásd ott).
     *
     * @return list<array<string, mixed>>
     */
    public static function visibleItems(?User $user, string $groupKey): array
    {
        $group = self::groups()[$groupKey] ?? null;

        if (! $group) {
            return [];
        }

        return array_values(array_filter(
            $group['items'],
            fn (array $item) => self::userCanAccessGate($user, $item['gate'])
        ));
    }

    /**
     * Az összes csoport, de csak azok az itemek, amikhez a usernek
     * hozzáférése van - egy csoport, aminek 0 elérhető itemje maradna, ki
     * is esik teljesen (lásd resources/views/admin/dashboard.blade.php - egy user
     * nem lát üres csoport-csempét).
     *
     * @return array<string, array{label: string, desc: string, icon: string, color: int, items: list<array<string, mixed>>}>
     */
    public static function visibleGroups(?User $user): array
    {
        $result = [];

        foreach (self::groups() as $groupKey => $group) {
            $items = self::visibleItems($user, $groupKey);

            if ($items !== []) {
                $result[$groupKey] = [...$group, 'items' => $items];
            }
        }

        return $result;
    }

    /**
     * A JELENLEGI HTTP-kérés route-ja alapján megkeresi, melyik
     * csoport/item-hez tartozik az oldal - lásd
     * resources/views/components/admin-breadcrumb.blade.php. A dashboard
     * route-ra (admin.dashboard) és bármi nem-admin oldalra null-t ad
     * vissza (egyik sincs itemként felvéve a configban), ilyenkor a
     * breadcrumb komponens nem renderel semmit.
     *
     * @return array{group_key: string, group: array<string, mixed>, item: array<string, mixed>}|null
     */
    public static function currentBreadcrumb(): ?array
    {
        // A layout MINDEN oldalon (kétszer: <title> és breadcrumb) hívja -
        // nem-admin oldalon a menüpontok végigpróbálása felesleges, minden
        // admin-nav item admin/ URI alatt van.
        if (! request()->is('admin', 'admin/*')) {
            return null;
        }

        $routeName = request()->route()?->getName();

        if (! $routeName) {
            return null;
        }

        foreach (self::groups() as $groupKey => $group) {
            foreach ($group['items'] as $item) {
                if (request()->routeIs($item['route_pattern'])) {
                    return ['group_key' => $groupKey, 'group' => $group, 'item' => $item];
                }
            }
        }

        return null;
    }

    /**
     * A JELENLEGI oldal admin-nav.php-beli label-kulcsa (még nem fordítva),
     * amit a breadcrumb komponens h1-je is használ - lásd
     * currentBreadcrumb() (konkrét item) és
     * resources/views/components/admin-breadcrumb.blade.php $groupOnPage
     * ága (csoport-oldal, pl. admin.group.show). A layout <title> blokkja
     * (resources/views/layouts/app.blade.php) ezzel tartja szinkronban a
     * böngésző-tab címét a bal admin menüvel/h1-gyel, ha az oldal nem adott
     * át kifejezetten $title-t.
     */
    public static function currentPageTitleKey(): ?string
    {
        $breadcrumb = self::currentBreadcrumb();

        if ($breadcrumb) {
            return $breadcrumb['item']['label'];
        }

        if (request()->routeIs('admin.group.show')) {
            return self::groups()[request()->route('group')]['label'] ?? null;
        }

        return null;
    }
}
