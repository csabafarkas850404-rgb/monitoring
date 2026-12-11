<?php

namespace App\Services;

use App\Enums\BillingCustomerType;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A profil adatainak mentése - a webes ProfileController és a mobil API
 * (Api\ProfileController) közös logikája. A validáció a hívó request-osztályáé.
 */
class ProfileService
{
    /**
     * A profilsor mezői, amelyeket a $validated-ből (ha szerepelnek benne) mentünk.
     *
     * @var list<string>
     */
    private const array PROFILE_FIELDS = ['account_type', 'company_name', 'website', 'company_size', 'job_title', 'use_case', 'timezone'];

    /**
     * Magánszemélynél nullázott, cégspecifikus mezők.
     *
     * @var list<string>
     */
    private const array COMPANY_ONLY_FIELDS = ['company_name', 'company_size', 'job_title'];

    /**
     * A /profile mentése: név, havi riport kapcsoló és a profilmezők. Csak a $validated-ben szereplő
     * kulcsok módosulnak (az API csak a nevet küldi). Magánszemélyre váltáskor a cégspecifikus mezők
     * (cégnév, cégméret, beosztás) nullázódnak.
     *
     * @param  array{name?: string, account_type?: string, company_name?: ?string, website?: ?string, company_size?: ?string, job_title?: ?string, use_case?: ?string, timezone?: ?string, monthly_report_enabled?: bool|string}  $validated
     */
    public function update(User $user, Profile $profile, array $validated): Profile
    {
        // Egy tranzakcióban: a név mentése és a profil mentése ne válhasson szét.
        DB::transaction(function () use ($user, $profile, $validated): void {
            if (isset($validated['name'])) {
                $user->update(['name' => $validated['name']]);
            }

            if (isset($validated['monthly_report_enabled'])) {
                $user->update(['monthly_report_enabled' => (bool) $validated['monthly_report_enabled']]);
            }

            foreach (self::PROFILE_FIELDS as $field) {
                if (array_key_exists($field, $validated)) {
                    $profile->setAttribute($field, $validated[$field]);
                }
            }

            if ($profile->account_type === BillingCustomerType::Individual) {
                foreach (self::COMPANY_ONLY_FIELDS as $field) {
                    $profile->setAttribute($field, null);
                }
            }

            // Nem hozunk létre üres profilsort, ha semmi sem változott (pl. az API-n
            // csak a nevet módosítja egy még profil nélküli user).
            if ($profile->isDirty(self::PROFILE_FIELDS)) {
                $profile->user_id = $user->id;
                $profile->save();
            }
        });

        return $profile;
    }
}
