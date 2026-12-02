<?php

namespace App\Http\Controllers;

use App\Enums\LoginMethod;
use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Admin "átjelentkezés a user nevében" funkciójának visszaváltása - lásd
 * App\Http\Controllers\Admin\AdminUserController::impersonate(). Szándékosan
 * NEM az admin/* route-csoportban (nem 'admin' middleware-hez kötve), mert
 * átjelentkezés ALATT az Auth::user() a megszemélyesített (jellemzően NEM
 * admin jogú) user - egy 'admin' middleware-hez kötött route-ot ilyenkor nem
 * tudna elérni, az admin "beragadna" a megszemélyesített fiókban.
 */
class ImpersonateController extends Controller
{
    use DispatchesAuthAudit;

    public function stop(Request $request): RedirectResponse
    {
        $adminId = $request->session()->pull(AuditContext::IMPERSONATOR_SESSION_KEY);

        if (! $adminId) {
            abort(403);
        }

        // Lásd AdminUserController::impersonate() - a visszaváltás sem az
        // admin új bejelentkezése, hanem az átjelentkezés vége.
        $this->dispatchAuthAudit(
            auditableType: User::class,
            auditableId: (string) Auth::id(),
            event: 'impersonation_stopped',
            userId: (int) $adminId,
            ipAddress: $request->ip(),
        );

        app(AuditContext::class)->loggingInWith(LoginMethod::Impersonation);
        Auth::loginUsingId($adminId);

        // A visszaváltás nem friss azonosítás (lásd ConfirmIdentityOnFreshLogin),
        // és a megszemélyesített user sessionjének megerősítése sem marad az adminra.
        $request->session()->forget('auth.password_confirmed_at');

        return redirect()->route('admin.users.index')->with('success', __('admin.users.impersonation_stopped'));
    }
}
