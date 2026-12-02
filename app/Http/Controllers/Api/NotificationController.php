<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApiCursorRequest;
use App\Http\Resources\NotificationResource;
use App\Services\UserNotificationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Értesítések a mobil API-n (a webes NotificationController megfelelője).
 * Az olvasottnak jelölt értesítést a rendszer TÖRLI, ezért a lista mindig az
 * olvasatlanokat adja (lásd App\Services\UserNotificationService), az
 * olvasottsági mező ezért hiányzik.
 */
class NotificationController extends Controller
{
    /**
     * Az URL-ben érvényes értesítés-azonosító: zero-padded epoch ms + '#' + uuid
     * (lásd App\Support\SortableId). A '#'-t az URL-ben %23-ként kell kódolni.
     */
    public const string SORT_KEY_PATTERN = '[0-9]{13}#[0-9a-fA-F-]{36}';

    /**
     * A legutóbbi értesítések, legújabb elöl, kurzoros lapozással (?cursor=,
     * ?limit=; a meta.next_cursor null az utolsó lapon). A kurzor egy korábban
     * kapott értesítés id-ja.
     */
    public function index(ApiCursorRequest $request, UserNotificationService $notificationService): AnonymousResourceCollection
    {
        $cursor = $request->cursor();

        if ($cursor !== null && preg_match('/^'.self::SORT_KEY_PATTERN.'$/', $cursor) !== 1) {
            throw ValidationException::withMessages(['cursor' => [__('api-features.invalid_cursor')]]);
        }

        $page = $notificationService->getPageForUser($request->user()->id, $request->limit(), $cursor);

        return NotificationResource::collection($page['notifications'])->additional([
            'meta' => ['per_page' => $request->limit(), 'next_cursor' => $page['next_cursor']],
        ]);
    }

    /**
     * Egy értesítés olvasottnak jelölése (törlése). Idempotens: a már törölt vagy
     * ismeretlen azonosítóra is 204; más user értesítését nem érheti el, mert a
     * kulcs a hívó azonosítójával épül.
     */
    public function read(Request $request, string $sortKey, UserNotificationService $notificationService): Response
    {
        $notificationService->markAsRead($request->user()->id, $sortKey);

        return response()->noContent();
    }

    public function readAll(Request $request, UserNotificationService $notificationService): Response
    {
        $notificationService->markAllAsRead($request->user()->id);

        return response()->noContent();
    }
}
