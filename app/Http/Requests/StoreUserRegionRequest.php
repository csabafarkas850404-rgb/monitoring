<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A webes régió-ellenőrzés beküldése (legal-compliance::region.store): a kérés
 * országa tartós ('default') vagy ideiglenes ('temp') tartózkodási hely.
 * Korábban bármilyen érték "temp"-nek számított.
 */
class StoreUserRegionRequest extends FormRequest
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
            'locationType' => ['required', 'string', Rule::in(['default', 'temp'])],
        ];
    }
}
