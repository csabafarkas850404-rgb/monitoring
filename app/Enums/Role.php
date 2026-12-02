<?php

namespace App\Enums;

/**
 * A users.role oszlop értékei - a régi boolean is_admin utódja (a users
 * tábla create-migrációja már a `role` oszloppal hozza létre).
 * Regisztrációkor mindenki Regular-t kap (a role szándékosan nincs a User
 * Fillable attribútumában, lásd ott), csak explicit admin-művelettel
 * (AdminUserController::updateRole(), php artisan admin:set-role)
 * állítható át.
 */
enum Role: int
{
    case Regular = 0;
    case Superadmin = 1;
    case UserAdmin = 2;
    case BillingAdmin = 3;

    public function label(): string
    {
        return match ($this) {
            self::Regular => __('admin.roles.regular'),
            self::Superadmin => __('admin.roles.superadmin'),
            self::UserAdmin => __('admin.roles.useradmin'),
            self::BillingAdmin => __('admin.roles.billing_admin'),
        };
    }

    /**
     * Superadmin mindig mindent elér (lásd App\Http\Middleware\
     * EnsureUserIsAdmin, ami erre a case-re szűkíti a "sima" admin
     * route-okat) - minden más role-nál a config('admin-roles.permissions')
     * dönt, hogy egy adott admin-funkcióhoz (kulcs, pl. "users"/"billing")
     * hozzáfér-e. Ugyanezt a metódust használja a middleware (App\Http\
     * Middleware\EnsureUserHasAdminPermission) ÉS a nav-menü szűrése
     * (resources/views/partials/admin-nav.blade.php), hogy a
     * jogosultsági logika egy helyen legyen.
     */
    public function canAccessAdminPermission(string $key): bool
    {
        return $this === self::Superadmin
            || in_array($this, config("admin-roles.permissions.{$key}", []), true);
    }

    /**
     * Mely szerepkörű fiókot kezelhet (átjelentkezhet bele, törölheti, a
     * szerepkörét módosíthatja) a $this szerepkörű admin: a Superadmin
     * mindenkit, a többi admin kizárólag Regular (és a szerepkör-váltásnál
     * a UserAdmin is) fiókot - különben egy UserAdmin Superadminná
     * léptethetné elő magát, vagy átvehetne/törölhetne egy Superadmint.
     */
    public function canManageAccountOf(self $target): bool
    {
        return $this === self::Superadmin || $target === self::Regular;
    }

    /**
     * Mely szerepkörökre állíthatja át valaki szerepkörét a $this szerepkörű
     * admin. A UserAdmin legfeljebb a saját szintjéig (Regular/UserAdmin)
     * delegálhat: a Superadmin és a BillingAdmin (pénzügyi műveletek)
     * kiosztása Superadmin-jogosultság.
     *
     * @return list<self>
     */
    public function assignableRoles(): array
    {
        return match ($this) {
            self::Superadmin => self::cases(),
            self::UserAdmin => [self::Regular, self::UserAdmin],
            default => [],
        };
    }

    /**
     * Egy már admin szerepkörű (nem Regular) fiók szerepkörét csak
     * Superadmin vagy - a saját szintjén belül - UserAdmin módosíthatja.
     */
    public function canChangeRoleOf(self $target): bool
    {
        return $this === self::Superadmin
            || ($this === self::UserAdmin && in_array($target, [self::Regular, self::UserAdmin], true));
    }
}
