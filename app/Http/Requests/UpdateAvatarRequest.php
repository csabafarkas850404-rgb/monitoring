<?php

namespace App\Http\Requests;

use App\Services\AvatarService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Profilkép feltöltése (ProfileController::updateAvatar()).
 *
 * A kép kliens-oldalon (resources/js/avatar-cropper.js) már kör-előnézetben
 * kivágott, fix 480x480-as négyzetté van alakítva - a validáció itt
 * szándékosan tág (a böngésző natívan sok formátumot be tud olvasni egy
 * <canvas>-ba, ami a kliens-oldali vágáshoz kell; a fájlválasztóban
 * ténylegesen kiválasztható típusokat az avatar-manager.blade.php `accept`
 * attribútuma szabja meg). A pixelméret felső határát lásd
 * AvatarService::MAX_INPUT_DIMENSION.
 */
class UpdateAvatarRequest extends FormRequest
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
            'avatar' => [
                'required',
                'image',
                'mimes:jpeg,jpg,png,gif,bmp,webp,avif',
                'max:8192',
                Rule::dimensions()->maxWidth(AvatarService::MAX_INPUT_DIMENSION)->maxHeight(AvatarService::MAX_INPUT_DIMENSION),
            ],
        ];
    }
}
