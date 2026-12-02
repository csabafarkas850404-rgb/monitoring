<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UnreadCountsResource;
use App\Services\UnreadCountsService;
use Illuminate\Http\Request;

/**
 * Az olvasatlan értesítések száma (a webes UnreadCountsController
 * megfelelője) - az app ikonjelvényéhez és a jelvényeihez (polling).
 */
class UnreadCountsController extends Controller
{
    public function show(Request $request, UnreadCountsService $unreadCounts): UnreadCountsResource
    {
        return new UnreadCountsResource($unreadCounts->forUser($request->user()->id));
    }
}
