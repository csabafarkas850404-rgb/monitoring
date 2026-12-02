<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Egy beszélgetés üzeneteinek lapozása (ChatController::messages()). A
 * "before" és az "after" egymást kizárja - lásd a controller docblockját.
 */
class ListChatMessagesRequest extends FormRequest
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
            'before' => ['nullable', 'string', 'prohibits:after'],
            'after' => ['nullable', 'string'],
        ];
    }
}
