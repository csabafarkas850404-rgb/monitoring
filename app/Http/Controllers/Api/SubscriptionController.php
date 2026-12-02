<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SubscriptionResource;
use App\Services\SubscriptionOverviewService;
use Illuminate\Http\Request;

/**
 * A user csomagja a mobil API-n, CSAK OLVASHATÓ nézetben. Az appban nincs
 * fizetés: a lemondás, a visszatérítés, az elállás, a csomagváltás és a Stripe-
 * portál csak a weben érhető el, az API ezekre nem ad linket és árat sem.
 */
class SubscriptionController extends Controller
{
    /**
     * Az aktuális csomag, az állapot (none / active / ending), a megújulás vagy
     * megszűnés dátuma és a keretek (lájk, QR-meghívó, kézi helyzet). A
     * renews_at a Stripe-ból jön, legfeljebb egy órás késéssel, és null, ha a
     * Stripe nem érhető el.
     */
    public function show(Request $request, SubscriptionOverviewService $overview): SubscriptionResource
    {
        return new SubscriptionResource($overview->overviewFor($request->user()));
    }
}
