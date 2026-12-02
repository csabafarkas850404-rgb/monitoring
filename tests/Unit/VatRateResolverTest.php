<?php

namespace Tests\Unit;

use App\Services\VatRateResolver;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class VatRateResolverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // A resolver figyelmeztetéseit a "db" log csatorna a logged_events táblába írná; ez a teszt nem
        // használ adatbázis-tranzakciót, így MySQL-en (CI) a sorok a többi teszt elé maradnának.
        Log::spy();

        config([
            'invoicing.vat_rates' => ['DE' => '19%'],
            'invoicing.default_vat_rate' => '27%',
            'invoicing.eu_member_states' => ['DE', 'FI', 'HU'],
            'invoicing.outside_eu_vat_code' => 'ÁTHK',
        ]);
    }

    public function test_it_prefers_the_stripe_computed_rate_over_everything_else(): void
    {
        $this->assertSame('23%', (new VatRateResolver)->resolve('23%', 'DE'));
    }

    /**
     * A 0 adót a Stripe nem szedte be (pl. hiányzó adó-regisztráció) - EU-s
     * vevő számlájára nem kerülhet 0%.
     */
    public function test_it_ignores_a_zero_stripe_rate_for_an_eu_country(): void
    {
        $this->assertSame('19%', (new VatRateResolver)->resolve('0%', 'DE'));
        $this->assertSame('27%', (new VatRateResolver)->resolve('0%', 'FI'));
    }

    public function test_it_falls_back_to_the_country_table_when_no_stripe_rate_is_given(): void
    {
        $this->assertSame('19%', (new VatRateResolver)->resolve(null, 'DE'));
    }

    public function test_it_falls_back_to_the_config_default_for_an_eu_country_missing_from_the_table(): void
    {
        $this->assertSame('27%', (new VatRateResolver)->resolve(null, 'FI'));
    }

    public function test_it_falls_back_to_the_config_default_without_a_country(): void
    {
        $this->assertSame('27%', (new VatRateResolver)->resolve(null, null));
    }

    /**
     * Az EU-n kívüli vevőnél a Stripe által beszedett helyi adó (pl. AU GST
     * 10%) nem magyar áfa - korábban ez, vagy a 27% került a számlára.
     */
    public function test_it_uses_the_outside_eu_code_for_a_non_eu_country_even_with_a_stripe_rate(): void
    {
        $this->assertSame('ÁTHK', (new VatRateResolver)->resolve(null, 'US'));
        $this->assertSame('ÁTHK', (new VatRateResolver)->resolve('10%', 'AU'));
        $this->assertSame('ÁTHK', (new VatRateResolver)->resolve(null, 'ca'));
    }

    public function test_it_derives_the_rate_from_the_net_amount_and_the_tax(): void
    {
        // Bruttó 25%-os ár: 1250 = 1000 nettó + 250 adó. A korábbi
        // adó / subtotal (1250) számítás 20%-ot adott volna.
        $this->assertSame('25%', (new VatRateResolver)->fromStripeAmounts(1000, 250));
        $this->assertSame('0%', (new VatRateResolver)->fromStripeAmounts(1000, 0));
    }

    public function test_it_rejects_a_fractional_or_out_of_range_rate(): void
    {
        $this->assertNull((new VatRateResolver)->fromStripeAmounts(2000, 165));
        $this->assertNull((new VatRateResolver)->fromStripeAmounts(1000, 300));
        $this->assertNull((new VatRateResolver)->fromStripeAmounts(0, 0));
    }
}
