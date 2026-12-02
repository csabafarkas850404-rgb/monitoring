<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\RealtimeTokenResource;
use App\Services\RealtimeSessionService;
use App\Support\RealtimeClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * GET /api/v1/realtime/token - a booker-node websocket-belépő az appnak,
 * ugyanaz, mint a webes ChatController::realtimeToken() (közös logika:
 * App\Services\RealtimeSessionService). A token "app" kliens-osztályú: a
 * booker-node az app előtér/háttér jelzése szerint iratkoztatja a csatornákra.
 * Ha a real-time réteg nincs
 * konfigurálva, 503 realtime_unavailable: az app HTTP-pollozásra vált.
 */
class RealtimeTokenController extends Controller
{
    public function __invoke(Request $request, RealtimeSessionService $realtimeSessionService): RealtimeTokenResource|JsonResponse
    {
        try {
            $token = $realtimeSessionService->issueFor($request->user()->id, RealtimeClient::App);
        } catch (RuntimeException $e) {
            report($e);

            return response()->json([
                'message' => __('chat.realtime_unavailable'),
                'error' => 'realtime_unavailable',
            ], 503);
        }

        return new RealtimeTokenResource($token);
    }
}
