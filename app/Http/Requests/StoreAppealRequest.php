<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Fellebbezés beküldése (AppealController::store()).
 */
class StoreAppealRequest extends FormRequest
{
    /**
     * Fellebbezni csak egy felfüggesztés ellen lehet - felfüggesztés nélkül
     * (a felületen nem is érhető el) egy user_report nélküli, értelmetlen
     * fellebbezés jött volna létre az admin listában.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()->suspended_at;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:2000'],
        ];
    }
}
