<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReportReason;
use App\Exceptions\ApiFeatureException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApiCursorRequest;
use App\Http\Requests\ReportUserRequest;
use App\Http\Resources\BlockedUserResource;
use App\Http\Resources\ReportReasonResource;
use App\Http\Resources\UserReportResource;
use App\Models\User;
use App\Services\UserSafetyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Pagination\Cursor;
use Illuminate\Validation\ValidationException;

/**
 * Letiltás és jelentés a mobil API-n (a webes UserSafetyController
 * megfelelője) - az App Store és a Google Play a felhasználói tartalomnál
 * megköveteli. A szabályok közösek: App\Services\UserSafetyService.
 */
class UserSafetyController extends Controller
{
    /**
     * A letiltott userek, a legutóbbi tiltás elöl, kurzoros lapozással
     * (?cursor=, ?limit=). A törölt fiókok nem szerepelnek.
     */
    public function blocked(ApiCursorRequest $request, UserSafetyService $userSafetyService): AnonymousResourceCollection
    {
        $cursor = $request->cursor();

        if ($cursor !== null && Cursor::fromEncoded($cursor) === null) {
            throw ValidationException::withMessages(['cursor' => [__('api-features.invalid_cursor')]]);
        }

        $page = $userSafetyService->blockedUsersQuery($request->user()->id)->cursorPaginate($request->limit(), ['*'], 'cursor', $cursor);

        return BlockedUserResource::collection($page->items())->additional([
            'meta' => ['per_page' => $request->limit(), 'next_cursor' => $page->nextCursor()?->encode()],
        ]);
    }

    /**
     * A jelentés választható okai az app nyelvén.
     */
    public function reportReasons(): AnonymousResourceCollection
    {
        return ReportReasonResource::collection(ReportReason::cases());
    }

    /**
     * Idempotens: a már letiltott user ismételt letiltása is 204. A letiltással a
     * köztük lévő match is megszűnik (lásd UserSafetyService::block()).
     */
    public function block(Request $request, User $user, UserSafetyService $userSafetyService): Response
    {
        if ($request->user()->id === $user->id) {
            throw ApiFeatureException::cannotBlockSelf();
        }

        $userSafetyService->block($request->user()->id, $user->id);

        return response()->noContent();
    }

    public function unblock(Request $request, User $user, UserSafetyService $userSafetyService): Response
    {
        $userSafetyService->unblock($request->user()->id, $user->id);

        return response()->noContent();
    }

    /**
     * Csak olyan usert lehet bejelenteni, akivel a jelentő találkozhatott - lásd
     * UserSafetyService::mayReport(); egyébként 403 report_not_allowed.
     */
    public function report(ReportUserRequest $request, User $user, UserSafetyService $userSafetyService): JsonResponse
    {
        $reporterId = $request->user()->id;

        if ($reporterId === $user->id) {
            throw ApiFeatureException::cannotReportSelf();
        }

        if (! $userSafetyService->mayReport($reporterId, $user->id)) {
            throw ApiFeatureException::reportNotAllowed();
        }

        $report = $userSafetyService->report(
            $reporterId,
            $user->id,
            ReportReason::from($request->validated('reason')),
            $request->validated('description'),
        );

        return (new UserReportResource($report))->response()->setStatusCode(JsonResponse::HTTP_CREATED);
    }
}
