<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Enums\IllustratedAvatar;
use App\Enums\LookingFor;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Profile>
 */
class ProfileFactory extends Factory
{
    protected $model = Profile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'gender' => fake()->randomElement(Gender::cases()),
            // "Both" a biztonságos alapértelmezett - így a meglévő tesztek
            // (amik nem foglalkoznak kifejezetten a preferencia-szűréssel)
            // nem válnak véletlenszerűen flaky-vé a kölcsönös
            // DiscoverController::list() szűrés miatt.
            'looking_for' => LookingFor::Both,
            'birthdate' => fake()->dateTimeBetween('-60 years', '-'.User::MINIMUM_AGE_YEARS.' years')->format('Y-m-d'),
            // Kötelező onboarding-lépés (Profile::hasAvatar()): enélkül az
            // EnsureProfileIsComplete minden tesztben az onboardingra
            // irányítana. Lásd az withoutAvatar() state-et.
            'avatar_path' => null,
            'illustrated_avatar_key' => IllustratedAvatar::Male1,
        ];
    }

    /**
     * Kész személyes adatok, de még nincs profilkép - az onboarding 2.
     * lépését fedő tesztekhez.
     */
    public function withoutAvatar(): static
    {
        return $this->state(fn (array $attributes) => [
            'avatar_path' => null,
            'illustrated_avatar_key' => null,
        ]);
    }
}
