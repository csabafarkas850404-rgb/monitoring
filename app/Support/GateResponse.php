<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Az oldal-szintű "kapu" middleware-ek (felfüggesztés, jogi elfogadás,
 * kitöltött profil, régiózár) átirányító válasza.
 *
 * Normál oldalkérésre sima átirányítás. Az oldalakról hívott AJAX-kérésre
 * (axios: lájk, chat, matchek...) az átirányítás hibás: az axios követi, és a
 * céloldal HTML-jét 200-as "sikerként" kapja vissza - egy lájk pl. "elküldve"
 * lenne, pedig a kapu miatt sosem rögzült. Ezért JSON-kérésre 403 a válasz,
 * a `redirect` mezőben az új céllal; a kliens (resources/js/bootstrap.js axios
 * interceptor) ide navigálja a usert, a hívó oldali hibakezelés lefutása nélkül.
 */
final class GateResponse
{
    public static function redirectTo(Request $request, string $routeName, ?string $infoMessage = null): Response
    {
        $url = route($routeName);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $infoMessage ?? __('common.account_state_changed'),
                'redirect' => $url,
            ], Response::HTTP_FORBIDDEN);
        }

        $redirect = redirect($url);

        return $infoMessage !== null ? $redirect->with('info', $infoMessage) : $redirect;
    }
}
