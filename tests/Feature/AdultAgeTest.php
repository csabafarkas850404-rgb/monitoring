<?php

namespace Tests\Feature;

use App\Rules\AdultBirthdate;
use App\Services\AdultAgeService;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class AdultAgeTest extends TestCase
{
    public function test_it_resolves_the_age_of_majority_per_country_and_subdivision(): void
    {
        $ages = app(AdultAgeService::class);

        $this->assertSame(18, $ages->minimumAge('HU'));
        $this->assertSame(18, $ages->minimumAge('hu'));
        $this->assertSame(21, $ages->minimumAge('WS'));
        $this->assertSame(18, $ages->minimumAge('JP'), 'A táblázatban nem szereplő ország az alapértéket kapja.');

        $this->assertSame(21, $ages->minimumAge('US', 'MS'));
        $this->assertSame(19, $ages->minimumAge('US', 'AL'));
        $this->assertSame(18, $ages->minimumAge('US', 'NY'));
        $this->assertSame(19, $ages->minimumAge('CA', 'BC'));
        $this->assertSame(18, $ages->minimumAge('CA', 'ON'));
    }

    public function test_an_unknown_subdivision_uses_the_strictest_age_unless_turned_off(): void
    {
        $ages = app(AdultAgeService::class);

        $this->assertSame(21, $ages->minimumAge('US'));
        $this->assertSame(19, $ages->minimumAge('CA'));

        config()->set('adult-age.strictest_when_subdivision_unknown', false);

        $this->assertSame(18, $ages->minimumAge('US'));
    }

    public function test_the_subdivision_header_only_counts_for_the_requests_own_country(): void
    {
        request()->headers->set('X-Country-Code', 'US');
        request()->headers->set('X-Region-Code', 'NY');

        $ages = app(AdultAgeService::class);

        $this->assertSame(18, $ages->minimumAgeForRequest('US'));
        $this->assertSame(19, $ages->minimumAgeForRequest('CA'), 'Más országot választva az állam ismeretlen.');
    }

    public function test_the_rule_rejects_a_birthdate_below_the_countrys_age_with_its_age_in_the_message(): void
    {
        $nineteenYearsOld = now()->subYears(19)->toDateString();

        $validator = Validator::make(['birthdate' => $nineteenYearsOld], ['birthdate' => [new AdultBirthdate('US')]]);
        $this->assertTrue($validator->fails());
        $this->assertSame(__('auth.minimum_age', ['years' => 21]), $validator->errors()->first('birthdate'));

        $this->assertTrue(Validator::make(['birthdate' => $nineteenYearsOld], ['birthdate' => [new AdultBirthdate('HU')]])->passes());
        $this->assertTrue(Validator::make(['birthdate' => now()->subYears(18)->toDateString()], ['birthdate' => [new AdultBirthdate('HU')]])->passes());
        $this->assertTrue(Validator::make(['birthdate' => now()->subYears(18)->addDay()->toDateString()], ['birthdate' => [new AdultBirthdate('HU')]])->fails());
    }
}
