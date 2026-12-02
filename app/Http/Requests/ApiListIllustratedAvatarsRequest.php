<?php

namespace App\Http\Requests;

use App\Enums\Gender;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Az illusztrált avatarok listája (GET /api/v1/profile/avatars): a nem
 * szerinti szűrés nem kötelező (hiányában a user nemének avatarjai, ha az sincs
 * megadva, az összes).
 */
class ApiListIllustratedAvatarsRequest extends FormRequest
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
            'gender' => ['nullable', Rule::enum(Gender::class)],
        ];
    }
}
