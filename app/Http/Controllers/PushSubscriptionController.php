<?php

namespace App\Http\Controllers;

use App\Http\Requests\DestroyPushSubscriptionRequest;
use App\Http\Requests\StorePushSubscriptionRequest;
use App\Models\DynamoFcmToken;
use Illuminate\Http\JsonResponse;

/**
 * A böngésző (Firebase JS SDK, lásd resources/js/push.js) itt regisztrálja
 * (és törli) a saját FCM tokenjét - ezt használja a PushNotificationService,
 * amikor a chat "új üzenet" eseményét nem sikerült websocketen kézbesíteni
 * (lásd /admin/docs/chat 3.5, App\Http\Controllers\Internal\ChatPushController).
 */
class PushSubscriptionController extends Controller
{
    public function store(StorePushSubscriptionRequest $request): JsonResponse
    {
        $validated = $request->validated();

        DynamoFcmToken::register(auth()->user()->id, $validated['token'], $validated['platform'] ?? 'web');

        return response()->json(['ok' => true]);
    }

    public function destroy(DestroyPushSubscriptionRequest $request): JsonResponse
    {
        $validated = $request->validated();

        DynamoFcmToken::deleteOwnedBy(auth()->user()->id, $validated['token']);

        return response()->json(['ok' => true]);
    }
}
