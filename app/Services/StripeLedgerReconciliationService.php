<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Invoice;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;
use Throwable;

/**
 * A Stripe-OLDALI egyeztetés: az InvoiceReconciliationService többi
 * ellenőrzése a saját adatainkból indul (Invoice sor, DynamoDB fizetési
 * napló), ezért ha a webhook egyáltalán nem érkezik meg (rossz
 * STRIPE_WEBHOOK_SECRET, fel nem iratott esemény, vagy a Stripe néhány nap
 * hiba után letiltja a végpontot), a pénz beérkezik, de nálunk semmi nem
 * jelzi. Ez az osztály a Stripe utolsó N napjának terheléseit és
 * visszatérítéseit veti össze a számlákkal és a helyesbítő számlákkal.
 *
 * A Stripe-hívások lassúak (100 elem/oldal, N nap terhelései), ezért a
 * napi parancs (ReconcileInvoicesCommand) EGYSZER futtatja le (refresh()),
 * az eredményt pedig a cache őrzi - a reconcile() és az admin oldal
 * (ami többször is lefuthat) csak ezt olvassa, Stripe-hívás nélkül.
 */
class StripeLedgerReconciliationService
{
    private const string CACHE_KEY = 'invoice_reconciliation:stripe_ledger';

    private const int CACHE_DAYS = 3;

    /** Ennél frissebb terhelést/visszatérítést még nem vizsgálunk (a webhook és a jobok ráérnek). */
    private const int GRACE_HOURS = 2;

    /** A Stripe-nál még "úton lévő" visszatérítés is levonódik a helyesbítendő összegből. */
    private const array COUNTED_REFUND_STATUSES = ['succeeded', 'pending', 'requires_action'];

    public function isEnabled(): bool
    {
        return (bool) config('invoicing.reconciliation.stripe_check_enabled', true)
            && filled(config('cashier.secret'));
    }

    /**
     * Lefuttatja a Stripe-oldali ellenőrzéseket, és az eredményt eltárolja.
     * A Stripe-hiba (pl. hibás kulcs, hálózat) nem dobódik tovább: a
     * hibaüzenet az eredménybe kerül, hogy a napi riasztás jelezze, hogy az
     * egyeztetés nem futott le (különben a "nincs eltérés" hamis nyugalmat adna).
     *
     * @return array{unrecorded_charges: list<array<string, mixed>>, refund_mismatches: list<array<string, mixed>>, errors: list<string>, ran_at: string}
     */
    public function refresh(): array
    {
        $result = ['unrecorded_charges' => [], 'refund_mismatches' => [], 'errors' => [], 'ran_at' => now()->toIso8601String()];

        if (! $this->isEnabled()) {
            return $result;
        }

        try {
            $result['unrecorded_charges'] = $this->unrecordedCharges();
            $result['refund_mismatches'] = $this->refundMismatches();
        } catch (Throwable $e) {
            report($e);
            $result['errors'] = [$e->getMessage()];
        }

        Cache::put(self::CACHE_KEY, $result, now()->addDays(self::CACHE_DAYS));

        return $result;
    }

    /**
     * Az utolsó refresh() eredménye (Stripe-hívás nélkül); üres, ha még nem futott.
     *
     * @return array{unrecorded_charges: list<array<string, mixed>>, refund_mismatches: list<array<string, mixed>>, errors: list<string>, ran_at: string|null}
     */
    public function latest(): array
    {
        return Cache::get(self::CACHE_KEY)
            ?? ['unrecorded_charges' => [], 'refund_mismatches' => [], 'errors' => [], 'ran_at' => null];
    }

    /**
     * Sikeres Stripe-terhelés, amelyhez nincs számla. Ide tartozik az is, ha
     * a webhook sosem érkezett meg (a DynamoDB napló sem tud róla), amit az
     * orphanedPayments() nem lát.
     *
     * @return list<array{charge_id: string, payment_intent: string, amount: int, currency: string, customer: string|null, user_id: int|null, created_at: string}>
     */
    public function unrecordedCharges(): array
    {
        $grace = now()->subHours(self::GRACE_HOURS)->getTimestamp();
        $charges = [];

        foreach (Cashier::stripe()->charges->all(['created' => ['gte' => $this->windowStart()], 'limit' => 100])->autoPagingIterator() as $charge) {
            $paymentIntentId = $charge->payment_intent;

            if ($charge->status !== 'succeeded' || ! $charge->paid || (int) $charge->amount <= 0
                || (int) $charge->created > $grace || ! is_string($paymentIntentId) || $paymentIntentId === '') {
                continue;
            }

            $charges[$paymentIntentId] = [
                'charge_id' => (string) $charge->id,
                'payment_intent' => $paymentIntentId,
                'amount' => (int) $charge->amount,
                'currency' => strtoupper((string) $charge->currency),
                'customer' => is_string($charge->customer) ? $charge->customer : null,
                'user_id' => null,
                'created_at' => now()->setTimestamp((int) $charge->created)->toIso8601String(),
            ];
        }

        $invoiced = [];

        foreach (array_chunk(array_keys($charges), 500) as $chunk) {
            $invoiced += array_flip(Invoice::whereIn('stripe_payment_intent_id', $chunk)->pluck('stripe_payment_intent_id')->all());
        }

        $missing = array_values(array_diff_key($charges, $invoiced));

        $users = User::whereIn('stripe_id', array_filter(array_column($missing, 'customer')))->pluck('id', 'stripe_id');

        return array_map(fn (array $charge): array => [...$charge, 'user_id' => $users[$charge['customer']] ?? null], $missing);
    }

