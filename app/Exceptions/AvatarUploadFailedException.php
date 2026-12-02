<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Validation\ValidationException;

/**
 * A feltöltött profilkép nem dolgozható fel (nem dekódolható), vagy nem
 * menthető a tárhelyre - lásd App\Services\AvatarService::storeUpload().
 */
class AvatarUploadFailedException extends Exception
{
    /**
     * A feltöltés mezőszintű hibája (webes és API-s válasz is ezt használja).
     */
    public function toValidationException(): ValidationException
    {
        return ValidationException::withMessages(['avatar' => [__('profile.avatar_upload_error')]]);
    }
}
