<?php

namespace App\Repositories;

use App\Contracts\SubscriptionRepository;
use App\DTOs\SubscriptionData;
use App\Models\ErrorSubscription;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

final class EloquentSubscriptionRepository implements SubscriptionRepository
{
    /**
     * Egy cím egyszer iratkozhat fel ugyanarra a hibára (a címet kisbetűsen tároljuk): a
     * másodikra a meglévő sor jön vissza (wasRecentlyCreated = false). Ha a meglévő sort már
     * értesítettük (a hiba azóta újranyílt), az új feliratkozás újra élesíti: így az újabb
     * lezáráskor megint kap levelet - de csak aki ezt kérte, a többiek nem.
     */
    public function create(SubscriptionData $data): ErrorSubscription
    {
        $attributes = ['reported_error_id' => $data->errorId, 'email' => mb_strtolower($data->email)];
        $values = ['user_id' => $data->userId, 'locale' => $data->locale];

        try {
            $subscription = ErrorSubscription::firstOrCreate($attributes, $values);
        } catch (UniqueConstraintViolationException) {
            $subscription = ErrorSubscription::where($attributes)->firstOrFail();
        }

        if (! $subscription->wasRecentlyCreated) {
            $subscription->fill([
                'user_id' => $subscription->user_id ?? $data->userId,
                'locale' => $data->locale,
            ]);

            if ($subscription->notified_at !== null) {
                $subscription->fill(['notified_at' => null, 'resolution_message' => null]);
            }

            $subscription->save();
        }

        return $subscription;
    }

    public function hasUserSubscribed(int $userId, ?string $email, int $errorId): bool
    {
        return ErrorSubscription::where('reported_error_id', $errorId)
            ->where(function ($query) use ($userId, $email) {
                $query->where('user_id', $userId);

                if (filled($email)) {
                    $query->orWhere('email', mb_strtolower($email));
                }
            })
            ->exists();
    }

    public function getSubscribersByErrorId(int $errorId): Collection
    {
        return ErrorSubscription::where('reported_error_id', $errorId)->get();
    }

    public function getSubscriptionsForUser(int $userId): Collection
    {
        return ErrorSubscription::with('reportedError')
            ->where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function findUserSubscription(int $userId, int $subscriptionId): ?ErrorSubscription
    {
        return ErrorSubscription::with('reportedError')
            ->where('user_id', $userId)
            ->where('id', $subscriptionId)
            ->first();
    }

    /**
     * A feliratkozóra mentett javítási üzenet; egyúttal a feliratkozás értesítettnek számít.
     */
    public function saveResolutionMessage(int $subscriptionId, string $message): void
    {
        ErrorSubscription::where('id', $subscriptionId)->update([
            'resolution_message' => $message,
            'notified_at' => now(),
        ]);
    }
}
