<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UnreadCountsResource;
use App\Services\UnreadCountsService;
use Illuminate\Http\Request;

/**
 * Az olvasatlan chat-üzenetek és értesítések száma egy kéréssel (a webes
 * UnreadCountsController megfelelője) - az app ikonjelvényéhez és a fülek
 * jelvényeihez, főleg a websocket nélküli (polling) üzemmódhoz.
 */
class UnreadCountsController extends Controller
{
    public function show(Request $request, UnreadCountsService $unreadCounts): UnreadCountsResource
    {
        return new UnreadCountsResource($unreadCounts->forUser($request->user()->id));
    }
}
