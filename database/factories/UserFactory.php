<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\LegalCountry;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Alapértelmezetten minden factory-val létrehozott user egy kész
     * (App\Models\Profile::isComplete()) profillal jön létre - enélkül
     * App\Http\Middleware\EnsureProfileIsComplete minden tesztben, ami egy
     * sima factory-userrel egy védett oldalra navigál, a profil-oldalra
     * irányítaná a usert. Lásd withoutProfile() azoknak a teszteknek, amik
     * kifejezetten a hiányos-profil ágat fedik le.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user) {
            // Az adatbázis-alapértékű (és a nem megadott nullable) oszlopok a frissen
            // beszúrt modellen hiányoznak - a szigorú Eloquent (hiányzó attribútum
            // tiltása) miatt ugyanolyan teljes modell kell, mint amit egy lekérdezés ad.
            $user->refresh();

            if (! $user->profile()->exists()) {
                Profile::factory()->for($user)->create();
            }
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Jelszó nélküli fiók - így jön létre a social, a belépő linkes és a
     * telefonos regisztráció (lásd CreatesRegisteredUser).
     */
    public function withoutPassword(): static
    {
        return $this->state(fn (array $attributes) => [
            'password' => null,
        ]);
    }

    /**
     * A configure()-ban automatikusan hozzáadott profilt törli - azoknak a
     * teszteknek, amik kifejezetten azt az állapotot fedik le, amikor a
     * usernek MÉG nincs kitöltve a profilja.
     */
    public function withoutProfile(): static
    {
        return $this->afterCreating(function (User $user) {
            $user->profile()->delete();
        });
    }

    /**
     * role=Superadmin - App\Http\Middleware\EnsureUserIsAdmin teszteléséhez
     * (a legtöbb admin/* route, ami superadmin-only maradt).
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => Role::Superadmin,
        ]);
    }

    /**
     * role=UserAdmin - App\Http\Middleware\EnsureUserHasAdminPermission
     * teszteléséhez (admin.permission:users, kizárólag admin/users).
     */
    public function useradmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => Role::UserAdmin,
        ]);
    }

    /**
     * role=BillingAdmin - App\Http\Middleware\EnsureUserHasAdminPermission
     * teszteléséhez (admin.permission:billing, kizárólag admin/refunds és
     * admin/reconciliation).
     */
    public function billingAdmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => Role::BillingAdmin,
        ]);
    }

    /**
     * A globális App\Http\Middleware\EnsureLegalCompliance-t nem kiváltó
     * user - lásd ott a docblockot. Azoknak a teszteknek kell, amik a
     * legal_countries/legal_documents táblát MÁS okból seedelik (pl. egy
     * form country_code validációjához, lásd
     * Tests\Feature\Billing\BillingControllerTest), és emiatt egy sima,
     * region/accepted_compliance nélküli factory-user a middleware-t
     * (akaratlanul) "élesítené" a védett route-okon.
     */
    public function compliant(?string $countryCode = null): static
    {
        return $this->state(function (array $attributes) use ($countryCode) {
            $countryCode ??= config('legal-compliance.test_country_code', 'HU');
            $region = LegalCountry::getRegionsForCountries()[$countryCode] ?? null;

            return [
                'default_region_code' => $region,
                'temp_region_code' => $region,
                'accepted_compliance' => ['privacy_policy' => 1, 'terms' => [$region => 1]],
            ];
        });
    }
}
