<?php

namespace App\Http\Requests;

use App\Models\Profile;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A profil módosítása a mobil API-n (PATCH /api/v1/profile): jelenleg csak a név. Részleges módosítás: csak a
 * küldött mezők számítanak. Az új profilmezők (fióktípus, cégadatok stb.) az API-n csak olvashatók.
 */
class ApiUpdateProfileRequest extends FormRequest
{
    private ?Profile $profile = null;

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
            'name' => ['sometimes', 'required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => mb_strtolower(__('profile.name_label'))];
    }

    /**
     * A user profilja (vagy egy még nem mentett, üres) - kérésenként egyszer
     * töltjük be, a controller is ezt használja.
     */
    public function profile(): Profile
    {
        return $this->profile ??= $this->user()->profile()->firstOrNew();
    }
}
