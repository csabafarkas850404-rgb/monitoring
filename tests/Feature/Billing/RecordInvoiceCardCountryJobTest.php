<?php

namespace Tests\Feature\Billing;

use App\Jobs\RecordInvoiceCardCountryJob;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Mockery\MockInterface;
use Stripe\Exception\InvalidRequestException;
use Stripe\PaymentIntent;
use Stripe\StripeClient;
use Tests\TestCase;

/**
 * A számla helybizonyítékai közé a kártyát kibocsátó bank országa - lásd
 * RecordInvoiceCardCountryJob.
 */
class RecordInvoiceCardCountryJobTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(array $overrides = []): Invoice
    {
        $billingAccount = BillingAccount::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Teszt Elek',
        ]);

        return $billingAccount->invoices()->create(array_merge([
            'idempotency_key' => 'card-country-'.uniqid(),
            'provider' => 'billingo',
            'currency' => 'EUR',
            'total' => 2380,
            'stripe_payment_intent_id' => 'pi_card_country',
            'tax_country' => 'DE',
        ], $overrides));
    }

    /**
     * @return MockInterface a paymentIntents szolgáltatás dublőre
     */
    private function fakeStripePaymentIntents(): MockInterface
    {
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->paymentIntents = Mockery::mock();
        $this->app->bind(StripeClient::class, fn () => $stripe);

        return $stripe->paymentIntents;
    }

    private function handle(Invoice $invoice): void
    {
        (new RecordInvoiceCardCountryJob($invoice->id, $invoice->getConnectionName()))->handle();
    }

    public function test_it_records_the_country_of_the_card_issuing_bank(): void
    {
        $invoice = $this->invoice();
        $this->fakeStripePaymentIntents()->shouldReceive('retrieve')
            ->with('pi_card_country', ['expand' => ['latest_charge']])
            ->once()
            ->andReturn(PaymentIntent::constructFrom([
                'id' => 'pi_card_country',
                'latest_charge' => ['id' => 'ch_1', 'payment_method_details' => ['type' => 'card', 'card' => ['country' => 'lt']]],
            ]));

        $this->handle($invoice);

        $this->assertSame('LT', $invoice->fresh()->card_country);
    }

    public function test_it_leaves_the_card_country_empty_for_a_payment_without_a_card(): void
    {
        $invoice = $this->invoice();
        $this->fakeStripePaymentIntents()->shouldReceive('retrieve')->once()->andReturn(PaymentIntent::constructFrom([
            'id' => 'pi_card_country',
            'latest_charge' => ['id' => 'ch_1', 'payment_method_details' => ['type' => 'link']],
        ]));

        $this->handle($invoice);

        $this->assertNull($invoice->fresh()->card_country);
    }

    /**
     * Pl. az admin fizetés-szimulátor kitalált PaymentIntentje: nem tranziens
     * hiba, a job nem próbálja újra.
     */
    public function test_a_payment_intent_unknown_to_stripe_is_skipped_without_a_retry(): void
    {
        $invoice = $this->invoice();
        $this->fakeStripePaymentIntents()->shouldReceive('retrieve')->once()
            ->andThrow(InvalidRequestException::factory('No such payment_intent', 404, stripeCode: 'resource_missing'));

        $this->handle($invoice);

        $this->assertNull($invoice->fresh()->card_country);
    }

    public function test_any_other_stripe_request_error_is_rethrown_for_a_retry(): void
    {
        $invoice = $this->invoice();
        $this->fakeStripePaymentIntents()->shouldReceive('retrieve')->once()
            ->andThrow(InvalidRequestException::factory('Invalid request', 400));

        $this->expectException(InvalidRequestException::class);

        $this->handle($invoice);
    }

    public function test_it_does_not_call_stripe_when_the_card_country_is_already_recorded(): void
    {
        $invoice = $this->invoice(['card_country' => 'DE']);
        $this->fakeStripePaymentIntents()->shouldNotReceive('retrieve');

        $this->handle($invoice);

        $this->assertSame('DE', $invoice->fresh()->card_country);
    }
}
