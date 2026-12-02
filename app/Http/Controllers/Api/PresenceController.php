<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PresenceService;
use App\Support\RealtimeClient;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * "Élet jel" a presence-modellbe (a webes PresenceController megfelelője):
 * azokra az esetekre, amikor az app websocket nélkül fut, de a user online-nak
 * számítson a matchei szemében. Websocket-kapcsolat mellett a booker-node maga
 * követi a presence-t, a heartbeat felesleges (lásd App\Services\PresenceService).
 * A heartbeat az app saját tagját írja (RealtimeClient::App), így a push-döntés
 * külön látja a webes és az app kliensét.
 * Az app kb. 90 másodpercenként hívja, amíg előtérben van.
 */
class PresenceController extends Controller
{
    public function heartbeat(Request $request, PresenceService $presenceService): Response
    {
        $presenceService->heartbeat($request->user()->id, RealtimeClient::App);

        return response()->noContent();
    }
}
