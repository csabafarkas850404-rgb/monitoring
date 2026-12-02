<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiFeatureException;
use App\Exceptions\InvalidQrCodeException;
use App\Exceptions\MatchAlreadyExistsException;
use App\Exceptions\MaxQrInvitationsReachedException;
use App\Exceptions\MonthlyLikeLimitReachedException;
use App\Exceptions\MonthlyQrInvitationLimitReachedException;
use App\Exceptions\UserBlockedException;
use App\Exceptions\UserRestrictedException;
use App\Http\Controllers\Controller;
use App\Http\Resources\QrAcceptResource;
use App\Http\Resources\QrInvitationIssuedResource;
use App\Http\Resources\QrInvitationResource;
use App\Models\Profile;
use App\Models\User;
use App\Services\LikeQuotaService;
use App\Services\QrInvitationIssuer;
use App\Services\QrService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * QR-meghívó kiállítása, megtekintése és elfogadása a mobil API-n (a webes QrController::
 * invite()/show()/accept() megfelelője, közös App\Services\QrService mögött). A kód a QR-
 * ban kódolt link utolsó szegmense (32 karakter). A megtekintés nem használja el
 * a kódot; csak az elfogadás.
 */
class QrInvitationController extends Controller
{
    /**
     * Új QR-meghívó kiállítása (a webes QrController::invite() megfelelője, közös
     * QrInvitationIssuer mögött - a kvóta-túllépés auditja is ott van). Egy napi
     * és egy havi keretegységet fogyaszt; a sikertelen próba nem. Az app a
     * visszaadott url-ből maga rajzolja a QR-képet. Elfogyott keretnél 403
     * qr_quota_exceeded (period: daily|monthly, a qr_quota-val).
     */
    public function store(Request $request, QrInvitationIssuer $issuer, QrService $qrService): JsonResponse
    {
        $user = $request->user();

        try {
            $issued = $issuer->issue($user, $request->ip());
        } catch (MaxQrInvitationsReachedException) {
            throw ApiFeatureException::qrQuotaExceeded('daily', $qrService->getAllowedDailyInvitations($user), $qrService->quotaSnapshot($user));
        } catch (MonthlyQrInvitationLimitReachedException) {
            throw ApiFeatureException::qrQuotaExceeded('monthly', (int) $qrService->getAllowedMonthlyInvitations($user), $qrService->quotaSnapshot($user));
        }

        return (new QrInvitationIssuedResource([
            'code' => $issued['token'],
            'url' => $qrService->acceptUrl($issued['token']),
            'expires_at' => $issued['expires_at'],
            'quota' => $qrService->quotaSnapshot($user),
        ]))->response()->setStatusCode(201);
    }

    /**
     * Ki hívta meg a usert. Ismeretlen, lejárt vagy már felhasznált kódra 404
     * invalid_qr_code.
     */
    public function show(Request $request, string $code, QrService $qrService): QrInvitationResource
    {
        $inviterId = $qrService->inviterFor($code);
        $inviter = $inviterId !== null ? User::findCached($inviterId) : null;

        if ($inviter === null) {
            throw ApiFeatureException::invalidQrCode();
        }

        return new QrInvitationResource([
            'inviter_id' => $inviter->id,
            'name' => $inviter->name,
            'avatar_url' => Profile::cachedByUserId($inviter->id)?->avatarUrl(),
            'is_own_code' => $inviter->id === $request->user()->id,
        ]);
    }

    /**
     * Elfogadás: match a meghívóval (a QR-meghívó egy egységet fogyaszt az elfogadó
     * havi lájk-keretéből). Hibák: 404 invalid_qr_code, 422 cannot_accept_own_qr_code,
     * 409 already_matched, 403 like_quota_exceeded (a like_quota-val), 403
     * match_not_allowed (letiltás vagy korlátozás). Hiba esetén a kód a meghívónál
     * marad (lásd QrService::acceptQrCode()).
     */
    public function accept(Request $request, string $code, QrService $qrService, LikeQuotaService $likeQuota): QrAcceptResource
    {
        $user = $request->user();

        try {
            $inviterId = $qrService->acceptQrCode($user, $code);
        } catch (InvalidQrCodeException) {
            throw ApiFeatureException::invalidQrCode();
        } catch (MatchAlreadyExistsException) {
            throw ApiFeatureException::alreadyMatched();
        } catch (MonthlyLikeLimitReachedException) {
            $quota = $likeQuota->snapshot($user);

            throw ApiFeatureException::likeQuotaExceeded((int) $quota['limit'], $quota);
        } catch (InvalidArgumentException) {
            throw ApiFeatureException::cannotAcceptOwnQrCode();
        } catch (UserRestrictedException|UserBlockedException) {
            throw ApiFeatureException::qrConnectNotAllowed();
        }

        return new QrAcceptResource([
            'matched_user_id' => $inviterId,
            'like_quota' => $likeQuota->snapshot($user),
        ]);
    }
}
