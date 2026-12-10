<?php

namespace App\Services;

use App\DTOs\RefundContext;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Enums\WithdrawalRequestStatus;
use App\Models\DynamoPaymentRecord;
use App\Models\Invoice;
use App\Models\LegalCountry;
use App\Models\Refund;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Notifications\ImmediatePerformanceConfirmationNotification;
use App\Services\RefundPolicies\EuWithdrawalRefundPolicy;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Collection;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ExceptionInterface as StripeExceptionInterface;

/**
 * A jogszabályi (EU 14 napos) elállás automatikus visszatérítése - lásd WithdrawalRequestService.
 *
 * Összeg (2011/83/EU 14. cikk (3) és (4)): ha a user a checkoutnál kifejezetten kérte az azonnali
 * teljesítést (a fizetési rekord őrzi, lásd PaymentController::immediatePerformanceAttributes()),
 * a már igénybe vett időszak arányos díja levonódik, és csak a fennmaradó rész jár vissza
 * (EuWithdrawalRefundPolicy). Ha nincs rögzített kérés, nincs levonás: a teljes összeg jár vissza.
 *
 * Joga csak annak van, akire a RefundPolicyResolver a StatutoryWithdrawal okra az
 * EuWithdrawalRefundPolicy-t adja (a számlázási cím, ennek hiányában a regisztrált
 * ország régiója alapján) - másoknak (pl. USA, ahol nincs ilyen törvényi jog) a gomb sem
 * jelenik meg. Az ismételt vásárló (lásd AbuseSignalService::repeatPurchaseSignalKinds())
 * nem kap automatikus visszatérítést: nála admin dönt, arányos javaslattal.
 */
class WithdrawalRefundService
{
    public function __construct(
        private readonly RefundPolicyResolver $refundPolicyResolver,
        private readonly AbuseSignalService $abuseSignals,
        private readonly InvoiceService $invoiceService,
        private readonly PaymentRecordService $paymentRecordService,
        private readonly EuWithdrawalRefundPolicy $withdrawalPolicy,
    ) {}

    /**
     * Igaz, ha a felhasználót a jogszabály megilleti az elállás (14 nap, EU). Csak fogyasztót illet meg: a céges
     * (üzleti) vevő számlázási fiókja (BillingAccount::isCompany()) kizárja - nincs elállási gomb, nincs azonnali
     * teljesítési nyilatkozat, az ÁSZF is kizárja (lásd docs/legal-drafts). Az önkéntes (goodwill) visszatérítés a
     * cégeknek is jár, az nem jogi kötelezettség.
     */
    public function hasStatutoryRight(User $user): bool
    {
        if ($user->billingAccount?->isCompany()) {
            return false;
        }

        [$country, $state] = $this->refundPolicyResolver->jurisdictionOf($user);

        return $this->refundPolicyResolver->resolve($country, $state, RefundReason::StatutoryWithdrawal) instanceof EuWithdrawalRefundPolicy;
    }

    /**
     * Igaz, ha a fizetés indításakor rögzíteni kell az "azonnali teljesítés" kérését és az arányos
     * díj tudomásulvételét (2011/83/EU 8. cikk (8) és 14. cikk (3)): akit az elállás megillet,
     * annál MINDEN fizetéskor, külön kipipált checkbox-szal - az ÁSZF elfogadási módjától
     * (config('legal-compliance.acceptance_mode')) függetlenül, mert ehhez kifejezett kérés kell.
     */
    public function requiresImmediatePerformanceConsent(User $user): bool
    {
        return $this->hasStatutoryRight($user);
    }

    public function shouldRefundAutomatically(User $user): bool
    {
        if (! config('withdrawal.auto_refund')) {
            return false;
        }

        if (config('abuse-blocklist.deny_repeat_refund') && $this->abuseSignals->repeatPurchaseSignalKinds($user) !== []) {
            return false;
        }

        return $this->hasStatutoryRight($user);
    }

