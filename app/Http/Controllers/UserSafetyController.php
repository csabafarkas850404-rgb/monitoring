<?php

namespace App\Http\Controllers;

use App\Enums\ReportReason;
use App\Http\Requests\ReportUserRequest;
use App\Models\User;
use App\Services\UserSafetyService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class UserSafetyController extends Controller
{
    /**
     * A Fiókom oldalról elérhető "Letiltott felhasználók" lista - innen
     * vonható vissza egy letiltás (unblock()). A törölt fiókokat nem
     * listázzuk: azokkal úgysem jöhet létre újra kapcsolat.
     */
    public function blockedUsers(UserSafetyService $userSafetyService): View
    {
        $blocks = $userSafetyService->blockedUsersQuery(auth()->id())->paginate(20);

        return view('account.blocked-users', ['blocks' => $blocks]);
    }

    /**
     * Az oldalak axios-szal hívják (resources/js/report-form.js), és csak a
     * státuszkódból dönt: JSON-kérésre JSON a válasz. Egy átirányítást az axios követne, és a
     * hivatkozó oldal teljes HTML-jét töltené le feleslegesen (és a flash-üzenetet is "elfogyasztaná").
     */
    public function block(Request $request, User $user, UserSafetyService $userSafetyService): RedirectResponse|JsonResponse
    {
        $authUserId = auth()->id();

        if ($authUserId === $user->id) {
            return $this->respond($request, 'error', __('safety.cannot_block_self'), 422);
        }

        $userSafetyService->block($authUserId, $user->id);

        return $this->respond($request, 'success', __('safety.blocked'));
    }

    public function unblock(Request $request, User $user, UserSafetyService $userSafetyService): RedirectResponse|JsonResponse
    {
        $userSafetyService->unblock(auth()->id(), $user->id);

        return $this->respond($request, 'success', __('safety.unblocked'));
    }

    /**
     * A jelentés-modal (resources/js/report-form.js) axios-szal küld, és csak
     * a státuszkódból dönti el a siker/hiba üzenetet, ezért az elutasítás
     * JSON-kérésre hibakód (egy redirect-et az axios követne, és 200-zal
     * "sikert" látna).
     */
    public function report(ReportUserRequest $request, User $user, UserSafetyService $userSafetyService): RedirectResponse|JsonResponse
    {
        $authUserId = auth()->id();

        if ($authUserId === $user->id) {
            return $this->respond($request, 'error', __('safety.cannot_report_self'), 422);
        }

        $validated = $request->validated();

        $userSafetyService->report(
            $authUserId,
            $user->id,
            ReportReason::from($validated['reason']),
            $validated['description'] ?? null,
        );

        return $this->respond($request, 'success', __('safety.reported'));
    }

    /**
     * JSON-kérésre (axios) JSON, egyébként visszairányítás flash-üzenettel.
     */
    private function respond(Request $request, string $flashKey, string $message, int $jsonErrorStatus = 200): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], $jsonErrorStatus);
        }

        return back()->with($flashKey, $message);
    }
}
