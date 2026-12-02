<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Naponta: a config('auth.verification.delete_unverified_after_days') napnál
 * régebben regisztrált, de soha nem aktivált fiókokat törli, ugyanúgy, mint
 * a user saját fióktörlése (App\Services\AccountDeletionService: anonimizálás
 * + soft delete), így az e-mail-cím és a telefonszám újra szabad.
 *
 * Egy idegen e-mail-címre létrehozott fiók így legfeljebb ennyi ideig
 * foglalja le a címet a valódi tulajdonosa elől (lásd App\Services\
 * UnverifiedAccountClaimService). Az adminokat (role != Regular) kihagyja: az
 * admin szerepkör beállítása aktiválja is a fiókot (lásd SetRoleCommand).
 */
class DeleteUnverifiedAccountsCommand extends Command
{
    protected $signature = 'users:delete-unverified';

    protected $description = 'Törli a config(auth.verification.delete_unverified_after_days) napnál régebben regisztrált, soha nem aktivált fiókokat.';

    public function handle(AccountDeletionService $accountDeletionService): int
    {
        $cutoff = now()->subDays((int) config('auth.verification.delete_unverified_after_days'));
        $deleted = 0;
        $failed = 0;

        // lazyById(): a törölt (soft-deleted) sorok kiesnek a lekérdezésből,
        // egy offset-alapú darabolás ezért sorokat ugrana át.
        $users = User::query()
            ->whereNull('email_verified_at')
            ->where('role', Role::Regular)
            ->where('created_at', '<', $cutoff)
            ->lazyById();

        foreach ($users as $user) {
            // A lekérdezés óta aktiválhatta magát.
            if ($user->refresh()->hasVerifiedEmail()) {
                continue;
            }

            try {
                $accountDeletionService->deleteAccount($user);
                $deleted++;
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }

        $this->info("Törölt aktiválatlan fiók: {$deleted}, sikertelen: {$failed}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
