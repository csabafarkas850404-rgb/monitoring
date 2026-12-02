<?php

namespace App\Http\Requests;

use App\Models\DynamoFcmToken;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A natív app FCM-tokenjének törlése (Api\DevicePushTokenController::
 * destroy()). A platform a törléshez nem szükséges, de a regisztrációval
 * azonos törzset is elfogadjuk.
 */
class DestroyDevicePushTokenRequest extends FormRequest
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
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['sometimes', 'string', Rule::in(DynamoFcmToken::MOBILE_PLATFORMS)],
        ];
    }
}
