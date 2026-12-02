<?php

namespace App\Http\Requests;

use App\Support\Countries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCountryRequest extends FormRequest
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
            'name' => 'required',
            'code' => ['required', Rule::in(Countries::codes()), Rule::unique('legal_countries', 'code')->ignore($this->route('id'))],
            'legal_region_id' => 'required|exists:legal_regions,id',
            'default_locale' => ['required', Rule::in(config('language-selector.locales'))],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper((string) $this->input('code'))]);
        }
    }
}