    /**
     * Visszatérítés, amelynek összege nem egyezik a számlához kiállított
     * helyesbítők összegével: a Stripe-on visszautalt összeg és a helyesbítő
     * számlák (sztornó + részleges) összege payment_intent-enként. Mindkét
     * irányban jelez: több lett visszautalva, mint amennyit helyesbítettünk
     * (elmaradt a helyesbítés), vagy több lett helyesbítve, mint amennyi
     * ténylegesen visszament (pl. a visszatérítés utólag meghiúsult).
     *
     * Kihagyja azt, amit már más ellenőrzés jelez: a helyesbítő nélküli
     * (halasztott) visszatérítést, a meghiúsult visszatérítést, a folyamatban
     * lévő/hibás helyesbítőt vagy sztornót, és a számla nélküli kifizetést.
     *
     * @return list<array{payment_intent: string, invoice_id: int, stripe_refunded: int, documented: int, currency: string}>
     */
    public function refundMismatches(): array
    {
        $grace = now()->subHours(self::GRACE_HOURS)->getTimestamp();
        $paymentIntents = [];

        foreach (Cashier::stripe()->refunds->all(['created' => ['gte' => $this->windowStart()], 'limit' => 100])->autoPagingIterator() as $refund) {
            if (is_string($refund->payment_intent) && $refund->payment_intent !== '') {
                $paymentIntents[$refund->payment_intent] = max($paymentIntents[$refund->payment_intent] ?? 0, (int) $refund->created);
            }
        }

        $mismatches = [];

        foreach ($paymentIntents as $paymentIntentId => $lastActivity) {
            if ($lastActivity > $grace) {
                continue;
            }

            $invoice = Invoice::where('stripe_payment_intent_id', $paymentIntentId)->where('type', InvoiceType::Invoice)->first();

            if ($invoice === null || $this->isReportedElsewhere($invoice, $paymentIntentId)) {
                continue;
            }

            $stripeRefunded = 0;

            foreach (Cashier::stripe()->refunds->all(['payment_intent' => $paymentIntentId, 'limit' => 100])->autoPagingIterator() as $refund) {
                if (in_array($refund->status, self::COUNTED_REFUND_STATUSES, true)) {
                    $stripeRefunded += (int) $refund->amount;
                }
            }

            $documented = -(int) Invoice::where('related_invoice_id', $invoice->id)->where('type', InvoiceType::CreditNote)->sum('total');

            if ($stripeRefunded !== $documented) {
                $mismatches[] = [
                    'payment_intent' => $paymentIntentId,
                    'invoice_id' => $invoice->id,
                    'stripe_refunded' => $stripeRefunded,
                    'documented' => $documented,
                    'currency' => $invoice->currency,
                ];
            }
        }

        return $mismatches;
    }

    private function isReportedElsewhere(Invoice $invoice, string $paymentIntentId): bool
    {
        if ($invoice->cancellation_failed_at !== null) {
            return true;
        }

        $hasUnsettledCreditNote = Invoice::where('related_invoice_id', $invoice->id)
            ->where('type', InvoiceType::CreditNote)
            ->whereIn('status', [InvoiceStatus::Pending, InvoiceStatus::Failed])
            ->exists();

        return $hasUnsettledCreditNote || Refund::where('stripe_payment_intent_id', $paymentIntentId)
            ->where(fn ($query) => $query->whereNull('invoice_id')->orWhereIn('status', ['failed', 'failed_reviewed']))
            ->exists();
    }

    private function windowStart(): int
    {
        $days = (int) config('invoicing.reconciliation.stripe_window_days')
            ?: (int) config('invoicing.reconciliation.report_window_days', 30);

        return now()->subDays(max(1, $days))->getTimestamp();
    }
}
