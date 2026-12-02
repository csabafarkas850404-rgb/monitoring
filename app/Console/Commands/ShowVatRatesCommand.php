<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Csak-olvasó áttekintő parancs a config('invoicing.vat_rates') tábláról -
 * ugyanaz a "mutasd meg, mi van beállítva" igény, mint a stripe:sync-plan-
 * prices parancsnál a csomag-áraknál, csak itt nincs mit "szinkronizálni"
 * (a VAT-táblát nem egy külső API-ból töltjük fel, lásd a config docblockja
 * a karbantartási indoklásért) - ez a parancs a kézzel karbantartott
 * config-tábla gyors validálására/áttekintésére való, mielőtt élesben
 * hagyatkoznánk rá (lásd App\Services\VatRateResolver).
 */
class ShowVatRatesCommand extends Command
{
    protected $signature = 'invoicing:vat-rates';

    protected $description = 'Megmutatja a config(\'invoicing.vat_rates\') országonkénti ÁFA-táblát, és jelzi, ha egy kulcs a Billingo API-nak nem megfelelő formátumú.';

    public function handle(): int
    {
        $defaultRate = (string) config('invoicing.default_vat_rate');
        $rates = config('invoicing.vat_rates', []);

        if ($rates === []) {
            $this->warn('A config(\'invoicing.vat_rates\') üres - minden vevő a default_vat_rate-et kapja, függetlenül az országától.');
        }

        $this->table(
            ['Ország', 'ÁFA-kulcs', 'Érvényes-e a Billingónak'],
            collect($rates)
                ->sortKeys()
                ->map(fn (string $rate, string $country) => [
                    $country,
                    $rate,
                    $this->isBillingoCompatible($rate) ? 'igen' : 'NEM - kézi ellenőrzés szükséges',
                ])
                ->all()
        );

        $this->newLine();
        $this->info("Alapértelmezett kulcs (nincs országhoz kötött bejegyzés, vagy a vevőnek nincs kitöltött számlázási címe): {$defaultRate}");

        if (config('services.stripe.automatic_tax_enabled')) {
            $this->comment('A Stripe Tax (automatic_tax) be van kapcsolva - amíg az ténylegesen ki tudja számolni a kulcsot egy adott fizetésnél, EZ a tábla csak a fallback esetekben (pl. Stripe Tax hibás/hiányos válasza) érvényesül. Lásd App\\Services\\VatRateResolver.');
        } else {
            $this->comment('A Stripe Tax (automatic_tax) ki van kapcsolva - MINDEN fizetésnél ez a tábla (a vevő számlázási címének országa alapján) dönti el a felszámított ÁFA-kulcsot.');
        }

        return self::SUCCESS;
    }

    /**
     * Ugyanaz a szabály, mint amit a Billingo API Vat enumja elfogad - lásd
     * App\Services\VatRateResolver::fromStripeAmounts()
     * docblockja: 0-27 közötti EGÉSZ százalék (a két EU-s tört
     * speciálkódot itt szándékosan nem soroljuk fel, azok a Billingo SDK
     * saját, névvel azonosított enumértékei, nem egy "X%" string).
     */
    private function isBillingoCompatible(string $rate): bool
    {
        if (! str_ends_with($rate, '%')) {
            return false;
        }

        $value = rtrim($rate, '%');

        if (! ctype_digit($value)) {
            return false;
        }

        return (int) $value >= 0 && (int) $value <= 27;
    }
}
