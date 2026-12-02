<?php

namespace App\Http\Controllers;

use App\Services\PresenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A böngészőből rendszeresen beküldött sitewide "élet jel" fogadása (lásd
 * resources/js/app.js initPresenceHeartbeat()) - App\Services\PresenceService
 * végzi a tényleges Redis-írást a booker-node presence-modelljébe.
 */
class PresenceController extends Controller
{
    public function heartbeat(Request $request, PresenceService $presenceService): JsonResponse
    {
        $presenceService->heartbeat($request->user()->id);

        return response()->json(['ok' => true]);
    }
}
