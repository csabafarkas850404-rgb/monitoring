<?php

namespace App\Http\Requests;

use App\Services\MfaService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A Google Authenticator beállításának megerősítése (MfaController::confirmTotp()).
 */
class ConfirmTotpRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(app(MfaService::class)->isMethodAllowed('totp'), 404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20'],
        ];
    }
}
