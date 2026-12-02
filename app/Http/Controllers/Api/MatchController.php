<?php

namespace App\Http\Controllers\Api;

use App\Enums\LikeOutcome;
use App\Exceptions\ApiFeatureException;
use App\Exceptions\MatchAlreadyExistsException;
use App\Exceptions\MonthlyLikeLimitReachedException;
use App\Exceptions\UserBlockedException;
use App\Exceptions\UserNotCandidateException;
use App\Exceptions\UserRestrictedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApiCursorRequest;
use App\Http\Resources\LikeResultResource;
use App\Http\Resources\MatchResource;
use App\Http\Resources\MatchSeenResource;
use App\Services\DiscoverLikeService;
use App\Services\LikeQuotaService;
use App\Services\MatchesService;
use App\Services\UserNotificationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Lájk, match és matchlista a mobil API-n (a webes MatchController
 * megfelelője). A szabályok közösek: a lájk App\Services\DiscoverLikeService,
 * a lista App\Services\MatchesService.
 */
class MatchController extends Controller
{
    /**
     * A user matchei a legutóbbi aktivitás szerint csökkenő sorrendben, kurzoros
     * lapozással (?cursor=, ?limit=; a meta.next_cursor null az utolsó lapon).
     * Ugyanaz az adat és sorrend, mint a chat áttekintőé - lásd
     * MatchesService::getMatchesPageWithDetails() a lapozás tulajdonságairól.
     */
    public function index(ApiCursorRequest $request, MatchesService $matchesService): AnonymousResourceCollection
    {
        try {
            $page = $matchesService->getMatchesPageWithDetails($request->user()->id, $request->limit(), $request->cursor());
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['cursor' => [__('api-features.invalid_cursor')]]);
        }

        return MatchResource::collection($page['matches'])->additional([
            'meta' => ['per_page' => $request->limit(), 'next_cursor' => $page['next_cursor']],
        ]);
    }

    /**
     * Lájk a Felfedezésből: ha a másik fél már lájkolta a usert, a match
     * létrejön (matched: true), különben csak a lájk kerül rögzítésre. A
     * válaszban a lájk utáni havi keret. Elfogyott keretnél 403
     * like_quota_exceeded (a like_quota-val, link nélkül); a Felfedezésben nem
     * szereplő, letiltott vagy korlátozott usernél 403 match_not_allowed (a
     * válasz nem árul el semmit a másik félről); nem létező usernél 404.
     */
    public function store(Request $request, int $user, DiscoverLikeService $discoverLikes, LikeQuotaService $likeQuota): LikeResultResource
    {
        $liker = $request->user();

        try {
            $outcome = $discoverLikes->like($liker, $user);
        } catch (MonthlyLikeLimitReachedException) {
            $quota = $likeQuota->snapshot($liker);

            throw ApiFeatureException::likeQuotaExceeded((int) $quota['limit'], $quota);
        } catch (MatchAlreadyExistsException) {
            throw ApiFeatureException::alreadyMatched();
        } catch (InvalidArgumentException) {
            throw ApiFeatureException::cannotMatchSelf();
        } catch (UserBlockedException|UserRestrictedException|UserNotCandidateException) {
            throw ApiFeatureException::matchNotAllowed();
        }

        return new LikeResultResource([
            'matched' => $outcome === LikeOutcome::Matched,
            'like_quota' => $likeQuota->snapshot($liker),
        ]);
    }

    /**
     * Csak a matchet szünteti meg (nem tiltja le a másik felet), és a
     * beszélgetés üzeneteit is törli - lásd MatchesService::unmatch().
     * Idempotens: nem létező matchre is 204.
     */
    public function unmatch(Request $request, int $user, MatchesService $matchesService): Response
    {
        $matchesService->unmatch($request->user()->id, $user);

        return response()->noContent();
    }

    /**
     * A matchlista megnyitásakor hívandó: egyszerre olvasottá teszi az összes
     * "új match" értesítést, és visszaadja, mely matchelt userekhez tartozott
     * ilyen (az app ezeket jelöli "Új"-nak).
     */
    public function markSeen(Request $request, UserNotificationService $notificationService): MatchSeenResource
    {
        $userId = $request->user()->id;
        $newMatchUserIds = $notificationService->consumeUnreadOfType($userId, UserNotificationService::TYPE_NEW_MATCH);

        return new MatchSeenResource([
            'new_match_user_ids' => $newMatchUserIds,
            'unread_count' => $notificationService->getUnreadCount($userId),
        ]);
    }
}
