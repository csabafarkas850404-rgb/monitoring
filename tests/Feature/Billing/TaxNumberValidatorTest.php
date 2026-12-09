<?php

namespace Tests\Feature\Billing;

use App\Services\TaxNumberValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TaxNumberValidatorTest extends TestCase
{
    private function validator(): TaxNumberValidator
    {
        return new TaxNumberValidator;
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function normalizations(): array
    {
        return [
            'hungarian with dashes' => ['HU', '10537914-4-44', '10537914-4-44'],
            'hungarian digits only' => ['HU', '10537914444', '10537914-4-44'],
            'hungarian with spaces' => ['HU', ' 10537914 4 44 ', '10537914-4-44'],
            'german without prefix' => ['DE', '123 456 789', 'DE123456789'],
            'german lowercase with prefix' => ['DE', 'de123456789', 'DE123456789'],
            'greek uses the EL prefix' => ['GR', '123456789', 'EL123456789'],
            'dutch with dots' => ['NL', '1234.56.789.B01', 'NL123456789B01'],
            'us ein digits' => ['US', '123456789', '12-3456789'],
            'au abn with spaces' => ['AU', '51 824 753 556', '51824753556'],
            'unknown country is only trimmed' => ['BR', ' 12.345.678/0001-95 ', '12.345.678/0001-95'],
        ];
    }

    #[DataProvider('normalizations')]
    public function test_it_normalizes_per_country(string $country, string $raw, string $expected): void
    {
        $this->assertSame($expected, $this->validator()->normalize($country, $raw));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function validity(): array
    {
        return [
            'otp bank' => ['HU', '10537914-4-44', true],
            'magyar telekom' => ['HU', '10773381-2-44', true],
            'wrong check digit' => ['HU', '10537915-4-44', false],
            'vat code 6 does not exist' => ['HU', '10537914-6-44', false],
            'hungarian wrong shape' => ['HU', '1053791-4-44', false],
            'german vat' => ['DE', 'DE123456789', true],
            'german vat too short' => ['DE', 'DE12345678', false],
            'german vat missing the prefix' => ['DE', '123456789', false],
            'austrian vat' => ['AT', 'ATU12345678', true],
            'french vat with letters' => ['FR', 'FRAB123456789', true],
            'dutch vat' => ['NL', 'NL123456789B01', true],
            'dutch vat without the B part' => ['NL', 'NL123456789', false],
            'greek vat' => ['GR', 'EL123456789', true],
            'us ein' => ['US', '12-3456789', true],
            'us ein without the dash' => ['US', '123456789', false],
            'ato example abn' => ['AU', '51824753556', true],
            'abn with a wrong checksum' => ['AU', '51824753557', false],
            'unchecked country accepts anything' => ['BR', 'whatever', true],
        ];
    }

    #[DataProvider('validity')]
    public function test_it_validates_the_normalized_identifier(string $country, string $number, bool $valid): void
    {
        $this->assertSame($valid, $this->validator()->isValid($country, $number));
    }

    public function test_it_maps_countries_to_stripe_tax_id_types_and_vies_prefixes(): void
    {
        $validator = $this->validator();

        $this->assertSame('hu_tin', $validator->stripeType('HU'));
        $this->assertSame('eu_vat', $validator->stripeType('DE'));
        $this->assertSame('eu_vat', $validator->stripeType('GR'));
        $this->assertSame('us_ein', $validator->stripeType('US'));
        $this->assertSame('au_abn', $validator->stripeType('AU'));
        $this->assertNull($validator->stripeType('BR'));
        $this->assertSame(['EL', '123456789'], $validator->splitEuVat('GR', 'EL123456789'));
        $this->assertTrue($validator->isChecked('FR'));
        $this->assertFalse($validator->isChecked('BR'));
        $this->assertFalse($validator->isEu('US'));
    }
}
