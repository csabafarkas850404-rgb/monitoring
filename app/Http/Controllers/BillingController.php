<?php

namespace App\Http\Controllers;

use App\DTOs\BillingAddressData;
use App\Enums\BillingCustomerType;
use App\Http\Requests\CheckoutPlanRequest;
use App\Http\Requests\CheckoutSubscriptionRequest;
use App\Http\Requests\UpdateBillingAddressRequest;
use App\Models\Invoice;
use App\Models\LegalCountry;
use App\Models\Profile;
use App\Services\LocalizedPriceService;
use App\Services\PaymentRecordService;
use App\Services\TaxNumberValidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BillingController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = auth()->user();

        $billingAccount = $user->billingAccount;
        $countryCodes = LegalCountry::getCountryCodes();
        $usStates = config('us-states');

        // Még nincs számlázási fiók: a típust és a nevet/cégnevet a profilból előtöltjük
        // (a Profile::$account_type ugyanaz az enum, mint a BillingAccount::$customer_type).
        $profile = $billingAccount === null ? Profile::cachedByUserId($user->id) : null;
        $defaultCustomerType = $profile?->account_type?->value ?? BillingCustomerType::Individual->value;
        $defaultName = $profile?->account_type === BillingCustomerType::Company && filled($profile->company_name)
            ? $profile->company_name
            : $user->name;

        return response()->view('billing.edit', compact('billingAccount', 'countryCodes', 'usStates', 'defaultCustomerType', 'defaultName'));
    }

    public function update(UpdateBillingAddressRequest $request, PaymentRecordService $paymentRecordService): RedirectResponse
    {
        $user = auth()->user();

        $validated = $request->validated();

        $billingAccount = $user->billingAccount()->updateOrCreate(
            [],
            [
                'name' => $validated['name'],
                'email' => ($validated['email'] ?? '') ?: null,
                ...$request->taxData(),
                'billing_address' => new BillingAddressData(
                    countryCode: $validated['country_code'],
                    postCode: $validated['post_code'],
                    city: $validated['city'],
                    addressLine: $validated['address_line'],
                    state: $validated['country_code'] === 'US' ? ($validated['state'] ?? null) : null,
                ),
            ],
        );

        // A checkout-folytatás (PaymentController) a $user->billingAccount-ot
        // olvassa - ne kérdezze le újra a most mentett sort.
        $user->setRelation('billingAccount', $billingAccount);

        // Ha a userünk azért landolt itt, mert egy csomagválasztás/checkout
        // közben derült ki, hogy hiányzik a számlázási címe (lásd
        // PaymentController::redirectToBillingIfIncomplete()), a most
        // elmentett adatokkal folytatjuk a checkout-ot ahelyett, hogy a
        // /billing oldalon hagynánk - a usernek nem kell újra rákattintania
        // a csomagra.
        $checkoutIntent = session()->pull('checkout_intent');

        // A Stripe Tax a meglévő előfizetés megújításait a Stripe Customer
        // címe alapján adózza - az új címet oda is átvisszük. Folytatott
        // checkoutnál ezt a PaymentController::taxCheckoutOptions() teszi meg.
        if (! is_array($checkoutIntent) && config('services.stripe.automatic_tax_enabled') && $billingAccount->wasChanged(['billing_address', 'customer_type', 'tax_number'])) {
            try {
                $user->syncStripeAddress();

                // Az adóazonosítót csak cégnél vagy a cégből magánszemélyre váltáskor (a régi törlése) kell átvinni.
                if ($billingAccount->isCompany() || ($billingAccount->wasChanged('customer_type') && ! $billingAccount->wasRecentlyCreated)) {
                    $user->syncStripeTaxId();
                }
            } catch (ApiErrorException $e) {
                report($e);
            }
        }

        if (is_array($checkoutIntent)) {
            $paymentController = app(PaymentController::class);
            $priceService = app(LocalizedPriceService::class);

            if (($checkoutIntent['type'] ?? null) === 'subscription' && isset($checkoutIntent['plan'])) {
                return $paymentController->checkoutSubscription($this->resumedCheckoutRequest(CheckoutSubscriptionRequest::class, $request, $checkoutIntent), $paymentRecordService, $priceService);
            }

            if (($checkoutIntent['type'] ?? null) === 'one_time' && config('services.stripe.one_time_payment_enabled')) {
                return $paymentController->checkoutOneTime($request, $paymentRecordService);
            }
        }

        // EU-s (nem magyar) céges adószámnál tájékoztatunk a fordított adózásról, vagy arról, hogy a VIES most
        // nem tudta megerősíteni (újra mentve ismét ellenőrizzük); addig a számla ÁFÁ-val készül.
        $redirect = redirect()->route('billing.edit')->with('success', __('billing.saved'));

        if ($billingAccount->isReverseCharge()) {
            $redirect->with('warning', __('billing.tax_number.reverse_charge_notice'));
        } elseif ($billingAccount->isCompany() && filled($billingAccount->tax_number) && $billingAccount->billing_address?->countryCode !== 'HU' && app(TaxNumberValidator::class)->isEu((string) $billingAccount->billing_address?->countryCode)) {
            $redirect->with('warning', __('billing.tax_number.vies_unavailable_notice'));
        }

        return $redirect;
    }

    public function invoices(Request $request): Response
    {
        $user = auth()->user();

        $billingAccount = $user->billingAccount;

        $invoices = $billingAccount
            ? $billingAccount->invoices()->with('items')->orderByDesc('created_at')->get()
            : collect();

        return response()->view('billing.invoices', compact('invoices'));
    }

    /**
     * A számla PDF-jének letöltése a saját (providertől független) S3
     * archívumból - lásd App\Jobs\ArchiveInvoicePdfJob. Csak a `pdf_path`
     * beállítása UTÁN elérhető (a job csak kiállított számlánál archivál),
     * ezt a billing/invoices.blade.php is ez alapján jeleníti meg/rejti a
     * letöltés gombot.
     *
     * 404-et adunk (nem 403-at) akkor is, ha a számla létezik, de máshoz
     * tartozik - így egy próbálkozó user a válaszból nem tudja megkülönböztetni
     * a "nincs ilyen számla" és a "van, de nem a tiéd" eseteket (nem szivárog
     * ki más userek számla-ID-jainak létezése).
     */
    public function downloadInvoice(Invoice $invoice): StreamedResponse
    {
        $billingAccount = auth()->user()->billingAccount;

        if (! $invoice->pdf_path || ! $billingAccount || $invoice->billing_account_id !== $billingAccount->id) {
            abort(404);
        }

        return Storage::disk('s3_invoices')->download($invoice->pdf_path, ($invoice->invoice_number ?: $invoice->id).'.pdf');
    }

    /**
     * A számlázási címhez tett kitérő előtt megszakadt checkout kérése a
     * megőrzött intentből, a checkout saját FormRequest-jével validálva (a
     * hiba ugyanúgy az intent hibacsomagjába kerül, mint közvetlen
     * beküldésnél).
     *
     * @template T of CheckoutPlanRequest
     *
     * @param  class-string<T>  $requestClass
     * @param  array<string, mixed>  $checkoutIntent
     * @return T
     */
    private function resumedCheckoutRequest(string $requestClass, Request $request, array $checkoutIntent): CheckoutPlanRequest
    {
        $checkoutRequest = $requestClass::createFrom($request);
        $checkoutRequest->merge([
            'plan' => $checkoutIntent['plan'],
            'immediate_performance' => $checkoutIntent['immediate_performance'] ?? null,
        ]);
        $checkoutRequest->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

        return $checkoutRequest;
    }
}
