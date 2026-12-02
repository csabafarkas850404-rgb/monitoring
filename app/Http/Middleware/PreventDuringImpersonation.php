<?php

namespace App\Http\Middleware;

use App\Support\AuditContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Az admin "átjelentkezés a user nevében" (lásd AdminUserController::
 * impersonate()) alatt tiltott műveletek: pénzmozgás (csomagváltás, ami a
 * user mentett kártyáját azonnal terheli, checkout, lemondás, visszatérítés,
 * elállás, Stripe-portál), a számlázási adatok módosítása, a fiók törlése és
 * a user nevében adott hozzájárulás (marketing, jogi dokumentumok elfogadása) -
 * ezekhez a user saját döntése kell, egy admin nem hozhatja meg helyette.
 * Korábban az átjelentkezés alatt mindez elérhető volt.
 *
 * Route-szinten, 'not-impersonating' aliasszal (lásd routes/web.php).
 */
class PreventDuringImpersonation
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! $request->session()->has(AuditContext::IMPERSONATOR_SESSION_KEY)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('admin.users.impersonation_action_blocked')], Response::HTTP_FORBIDDEN);
        }

        return redirect()->back(fallback: route('home'))->with('error', __('admin.users.impersonation_action_blocked'));
    }
}
