<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\LegalCountry;
use App\Models\User;
use App\Services\LegalComplianceService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class TestUserSeeder extends Seeder
{
    /**
     * A regisztrációt (RegisterController::create()) hagyjuk itt is
     * kihagyni nem lehet: a checkpoint() nézet feltétel nélkül olvassa a
     * getPublishedDocuments($countryCode) 'route' kulcsát, ami csak akkor
     * kerül bele, ha van országkód - enélkül a user az első admin/compliance
     * védett oldalon "Undefined array key route" hibába futott volna
     * (lásd LegalComplianceService::getPublishedDocuments()).
     */
    public function run(LegalComplianceService $legalCompliance): void
    {
        $countryCode = 'HU';
        $regionCode = LegalCountry::getRegionsForCountries()[$countryCode] ?? null;
        $published = $legalCompliance->getPublishedDocuments($countryCode);

        $acceptedCompliance = [];
        if (isset($published['privacy_policy'])) {
            $acceptedCompliance['privacy_policy'] = $published['privacy_policy']['version'];
        }
        if (isset($published['terms'][$regionCode])) {
            $acceptedCompliance['terms'] = [$regionCode => $published['terms'][$regionCode]['version']];
        }
        if (isset($published['marketing_consent'])) {
            $acceptedCompliance['marketing_consent'] = $published['marketing_consent']['version'];
        }

        $user = User::updateOrCreate(
            ['email' => 'csaba@oninflo.hu'],
            [
                'name' => 'Teszt01',
                'email_verified_at' => now(),
                'password' => Hash::make('Teszt01!'),
                'default_country_code' => $countryCode,
                'default_region_code' => $regionCode,
                'temp_region_code' => $regionCode,
                'accepted_compliance' => $acceptedCompliance,
            ]
        );

        $user->profile()->updateOrCreate([], [
            'birthdate' => now()->subYears(25)->format('Y-m-d'),
        ]);

        // Helyi fejlesztéshez: alapértelmezett Superadmin (admin felület, /admin/docs). A belépés után
        // az admin MFA-t kér (e-mailes kód, helyben a log/mailpit). Éles környezetben nem fut: ott az
        // INITIAL_ADMIN_EMAIL-ből a create_initial_admin_user migráció hozza létre az admint.
        $admin = User::updateOrCreate(
            ['email' => 'admin@monitoring.test'],
            [
                'name' => 'Admin',
                'email_verified_at' => now(),
                'password' => Hash::make('Admin01!'),
                'default_country_code' => $countryCode,
                'default_region_code' => $regionCode,
                'temp_region_code' => $regionCode,
                'accepted_compliance' => $acceptedCompliance,
            ]
        );
        $admin->forceFill(['role' => Role::Superadmin])->save();

        $admin->profile()->updateOrCreate([], [
            'birthdate' => now()->subYears(30)->format('Y-m-d'),
        ]);
    }
}
