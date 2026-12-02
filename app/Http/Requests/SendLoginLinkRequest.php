<?php

namespace App\Http\Requests;

use App\Rules\Turnstile;
use App\Support\LoginMethods;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Belépő link kérése e-mailben (LoginLinkController::send()).
 */
class SendLoginLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(LoginMethods::isEnabled('email_link'), 404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'cf-turnstile-response' => [new Turnstile],
        ];
    }
}
