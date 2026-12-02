<?php

namespace App\Http\Controllers;

use App\Enums\SubscriptionPlan;
use App\Services\UserLocationService;
use App\Services\UserNotificationService;
use App\Support\Cities;
use App\Support\Countries;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Az push-értesítés és helyzet-megosztás beállításait mutató oldal
     * (korábban a fiókom-oldalon éltek, lásd resources/views/account/
     * edit.blade.php) - a teljes (olvasottakat is tartalmazó) értesítés-
     * előzmény már NEM itt, hanem kizárólag a harang-legördülőben (lásd
     * recent()) érhető el.
     *
     * A Platinum kézi helyzet-választó (LocationController::setManual()) is
     * itt van, a helyzet-megosztás mellett.
     */
    public function index(Request $request, UserLocationService $userLocationService): View
    {
        $user = $request->user();
        $manualCityId = $userLocationService->manualCityId($user);
        $manualCity = $manualCityId !== null ? Cities::find($manualCityId) : null;
        // A választó a kézi helyzet országával, hiányában a user saját
        // országával nyílik (ha az nem támogatott, az első országgal).
        $countries = Countries::options();
        $selectedCountry = $manualCity['country'] ?? $user->default_country_code;
        $selectedCountry = isset($countries[$selectedCountry]) ? $selectedCountry : array_key_first($countries);

        return view('notifications.index', [
            'canChangeLocation' => SubscriptionPlan::cachedForUser($user)->canChangeLocation(),
            'manualCity' => $manualCity,
            'countries' => $countries,
            'selectedCountry' => $selectedCountry,
            'cities' => Cities::forCountry($selectedCountry),
        ]);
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
                'related_user_id' => $notification->related_user_id,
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
