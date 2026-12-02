<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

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
            'name' => ['required', 'string', 'max:255'],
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
