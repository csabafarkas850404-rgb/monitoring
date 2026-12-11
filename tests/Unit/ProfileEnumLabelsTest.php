<?php

namespace Tests\Unit;

use App\Enums\CompanySize;
use App\Enums\ProfileUseCase;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

/**
 * A profil enumjainak (cégméret, felhasználási cél) címkéje mind a hat nyelven létezik: a nyers fordítási kulcs
 * ne jelenjen meg a profil űrlapon.
 */
class ProfileEnumLabelsTest extends TestCase
{
    public function test_every_case_has_a_translated_label_in_every_language(): void
    {
        foreach (['hu', 'en', 'de', 'fr', 'es', 'ar'] as $locale) {
            App::setLocale($locale);

            foreach ([...CompanySize::cases(), ...ProfileUseCase::cases()] as $case) {
                $label = $case->label();

                $this->assertNotSame('', $label, "{$locale}: {$case->name}");
                $this->assertStringNotContainsString('profile.', $label, "{$locale}: {$case->name} fordítása hiányzik");
            }
        }
    }

    public function test_the_case_values_are_the_stored_identifiers(): void
    {
        $this->assertSame(['1', '2_10', '11_50', '51_200', '201_plus'], array_map(fn (CompanySize $size) => $size->value, CompanySize::cases()));
        $this->assertSame(['own_websites', 'client_websites', 'saas_product', 'ecommerce', 'other'], array_map(fn (ProfileUseCase $case) => $case->value, ProfileUseCase::cases()));
    }
}
