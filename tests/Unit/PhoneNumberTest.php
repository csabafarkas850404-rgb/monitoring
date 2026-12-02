<?php

namespace Tests\Unit;

use App\Support\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Lásd App\Support\PhoneNumber: az SMS-es belépés telefonszám-kezelése.
 */
class PhoneNumberTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string}>
     */
    public static function validMobileNumbers(): array
    {
        return [
            'national with trunk prefix' => ['06 30 123 4567', 'HU', '+36301234567'],
            'national with separators' => ['(06) 30/123-4567', 'HU', '+36301234567'],
            'international plus' => ['+36 30 123 4567', 'HU', '+36301234567'],
            'international 00 prefix' => ['0036301234567', 'HU', '+36301234567'],
            'international overrides region' => ['+36 30 123 4567', 'DE', '+36301234567'],
            'lowercase region' => ['06301234567', 'hu', '+36301234567'],
            'surrounding whitespace' => ['  +36301234567 ', 'HU', '+36301234567'],
            'austrian mobile' => ['0664 1234567', 'AT', '+436641234567'],
            'fixed-line-or-mobile region (US)' => ['(650) 253-0000', 'US', '+16502530000'],
        ];
    }

    #[DataProvider('validMobileNumbers')]
    public function test_normalize_returns_e164_for_valid_mobile_numbers(string $input, string $region, string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($input, $region));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidNumbers(): array
    {
        return [
            'empty' => ['', 'HU'],
            'letters' => ['nem szám', 'HU'],
            'too short' => ['06 30 12', 'HU'],
            'too long' => ['+36 30 123 4567 8901', 'HU'],
            'hungarian landline' => ['+36 1 234 5678', 'HU'],
            'national number in the wrong region' => ['06 30 123 4567', 'DE'],
            'unknown region without country code' => ['06 30 123 4567', 'ZZ'],
            'toll-free number' => ['+36 80 123 456', 'HU'],
            'bare plus' => ['+', 'HU'],
        ];
    }

    #[DataProvider('invalidNumbers')]
    public function test_normalize_returns_null_for_invalid_or_non_mobile_numbers(string $input, string $region): void
    {
        $this->assertNull(PhoneNumber::normalize($input, $region));
    }

    public function test_an_international_number_works_even_with_an_unknown_default_region(): void
    {
        $this->assertSame('+36301234567', PhoneNumber::normalize('+36301234567', 'ZZ'));
    }

    public function test_the_fallback_is_used_when_the_number_is_not_valid_in_the_preferred_region(): void
    {
        // Egy ausztriai látogató magyar számot "06 30 ..." formában ad meg.
        $this->assertSame('+36301234567', PhoneNumber::normalizeWithFallback('06 30 123 4567', 'AT', ['HU']));
    }

    public function test_the_preferred_region_wins_when_the_number_is_valid_there_too(): void
    {
        // Az osztrák 0664 szám a magyar olvasatban nem érvényes mobil, így az AT marad.
        $this->assertSame('+436641234567', PhoneNumber::normalizeWithFallback('0664 1234567', 'AT', ['HU']));
        // Fordítva a preferált régió (HU) nem ad találatot, de az AT fallback igen.
        $this->assertSame('+436641234567', PhoneNumber::normalizeWithFallback('0664 1234567', 'HU', ['AT']));
    }

    public function test_the_fallback_returns_null_when_no_region_accepts_the_number(): void
    {
        $this->assertNull(PhoneNumber::normalizeWithFallback('123', 'AT', ['HU', 'DE']));
        $this->assertNull(PhoneNumber::normalizeWithFallback('06 30 123 4567', 'AT', []));
    }

    public function test_the_fallback_does_not_override_an_international_number(): void
    {
        $this->assertSame('+36301234567', PhoneNumber::normalizeWithFallback('+36 30 123 4567', 'DE', ['AT']));
    }

    public function test_region_returns_the_country_of_an_e164_number_or_null(): void
    {
        $this->assertSame('HU', PhoneNumber::region('+36301234567'));
        $this->assertSame('AT', PhoneNumber::region('+436641234567'));
        $this->assertNull(PhoneNumber::region('nem szám'));
        $this->assertNull(PhoneNumber::region('06301234567'));
    }

    public function test_the_hash_is_a_stable_keyed_hmac_that_does_not_reveal_the_number(): void
    {
        $hash = PhoneNumber::hash('+36301234567');

        $this->assertSame($hash, PhoneNumber::hash('+36301234567'));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $hash);
        $this->assertNotSame($hash, PhoneNumber::hash('+36301234568'));
        $this->assertSame(hash_hmac('sha256', '+36301234567', (string) config('app.key')), $hash);

        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);

        $this->assertNotSame($hash, PhoneNumber::hash('+36301234567'));
    }

    public function test_mask_shows_only_the_country_code_and_the_last_three_digits(): void
    {
        $this->assertSame('+36 ••• ••• 567', PhoneNumber::mask('+36301234567'));
        $this->assertSame('+43 ••• ••• 567', PhoneNumber::mask('+436641234567'));
        $this->assertStringNotContainsString('3012', PhoneNumber::mask('+36301234567'));
    }

    public function test_mask_of_an_unparseable_value_still_hides_everything_but_the_last_three_characters(): void
    {
        $this->assertSame('••• 567', PhoneNumber::mask('06301234567'));
    }
}
