<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Support\Collection;
use Laravel\Cashier\Cashier;
use Stripe\BalanceTransaction;
use Stripe\Charge;
use Stripe\Payout;
use Stripe\Refund;

/**
 * Egyezteti egy Stripe payout-ot (a bankszámlára ténylegesen kiutalt köteg,
 * ami a banki kivonaton EGYETLEN sorként jelenik meg) az azt alkotó
 * tranzakciókkal és a helyi Invoice-táblával. Ez egy réteggel "lejjebb" van,
 * mint App\Services\InvoiceReconciliationService: az ott ellenőrzött dolog
 * a "Stripe-fizetés -> helyi számla" megfelelést nézi, ez itt viszont azt
 * teszi lehetővé, hogy egy konkrét banki kivonat-sor mögé lásson - melyik
 * tényleges fizetésekből/visszatérítésekből/díjakból állt össze, és a
 * fizetésekhez/visszatérítésekhez van-e helyi számla.
 */
class PayoutReconciliationService
{
    /**
     * Egy payouthoz tartozó balance transaction lista méretének felső
     * korlátja - védelem, hogy egy rendellenesen nagy payout (nagyon sok
     * apró tranzakcióból áll) ne fusson bele korlátlan sok Stripe API
     * oldalba egyetlen admin oldalbetöltés alatt.
     */
    private const MAX_TRANSACTIONS_PER_PAYOUT = 1000;

    /**
     * @return array{data: list<Payout>, has_more: bool}
     */
    public function listPayouts(?string $startingAfter, int $limit = 25): array
    {
        $payouts = Cashier::stripe()->payouts->all([
            'limit' => $limit,
            'starting_after' => $startingAfter,
        ]);

        return [
            'data' => $payouts->data,
            'has_more' => $payouts->has_more,
        ];
    }

    /**
     * @return array{payout: Payout, rows: list<array>, totals: array{gross: int, fee: int, net: int}, unmatched_count: int, net_matches_payout: bool}
     */
    public function reconcilePayout(string $payoutId): array
    {
        $payout = Cashier::stripe()->payouts->retrieve($payoutId);
        $transactions = $this->fetchBalanceTransactions($payoutId);

        return $this->buildReport($payout, $transactions);
    }

    /**
     * A tényleges összeállítás/egyeztetés - külön (public) metódusban, hogy
     * a Stripe API-hívásoktól függetlenül, már lekérdezett (tesztben
     * BalanceTransaction::constructFrom()-mal kézzel összeállított) adatokból
     * is tesztelhető legyen.
     *
     * @param  Collection<int, BalanceTransaction>  $transactions
     * @return array{payout: Payout, rows: list<array>, totals: array{gross: int, fee: int, net: int}, unmatched_count: int, net_matches_payout: bool}
     */
    public function buildReport(Payout $payout, Collection $transactions): array
    {
        $rows = $transactions->map(fn (BalanceTransaction $tx) => [
            'id' => $tx->id,
            'type' => $tx->type,
            'created_at' => $tx->created,
            'description' => $tx->description,
            'amount' => $tx->amount,
            'fee' => $tx->fee,
            'net' => $tx->net,
            'currency' => strtoupper($tx->currency),
            'payment_intent_id' => $this->extractPaymentIntentId($tx),
        ]);

        $paymentIntentIds = $rows->pluck('payment_intent_id')->filter()->unique()->values();

        $invoicesByPaymentIntent = $paymentIntentIds->isEmpty()
            ? collect()
            : Invoice::whereIn('stripe_payment_intent_id', $paymentIntentIds)->get()->keyBy('stripe_payment_intent_id');

        $rows = $rows->map(function (array $row) use ($invoicesByPaymentIntent) {
            $row['invoice'] = $row['payment_intent_id'] ? $invoicesByPaymentIntent->get($row['payment_intent_id']) : null;

            return $row;
        });

        $totals = [
            'gross' => $rows->sum('amount'),
            'fee' => $rows->sum('fee'),
            'net' => $rows->sum('net'),
        ];

        return [
            'payout' => $payout,
            'rows' => $rows->values()->all(),
            'totals' => $totals,
            'unmatched_count' => $rows->filter(fn (array $row) => $row['payment_intent_id'] && ! $row['invoice'])->count(),
            'net_matches_payout' => $totals['net'] === $payout->amount,
        ];
    }

    /**
     * @return Collection<int, BalanceTransaction>
     */
    private function fetchBalanceTransactions(string $payoutId): Collection
    {
        $iterator = Cashier::stripe()->balanceTransactions->all([
            'payout' => $payoutId,
            'limit' => 100,
            'expand' => ['data.source'],
        ])->autoPagingIterator();

        $transactions = collect();

        foreach ($iterator as $transaction) {
            $transactions->push($transaction);

            if ($transactions->count() >= self::MAX_TRANSACTIONS_PER_PAYOUT) {
                break;
            }
        }

        return $transactions;
    }

    /**
     * A balance transaction "source"-a a típustól függően Charge (sikeres
     * fizetés) vagy Refund (visszatérítés) objektum - mindkettőn ott a
     * payment_intent, ami a helyi Invoice::stripe_payment_intent_id-vel
     * egyeztethető. Egyéb típusoknál (Stripe díj, korrekció stb.) nincs
     * payment_intent - ezek csak a payout összegébe számítanak bele, de nem
     * egyeztethetők egy konkrét számlához.
     */
    private function extractPaymentIntentId(BalanceTransaction $tx): ?string
    {
        $source = $tx->source;

        if (! $source instanceof Charge && ! $source instanceof Refund) {
            return null;
        }

        $paymentIntent = $source->payment_intent;

        return is_string($paymentIntent) ? $paymentIntent : $paymentIntent?->id;
    }
}
