<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Egyszerű honeypot csapda: egy CSS-sel láthatatlanná tett mezőt (lásd
 * resources/views/auth/register.blade.php) egy valódi user sosem tölt ki,
 * egy egyszerű bot-szkript (ami minden input mezőt automatikusan kitölt)
 * viszont igen. Ha értéket kapunk benne, botnak tekintjük a beküldést.
 */
class Honeypot implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (filled($value)) {
            $fail(__('auth.captcha_failed'));
        }
    }
}
