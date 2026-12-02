<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;

/**
 * Egy user két olvasatlan-számlálója (chat-üzenetek, értesítések) egyetlen
 * Redis-körrel (MGET); csak a hiányzó számlálót számoljuk újra a DynamoDB-ből
 * (ChatService/UserNotificationService::resolveUnreadCount()). A webes
 * UnreadCountsController és az iOS-badge (PushNotificationService) közös
 * logikája.
 *
 * A számlálók a HÍVÓ régiójának (alapértelmezett) Redis-ében vannak: a webes
 * kérés és a címzett régiójában futó push-job is a saját régiójából hívja.
 */
class UnreadCountsService
{
    public function __construct(
        private readonly ChatService $chatService,
        private readonly UserNotificationService $notificationService,
    ) {}

    /**
     * @return array{chat: int, notifications: int}
     */
    public function forUser(int $userId): array
    {
        [$chat, $notifications] = Redis::mget([
            $this->chatService->unreadCountCacheKey($userId),
            $this->notificationService->unreadCountCacheKey($userId),
        ]);

        return [
            'chat' => $this->chatService->resolveUnreadCount($userId, $chat),
            'notifications' => $this->notificationService->resolveUnreadCount($userId, $notifications),
        ];
    }
}
