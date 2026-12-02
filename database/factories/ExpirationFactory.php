<?php

namespace Database\Factories;

use App\Enums\ExpirationCategory;
use App\Models\Expiration;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expiration>
 */
class ExpirationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'category' => fake()->randomElement(ExpirationCategory::cases()),
            'expires_on' => now()->addDays(fake()->numberBetween(30, 365))->toDateString(),
            'notes' => null,
        ];
    }

    public function expiringInDays(int $days): static
    {
        return $this->state(fn (): array => ['expires_on' => now()->addDays($days)->toDateString()]);
    }
}
