<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Szöveg utólagos hozzáadása egy már publikált dokumentumverzióhoz (lásd
 * LegalDocumentPublisher::addCountryTexts()): nyelvenként egy cím és szöveg,
 * a StoreDocumentRequest 'countries' szerkezetével.
 */
class AddCountryTextsRequest extends FormRequest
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
            'countries' => ['required', 'array'],
            'countries.*.title' => ['required', 'string', 'max:255'],
            'countries.*.content' => ['required', 'string'],
        ];
    }
}
