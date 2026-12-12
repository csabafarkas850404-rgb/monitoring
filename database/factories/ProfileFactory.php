<?php

namespace Database\Factories;

use App\Enums\CompanySize;
use App\Enums\ProfileUseCase;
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
            'avatar_path' => null,
        ];
    }

    /**
     * Minden opcionális mezőjében kitöltött profil.
     */
    public function filled(): static
    {
        return $this->state(fn (): array => [
            'website' => 'https://'.fake()->domainName(),
            'company_size' => CompanySize::Small,
            'job_title' => fake()->jobTitle(),
            'use_case' => ProfileUseCase::ClientWebsites,
            'timezone' => 'Europe/Budapest',
        ]);
    }
}
