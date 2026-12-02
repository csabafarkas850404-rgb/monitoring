<?php

namespace App\Http\Controllers;

use App\Services\UnreadCountsService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A navbar olvasatlan-jelvénye (harang) - lásd resources/js/unread-badges.js.
 * A logika az App\Services\UnreadCountsService-ben van (az iOS-badge is
 * használja).
 */
class UnreadCountsController extends Controller
{
    public function show(Request $request, UnreadCountsService $unreadCounts): JsonResponse
    {
        try {
            return response()->json($unreadCounts->forUser($request->user()->id));
        } catch (Exception $e) {
            report($e);

            return response()->json(['message' => __('notifications.unread_count_failed')], 500);
        }
    }
}
