<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Önkiszolgáló fióktörlés (AccountController::destroy()): a user a modalban
 * külön tudomásul veszi a törlés következményeit.
 */
class DestroyAccountRequest extends FormRequest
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
            'acknowledge_deletion' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'acknowledge_deletion.accepted' => __('account.delete_acknowledge_required'),
        ];
    }
}
