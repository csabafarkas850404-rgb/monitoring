<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * A böngészőből rendszeresen (ritkán) beküldött CSRF-token heartbeat
 * fogadása - lásd resources/js/app.js initCsrfHeartbeat(). Bármelyik 'web'
 * middleware-es route meghívása magától frissíti/hosszabbítja a session
 * lejáratát (Illuminate\Session\Middleware\StartSession menti a session-t
 * minden kérés végén) - itt nincs is más teendő, csak visszaadni az
 * (esetleg időközben megváltozott) friss tokent, amit a kliens beír minden
 *
 * @csrf-es form rejtett mezőjébe.
 *
 * SZÁNDÉKOSAN nincs 'auth' middleware - vendégeknél (login/register/
 * jelszó-emlékeztető) is meg kell előznie a session lejárta miatti 419-es
 * hibát, lásd routes/web.php.
 */
class CsrfHeartbeatController extends Controller
{
    public function heartbeat(): JsonResponse
    {
        return response()->json(['token' => csrf_token()]);
    }
}
