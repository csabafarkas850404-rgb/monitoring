<?php

namespace App\Http\Controllers\Admin;

use App\DTOs\RefundContext;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Enums\WithdrawalRequestStatus;
use App\Http\Requests\ManualRefundRequest;
use App\Models\Invoice;
use App\Models\LegalCountry;
use App\Models\Refund;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\AbuseSignalService;
use App\Services\InvoiceService;
use App\Services\PaymentRecordService;
use App\Services\RefundPolicyResolver;
use App\Services\WithdrawalRefundService;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rules\Enum;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ExceptionInterface as StripeExceptionInterface;

/**
 * Kézi (admin által, tetszőleges összegben) visszatérítés - a meglévő
 * VoluntaryRefundService::refundCurrentPeriod() önkiszolgáló, kizárólag az időarányos
 * automatikus összegre korlátozott flow-ja mellé, support-esetekhez (pl.
 * téves duplikált terhelés, jóindulati gesztus, jogvita rendezése), amikor
 * nem az automatikus képlet szerinti összeget kell visszatéríteni.
 *
 * Ugyanazt a Stripe-refund + helyesbítő számla + PaymentRecordService-napló
 * mintát követi, mint a VoluntaryRefundService::refundCurrentPeriod() (lásd ott a
 * teljes/részleges elágazás indoklását).
 *
 * "Statutory" (jogszabályi) segéd: a store() VÉGSŐ összege mindig admin
 * diszkréció marad (lásd store() docblockja), de a calculate() endpoint
 * (a nézet "Számítás" gombja) opcionálisan lefuttatja rá a
 * RefundPolicyResolver-t/RefundPolicy-t, és csak JAVASOL egy összeget -
 * pénzt sehol nem mozgat. Ez a /admin/docs/refund-policy-ben korábban nyitva
 * hagyott "statutory refund UI" hiány pótlása - lásd ott az 5.1 szakaszt.
 *
 * A route-csoport middleware-je (routes/web.php, admin.permission:billing)
 * adja a jogosultságot - Superadmin ÉS BillingAdmin éri el (lásd
 * config/admin-roles.php) -, ezért itt SZÁNDÉKOSAN nincs saját
 * konstruktor-middleware (lásd AdminUserController ugyanezt a mintát).
 */
