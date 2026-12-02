<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * A teszt-userek számát legalább TARGET_COUNT-ra egészíti ki - idempotens
 * (a hiányzó darabszámot nézi minden futáskor), így a DatabaseSeeder
 * bármikor biztonságosan újra meghívható anélkül, hogy a user-számot minden
 * egyes futtatáskor tovább növelné.
 */
class EnsureUserPoolSeeder extends Seeder
{
    private const int TARGET_COUNT = 100;

    public function run(): void
    {
        $missing = self::TARGET_COUNT - User::count();

        if ($missing > 0) {
            User::factory()->count($missing)->create();
        }
    }
}
