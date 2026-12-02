<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidQrCodeException;
use App\Exceptions\MatchAlreadyExistsException;
use App\Exceptions\MaxQrInvitationsReachedException;
use App\Exceptions\MonthlyLikeLimitReachedException;
use App\Exceptions\MonthlyQrInvitationLimitReachedException;
use App\Exceptions\UserBlockedException;
use App\Exceptions\UserRestrictedException;
use App\Models\Profile;
use App\Models\User;
use App\Services\QrInvitationIssuer;
use App\Services\QrService;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Személyes meghívás QR-kóddal: a user egy egyszer használatos QR-kódot
 * generál (napi/havi keret a csomagja szerint, lásd QrService), amit
 * megmutat valakinek - aki beolvassa és elfogadja, azonnal matchel vele.
 */
class QrController extends Controller
{
    /**
     * A tényleges generálás (invite()) minden hívásnál fogyaszt a user napi
     * QR-generálási keretéből (lásd QrService::generateForUser()
     * incrementDailyCounter() hívása) - egy önmagában megnyíló nav-linkkel
     * ez minden véletlen kattintást/oldal-visszatöltést is elégetne a
     * keretből. Ez a megerősítő köztes lépés ezt előzi meg.
     */
    public function confirm(QrService $qrService): View
    {
        $user = auth()->user();
        // A havi keret elfogyása a súlyosabb/ritkábban visszaálló eset - ha
        // mindkettő betelt (pl. az utolsó napi is épp a havi keretet merítette
        // ki), a havi üzenetet mutatjuk, mert a napi nulláz újra holnap, a
        // havi viszont csak a hónap végén.
        $monthlyLimitReached = $qrService->hasReachedMonthlyLimit($user);
        $dailyLimitReached = $qrService->hasReachedDailyLimit($user);
        $limitReached = $dailyLimitReached || $monthlyLimitReached;

        $remainingDaily = $qrService->getRemainingInvitationsCount($user);
        $remainingMonthly = $qrService->getRemainingMonthlyInvitationsCount($user);

        return view('qr.confirm', compact('limitReached', 'monthlyLimitReached', 'remainingDaily', 'remainingMonthly'));
    }

    public function invite(Request $request, QrInvitationIssuer $issuer): View|RedirectResponse
    {
        try {
            $qrCode = $issuer->issueWithImage(auth()->user(), $request->ip())['qr_code'];

            return view('qr.show', compact('qrCode'));

        } catch (MaxQrInvitationsReachedException|MonthlyQrInvitationLimitReachedException $e) {
            // A limit-túllépés auditálását a QrInvitationIssuer már elvégezte.
            return redirect()->back()->with('error', $e->getMessage());

        } catch (Exception $e) {
            report($e);

            return redirect()->back()->with('error', __('qr.generate_failed_unexpected'));
        }
    }

    /**
     * A QR-kódban kódolt link (beolvasva vagy rákattintva) ide vezet: megmutatja,
     * ki hívta meg a usert, és egy gombbal (POST, lásd accept()) fogadható el.
     * A GET szándékosan nem használja el a kódot - egy link-előnézet,
     * levelező- vagy böngésző-előtöltés különben elégethetné.
     *
     * Vendégnél a bejelentkezésre irányít: a redirect()->guest() a belépés
     * utánra megjegyzi ezt az oldalt (minden belépési mód
     * redirect()->intended()-del zár), a pending_qr_code pedig a
     * regisztráció/onboarding utáni esetre marad meg - azt a
     * HomeController::index() veszi fel (lásd ott).
     */
    public function show(string $qrCode, QrService $qrService): View|RedirectResponse
    {
        if (! auth()->check()) {
            session(['pending_qr_code' => $qrCode]);

            return redirect()->guest(route('login'))->with('info', __('qr.login_required'));
        }

        session()->forget('pending_qr_code');

        $inviterUserId = $qrService->inviterFor($qrCode);
        $inviter = $inviterUserId !== null ? User::findCached($inviterUserId) : null;

        if (! $inviter) {
            return redirect()->route('home')->with('error', __('qr.errors.invalid_code'));
        }

        return view('qr.accept', [
            'qrCode' => $qrCode,
            'inviter' => $inviter,
            'inviterProfile' => Profile::cachedByUserId($inviter->id),
            'isOwnCode' => $inviter->id === auth()->id(),
        ]);
    }

    /**
     * A meghívás elfogadása: match a meghívóval - lásd QrService::acceptQrCode().
     * Siker után a matchek oldalára visz, ahol az új match már látszik.
     */
    public function accept(string $qrCode, QrService $qrService): RedirectResponse
    {
        try {
            $qrService->acceptQrCode(auth()->user(), $qrCode);

            return redirect()->route('matches.index')->with('success', __('qr.accept_success'));

        } catch (InvalidQrCodeException $e) {
            return redirect()->route('home')->with('error', $e->getMessage());

        } catch (MatchAlreadyExistsException $e) {
            return redirect()->route('home')->with('info', __('qr.already_connected'));

        } catch (MonthlyLikeLimitReachedException $e) {
            return redirect()->route('home')->with('error', $e->getMessage());

        } catch (InvalidArgumentException $e) {
            return redirect()->route('home')->with('error', __('qr.cannot_accept_own'));

        } catch (UserRestrictedException|UserBlockedException $e) {
            return redirect()->route('home')->with('error', __('qr.cannot_connect_user'));

        } catch (Exception $e) {
            report($e);

            return redirect()->route('home')->with('error', __('qr.accept_failed_unexpected'));
        }
    }
}
