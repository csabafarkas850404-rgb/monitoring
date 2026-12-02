<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

/**
 * Publikus Impresszum oldal (jogilag elvárt szolgáltatói adatok - lásd az
 * Eker. tv. és az EU e-commerce irányelv szolgáltató-azonosítási
 * kötelezettségét). A tartalom jelenleg FAKE placeholder adat (lásd
 * lang/hu/impressum.php docblockja) - éles adatokkal a cég tényleges
 * bejegyzésekor kell frissíteni.
 */
class ImpressumController extends Controller
{
    public function index(): View
    {
        return view('impressum.index');
    }
}
