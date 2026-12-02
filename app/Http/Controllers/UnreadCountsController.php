<?php

namespace App\Http\Controllers;

use App\Services\UnreadCountsService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A navbar két olvasatlan-jelvénye (Üzenetek és harang) egyetlen kéréssel -
 * lásd resources/js/unread-badges.js. Korábban két külön végpont volt, és a
 * kliens mindkettőt külön pollozta (amíg a booker-node websocket nem él, 30
 * mp-enként): kérésenként session-olvasás és -írás, a user cache-olvasása és
 * a számláló. Így egy kérés jut a kettőre, és a két számláló is egyetlen
 * Redis-körrel (MGET) jön; csak a hiányzó számlálót számoljuk újra. A logika
 * az App\Services\UnreadCountsService-ben van (az iOS-badge is használja).
 */
class UnreadCountsController extends Controller
{
    public function show(Request $request, UnreadCountsService $unreadCounts): JsonResponse
    {
        try {
            return response()->json($unreadCounts->forUser($request->user()->id));
        } catch (Exception $e) {
            report($e);

            return response()->json(['message' => __('chat.unread_count_failed')], 500);
        }
    }
}
