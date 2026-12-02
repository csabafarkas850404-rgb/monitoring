<?php

namespace App\Rules;

use App\Enums\AbuseSignalKind;
use App\Services\AbuseBlocklistService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Tiltott (felfüggesztett, majd törölt) fiók e-mail címével nem lehet
 * regisztrálni - lásd App\Services\AbuseBlocklistService. Az üzenet
 * szándékosan általános, nem árulja el a tiltás tényét.
 */
class EmailNotBlocklisted implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && $value !== '' && app(AbuseBlocklistService::class)->isBanned(AbuseSignalKind::Email, $value)) {
            $fail(__('auth.email_not_allowed'));
        }
    }
}
