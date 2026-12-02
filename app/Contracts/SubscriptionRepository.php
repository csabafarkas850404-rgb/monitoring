<?php

namespace App\Contracts;

use App\DTOs\SubscriptionData;
use App\Models\ErrorSubscription;
use Illuminate\Support\Collection;

interface SubscriptionRepository
{
    public function create(SubscriptionData $data): ErrorSubscription;

    /**
     * Feliratkozott-e már a felhasználó erre a hibára: user_id egyezés VAGY a
     * fiók e-mail címe (kisbetűsítve) egyezik egy meglévő feliratkozással
     * (a feliratkozás egyedi a (hiba, e-mail) páron, dátum nem számít).
     */
    public function hasUserSubscribed(int $userId, ?string $email, int $errorId): bool;

    public function getSubscribersByErrorId(int $errorId): Collection;

    public function getSubscriptionsForUser(int $userId): Collection;

    public function findUserSubscription(int $userId, int $subscriptionId): ?ErrorSubscription;

    public function saveResolutionMessage(int $subscriptionId, string $message): void;
}
