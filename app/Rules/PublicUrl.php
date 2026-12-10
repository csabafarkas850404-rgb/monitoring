<?php

namespace App\Rules;

use App\Exceptions\UnsafeTargetException;
use App\Support\PublicTargetGuard;
use App\Support\TargetUrl;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Mentéskor érvényesített URL-szabály: http/https, engedélyezett port, és a
 * host nem mutathat privát/belső címre. A tényleges védelem a kimenő kérésnél
 * van (SafeHttpClient), ez csak korán, érthető hibaüzenettel jelez. A (még)
 * fel nem oldható hostot átengedjük: a DNS-ellenőrzés majd jelzi.
 */
class PublicUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail(__('monitoring.validation.public_url.invalid'));

            return;
        }

        try {
            $target = TargetUrl::parse($value, config('monitoring.http_allowed_ports'));
            app(PublicTargetGuard::class)->resolvePublicAddresses($target->host);
        } catch (UnsafeTargetException $exception) {
            $message = match ($exception->reason) {
                UnsafeTargetException::SCHEME_NOT_ALLOWED => 'scheme',
                UnsafeTargetException::PORT_NOT_ALLOWED => 'port',
                UnsafeTargetException::PRIVATE_ADDRESS => 'private',
                UnsafeTargetException::UNRESOLVABLE => null,
                default => 'invalid',
            };

            if ($message !== null) {
                $fail(__("monitoring.validation.public_url.{$message}"));
            }
        }
    }
}
