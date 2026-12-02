<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ActionUserReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return string[]
     */
    public function rules(): array
    {
        return [
            'resolution_note' => 'required|string|max:2000',
        ];
    }
}
