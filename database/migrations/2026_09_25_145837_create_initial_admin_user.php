<?php

use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Adat-migráció: az első éles kirakáskor (a deploy `migrate --force`
 * lépése) létrehozza a kezdő Superadmin usert (config('auth.initial_admin')),
 * hogy az első belépés után az admin felületen fel lehessen venni a jogi
 * régiókat/országokat és dokumentumokat. Migrációként garantáltan egyszer fut
 * le; ha az email már létezik (pl. valaki előbb regisztrált vele), csak a
 * szerepkörét emeli Superadminra. Az új admin alapértelmezett országa HU.
 *
 * A 'testing' környezetben kimarad, hogy a tesztek üres users táblával
 * induljanak.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        $admin = config('auth.initial_admin');
        if (blank($admin['email'])) {
            return;
        }

        $existing = DB::table('users')->where('email', $admin['email'])->first();

        if ($existing) {
            DB::table('users')->where('id', $existing->id)->update(['role' => Role::Superadmin->value]);

            return;
        }

        DB::table('users')->insert([
            'name' => $admin['name'],
            'email' => $admin['email'],
            'password' => filled($admin['password']) ? Hash::make($admin['password']) : null,
            'email_verified_at' => now(),
            'role' => Role::Superadmin->value,
            'locale' => 'hu',
            'default_country_code' => 'HU',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Szándékosan nem töröl: egy visszagörgetés nem veheti el az admin
     * hozzáférést (és a hozzá tartozó adatokat).
     */
    public function down(): void {}
};
