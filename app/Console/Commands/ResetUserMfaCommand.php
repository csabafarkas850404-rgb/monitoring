<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\MfaService;
use Illuminate\Console\Command;

/**
 * Vészhelyzeti visszaállítás, ha egy admin elvesztette a Google
 * Authenticatorát (pl. új telefon), és email mód sincs engedélyezve - a
 * következő belépéskor újra beállíthatja. Lásd config/mfa.php.
 */
class ResetUserMfaCommand extends Command
{
    protected $signature = 'mfa:reset {email : A user email címe}';

    protected $description = 'Törli egy user Google Authenticator (TOTP) beállítását, hogy újra beállíthassa.';

    public function handle(MfaService $mfa): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('Nincs ilyen email című user.');

            return self::FAILURE;
        }

        $mfa->disableTotp($user);
        $this->info("{$user->email} Google Authenticator beállítása törölve.");

        return self::SUCCESS;
    }
}
