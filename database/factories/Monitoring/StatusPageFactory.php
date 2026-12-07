<?php

namespace Database\Factories\Monitoring;

use App\Domain\Monitoring\Models\StatusPage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StatusPage>
 */
class StatusPageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'slug' => fake()->unique()->slug(2),
            'title' => fake()->company().' státusz',
            'is_public' => true,
            'password_hash' => null,
        ];
    }

    public function passwordProtected(string $password = 'secret-password'): static
    {
        return $this->state(fn (): array => ['password_hash' => $password]);
    }
}
