<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * ÁTMENETI belső végpont (ChatPushController::notifyNewMessage()), amit a
 * booker-node régi verziója hívott. Nem user-facing: a `internal.secret`
 * middleware védi, ezért nincs mit authorizálni.
 */
class NotifyNewChatMessageRequest extends FormRequest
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
            'sender_id' => ['required', 'integer'],
            'recipient_id' => ['required', 'integer'],
            'match_id' => ['required', 'string'],
        ];
    }
}