    /**
     * Visszaigazoló levél a user kifejezett kéréséről (azonnali teljesítés + arányos díj), tartós
     * adathordozón - a fizetési rekordon rögzített kérés alapján, rekordonként legfeljebb egyszer
     * (a Stripe újraküldheti a webhookot). Hiba esetén nem akasztja meg a fizetés feldolgozását.
     */
    public function sendImmediatePerformanceConfirmation(User $user, DynamoPaymentRecord $record): void
    {
        if ($record->immediate_performance_acknowledged_at === null || $record->immediate_performance_confirmation_sent_at !== null) {
            return;
        }

        try {
            $user->notify(new ImmediatePerformanceConfirmationNotification(
                (string) $record->immediate_performance_plan,
                Carbon::parse($record->immediate_performance_acknowledged_at),
            ));

            // Csak ezt a mezőt írjuk, nem a teljes beolvasott elemet (lásd
            // DynamoPaymentRecord::updateIf()).
            $record->updateIf(['immediate_performance_confirmation_sent_at' => now()->toIso8601String()], 'attribute_exists(id)');
        } catch (Exception $e) {
            report($e);
        }
    }

    /**
     * Azok a Stripe-előfizetés azonosítók, amelyekhez a user kifejezetten kérte az azonnali teljesítést
     * (új előfizetésnél és csomagváltásnál is rögzítjük a fizetési rekordon) - egyetlen DynamoDB-lekérdezéssel.
     *
     * @return Collection<int, string>
     */
    public function acknowledgedSubscriptionIds(User $user): Collection
    {
        return $this->paymentRecordService->getForUser($user->id)
            ->filter(fn (DynamoPaymentRecord $record) => $record->immediate_performance_acknowledged_at !== null && $record->stripe_subscription_id !== null)
            ->pluck('stripe_subscription_id')
            ->unique()
            ->values();
    }

    /**
     * Igaz, ha az előfizetéshez rögzítve van a user kifejezett kérése az azonnali teljesítésre.
     */
    public function immediatePerformanceAcknowledged(User $user, ?string $stripeSubscriptionId): bool
    {
        return $stripeSubscriptionId !== null && $this->acknowledgedSubscriptionIds($user)->contains($stripeSubscriptionId);
    }

