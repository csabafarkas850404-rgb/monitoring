<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;

/**
 * Egy user olvasatlan-számlálója (értesítések) egyetlen Redis-körrel; ha a
 * számláló hiányzik, a DynamoDB-ből számoljuk újra
 * (UserNotificationService::resolveUnreadCount()). A webes
 * UnreadCountsController és az iOS-badge (PushNotificationService) közös
 * logikája.
 *
 * A számláló a HÍVÓ régiójának (alapértelmezett) Redis-ében van: a webes
 * kérés és a címzett régiójában futó push-job is a saját régiójából hívja.
 */
class UnreadCountsService
{
    public function __construct(
        private readonly UserNotificationService $notificationService,
    ) {}

    /**
     * @return array{notifications: int}
     */
    public function forUser(int $userId): array
    {
        $notifications = Redis::get($this->notificationService->unreadCountCacheKey($userId));

        return [
            'notifications' => $this->notificationService->resolveUnreadCount($userId, $notifications),
        ];
    }
}
