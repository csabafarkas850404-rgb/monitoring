<?php

namespace App\Http\Requests;

use App\Models\DynamoFcmToken;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A natív app (iOS/Android) FCM-tokenjének regisztrálása
 * (Api\DevicePushTokenController::store()).
 */
class StoreDevicePushTokenRequest extends FormRequest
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
            'platform' => ['required', 'string', Rule::in(DynamoFcmToken::MOBILE_PLATFORMS)],
        ];
    }
}
