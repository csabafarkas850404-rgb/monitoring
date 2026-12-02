<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\PushNotificationFallbackRequest;
use App\Jobs\SendNotificationPushJob;
use App\Models\User;
use App\Services\PushNotificationService;
use Illuminate\Http\JsonResponse;

/**
 * ÁTMENETI végpont, ugyanazért, mint az App\Http\Controllers\Internal\
 * ChatPushController: a booker-node korábbi verziója hívta, ha egy
 * admin/rendszer-értesítést nem tudott websocketen kézbesíteni. Az új node
 * kiélesítése után törölhető.
 */
class NotificationPushController extends Controller
{
    public function pushFallback(PushNotificationFallbackRequest $request, PushNotificationService $push): JsonResponse
    {
        $validated = $request->validated();

        if (! $push->isConfigured()) {
            return response()->json(['ok' => true, 'sent' => false, 'reason' => 'push_not_configured']);
        }

        $recipient = User::findCached($validated['recipient_id']);

        if (! $recipient) {
            return response()->json(['ok' => true, 'sent' => false, 'reason' => 'user_not_found']);
        }

        // Az FCM-hívás az "external" queue-n fut, nem ebben a kérésben -
        // lásd SendNotificationPushJob docblockját (admin-broadcastnál ez
        // offline címzettenként egy belső kérés).
        SendNotificationPushJob::dispatch($recipient->id, $validated['title'], $validated['body'], $validated['type'], $validated['url'] ?? null);

        return response()->json(['ok' => true, 'queued' => true]);
    }
}
