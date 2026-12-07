<?php

namespace App\Domain\Monitoring\Support;

use Illuminate\Support\Facades\Lang;

/**
 * A CheckOutcome stabil hibakódját ("unexpected_status: 503") a felhasználónak
 * szóló, lefordított szöveggé alakítja. A tiltott célnál ("unsafe_target:
 * private_address") a részletet szándékosan nem mutatjuk, hogy a belső
 * címek ne szivárogjanak ki.
 */
class MonitorErrorPresenter
{
    public function describe(?string $error, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        [$code, $detail] = array_pad(array_map('trim', explode(':', (string) $error, 2)), 2, '');

        if ($code === '' || ! Lang::has("monitoring.errors.{$code}", $locale)) {
            return __('monitoring.errors.unknown', [], $locale);
        }

        return __("monitoring.errors.{$code}", ['detail' => $code === 'unsafe_target' ? '' : $detail], $locale);
    }
}