class AdminRefundController extends Controller
{
    public function index(Request $request, RefundPolicyResolver $refundPolicyResolver, WithdrawalRefundService $withdrawalRefunds): View
    {
        $userQuery = $request->query('user_query');
        $foundWithdrawal = null;
        $foundUser = null;
        $invoices = collect();
        $refunds = collect();
        $currentPeriod = null;
        $acknowledgedSubscriptionIds = collect();

        if ($userQuery) {
            // A törölt fiókot is (ID alapján): a függő elállását a fióktörlés után is
            // vissza kell téríteni, lásd WithdrawalRequest::user().
            $foundUser = User::findByEmailOrId($userQuery, withTrashed: true);

            if ($foundUser) {
                $billingAccount = $foundUser->billingAccount;

                if ($billingAccount) {
                    $invoices = $billingAccount->invoices()
                        ->where('type', InvoiceType::Invoice)
                        ->with('items', 'creditNote')
                        ->orderByDesc('created_at')
                        ->get()
                        ->map(function (Invoice $invoice) {
                            $invoice->refundable_amount = $this->refundableAmount($invoice);
                            // Lásd a "Számlák" táblázat "Visszatérítve" jelzését a
                            // nézetben - MINDEN, akár a jelen funkció előttről
                            // származó visszatérítést/sztornót lefed (a creditNote
                            // reláció mindig létezik, függetlenül attól, hogy van-e
                            // hozzá strukturált Refund audit-sor).
                            $invoice->has_refund = $invoice->creditNote->isNotEmpty();

                            return $invoice;
                        });
                }

                // A user eddigi, strukturált (audit-táblás) visszatérítései -
                // lásd /admin/docs/refund-policy. Ez csak a Refund::create()-en
                // átment eseteket mutatja (tehát a réteg bevezetése, 2026-09-10
                // ÓTA történteket) - korábbi refundokhoz a "Számlák"
                // táblázatban a creditNote-alapú "Visszatérve" jelzés az
                // egyetlen nyom, lásd feljebb.
                $refunds = Refund::where('user_id', $foundUser->id)
                    ->with('invoice')
                    ->orderByDesc('requested_at')
                    ->get();

                // A statutory-mezők "period_start"/"period_end" mezőjének
                // előtöltéséhez - csak akkor van értelme, ha a számla a
                // JELENLEGI, élő előfizetéshez tartozik (currentPeriodStart/End
                // egy MÚLTBELI, már lezárt periódusra nem release-elhető innen
                // egyszerűen) - lásd /admin/docs/refund-policy. Régebbi
                // számláknál a form üresen marad, az admin tölti ki kézzel.
                $subscription = $foundUser->subscription('default');

                // Az "azonnali teljesítés" jelölőnégyzet előtöltése: a checkout rögzítette a user kérését
                // (lásd PaymentController::immediatePerformanceAttributes()).
                $acknowledgedSubscriptionIds = $withdrawalRefunds->acknowledgedSubscriptionIds($foundUser);

                if ($subscription && $subscription->valid() && $subscription->currentPeriodStart() && $subscription->currentPeriodEnd()) {
                    $currentPeriod = [
                        'stripe_id' => $subscription->stripe_id,
                        'start' => $subscription->currentPeriodStart()->toDateString(),
                        'end' => $subscription->currentPeriodEnd()->toDateString(),
                    ];
                }

                // A user "Elállok" gombbal beadott, még függő nyilatkozata: az elállás dátuma,
                // a szerződéskötés és (az azonnali lemondás után már nem lekérdezhető)
                // elszámolási időszak innen töltődik elő.
                $foundWithdrawal = WithdrawalRequest::where('user_id', $foundUser->id)
                    ->where('status', WithdrawalRequestStatus::Pending)
                    ->latest('requested_at')
                    ->first();

                if ($foundWithdrawal && $currentPeriod === null && $foundWithdrawal->period_start && $foundWithdrawal->period_end) {
                    $currentPeriod = [
                        'stripe_id' => $foundWithdrawal->stripe_subscription_id,
                        'start' => $foundWithdrawal->period_start->toDateString(),
                        'end' => $foundWithdrawal->period_end->toDateString(),
                    ];
                }
            }
        }

        $refundReasonOptions = collect(RefundReason::cases())
            ->mapWithKeys(fn (RefundReason $reason) => [$reason->value => __('admin.refunds.reason_options.'.$reason->value)])
            ->all();

        return view('admin.refunds.index', [
            'pendingWithdrawals' => WithdrawalRequest::with('user')
                ->where('status', WithdrawalRequestStatus::Pending)
                ->orderBy('requested_at')
                ->get(),
            'foundWithdrawal' => $foundWithdrawal,
            'repeatPurchaseSignalKinds' => $foundUser
                ? app(AbuseSignalService::class)->repeatPurchaseSignalKinds($foundUser)
                : [],
            'userQuery' => $userQuery,
            'foundUser' => $foundUser,
            'invoices' => $invoices,
            'refunds' => $refunds,
            'refundReasonOptions' => $refundReasonOptions,
            'currentPeriod' => $currentPeriod,
            'acknowledgedSubscriptionIds' => $acknowledgedSubscriptionIds,
            // A "Számítás" ország/állam mezőjének előtöltése - ugyanaz a szabály,
            // mint az önkéntes visszatérítésnél és az elállásnál.
            'defaultJurisdiction' => $foundUser ? $refundPolicyResolver->jurisdictionOf($foundUser) : [null, null],
        ]);
    }

