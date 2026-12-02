<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A user mentett nyelvének módosítása a mobil API-n (PUT /api/v1/account/locale):
 * a támogatott nyelvek (config('language-selector.locales')) egyike.
 */
class ApiUpdateLocaleRequest extends FormRequest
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
            'locale' => ['required', 'string', Rule::in(config('language-selector.locales', []))],
        ];
    }
}
