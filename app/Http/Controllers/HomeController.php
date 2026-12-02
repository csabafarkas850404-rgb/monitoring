<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class HomeController extends Controller
{
    /**
     * Ha a user vendégként olvasott be egy QR-meghívót (lásd
     * QrController::show()), a belépés utáni redirect()->intended() oda
     * visszaviszi - egy újonnan regisztrált user viszont előbb az
     * onboardingon (profil, jogi elfogadás) megy át, és onnan a főoldalra
     * érkezik. Ilyenkor innen visszük tovább a függő meghívóhoz.
     */
    public function index(): View|RedirectResponse
    {
        if ($pendingQrCode = session('pending_qr_code')) {
            return redirect()->route('qr.accept', ['qrCode' => $pendingQrCode]);
        }

        return view('home');
    }
}
