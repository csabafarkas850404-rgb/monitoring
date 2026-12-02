<?php

namespace App\Http\Controllers\Api;

use App\Enums\PasswordUpdateOutcome;
use App\Http\Controllers\Controller;
use App\Http\Middleware\JwtAuthMiddleware;
use App\Http\Requests\ApiUpdateAccountPasswordRequest;
use App\Http\Resources\StatusResource;
use App\Services\AccountPasswordService;

/**
 * Jelszócsere a mobil API-n (a webes AccountController::updatePassword()
 * megfelelője, közös App\Services\AccountPasswordService mögött), api.confirmed
 * mögött. Jelszó nélküli fióknál ez az első jelszó beállítása.
 *
 * Cserénél a többi eszköz refresh tokenje törlődik (a kiadott access tokenek a
 * lejáratukig, legfeljebb pár percig élnek); a cserét végző eszköz bejelentkezve
 * marad.
 */
class AccountPasswordController extends Controller
{
    public function update(ApiUpdateAccountPasswordRequest $request, AccountPasswordService $passwords): StatusResource
    {
        $outcome = $passwords->update(
            $request->user(),
            $request->validated('password'),
            JwtAuthMiddleware::claims($request)->sessionId,
        );

        return new StatusResource([
            'status' => match ($outcome) {
                PasswordUpdateOutcome::FirstPasswordSet => 'password_set',
                PasswordUpdateOutcome::Changed, PasswordUpdateOutcome::Unchanged => 'password_updated',
            },
            'message' => $outcome === PasswordUpdateOutcome::FirstPasswordSet ? __('account.password_set') : __('account.password_updated'),
        ]);
    }
}
