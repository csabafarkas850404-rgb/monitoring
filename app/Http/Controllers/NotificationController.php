<?php

namespace App\Http\Controllers;

use App\Services\UserNotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * A push-értesítés beállításait mutató oldal - a teljes (olvasottakat is
     * tartalmazó) értesítés-előzmény már NEM itt, hanem kizárólag a
     * harang-legördülőben (lásd recent()) érhető el.
     */
    public function index(): View
    {
        return view('notifications.index');
    }

    /**
     * A harang-legördülő (resources/js/app.js initNotificationsBell())
     * gyors előnézete - KIZÁRÓLAG az olvasatlan értesítéseket adja (lásd
     * UserNotificationService::getUnreadForUser() docblockját), a teljes
     * (olvasottakat is tartalmazó) előzményt továbbra is a /notifications
     * oldal (index()) adja.
     */
    public function recent(Request $request, UserNotificationService $notificationService): JsonResponse
    {
        $notifications = $notificationService->getUnreadForUser($request->user()->id, 8);

        return response()->json([
            'notifications' => $notifications->map(fn ($notification) => [
                'sort_key' => $notification->sort_key,
                'type' => $notification->type,
                'title' => $notification->title,
                'body' => $notification->body,
                'url' => $notification->url,
                'created_at' => $notification->created_at,
                'is_read' => (bool) $notification->read_at,
            ])->values(),
        ]);
    }

    public function read(Request $request, string $sortKey, UserNotificationService $notificationService): RedirectResponse|JsonResponse
    {
        $notificationService->markAsRead($request->user()->id, $sortKey);

        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('notifications.index');
    }

    public function readAll(Request $request, UserNotificationService $notificationService): RedirectResponse|JsonResponse
    {
        $notificationService->markAllAsRead($request->user()->id);

        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('notifications.index');
    }
}
