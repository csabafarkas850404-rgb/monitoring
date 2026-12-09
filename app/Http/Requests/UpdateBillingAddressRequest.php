<?php

namespace App\Http\Requests;

use App\Contracts\VatNumberVerifier;
use App\Enums\BillingCustomerType;
use App\Enums\VatVerification;
use App\Services\TaxNumberValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A számlázási adatok mentése (BillingController::update()).
 */
class UpdateBillingAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_type' => ['nullable', Rule::enum(BillingCustomerType::class)],
            'name' => ['required', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'country_code' => ['required', 'string', 'size:2', 'exists:legal_countries,code'],
            'post_code' => ['required', 'string', 'max:16'],
            'city' => ['required', 'string', 'max:255'],
            'address_line' => ['required', 'string', 'max:255'],
            // Csak US címnél kötelező/érvényes - lásd App\DTOs\BillingAddressData
            // docblockja: ez NEM számlázási mező, hanem a
            // RefundPolicyResolver US-állam-szintű jogszabályi ágaihoz
            // (Maine/New York/Illinois) kell, lásd /admin/docs/refund-policy.
            'state' => ['nullable', 'string', 'required_if:country_code,US', 'in:'.implode(',', array_keys(config('us-states')))],
        ];
    }

    /**
     * Az ügyfél típusa (alapból magánszemély).
     */
    public function customerType(): BillingCustomerType
    {
        return BillingCustomerType::tryFrom((string) $this->input('customer_type')) ?? BillingCustomerType::Individual;
    }

    /**
     * Céges vevőnél az adóazonosító ellenőrzése: magyar cégnek kötelező és ellenőrző számjegyes adószám; az EU-s
     * (nem magyar) közösségi adószámot a VIES élőben is ellenőrzi (érvénytelen: hiba; nem elérhető: megerősítetlenül
     * mentődik); az amerikai EIN és az ausztrál ABN formailag ellenőrzött; más országnál szabad szöveg.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->customerType() !== BillingCustomerType::Company || $validator->errors()->isNotEmpty()) {
                return;
            }

            $country = (string) $this->input('country_code');
            $tax = app(TaxNumberValidator::class);
            $raw = trim((string) $this->input('tax_number', ''));

            if ($raw === '') {
                if ($country === 'HU') {
                    $validator->errors()->add('tax_number', __('billing.tax_number.required_hu'));
                }

                return;
            }

            $normalized = $tax->normalize($country, $raw);

            if ($tax->isChecked($country) && ! $tax->isValid($country, $normalized)) {
                $validator->errors()->add('tax_number', __('billing.tax_number.invalid_'.($tax->isEu($country) && $country !== 'HU' ? 'eu' : strtolower($country))));

                return;
            }

            $this->verification = null;

            if ($country !== 'HU' && $tax->isEu($country)) {
                [$prefix, $number] = $tax->splitEuVat($country, $normalized);
                $this->verification = app(VatNumberVerifier::class)->verify($prefix, $number);

                if ($this->verification === VatVerification::Invalid) {
                    $validator->errors()->add('tax_number', __('billing.tax_number.vies_invalid'));
                }
            }
        }];
    }

    /**
     * A számlázási fiók típus-, adóazonosító- és megerősítés-mezői (magánszemélynél üresek).
     *
     * @return array{customer_type: BillingCustomerType, tax_number: string|null, vat_verified_at: Carbon|null}
     */
    public function taxData(): array
    {
        $type = $this->customerType();
        $raw = trim((string) $this->input('tax_number', ''));

        if ($type === BillingCustomerType::Individual || $raw === '') {
            return ['customer_type' => $type, 'tax_number' => null, 'vat_verified_at' => null];
        }

        return [
            'customer_type' => $type,
            'tax_number' => app(TaxNumberValidator::class)->normalize((string) $this->input('country_code'), $raw),
            'vat_verified_at' => $this->verification === VatVerification::Valid ? now() : null,
        ];
    }

    /** A VIES-ellenőrzés eredménye (csak EU-s, nem magyar céges adószámnál). */
    private ?VatVerification $verification = null;

    /**
     * A country_code-ot MÉG a validáció ELŐTT normalizáljuk nagybetűsre - a
     * legal_countries.code mindig nagybetűs (lásd LegalCountry::
     * getCountryCodes()), az exists:legal_countries,code szabály pedig a
     * nyers bemeneten fut: MySQL alapértelmezett (case-insensitive)
     * collation-jén ez véletlenül működne kisbetűs bemenettel is, de nem
     * garantált (pl. SQLite-on az '=' már case-sensitive) - a normalizálás
     * ELŐBBRE hozásával a validáció maga is konzisztens marad.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['country_code' => strtoupper((string) $this->input('country_code'))]);
    }
}
