<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\NotifyNewChatMessageRequest;
use App\Jobs\SendChatPushJob;
use App\Models\User;
use App\Services\PushNotificationService;
use Illuminate\Http\JsonResponse;

/**
 * ÁTMENETI végpont: a booker-node korábbi (pattern-feliratkozásos) verziója
 * hívta, amikor egy "new_message" eseményt nem tudott websocketen kézbesíteni.
 * Az új booker-node már nem hívja - a push-ról a Laravel dönt a PUBLISH
 * eredményéből (App\Services\OfflinePushDispatcher). Csak azért maradt, hogy
 * egy gördülő deploy alatt (új Laravel, még régi node-példányok) ne vesszen el
 * push; az új booker-node kiélesítése után a NotificationPushController-rel, a
 * route-okkal és a tesztjeikkel együtt törölhető (lásd /admin/docs/chat 3.5).
 *
 * Nem user-facing route: a `internal.secret` middleware (megosztott titok)
 * védi, nincs Laravel session/CSRF a kérésben.
 */
class ChatPushController extends Controller
{
    public function notifyNewMessage(NotifyNewChatMessageRequest $request, PushNotificationService $push): JsonResponse
    {
        $validated = $request->validated();

        if (! $push->isConfigured()) {
            return response()->json(['ok' => true, 'sent' => false, 'reason' => 'push_not_configured']);
        }

        // findCached(): itt csak megjelenítésre (push cím) és a DynamoFcmToken
        // lekérdezéshez kell a user (lásd PushNotificationService), nem
        // jogosultsági döntéshez - lásd User::findCached() docblockja.
        $sender = User::findCached($validated['sender_id']);
        $recipient = User::findCached($validated['recipient_id']);

        if (! $sender || ! $recipient) {
            return response()->json(['ok' => true, 'sent' => false, 'reason' => 'user_not_found']);
        }

        // Az FCM-hívás az "external" queue-n fut, nem ebben a kérésben -
        // lásd SendChatPushJob docblockját.
        SendChatPushJob::dispatch($sender->id, $recipient->id, $validated['match_id']);

        return response()->json(['ok' => true, 'queued' => true]);
    }
}
