<?php

namespace App\Http\Requests;

use App\Models\FaqCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendSupportChatMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A history-t a kliens küldi vissza (resources/js/support.js), és
     * változatlanul a Claude-prompt része lesz (SupportChatbotService::
     * formatHistory()) - hosszkorlát nélkül egyetlen kérés tetszőleges
     * méretű, fizetős promptot generálhatna. A 2000 karakter ugyanaz, ami a
     * user üzenetére ("message") és az AI válaszára (SupportChatbotService::
     * respond() Str::limit) is érvényes, tehát valódi beszélgetést nem vág.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category_key' => ['nullable', 'string', Rule::in(FaqCategory::allowedKeysFor($this->user()))],
            'message' => ['required', 'string', 'max:2000'],
            'history' => ['nullable', 'array', 'max:20'],
            'history.*.role' => ['required_with:history', 'string', Rule::in(['user', 'assistant'])],
            'history.*.content' => ['required_with:history', 'string', 'max:2000'],
        ];
    }
}
