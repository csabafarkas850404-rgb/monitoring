<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Dev/teszt-környezetben minden usernek (a UserFactory alapértelmezett
 * jelszavával frissen létrehozottaknak és a korábban más jelszóval
 * seedelteknek is) egységesen ugyanaz a jelszava legyen - Teszt01!, mint a
 * fix dev-usernél (lásd TestUserSeeder) - hogy bármelyik teszt-fiókkal be
 * lehessen lépni ugyanazzal a jelszóval.
 *
 * Példányon keresztüli update() (nem tömeges query builder ->update()) kell,
 * hogy a User::booted() saved() hookja (cache-auth-user/user_name_cache
 * invalidálás) minden usernél lefusson - lásd UserSafetyService ugyanezt a
 * mintát.
 */
class EnsureDefaultPasswordSeeder extends Seeder
{
    public function run(): void
    {
        $hashed = Hash::make('Teszt01!');

        User::each(fn (User $user) => $user->update(['password' => $hashed]));
    }
}
