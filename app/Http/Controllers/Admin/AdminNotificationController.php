<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Services\UserNotificationService;
use App\Support\AdminActionAudit;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Admin-küldött értesítés egy konkrét usernek vagy mindenkinek - lásd
 * App\Services\UserNotificationService docblockja a kézbesítési útról
 * (booker-node real-time réteg + offline push + perzisztens előzmény).
 */
class AdminNotificationController extends Controller
{
    public function create(Request $request): View
    {
        $userQuery = trim((string) $request->input('user_query', ''));
        $foundUser = $userQuery !== '' ? User::findByEmailOrId($userQuery) : null;

        return view('admin.notifications.create', [
            'userQuery' => $userQuery,
            'foundUser' => $foundUser,
        ]);
    }

    public function sendToUser(Request $request, UserNotificationService $notificationService): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:2000'],
            'url' => ['nullable', 'string', 'max:2048', $this->urlRule()],
        ]);

        $user = User::findOrFail($validated['user_id']);

        $notificationService->sendToUser(
            $user,
            UserNotificationService::TYPE_ADMIN_MESSAGE,
            $validated['title'],
            $validated['body'],
            $validated['url'] ?? null,
            Auth::id(),
        );

        // Az értesítés olvasáskor / lejáratkor törlődik: tartós nyom csak az audit naplóban marad.
        AdminActionAudit::record(User::class, (string) $user->id, 'admin_notification_sent', $this->auditedContent($validated));

        return redirect()
            ->route('admin.notifications.create', ['user_query' => $user->email])
            ->with('success', __('admin.notifications.sent_to_user', ['name' => $user->name]));
    }

    public function sendToAll(Request $request, UserNotificationService $notificationService): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:2000'],
            'url' => ['nullable', 'string', 'max:2048', $this->urlRule()],
        ]);

        // Dupla kattintás / újraküldött űrlap ellen: ugyanaz a tartalom
        // 10 percen belül nem megy ki még egyszer mindenkinek.
        $broadcastKey = 'admin_broadcast:'.sha1(json_encode([$validated['title'], $validated['body'], $validated['url'] ?? null]));

        if (! Cache::add($broadcastKey, true, now()->addMinutes(10))) {
            return redirect()
                ->route('admin.notifications.create')
                ->with('error', __('admin.notifications.duplicate_broadcast'));
        }

        $notificationService->sendToAllUsers(
            UserNotificationService::TYPE_ADMIN_MESSAGE,
            $validated['title'],
            $validated['body'],
            $validated['url'] ?? null,
            Auth::id(),
        );

        AdminActionAudit::record('AdminBroadcast', substr($broadcastKey, strlen('admin_broadcast:')), 'admin_broadcast_sent', $this->auditedContent($validated));

        return redirect()
            ->route('admin.notifications.create')
            ->with('success', __('admin.notifications.sent_to_all'));
    }

    /**
     * Az audit naplóba kerülő tartalom: a cím, a szöveg és a link (a küldő az aktor).
     *
     * @param  array{title: string, body: string, url?: string|null}  $validated
     * @return array{title: string, body: string, url: string|null}
     */
    private function auditedContent(array $validated): array
    {
        return [
            'title' => $validated['title'],
            'body' => $validated['body'],
            'url' => $validated['url'] ?? null,
        ];
    }

    /**
     * A link kliens-oldalon közvetlen átirányítást vált ki (resources/js/
     * app.js), ezért csak az alkalmazáson belüli útvonal ("/chat") vagy
     * https cím engedett - javascript:, data: és protokoll-relatív ("//host")
     * értékek nem.
     */
    private function urlRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || $value === '') {
                return;
            }

            $isInternalPath = preg_match('#^/(?![/\\\\])#', $value) === 1;
            $isHttpsUrl = str_starts_with($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL) !== false;

            if (! $isInternalPath && ! $isHttpsUrl) {
                $fail(__('admin.notifications.url_invalid'));
            }
        };
    }
}
