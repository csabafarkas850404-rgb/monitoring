<?php

namespace App\Domain\Monitoring\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * A publikus partneroldal tárhelycégeknek és webügynökségeknek (reseller/affiliate): mit kapnak, hogyan
 * működik az együttműködés, és hová írhatnak. A jutalék vagy kedvezmény feltételeit a tulajdonos
 * egyedileg állapítja meg (ROADMAP 9. pont), ezért az oldal nem ígér konkrét összeget.
 */
class PartnerController extends Controller
{
    public function show(): View
    {
        return view('monitoring.partners', [
            'contact' => config('monitoring.contact_email') ?: config('mail.from.address'),
        ]);
    }
}
