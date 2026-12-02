<?php

namespace App\Http\Requests;

use App\Services\MfaService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A második lépcsős (MFA) kód beküldése (MfaController::verify()).
 */
class VerifyMfaChallengeRequest extends FormRequest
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
            'method' => ['required', Rule::in(app(MfaService::class)->allowedMethods())],
            'code' => ['required', 'string', 'max:20'],
        ];
    }
}
