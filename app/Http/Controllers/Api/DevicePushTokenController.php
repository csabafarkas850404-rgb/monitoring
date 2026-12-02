<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DestroyDevicePushTokenRequest;
use App\Http\Requests\StoreDevicePushTokenRequest;
use App\Models\DynamoFcmToken;
use Illuminate\Http\Response;

/**
 * POST/DELETE /api/v1/devices/push-token - a natív app (iOS/Android) itt
 * regisztrálja és törli a saját FCM-tokenjét, ugyanabba a DynamoDB-táblába
 * (DynamoFcmToken), mint a böngésző a PushSubscriptionController-en át. A
 * push-küldés a token platformja szerint választ csomagolást - lásd
 * App\Services\PushNotificationService.
 *
 * A token egyedi eszközönként: ha egy másik usertől regisztrálták már
 * ugyanezt (közös eszköz, kijelentkezés nélküli userváltás), a regisztráció
 * átveszi a jelenlegi userhez (DynamoFcmToken::register()).
 */
class DevicePushTokenController extends Controller
{
    public function store(StoreDevicePushTokenRequest $request): Response
    {
        $validated = $request->validated();

        DynamoFcmToken::register($request->user()->id, $validated['token'], $validated['platform']);

        return response()->noContent();
    }

    /**
     * Idempotens: a nem létező, vagy másik userhez tartozó token törlése is
     * 204-et ad (a másik user tokenjét nem töröljük).
     */
    public function destroy(DestroyDevicePushTokenRequest $request): Response
    {
        DynamoFcmToken::deleteOwnedBy($request->user()->id, $request->validated('token'));

        return response()->noContent();
    }
}
