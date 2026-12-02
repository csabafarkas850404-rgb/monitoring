<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * ÁTMENETI belső végpont (NotificationPushController::pushFallback()), amit
 * a booker-node régi verziója hívott. Nem user-facing: a `internal.secret`
 * middleware védi, ezért nincs mit authorizálni.
 */
class PushNotificationFallbackRequest extends FormRequest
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
            'recipient_id' => ['required', 'integer'],
            'type' => ['required', 'string'],
            'title' => ['required', 'string'],
            'body' => ['required', 'string'],
            'url' => ['nullable', 'string'],
        ];
    }
}
