<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * A ténylegesen felszámítandó ÁFA-kulcs kiválasztása - lásd
 * config('invoicing.vat_rates') docblockja a prioritási sorrendért (Stripe
 * automatic_tax > országonkénti config-tábla > default_vat_rate).
 *
 * Külön service, NEM a App\Jobs\CreatePendingInvoiceJob-ba/App\Services\
 * InvoiceService-be ágyazva, hogy a döntési logika önmagában (a Stripe
 * webhook payload-tól és a BillingAccount modelltől függetlenül)
 * tesztelhető legyen.
 */
class VatRateResolver
{
    /**
     * A fromStripeAmounts() eredménye, ha a Stripe nem számolt adót.
     */
    private const ZERO_RATE = '0%';

    /**
     * @param  ?string  $stripeComputedRate  A Stripe automatic_tax által
     *                                       ténylegesen kiszámolt, Billingo-kompatibilis
     *                                       kulcs (lásd fromStripeAmounts()) -
     *                                       null, ha nincs
     *                                       (automatic_tax kikapcsolva, vagy a
     *                                       Billingo Vat enumja nem ismeri).
     * @param  bool  $reverseCharge  A vevő EU-s adóalany cég megerősített közösségi adószámmal
     *                               (BillingAccount::isReverseCharge()).
     * @param  ?string  $countryCode  A vevő számlázási címének ISO
     *                                országkódja (BillingAccount::
     *                                billing_address->countryCode) - null,
     *                                ha még nincs kitöltött számlázási cím.
     */
    public function resolve(?string $stripeComputedRate, ?string $countryCode, bool $reverseCharge = false): string
    {
        // EU-s adóalany (VIES-sel megerősített közösségi adószámú) cég: fordított adózás, a teljesítési hely a vevő
        // országa, magyar ÁFA nem kerül a számlára. Csak akkor, ha a Stripe sem szedett be adót (a Stripe Tax a
        // Customer tax ID-ja alapján maga is fordított adózást alkalmaz): ha mégis beszedett (pl. a Stripe
        // elutasította az adóazonosítót), a számla az ténylegesen beszedett kulcsot követi, különben a számla és a
        // kifizetett összeg eltérne.
        if ($reverseCharge) {
            if ($stripeComputedRate === null || $stripeComputedRate === self::ZERO_RATE) {
                return (string) config('invoicing.reverse_charge_vat_code');
            }

            Log::warning('Fordított adózású vevőnél a Stripe mégis adót szedett be - a számla a beszedett kulcsot követi.', [
                'country_code' => $countryCode,
                'stripe_rate' => $stripeComputedRate,
            ]);
        }

        // EU-n kívüli vevőnél a Stripe által számolt kulcs helyi adó (US
        // sales tax, AU GST, CA GST/HST), nem magyar áfa - korábban ez, vagy
        // annak hiányában a 27%-os alapérték került a magyar számlára.
        if ($countryCode !== null && ! $this->isEuMemberState($countryCode)) {
            return (string) config('invoicing.outside_eu_vat_code');
        }

        // EU-s (és magyar) magánszemélynek nyújtott elektronikus szolgáltatásnak
        // nincs 0%-os kulcsa: ha a Stripe mégis 0 adót számolt, azt nem szedte
        // be (pl. nincs az országra adó-regisztráció a Stripe-ban) - korábban
        // ilyenkor 0% került a magyar számlára és a NAV-hoz.
        if ($stripeComputedRate === self::ZERO_RATE) {
            Log::warning('A Stripe Tax EU-s vevőnél 0 adót számolt (valószínűleg hiányzik az adó-regisztráció a Stripe-ban) - a számla az ország config-kulcsát kapja.', [
                'country_code' => $countryCode,
            ]);
        } elseif ($stripeComputedRate !== null) {
            return $stripeComputedRate;
        }

        if ($countryCode !== null) {
            $configuredRate = config('invoicing.vat_rates.'.strtoupper($countryCode));

            if (is_string($configuredRate)) {
                return $configuredRate;
            }
        }

        return (string) config('invoicing.default_vat_rate');
    }

    private function isEuMemberState(string $countryCode): bool
    {
        return in_array(strtoupper($countryCode), config('invoicing.eu_member_states', []), true);
    }

    /**
     * A Stripe automatic_tax által ténylegesen kiszámolt összegekből (az
     * adó NÉLKÜLI összeg + az adó) egy Billingo-kompatibilis áfakulcs-string
     * (pl. "19%") - vagy null, ha nincs elég adat, VAGY a kiszámolt kulcsot
     * a Billingo API Vat enumja nem ismeri.
     *
     * A hívó az adó nélküli összeget adja át (Checkout Session:
     * amount_total - total_details.amount_tax; Invoice:
     * total_excluding_tax), NEM a Stripe "subtotal"-ját: a bruttó (adót
     * tartalmazó) árnál az adót is tartalmazza, és a kedvezmény előtti
     * összeg - korábban ezzel osztva pl. 25%-os bruttó árnál 20% jött ki, és
     * az elfogadott, hamis kulcs került a számlára.
     *
     * A Billingo SDK Vat modellje (vendor/deviddev/billingo-api-v3-php-sdk)
     * KIZÁRÓLAG 0-27 közötti EGÉSZ százalékokat (plusz néhány speciális tört
     * értéket) fogad el - egy tört kulcsot (pl. 25,5%) nem kerekítünk egy
     * létező, de hamis kódra, hanem null-t adunk, és a resolve() az ország
     * config-táblájára, végül a config('invoicing.default_vat_rate')-ra esik
     * vissza. Az EU-n kívüli vevőt a resolve() ettől függetlenül a
     * tárgyi hatályon kívüli kódra teszi.
     */
    public function fromStripeAmounts(?int $netAmount, ?int $tax): ?string
    {
        if ($netAmount === null || $netAmount <= 0 || $tax === null || $tax < 0) {
            return null;
        }

        $percentage = $tax / $netAmount * 100;

        // Egy tört kulcs (pl. 25,5%) kerekítve egy LÉTEZŐ, de HAMIS
        // Billingo-kódot adna vissza - ezért itt a KEREKÍTÉS ELŐTTI értéket ellenőrizzük: csak
        // akkor fogadjuk el, ha a Stripe által számolt kulcs ténylegesen
        // egész szám (0.01 tolerancia a lebegőpontos kerekítési hibákra).
        if (abs($percentage - round($percentage)) > 0.01) {
            Log::warning('A Stripe által számolt adókulcs nem egész szám - a Billingo API csak egész %-os kulcsokat ismer, a számla az ország config-kulcsára esik vissza.', [
                'net_amount' => $netAmount,
                'tax' => $tax,
                'computed_percentage' => $percentage,
            ]);

            return null;
        }

        $percentage = (int) round($percentage);

        if ($percentage < 0 || $percentage > 27) {
            Log::warning('A Stripe által számolt adókulcs a Billingo API által kezelt tartományon (0-27%) kívül esik - a számla a config alapértelmezett kulcsára esik vissza.', [
                'net_amount' => $netAmount,
                'tax' => $tax,
                'computed_percentage' => $percentage,
            ]);

            return null;
        }

        return $percentage.'%';
    }
}
