<?php

namespace App\Http\Requests;

use App\Enums\ReportReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Másik user jelentése (UserSafetyController::report()).
 */
class ReportUserRequest extends FormRequest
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
            'reason' => ['required', Rule::in(array_map(fn (ReportReason $reason) => $reason->value, ReportReason::cases()))],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
