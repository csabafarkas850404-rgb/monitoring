<?php

namespace App\Jobs;

use App\Enums\InvoiceType;
use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\LegalCountry;
use App\Models\Refund;
use App\Services\InvoiceService;
use App\Services\RefundPolicyResolver;
use App\Support\JobBackoff;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Cashier;
use RuntimeException;

/**
 * Az appon kívül (a Stripe Dashboardon) indított visszatérítések számviteli
 * rendezése: a kifizetés számlájához helyesbítő számla (vagy teljes sztornó)
 * és Refund-sor. A charge.refunded webhook indítja (lásd
 * StripeWebhookController::handleChargeRefunded()) - korábban ilyenkor csak
 * egy fizetési napló-sor készült, a számla helyesbítése elmaradt.
 *
 * Az appból indított visszatérítés (önkéntes, elállás, admin) a Stripe-hívás
 * után azonnal Refund-sort ír a Stripe refund azonosítójával, és maga indítja
 * a helyesbítést - ezeket a Refund-sor alapján kihagyjuk. A job ezért
 * késleltetve (DELAY_MINUTES) fut: addigra az appból indított visszatérítés
 * Refund-sora biztosan létrejött, így nem készül kétszer helyesbítés.
 */
class DocumentExternalRefundsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const int DELAY_MINUTES = 10;

    public int $tries = 8;

    /**
     * @param  int|null  $userId  a terhelt user (a webhook azonosítja) - a
     *                            Refund-sorhoz akkor kell, ha a kifizetéshez
     *                            még egyáltalán nincs számla
     */
    public function __construct(
        public readonly string $chargeId,
        public readonly string $paymentIntentId,
        public readonly ?int $userId = null,
    ) {
        $this->onQueue(Queues::EXTERNAL);
    }

    public function backoff(): array
    {
        return JobBackoff::STANDARD;
    }

    /**
     * Ha a kifizetéshez még nincs kiállított számla, a Refund-sor invoice_id
     * nélkül jön létre, és a helyesbítés a számla kiállításakor indul (lásd
     * InvoiceService::documentDeferredRefunds()). Korábban ilyenkor a job
     * csak naplózott és kilépett: sem Refund-sor, sem helyesbítés nem
     * készült, a később kiállított számla pedig a teljes összegről szólt.
     */
    public function handle(InvoiceService $invoiceService, RefundPolicyResolver $refundPolicyResolver): void
    {
        $invoice = Invoice::with('billingAccount.user')
            ->where('stripe_payment_intent_id', $this->paymentIntentId)
            ->where('type', InvoiceType::Invoice)
            ->first();

        $billingAccount = $invoice?->billingAccount
            ?? ($this->userId !== null ? BillingAccount::with('user')->where('user_id', $this->userId)->first() : null);
        $userId = $billingAccount?->user_id ?? $this->userId;

        if ($userId === null) {
            Log::warning('Appon kívüli visszatérítés: a kifizetés userje nem azonosítható, Refund-sor nem készült.', [
                'charge_id' => $this->chargeId,
                'payment_intent_id' => $this->paymentIntentId,
            ]);

            return;
        }

        $documentable = $invoice !== null && $invoiceService->isDocumentable($invoice);

        foreach (Cashier::stripe()->refunds->all(['charge' => $this->chargeId, 'limit' => 100])->autoPagingIterator() as $stripeRefund) {
            if ($stripeRefund->status !== 'succeeded' || Refund::where('provider_refund_id', $stripeRefund->id)->exists()) {
                continue;
            }

            if (! $this->recordRefund($userId, $billingAccount, $documentable ? $invoice : null, $stripeRefund->id, (int) $stripeRefund->amount, strtoupper((string) $stripeRefund->currency), $refundPolicyResolver)) {
                continue;
            }

            if (! $documentable) {
                Log::info('Appon kívüli visszatérítés: a kifizetésnek még nincs kiállított számlája, a helyesbítés a kiállításkor indul.', [
                    'charge_id' => $this->chargeId,
                    'payment_intent_id' => $this->paymentIntentId,
                    'stripe_refund_id' => $stripeRefund->id,
                ]);

                continue;
            }

            $documentedAmount = min((int) $stripeRefund->amount, $invoice->refundableAmount());

            if ($documentedAmount <= 0) {
                report(new RuntimeException("Appon kívüli visszatérítés ({$stripeRefund->id}): a(z) #{$invoice->id} számla már teljesen helyesbítve van, a visszatérítés nem helyesbíthető - egyeztesd a könyvelővel."));

                continue;
            }

            $invoiceService->dispatchRefundDocument(
                $invoice,
                $documentedAmount,
                'stripe_refund:'.$stripeRefund->id,
                __('billing.credit_note_reason_external_refund', [], 'hu'),
            );
        }
    }

    /**
     * A Refund-sor a provider_refund_id egyedisége miatt egyben a kettős
     * feldolgozás elleni zár is: egy párhuzamos futás második írása elbukik.
     *
     * @return bool false, ha egy párhuzamos futás már rögzítette
     */
    private function recordRefund(int $userId, ?BillingAccount $billingAccount, ?Invoice $invoice, string $stripeRefundId, int $amount, string $currency, RefundPolicyResolver $refundPolicyResolver): bool
    {
        [$country, $state] = $billingAccount !== null ? $refundPolicyResolver->jurisdictionOfBillingAccount($billingAccount) : [null, null];

        try {
            Refund::create([
                'user_id' => $userId,
                'invoice_id' => $invoice?->id,
                'stripe_payment_intent_id' => $this->paymentIntentId,
                'provider' => 'stripe',
                'provider_refund_id' => $stripeRefundId,
                'jurisdiction_country' => $country,
                'jurisdiction_region' => $country ? (LegalCountry::getRegionsForCountries()[$country] ?? null) : null,
                'reason' => RefundReason::Support,
                'rule_code' => RefundRuleCode::AdminDiscretionary,
                'amount' => $amount,
                'currency' => $currency,
                'status' => 'processed',
                'requested_at' => now(),
                'processed_at' => now(),
                'metadata' => [
                    'source' => 'stripe_dashboard',
                    'note' => 'Az appon kívül (a Stripe Dashboardon) indított visszatérítés.',
                    'jurisdiction_state' => $state,
                ],
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }
}
