<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Egyszeri, kézi bootstrapping parancs az első superadmin felvételéhez (és
 * bármely user role-jának CLI-ről történő átállításához) - a users.role
 * oszlop szándékosan nincs tömegesen kitölthető (lásd App\Models\User),
 * élesben: egy ECS RunTask-kal, ugyanúgy, mint a DynamoDB tábla-létrehozó
 * parancsoknál (lásd booker-infra/README.md).
 */
class SetRoleCommand extends Command
{
    protected $signature = 'admin:set-role {email : A felhasználó email címe} {role : 0=Regular, 1=Superadmin, 2=UserAdmin, 3=BillingAdmin}';

    protected $description = 'Egy user role-jának beállítása (email alapján).';

    public function handle(): int
    {
        $email = $this->argument('email');
        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error("Nincs ilyen email című user: {$email}");

            return self::FAILURE;
        }

        $role = Role::tryFrom((int) $this->argument('role'));

        if (! $role) {
            $this->error('Érvénytelen role - használható értékek: 0=Regular, 1=Superadmin, 2=UserAdmin, 3=BillingAdmin.');

            return self::FAILURE;
        }

        if ($user->role === $role) {
            $this->comment("{$email} role-ja már {$role->name}.");

            return self::SUCCESS;
        }

        // Direkt property-írás + save(), NEM update() - a role szándékosan
        // nincs a User Fillable attribútumában (lásd ott), egy
        // update(['role' => ...]) csendben no-op lenne rá.
        $user->role = $role;

        // Az aktiválás kötelező (lásd EnsureEmailIsVerified): egy aktiválatlan
        // admin kizárná magát. A parancs futtatója megbízható, ezért a címet
        // is megerősítettre állítja.
        $activated = $role !== Role::Regular && ! $user->hasVerifiedEmail();
        if ($activated) {
            $user->email_verified_at = now();
        }

        $user->save();
        $this->info("{$email} role-ja mostantól {$role->name}.");

        if ($activated) {
            $this->comment('Az e-mail-cím megerősítettre állítva (aktiválás kötelező, admin nem maradhat aktiválatlan).');
        }

        return self::SUCCESS;
    }
}
