<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreFaqItemRequest extends FormRequest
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
            'faq_category_id' => ['required', 'exists:faq_categories,id'],
            'question' => ['required', 'array'],
            'question.hu' => ['required', 'string', 'max:500'],
            'question.en' => ['required', 'string', 'max:500'],
            'question.de' => ['nullable', 'string', 'max:500'],
            'question.fr' => ['nullable', 'string', 'max:500'],
            'question.es' => ['nullable', 'string', 'max:500'],
            'question.ar' => ['nullable', 'string', 'max:500'],
            'answer' => ['required', 'array'],
            'answer.hu' => ['required', 'string'],
            'answer.en' => ['required', 'string'],
            'answer.de' => ['nullable', 'string'],
            'answer.fr' => ['nullable', 'string'],
            'answer.es' => ['nullable', 'string'],
            'answer.ar' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
