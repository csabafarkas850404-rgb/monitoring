<?php

namespace App\Support\ExternalApiLog;

/**
 * A külső API (Stripe/Billingo) napló bekapcsolt állapota - egy helyen,
 * mert a Stripe-kliens dekorálása (ExternalApiLogServiceProvider), a
 * Billingo Guzzle middleware (BillingoInvoiceProvider) és a bootstrap/app.php
 * kérés-middleware-je is ezt kérdezi.
 *
 * Minden környezetben aktív (élesben is, config('external-api-log.
 * retention_days') napos megőrzéssel), kivéve a teszt-futásokat: a Stripe SDK
 * HTTP-kliense statikus a teljes PHP-processzre, és a teszt-suite saját
 * (hamis) klienseket állít be - a dekoráló ezeket felülírná.
 */
final class ExternalApiLog
{
    /**
     * @var list<string>
     */
    public const array DISABLED_ENVIRONMENTS = ['testing', 'dusk.local'];

    public static function isEnabled(): bool
    {
        return (bool) config('external-api-log.enabled', true)
            && ! app()->environment(self::DISABLED_ENVIRONMENTS);
    }
}
