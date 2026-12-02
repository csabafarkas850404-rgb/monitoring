<?php

namespace Database\Seeders;

use App\Exceptions\MatchAlreadyExistsException;
use App\Models\User;
use App\Services\MatchesService;
use Illuminate\Database\Seeder;

/**
 * Helyi dev-teszteléshez: létrehoz 20 új usert (teljes profillal), és
 * ezek közül 10-et matchel a fix dev-user (csaba@oninflo.hu, lásd
 * TestUserSeeder) fiókjával. A matchek a MatchesService::createMatch()
 * hívásán keresztül jönnek létre, hogy a DynamoDB-be pontosan olyan
 * (bidirekcionális) rekordok kerüljenek, mint éles matchelésnél.
 */
class DevMatchDemoSeeder extends Seeder
{
    public function run(MatchesService $matchesService): void
    {
        $me = User::where('email', 'csaba@oninflo.hu')->firstOrFail();

        $users = User::factory()->count(20)->create();

        $users->take(10)->each(function (User $user) use ($matchesService, $me) {
            try {
                $matchesService->createMatch($me->id, $user->id);
            } catch (MatchAlreadyExistsException) {
                // Már matchelve vannak (pl. ismételt seeder-futás) - no-op.
            }
        });
    }
}