    /**
     * Csak KISZÁMOLJA (JSON-ban visszaadja), mit javasolna a
     * RefundPolicyResolver - Stripe-hívást vagy DB-írást NEM indít. A
     * store() nem hívja meg ezt automatikusan: az admin a nézeten a
     * "Számítás" gombbal indítja el, megnézi a javaslatot, és utána
     * SAJÁT DÖNTÉSKÉNT küldi be a store()-t (az "amount" mező a javasolt
     * összeggel előtöltődik, de kézzel felülírható) - lásd store()
     * docblockja: a végső összeg mindig admin-diszkréció marad.
     *
     * A period_start/period_end mezőket SZÁNDÉKOSAN a hívó (form) adja meg,
     * nem itt vezetjük le az Invoice-ból - az Invoice modellen nincs
     * period_start/end mező (lásd /admin/docs/refund-policy), és találgatni
     * rosszabb, mint kényszeríteni, hogy az admin ellenőrzött adatot adjon meg.
     */
    public function calculate(Request $request, Invoice $invoice, RefundPolicyResolver $refundPolicyResolver): JsonResponse
    {
        $validated = $request->validate([
            'refund_reason' => ['required', new Enum(RefundReason::class)],
            'jurisdiction_country' => ['nullable', 'string', 'size:2'],
            'jurisdiction_state' => ['nullable', 'string', 'size:2'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after:period_start'],
            'contract_started_at' => ['nullable', 'date'],
            'withdrawal_requested_at' => ['nullable', 'date'],
            'immediate_performance_acknowledged' => ['nullable', 'boolean'],
            'non_conforming_since_at' => ['nullable', 'date'],
            'unauthorized_amount_minor' => ['nullable', 'integer', 'min:1'],
            'price_increase_charged_at' => ['nullable', 'date'],
        ]);

        $refundableAmount = $this->refundableAmount($invoice);
        $reason = RefundReason::from($validated['refund_reason']);
        $jurisdictionCountry = $this->normalizedCode($validated['jurisdiction_country'] ?? null);
        $jurisdictionState = $this->normalizedCode($validated['jurisdiction_state'] ?? null);

        // paidAmountMinor = a MÉG visszatéríthető összeg (nem az eredeti
        // total), mert egy korábbi részleges refund után ez a helyes alap
        // egy ÚJ döntéshez - lásd /admin/docs/refund-policy.
        $decision = $refundPolicyResolver
            ->resolve($jurisdictionCountry, $jurisdictionState, $reason)
            ->calculate(new RefundContext(
                reason: $reason,
                paidAmountMinor: $refundableAmount,
                currency: $invoice->currency,
                periodStart: Carbon::parse($validated['period_start']),
                periodEnd: Carbon::parse($validated['period_end']),
                now: now(),
                countryCode: $jurisdictionCountry,
                stateCode: $jurisdictionState,
                contractStartedAt: isset($validated['contract_started_at']) ? Carbon::parse($validated['contract_started_at']) : null,
                withdrawalRequestedAt: isset($validated['withdrawal_requested_at']) ? Carbon::parse($validated['withdrawal_requested_at']) : null,
                immediatePerformanceAcknowledged: (bool) ($validated['immediate_performance_acknowledged'] ?? false),
                nonConformingSinceAt: isset($validated['non_conforming_since_at']) ? Carbon::parse($validated['non_conforming_since_at']) : null,
                unauthorizedAmountMinor: $validated['unauthorized_amount_minor'] ?? null,
                priceIncreaseChargedAt: isset($validated['price_increase_charged_at']) ? Carbon::parse($validated['price_increase_charged_at']) : null,
                repeatPurchaseDetected: $invoice->billingAccount?->user !== null
                    && app(AbuseSignalService::class)->repeatPurchaseSignalKinds($invoice->billingAccount->user) !== [],
            ));

        return response()->json([
            'eligible' => $decision->eligible,
            'amount_minor' => $decision->amountMinor,
            'refundable_amount' => $refundableAmount,
            'currency' => $decision->currency,
            'reason' => $decision->reason->value,
            'rule_code' => $decision->ruleCode->value,
            'explanation' => $decision->explanation,
        ]);
    }

    public function store(ManualRefundRequest $request, Invoice $invoice, PaymentRecordService $paymentRecordService, InvoiceService $invoiceService, RefundPolicyResolver $refundPolicyResolver): RedirectResponse
    {
        $back = redirect()->route('admin.refunds.index', ['user_query' => $request->query('user_query')]);

        if (! in_array($invoice->status, [InvoiceStatus::Issued, InvoiceStatus::Sent], true) || ! $invoice->stripe_payment_intent_id) {
            return $back->with('error', __('admin.refunds.not_refundable'));
        }

        $refundableAmount = $this->refundableAmount($invoice);
        $amount = (int) $request->validated('amount');

        if ($amount > $refundableAmount) {
            return $back->with('error', __('admin.refunds.amount_exceeds', ['amount' => $refundableAmount]));
        }

        $billingAccount = $invoice->billingAccount;

        try {
            $stripeRefund = Cashier::stripe()->refunds->create(
                [
                    'payment_intent' => $invoice->stripe_payment_intent_id,
                    'amount' => $amount,
                ],
                // Stripe-oldali idempotencia (nem csak a saját idempotency_key
                // oszlopunk) - ha ugyanaz a form véletlenül kétszer submitolódik
                // (pl. duplakattintás, böngésző-visszalépés), a második hívás
                // nem hoz létre MÉG EGY valódi visszatérítést, csak visszaadja az
                // első eredményét. A tokent a form egy rejtett mezőként hordozza,
                // egyszer generálva az oldal betöltésekor.
                ['idempotency_key' => 'manual_refund:'.$request->validated('refund_token')]
            );
        } catch (StripeExceptionInterface $e) {
            // A Stripe\Exception\ExceptionInterface-t MINDKÉT jellemző hibaág
            // implementálja: az ApiErrorException (a Stripe API ténylegesen
            // elutasította a kérést, pl. túl nagy összeg) ÉS az
            // InvalidArgumentException (kliens-oldali konfigurációs hiba,
            // pl. hiányzó API kulcs - ez utóbbi NEM ApiErrorException,
            // simán csak ApiErrorException-re szűrve 500-at adna helyette).
            report($e);

            return $back->with('error', __('admin.refunds.stripe_failed').$e->getMessage());
        }

        // Strukturált audit-rekord (lásd /admin/docs/refund-policy 6. szakasz) -
        // KÜLÖN a lenti, szabad-formátumú PaymentRecordService naplótól.
        // Rögtön a visszautalás után mentjük, a provider_refund_id unique: a
        // dupla beküldés második kérése a Stripe idempotency key miatt
        // UGYANAZT a visszatérítést kapja vissza, és itt bukik el - így a
        // helyesbítő számla, a fizetési napló és az elállás lezárása nem
        // fut le még egyszer.
        // rule_code: ha az admin használta a "Számítás" gombot (calculate()),
        // a nézet JS-e beírja ide a ténylegesen javasolt rule_code-ot - enélkül
        // (vagy ha időközben más okot/összeget adott meg) ADMIN_DISCRETIONARY
        // a fallback, mert az amount VÉGSŐ SORON mindig admin-diszkréció
        // marad (lásd a metódus docblockját), ezt a mezőt tehát nem szabad
        // "a rendszer automatikusan eldöntötte"-ként értelmezni.
        // A joghatóság az, amivel az admin a "Számítás"-t futtatta (a nézet a
        // RefundPolicyResolver alapértékével tölti elő, az admin felülírhatja) -
        // így a jurisdiction_* mezők és a computed_rule_code ugyanarra a
        // joghatóságra vonatkoznak. Üres ország mellett a számla fiókjának
        // alapértéke.
        $submittedCountry = $this->normalizedCode($request->validated('jurisdiction_country'));
        [$jurisdictionCountry, $jurisdictionState] = $submittedCountry !== null
            ? [$submittedCountry, $this->normalizedCode($request->validated('jurisdiction_state'))]
            : $refundPolicyResolver->jurisdictionOfBillingAccount($billingAccount);

        try {
            $jurisdictionRegion = $jurisdictionCountry ? (LegalCountry::getRegionsForCountries()[$jurisdictionCountry] ?? null) : null;
            $ruleCode = RefundRuleCode::tryFrom((string) $request->validated('computed_rule_code')) ?? RefundRuleCode::AdminDiscretionary;

            Refund::create([
                'user_id' => $billingAccount->user_id,
                'invoice_id' => $invoice->id,
                'stripe_payment_intent_id' => $invoice->stripe_payment_intent_id,
                'provider' => 'stripe',
                'provider_refund_id' => $stripeRefund->id,
                'jurisdiction_country' => $jurisdictionCountry,
                'jurisdiction_region' => $jurisdictionRegion,
                'reason' => RefundReason::from($request->validated('refund_reason')),
                'rule_code' => $ruleCode,
                'amount' => $amount,
                'currency' => $invoice->currency,
                'status' => 'processed',
                'requested_at' => now(),
                'processed_at' => now(),
                'metadata' => [
                    'note' => $request->validated('reason'),
                    'issued_by_admin_id' => auth()->id(),
                    // Az államnak nincs oszlopa - a US-állami policy-k (Maine,
                    // New York, Illinois) döntéséhez kell, lásd RefundPolicyResolver.
                    'jurisdiction_state' => $jurisdictionState,
                ],
            ]);
        } catch (UniqueConstraintViolationException) {
            return $back->with('info', __('admin.refunds.already_recorded'));
        } catch (Exception $e) {
            report($e);
        }

        // A számviteli dokumentum összege mindig pontosan a visszatérített
        // összeg: teljes sztornó csak akkor, ha még nincs helyesbítés az
        // eredeti számlához és a visszatérítés fedi azt; egyébként részleges
        // helyesbítő számla (lásd InvoiceService::dispatchRefundDocument()).
        $isFullRefund = false;

        try {
            $isFullRefund = $invoiceService->dispatchRefundDocument(
                $invoice,
                $amount,
                'manual_refund:'.$stripeRefund->id,
                $request->validated('reason'),
            );
        } catch (Exception $e) {
            report($e);
        }

        try {
            $paymentRecordService->log($billingAccount->user_id, PaymentRecordService::TYPE_REFUND, PaymentRecordService::STATUS_REFUNDED, [
                'stripe_payment_intent_id' => $invoice->stripe_payment_intent_id,
                'amount' => $amount,
                'currency' => $invoice->currency,
                'reason' => $request->validated('reason'),
                'issued_by_admin_id' => auth()->id(),
                'invoice_id' => $invoice->id,
            ]);
        } catch (Exception $e) {
            report($e);
        }

        // Törvényi elállás esetén a felhasználó függő elállási nyilatkozata ezzel feldolgozottnak számít.
        if (RefundReason::from($request->validated('refund_reason')) === RefundReason::StatutoryWithdrawal) {
            WithdrawalRequest::where('user_id', $billingAccount->user_id)
                ->where('status', WithdrawalRequestStatus::Pending)
                ->get()
                ->each(fn (WithdrawalRequest $withdrawal) => $withdrawal->update([
                    'status' => WithdrawalRequestStatus::Refunded,
                    'handled_by' => auth()->id(),
                    'handled_at' => now(),
                ]));
        }

        if (! $isFullRefund) {
            return $back->with(
                'success',
                __('admin.refunds.partial_success', ['amount' => $amount])
            );
        }

        return $back->with('success', __('admin.refunds.full_success', ['amount' => $amount]));
    }

    /**
     * Függő elállási nyilatkozat lezárása visszatérítés nélkül (pl. határidőn túli,
     * duplikált, vagy már máshogy rendezett) - kötelező megjegyzéssel.
     */
    public function closeWithdrawal(Request $request, WithdrawalRequest $withdrawalRequest): RedirectResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'max:2000']])['note'];

        if (! $withdrawalRequest->isPending()) {
            return redirect()->route('admin.refunds.index')->with('error', __('admin.withdrawals.already_handled'));
        }

        $withdrawalRequest->update([
            'status' => WithdrawalRequestStatus::Closed,
            'handled_by' => auth()->id(),
            'handled_at' => now(),
            'note' => $note,
        ]);

        return redirect()->route('admin.refunds.index')->with('success', __('admin.withdrawals.closed'));
    }

    /**
     * Egy számlához tartozó, még visszatéríthető összeg - lásd Invoice::refundableAmount().
     */
    /**
     * Az admin által beírt ország-/államkód egységesítése (a RefundPolicyResolver
     * és a régió-térkép nagybetűs kódot vár) - üres értékből null.
     */
    private function normalizedCode(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));

        return $code === '' ? null : $code;
    }

    private function refundableAmount(Invoice $invoice): int
    {
        return $invoice->refundableAmount();
    }
}
