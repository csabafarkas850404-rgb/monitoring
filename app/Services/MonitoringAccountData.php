<?php

namespace App\Services;

use App\Models\AlertChannel;
use App\Models\MaintenanceWindow;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\MonitorGroup;
use App\Models\Referral;
use App\Models\ReferralCode;
use App\Models\ReportShare;
use App\Models\SignupAttribution;
use App\Models\StatusPage;
use App\Models\User;

/**
 * Egy felhasználó monitoring-adatainak törlése (fióktörlés, lásd AccountDeletionService) és exportja
 * (lásd AccountExportService). A fióktörlés a users sort anonimizálja, nem törli fizikailag, így az
 * adatbázis cascadeOnDelete kulcsai nem futnak le: ezeket itt kell kifejezetten eltávolítani, különben a
 * törölt fiók monitorjai tovább futnának, és riasztanának a csatornáira.
 */
class MonitoringAccountData
{
    /**
     * A monitoring-táblák sorai a usertől: a monitorok (a soft-delete-eltek is, végleg; a mérések,
     * az egyedi ellenőrzések (token is), incidensek, auditok, napi összesítések és a csatorna-/státuszoldal-kapcsolatok az adatbázis
     * cascade-jével), a karbantartási ablakok, a csoportok, a riasztási csatornák (titkosított címekkel és webhook-titkokkal), a
     * státuszoldalak, a megosztó linkek, a meghívó-kód és a forrás-mérés. A meghívások sora a számviteli
     * elszámolás miatt megmarad, de a meghívott IP-/eszköz-hash-e törlődik. A hívó tranzakciójában fut.
     */
    public function erase(int $userId): void
    {
        Monitor::withTrashed()->where('user_id', $userId)->forceDelete();
        MaintenanceWindow::query()->where('user_id', $userId)->delete();
        MaintenanceWindows::forget($userId);
        MonitorGroup::query()->where('user_id', $userId)->delete();
        AlertChannel::query()->where('user_id', $userId)->delete();
        StatusPage::query()->where('user_id', $userId)->delete();
        ReportShare::query()->where('user_id', $userId)->delete();
        ReferralCode::query()->where('user_id', $userId)->delete();
        SignupAttribution::query()->where('user_id', $userId)->delete();
        Referral::query()->where('referred_user_id', $userId)->update(['referred_ip_hash' => null, 'referred_device_hash' => null]);
    }

    /**
     * Az export monitoring-szakaszai (kulcs => adat). A titkos adatokat (csatorna-címek és webhook-titkok, státuszoldal
     * jelszava) nem tartalmazza, csak azt, hogy van-e.
     *
     * @param  callable(string): string  $field  a mezőnév-fordító (account-export.fields.*)
     * @return array<string, list<array<string, mixed>>>
     */
    public function exportSections(User $user, callable $field): array
    {
        return [
            $field('monitors') => Monitor::query()->with('group')->where('user_id', $user->id)->orderBy('id')->get()->map(fn (Monitor $monitor) => [
                $field('name') => $monitor->name,
                $field('type') => $monitor->type->value,
                $field('target') => $monitor->targetLabel(),
                $field('interval_seconds') => $monitor->check_interval_seconds,
                $field('paused') => $monitor->is_paused,
                $field('group') => $monitor->group?->name,
                $field('created_at') => $monitor->created_at?->toIso8601String(),
            ])->all(),
            // A tokent nem exportáljuk (titok), csak a beállításokat és az állapotot.
            $field('monitor_checks') => MonitorCheck::query()->with('monitor')->whereIn('monitor_id', Monitor::withTrashed()->where('user_id', $user->id)->select('id'))->orderBy('id')->get()->map(fn (MonitorCheck $check) => [
                $field('monitor') => $check->monitor?->name,
                $field('name') => $check->name,
                $field('path') => $check->path,
                $field('status') => $check->status->value,
                $field('created_at') => $check->created_at?->toIso8601String(),
            ])->all(),
            $field('maintenance_windows') => MaintenanceWindow::query()->with('monitor')->where('user_id', $user->id)->orderBy('id')->get()->map(fn (MaintenanceWindow $window) => [
                $field('monitor') => $window->monitor?->name,
                $field('title') => $window->title,
                $field('starts_at') => $window->starts_at->toIso8601String(),
                $field('ends_at') => $window->ends_at->toIso8601String(),
            ])->all(),
            $field('monitor_groups') => MonitorGroup::query()->where('user_id', $user->id)->orderBy('name')->get()->map(fn (MonitorGroup $group) => [
                $field('name') => $group->name,
                $field('created_at') => $group->created_at?->toIso8601String(),
            ])->all(),
            $field('alert_channels') => AlertChannel::query()->where('user_id', $user->id)->orderBy('id')->get()->map(fn (AlertChannel $channel) => [
                $field('name') => $channel->name,
                $field('type') => $channel->type->value,
                $field('verified') => $channel->is_verified,
                $field('created_at') => $channel->created_at?->toIso8601String(),
            ])->all(),
            $field('status_pages') => StatusPage::query()->where('user_id', $user->id)->orderBy('id')->get()->map(fn (StatusPage $page) => [
                $field('title') => $page->title,
                $field('slug') => $page->slug,
                $field('public') => $page->is_public,
                $field('password_protected') => $page->isPasswordProtected(),
                $field('created_at') => $page->created_at?->toIso8601String(),
            ])->all(),
            $field('report_shares') => ReportShare::query()->with('group')->where('user_id', $user->id)->orderBy('id')->get()->map(fn (ReportShare $share) => [
                $field('group') => $share->group?->name,
                $field('last_used_at') => $share->last_used_at?->toIso8601String(),
                $field('created_at') => $share->created_at?->toIso8601String(),
            ])->all(),
        ];
    }

    /**
     * Az admin "Törölt fiók ellenőrzése" oldalhoz: a monitoring-táblák sorainak száma (nullának kell lennie).
     *
     * @return array<string, int>
     */
    public function remainingCounts(int $userId): array
    {
        return [
            'monitors' => Monitor::withTrashed()->where('user_id', $userId)->count(),
            'monitor_checks' => MonitorCheck::query()->whereIn('monitor_id', Monitor::withTrashed()->where('user_id', $userId)->select('id'))->count(),
            'maintenance_windows' => MaintenanceWindow::query()->where('user_id', $userId)->count(),
            'monitor_groups' => MonitorGroup::query()->where('user_id', $userId)->count(),
            'alert_channels' => AlertChannel::query()->where('user_id', $userId)->count(),
            'status_pages' => StatusPage::query()->where('user_id', $userId)->count(),
            'report_shares' => ReportShare::query()->where('user_id', $userId)->count(),
            'referral_codes' => ReferralCode::query()->where('user_id', $userId)->count(),
            'signup_attributions' => SignupAttribution::query()->where('user_id', $userId)->count(),
        ];
    }
}
