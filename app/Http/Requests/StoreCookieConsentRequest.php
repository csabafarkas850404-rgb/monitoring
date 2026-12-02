<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCookieConsentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'allow_cookies' => ['sometimes', 'array'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $groups = config('cookie-consent.groups', []);
        $allowedCookies = (array) $this->input('allow_cookies', []);

        $this->merge([
            'allow_cookies' => array_intersect_key($allowedCookies, $groups),
        ]);
    }
}
