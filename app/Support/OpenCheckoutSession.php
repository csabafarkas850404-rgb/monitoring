<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * A userhez és előfizetés-típushoz (Cashier subscription "type") tartozó,
 * még nyitott Stripe Checkout Session nyilvántartása - lásd
 * PaymentController::startNewSubscriptionCheckout().
 *
 * Enélkül két fülről, dupla kattintással, vagy a fizetés és a webhook
 * feldolgozása közötti percekben újra a csomagválasztóhoz lépve egy MÁSODIK
 * Checkout Session indult, és ha a user mindkettőt kifizette, két Stripe-
 * előfizetése lett (dupla terhelés). Így típusonként legfeljebb egy nyitott
 * session él: ugyanarra a csomagra a meglévőt kapja vissza, másik csomagnál
 * a régit lejártatjuk.
 */
final class OpenCheckoutSession
{
    /**
     * @return array{id: string, url: string, price: string}|null
     */
    public static function find(int $userId, string $subscriptionType): ?array
    {
        $session = Cache::get(self::key($userId, $subscriptionType));

        return is_array($session) ? $session : null;
    }

    /**
     * A session lejártáig (Stripe alapból 24 óra) tartjuk meg.
     */
    public static function remember(int $userId, string $subscriptionType, string $sessionId, string $url, string $priceId, int $expiresAt): void
    {
        $seconds = $expiresAt - now()->getTimestamp();

        if ($seconds <= 0) {
            return;
        }

        Cache::put(self::key($userId, $subscriptionType), ['id' => $sessionId, 'url' => $url, 'price' => $priceId], $seconds);
    }

    /**
     * Csak akkor töröl, ha a nyilvántartott session ugyanaz - egy késve
     * érkező webhook ne törölje egy azóta indított újabb session bejegyzését.
     */
    public static function forgetIfMatches(int $userId, string $subscriptionType, string $sessionId): void
    {
        if ((self::find($userId, $subscriptionType)['id'] ?? null) === $sessionId) {
            Cache::forget(self::key($userId, $subscriptionType));
        }
    }

    private static function key(int $userId, string $subscriptionType): string
    {
        return "open_checkout_session:{$userId}:{$subscriptionType}";
    }
}
