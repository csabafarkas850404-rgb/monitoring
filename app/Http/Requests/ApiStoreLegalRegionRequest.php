<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A régió-ellenőrzés válasza (POST /api/v1/legal/region): a kérés országa a
 * user tartós ('default') vagy ideiglenes ('temp') régiója.
 */
class ApiStoreLegalRegionRequest extends FormRequest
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
            'location_type' => ['required', 'string', Rule::in(['default', 'temp'])],
        ];
    }
}
