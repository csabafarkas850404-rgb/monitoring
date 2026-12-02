<?php

namespace App\Http\Requests;

use App\Enums\IllustratedAvatar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Illusztrált avatar választása (ProfileController::selectIllustratedAvatar()).
 */
class SelectIllustratedAvatarRequest extends FormRequest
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
            'key' => ['required', Rule::enum(IllustratedAvatar::class)],
        ];
    }
}
