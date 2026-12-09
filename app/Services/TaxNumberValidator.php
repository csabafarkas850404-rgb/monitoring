<?php

namespace App\Services;

/**
 * Cégek adóazonosítójának normalizálása és formai ellenőrzése országonként: magyar adószám (ellenőrző
 * számjeggyel), EU-s közösségi adószám (tagállami minták), amerikai EIN és ausztrál ABN (ellenőrző
 * összeggel). A formai ellenőrzés nem helyettesíti a VIES élő ellenőrzését (lásd ViesVatNumberVerifier).
 * A többi országnál az azonosító szabad szöveg, nem ellenőrizzük.
 */
class TaxNumberValidator
{
    /** A VIES előtag országkódonként (a görög az "EL", nem "GR"); a többi tagállam saját kódja. */
    private const array VIES_PREFIX_EXCEPTIONS = ['GR' => 'EL'];

    /**
     * Tagállami közösségi adószám minták (az országelőtag nélkül); a magyar itt is szerepel, de belföldön az
     * adószámot használjuk. Forrás: a VIES által közölt formátumok.
     */
    private const array EU_PATTERNS = [
        'AT' => '/^U\d{8}$/', 'BE' => '/^[01]\d{9}$/', 'BG' => '/^\d{9,10}$/', 'HR' => '/^\d{11}$/',
        'CY' => '/^\d{8}[A-Z]$/', 'CZ' => '/^\d{8,10}$/', 'DK' => '/^\d{8}$/', 'EE' => '/^\d{9}$/',
        'FI' => '/^\d{8}$/', 'FR' => '/^[A-Z0-9]{2}\d{9}$/', 'DE' => '/^\d{9}$/', 'EL' => '/^\d{9}$/',
        'HU' => '/^\d{8}$/', 'IE' => '/^(\d[A-Z0-9+*]\d{5}[A-Z]{1,2}|\d{7}[A-Z]{1,2})$/', 'IT' => '/^\d{11}$/',
        'LV' => '/^\d{11}$/', 'LT' => '/^(\d{9}|\d{12})$/', 'LU' => '/^\d{8}$/', 'MT' => '/^\d{8}$/',
        'NL' => '/^\d{9}B\d{2}$/', 'PL' => '/^\d{10}$/', 'PT' => '/^\d{9}$/', 'RO' => '/^\d{2,10}$/',
        'SK' => '/^\d{10}$/', 'SI' => '/^\d{8}$/', 'ES' => '/^[A-Z0-9]\d{7}[A-Z0-9]$/', 'SE' => '/^\d{12}$/',
    ];

    public function isEu(string $country): bool
    {
        return array_key_exists($this->viesPrefix($country), self::EU_PATTERNS);
    }

    /**
     * Az azonosító nyers beírásából a mentett (normalizált) alak. Ismeretlen országnál csak a szóközöket vágja le.
     */
    public function normalize(string $country, string $raw): string
    {
        $country = strtoupper($country);
        $clean = strtoupper(trim($raw));

        if ($country === 'HU') {
            $digits = preg_replace('/\D/', '', $clean) ?? '';

            return strlen($digits) === 11 ? substr($digits, 0, 8).'-'.$digits[8].'-'.substr($digits, 9) : $clean;
        }

        if ($country === 'US') {
            $digits = preg_replace('/\D/', '', $clean) ?? '';

            return strlen($digits) === 9 ? substr($digits, 0, 2).'-'.substr($digits, 2) : $clean;
        }

        if ($country === 'AU') {
            return preg_replace('/\s+/', '', $clean) ?? $clean;
        }

        if ($this->isEu($country)) {
            $compact = preg_replace('/[\s.\-]/', '', $clean) ?? $clean;
            $prefix = $this->viesPrefix($country);

            return str_starts_with($compact, $prefix) ? $compact : $prefix.$compact;
        }

        return $clean;
    }

    /**
     * A normalizált azonosító formailag érvényes-e. Az ellenőrzés nélküli országoknál (nincs szabályunk) mindig igen.
     */
    public function isValid(string $country, string $normalized): bool
    {
        $country = strtoupper($country);

        return match (true) {
            $country === 'HU' => $this->validHungarianTaxNumber($normalized),
            $country === 'US' => preg_match('/^\d{2}-\d{7}$/', $normalized) === 1,
            $country === 'AU' => $this->validAbn($normalized),
            $this->isEu($country) => $this->validEuVatNumber($country, $normalized),
            default => true,
        };
    }

    /**
     * Van-e az országhoz ellenőrzött adóazonosító-formátum (különben csak szabad szöveg).
     */
    public function isChecked(string $country): bool
    {
        return in_array(strtoupper($country), ['HU', 'US', 'AU'], true) || $this->isEu($country);
    }

    /**
     * A Stripe Customer tax ID típusa az országhoz (null: nincs).
     */
    public function stripeType(string $country): ?string
    {
        $country = strtoupper($country);

        return match (true) {
            $country === 'HU' => 'hu_tin',
            $country === 'US' => 'us_ein',
            $country === 'AU' => 'au_abn',
            $this->isEu($country) => 'eu_vat',
            default => null,
        };
    }

    /**
     * A VIES előtag és a szám szétválasztása a normalizált közösségi adószámból.
     *
     * @return array{0: string, 1: string}
     */
    public function splitEuVat(string $country, string $normalized): array
    {
        $prefix = $this->viesPrefix($country);

        return [$prefix, substr($normalized, strlen($prefix))];
    }

    private function viesPrefix(string $country): string
    {
        $country = strtoupper($country);

        return self::VIES_PREFIX_EXCEPTIONS[$country] ?? $country;
    }

    private function validEuVatNumber(string $country, string $normalized): bool
    {
        $prefix = $this->viesPrefix($country);

        if (! str_starts_with($normalized, $prefix)) {
            return false;
        }

        return preg_match(self::EU_PATTERNS[$prefix], substr($normalized, strlen($prefix))) === 1;
    }

    /**
     * Magyar adószám: NNNNNNNN-A-MM, a törzsszám 8. jegye ellenőrző számjegy (az első 7 jegy 9,7,3,1,9,7,3
     * súlyozott összegét 10-re egészíti ki), az ÁFA-kód 1-5.
     */
    private function validHungarianTaxNumber(string $number): bool
    {
        if (preg_match('/^(\d{7})(\d)-([1-5])-(\d{2})$/', $number, $m) !== 1) {
            return false;
        }

        $weights = [9, 7, 3, 1, 9, 7, 3];
        $sum = 0;

        foreach (str_split($m[1]) as $i => $digit) {
            $sum += (int) $digit * $weights[$i];
        }

        return (10 - $sum % 10) % 10 === (int) $m[2];
    }

    /**
     * Ausztrál ABN: 11 jegy; az első jegyből 1-et levonva a 10,1,3,5,...,19 súlyozott összeg osztható 89-cel.
     */
    private function validAbn(string $number): bool
    {
        if (preg_match('/^\d{11}$/', $number) !== 1) {
            return false;
        }

        $digits = array_map('intval', str_split($number));
        $digits[0] -= 1;
        $weights = [10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19];
        $sum = 0;

        foreach ($digits as $i => $digit) {
            $sum += $digit * $weights[$i];
        }

        return $sum % 89 === 0;
    }
}
