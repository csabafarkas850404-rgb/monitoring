<?php

namespace App\Http\Controllers\Api;

use App\Enums\EmailChangeOutcome;
use App\Exceptions\ApiFeatureException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApiConfirmEmailChangeRequest;
use App\Http\Requests\ApiUpdateAccountEmailRequest;
use App\Http\Resources\StatusResource;
use App\Services\AccountEmailChangeService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

/**
 * Az e-mail-cím cseréje a mobil API-n (a webes AccountController megfelelője,
 * közös App\Services\AccountEmailChangeService mögött). A csere két lépésből áll:
 * a kérés (api.confirmed mögött) az ÚJ címre megerősítő levelet küld, a
 * véglegesítéshez az app a levélbeli aláírt link paramétereit küldi vissza. A
 * cím a megerősítésig nem változik (pending_email).
 */
class AccountEmailController extends Controller
{
    public function __construct(private readonly AccountEmailChangeService $emailChange) {}

    /**
     * Csere kérése: az új címre megy a megerősítő levél (60 percig érvényes link).
     * Ugyanarra a címre ismételt kérés nem küld új levelet.
     */
    public function update(ApiUpdateAccountEmailRequest $request): StatusResource
    {
        $newEmail = $request->validated('email');

        $this->emailChange->request($request->user(), $newEmail);

        return new StatusResource([
            'status' => 'email_change_requested',
            'message' => __('account.email_change_requested', ['email' => $newEmail]),
        ]);
    }

    /**
     * A csere véglegesítése a levél linkjének paramétereivel (id, hash, expires,
     * signature). Az aláírást és a lejáratot a webes 'signed' middleware-rel
     * azonos módon ellenőrizzük a linkből visszaépített URL-en; a link csak a saját
     * fiókra szól (id). Minden hibás link ugyanazt a választ kapja. Ha az új címet
     * közben másik fiók lefoglalta, 409 email_change_taken, és a függő csere megszűnik.
     */
    public function confirm(ApiConfirmEmailChangeRequest $request): StatusResource
    {
        $data = $request->validated();
        $user = $request->user();

        $url = route('account.email.confirm', [
            'id' => $data['id'],
            'hash' => $data['hash'],
            'expires' => $data['expires'],
            'signature' => $data['signature'],
        ]);

        if ((int) $data['id'] !== $user->id || ! URL::hasValidSignature(Request::create($url))) {
            throw ApiFeatureException::invalidEmailChangeLink();
        }

        return match ($this->emailChange->confirm($user, $data['hash'])) {
            EmailChangeOutcome::Invalid => throw ApiFeatureException::invalidEmailChangeLink(),
            EmailChangeOutcome::EmailTaken => throw ApiFeatureException::emailChangeTaken(),
            EmailChangeOutcome::Changed => new StatusResource(['status' => 'email_changed', 'message' => __('account.email_changed')]),
        };
    }

    /**
     * A függő csere visszavonása. Idempotens: függő csere nélkül is 204.
     */
    public function cancel(Request $request): Response
    {
        $this->emailChange->cancel($request->user());

        return response()->noContent();
    }
}