    /**
     * A nyilatkozat előfizetéséhez tartozó kiállított, még visszatéríthető számlák visszatérítése
     * (arányosan vagy teljesen, lásd az osztály docblockját). Igaz, ha a kérelem teljesen rendeződött
     * (feldolgozott); hamis (a kérelem függő marad, megjegyzéssel az adminnak), ha nincs
     * visszatéríthető számla, nem állapítható meg az arány, vagy a Stripe elutasította.
     */
    public function refund(WithdrawalRequest $request): bool
    {
        $user = $request->user;
        $invoices = Invoice::where('stripe_subscription_id', $request->stripe_subscription_id)
            ->where('type', InvoiceType::Invoice)
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Sent])
            ->whereNotNull('stripe_payment_intent_id')
            ->with('creditNote', 'billingAccount')
            ->get()
            ->filter(fn (Invoice $invoice) => $invoice->refundableAmount() > 0);

        if ($invoices->isEmpty()) {
            $request->update(['note' => 'Nincs visszatéríthető számla - kézi elszámolás kell a Visszatérítések oldalon.']);

            return false;
        }

        $acknowledged = $this->immediatePerformanceAcknowledged($user, $request->stripe_subscription_id);

        if ($acknowledged && ($request->period_start === null || $request->period_end === null)) {
            $request->update(['note' => 'Az előfizetési időszak nem állapítható meg, az arányos összeg nem számolható - kézi elszámolás kell a Visszatérítések oldalon.']);

            return false;
        }

        [$country, $state] = $this->refundPolicyResolver->jurisdictionOf($user);
        $region = $country ? (LegalCountry::getRegionsForCountries()[$country] ?? null) : null;
        $refundedAny = false;

        foreach ($invoices as $invoice) {
            $amount = min($this->refundAmountMinor($request, $invoice, $acknowledged, $country, $state), $invoice->refundableAmount());

            if ($amount <= 0) {
                continue;
            }

            try {
                $stripeRefund = Cashier::stripe()->refunds->create(
                    ['payment_intent' => $invoice->stripe_payment_intent_id, 'amount' => $amount],
                    ['idempotency_key' => 'withdrawal_refund:'.$request->id.':'.$invoice->id],
                );
            } catch (StripeExceptionInterface $e) {
                report($e);
                $request->update(['note' => 'Az automatikus visszatérítés nem sikerült ('.$e->getMessage().') - kézi feldolgozás kell a Visszatérítések oldalon.']);

                return false;
            }

            $refundedAny = true;

            try {
                $this->invoiceService->dispatchRefundDocument(
                    $invoice,
                    $amount,
                    'withdrawal_refund:'.$stripeRefund->id,
                    __('billing.credit_note_reason_statutory_withdrawal', [], 'hu'),
                );
            } catch (Exception $e) {
                report($e);
            }

            try {
                $this->paymentRecordService->log($user->id, PaymentRecordService::TYPE_REFUND, PaymentRecordService::STATUS_REFUNDED, [
                    'stripe_payment_intent_id' => $invoice->stripe_payment_intent_id,
                    'amount' => $amount,
                    'currency' => $invoice->currency,
                    'reason' => $acknowledged ? 'Jogszabályi elállás - automatikus arányos visszatérítés' : 'Jogszabályi elállás - automatikus teljes visszatérítés',
                    'invoice_id' => $invoice->id,
                ]);
            } catch (Exception $e) {
                report($e);
            }

            try {
                Refund::create([
                    'user_id' => $user->id,
                    'invoice_id' => $invoice->id,
                    'stripe_payment_intent_id' => $invoice->stripe_payment_intent_id,
                    'provider' => 'stripe',
                    'provider_refund_id' => $stripeRefund->id,
                    'jurisdiction_country' => $country,
                    'jurisdiction_region' => $region,
                    'reason' => RefundReason::StatutoryWithdrawal,
                    'rule_code' => RefundRuleCode::EuWithdrawal14d,
                    'amount' => $amount,
                    'currency' => $invoice->currency,
                    'status' => 'processed',
                    'requested_at' => $request->requested_at,
                    'processed_at' => now(),
                    'metadata' => [
                        'note' => $acknowledged ? 'Automatikus arányos visszatérítés elállás miatt.' : 'Automatikus teljes visszatérítés elállás miatt.',
                        'immediate_performance_acknowledged' => $acknowledged,
                        'withdrawal_request_id' => $request->id,
                    ],
                ]);
            } catch (Exception $e) {
                report($e);
            }
        }

        $request->update([
            'status' => $refundedAny ? WithdrawalRequestStatus::Refunded : WithdrawalRequestStatus::Closed,
            'handled_at' => now(),
            'note' => match (true) {
                ! $refundedAny => 'Nincs visszatérítendő összeg: a teljes időszak igénybe lett véve.',
                $acknowledged => 'Automatikus arányos visszatérítés.',
                default => 'Automatikus teljes visszatérítés (nincs rögzített azonnali teljesítés kérés).',
            },
        ]);

        return true;
    }

    /**
     * Egy számla visszatérítendő összege az EuWithdrawalRefundPolicy szerint: kérés rögzítve ->
     * a számla időszakának fel nem használt arányos része (az időszak a nyilatkozaté, de egy
     * később, csomagváltáskor kiállított számla a kiállításától számít), egyébként a teljes összeg.
     */
    private function refundAmountMinor(WithdrawalRequest $request, Invoice $invoice, bool $acknowledged, ?string $country, ?string $state): int
    {
        $periodStart = $request->period_start ?? $request->contract_started_at;
        $periodEnd = $request->period_end ?? $request->requested_at;

        if ($invoice->created_at !== null && $invoice->created_at->gt($periodStart)) {
            $periodStart = $invoice->created_at;
        }

        return $this->withdrawalPolicy->calculate(new RefundContext(
            reason: RefundReason::StatutoryWithdrawal,
            paidAmountMinor: $invoice->total,
            currency: (string) $invoice->currency,
            periodStart: $periodStart,
            periodEnd: $periodEnd,
            now: $request->requested_at,
            countryCode: $country,
            stateCode: $state,
            contractStartedAt: $request->contract_started_at,
            withdrawalRequestedAt: $request->requested_at,
            immediatePerformanceAcknowledged: $acknowledged,
        ))->amountMinor;
    }
}
