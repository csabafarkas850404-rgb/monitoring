<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A booker-node (és más DB nélküli testvér-szolgáltatás) hibajelentése
 * (ExternalErrorReportController::store()). Nem user-facing: a
 * `internal.secret` middleware védi, ezért nincs mit authorizálni.
 */
class StoreExternalErrorReportRequest extends FormRequest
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
            'exception_class' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string'],
            'file' => ['required', 'string', 'max:255'],
            'line' => ['required', 'integer'],
            'context' => ['nullable', 'string', 'max:255'],
            'trace_id' => ['nullable', 'string', 'max:255'],
            'stack_trace' => ['nullable', 'string', 'max:20000'],
        ];
    }
}
