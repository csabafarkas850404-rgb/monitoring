<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRegionRequest extends FormRequest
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
            'name' => 'required',
            // A régió kódja az elfogadási napló 2 karakteres region_code oszlopába kerül.
            'code' => ['required', 'size:2', Rule::unique('legal_regions', 'code')->ignore($this->route('id'))],
        ];
    }
}
