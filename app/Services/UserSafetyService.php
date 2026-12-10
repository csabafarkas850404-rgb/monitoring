<?php

namespace App\Services;

use App\Enums\ReportStatus;
use App\Models\User;
use App\Models\UserReport;

/**
 * A moderáció felfüggesztés/korlátozás része: a felfüggesztés (és a feloldása a fellebbezés
 * jóváhagyásakor) és a "pending review" korlátozás. A user-user letiltás és a felhasználói
 * bejelentés (a monitoring-termékben nincs user-user interakció) megszűnt: bejelentést ma már csak
 * az admin (lásd AdminReportController::suspendSignalMatch()) és a rendszer hoz létre.
 */
class UserSafetyService
{
    public function __construct(
        private readonly AbuseSignalService $abuseSignalService,
        private readonly SuspensionBillingService $suspensionBilling,
    ) {}

    /**
     * "Pending review" korlátozás (restricted_at). Idempotens: már korlátozott vagy felfüggesztett userre
     * nem csinál semmit.
     */
    public function restrict(int $userId): void
    {
        $user = User::findOrFail($userId);

        if ($user->restricted_at || $user->suspended_at) {
            return;
        }

        $user->forceFill(['restricted_at' => now()])->save();
    }

    /**
     * Igaz, ha a megadott userek BÁRMELYIKE korlátozás alatt áll - egyetlen
     * friss lekérdezéssel. Szándékosan nem a cache-elt userből
     * (User::findCached()): jogosultsági döntés, lásd ott.
     */
    public function isAnyRestricted(int ...$userIds): bool
    {
        return User::whereKey($userIds)->whereNotNull('restricted_at')->exists();
    }

    /**
     * Ha egy jelentést elutasítanak (nincs szabályszegés - lásd
     * AdminReportController::dismiss()), a korlátozást csak akkor oldjuk
     * fel, ha a jelentett user ellen NINCS más, még elbírálatlan jelentés -
     * ha van, azt előbb meg kell nézni, mielőtt visszakapná a normál
     * hozzáférést.
     */
    public function liftRestrictionIfNoPendingReports(int $userId): void
    {
        $hasPendingReports = UserReport::where('reported_user_id', $userId)
            ->whereIn('status', [ReportStatus::Pending->value, ReportStatus::Reviewed->value])
            ->exists();

        if (! $hasPendingReports) {
            // Szándékosan PÉLDÁNYON keresztüli forceFill()+save() (nem
            // User::whereKey($userId)->update([...]) query builder hívás) -
            // az utóbbi NEM váltja ki a User::booted() saved() eseményét,
            // tehát a cache-auth-user cache-bejegyzés (és a user_name_cache)
            // stale maradna, amíg a TTL le nem jár. forceFill() kell (nem
            // update()/fill()), mert a restricted_at szándékosan nincs a
            // User $fillable listáján (lásd restrict()/suspend() ugyanezt
            // a mintát).
            User::whereKey($userId)->first()?->forceFill(['restricted_at' => null])->save();
        }
    }

    /**
     * Admin döntés utáni teljes fiók-zárolás (lásd
     * App\Http\Middleware\EnsureAccountNotSuspended) - a restrict()-tel
     * ellentétben minden authentikált oldalról kizár. A restricted_at-et
     * törli (a suspension felülírja a "pending review" állapotot).
     */
    public function suspend(UserReport $report, string $reason): void
    {
        $report->reportedUser->forceFill([
            'restricted_at' => null,
            'suspended_at' => now(),
            'suspension_reason' => $reason,
            'suspended_by_report_id' => $report->id,
        ])->save();

        // A felfüggesztett user törlés + újraregisztráció útján ne kerülhesse
        // meg a tiltást - lásd AbuseSignalService.
        $this->abuseSignalService->blockOnSuspension($report->reportedUser);

        // Felfüggesztés alatt nem terheljük a usert (lásd SuspensionBillingService).
        $this->suspensionBilling->pauseBilling($report->reportedUser);
    }

    /**
     * Fellebbezés jóváhagyásakor hívandó - visszaállítja a normál
     * hozzáférést.
     */
    public function unsuspend(int $userId): void
    {
        // Lásd liftRestrictionIfNoPendingReports() docblockja - PÉLDÁNYON
        // keresztüli forceFill()+save() kell (nem update()/fill(), mert
        // ezek a mezők szándékosan nincsenek a User $fillable listáján),
        // hogy a User::booted() cache-invalidáló hookja lefusson. Enélkül a
        // felfüggesztést (suspended_at) az EnsureAccountNotSuspended
        // middleware a cache-elt (még felfüggesztett) állapot alapján akár
        // 24 óráig tovább érvényesítené egy már ténylegesen feloldott usernél.
        $user = User::whereKey($userId)->first();

        $user?->forceFill([
            'suspended_at' => null,
            'suspension_reason' => null,
            'suspended_by_report_id' => null,
        ])->save();

        if ($user) {
            $this->abuseSignalService->unblockOnUnsuspension($user);
            $this->suspensionBilling->resumeBilling($user);
        }
    }
}
