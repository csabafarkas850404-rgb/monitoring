<?php

namespace App\Domain\Monitoring\Rules;

use App\Domain\Monitoring\Exceptions\UnsafeTargetException;
use App\Domain\Monitoring\Support\PublicTargetGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * TCP port monitor célja: hostnév vagy IP-cím (séma, port, útvonal nélkül), ami
 * nem mutathat privát/belső címre. Mint a PublicUrl: a tényleges védelem a
 * kapcsolatnál van (PublicTargetGuard), ez csak korán, érthető üzenettel jelez.
 */
class PublicHost implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $host = is_string($value) ? strtolower(trim($value)) : '';

        $looksLikeHost = filter_var($host, FILTER_VALIDATE_IP) !== false
            || preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $host) === 1;

        if (! $looksLikeHost) {
            $fail(__('monitoring.validation.public_host.invalid'));

            return;
        }

        try {
            app(PublicTargetGuard::class)->resolvePublicAddresses($host);
        } catch (UnsafeTargetException $exception) {
            if ($exception->reason !== UnsafeTargetException::UNRESOLVABLE) {
                $fail(__('monitoring.validation.public_url.private'));
            }
        }
    }
}
