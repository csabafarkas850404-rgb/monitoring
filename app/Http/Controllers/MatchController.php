<?php

namespace App\Http\Controllers;

use App\Enums\LikeOutcome;
use App\Exceptions\MatchAlreadyExistsException;
use App\Exceptions\MonthlyLikeLimitReachedException;
use App\Exceptions\UserBlockedException;
use App\Exceptions\UserNotCandidateException;
use App\Exceptions\UserRestrictedException;
use App\Models\User;
use App\Services\DiscoverLikeService;
use App\Services\MatchesService;
use App\Services\UserNotificationService;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class MatchController extends Controller
{
    /**
     * A "Matches" aloldal (kártyás nézet, lásd resources/views/matches/index.blade.php)
     * - az adatokat a kliens (resources/js/matches.js) a list() végponton
     * keresztül tölti be.
     */
    public function index(): View
    {
        return view('matches.index');
    }

    /**
     * A bejelentkezett user összes matchje, ugyanazzal az adatforrással
     * (MatchesService::getMatchesForUserWithDetails()), mint a chat főoldal
     * (ChatController::overview()) - a két nézet emiatt sosem térhet el
     * egymástól.
     */
    public function list(MatchesService $matchesService): JsonResponse
    {
        return response()->json([
            'matches' => $matchesService->getMatchesForUserWithDetails(auth()->id()),
        ]);
    }

    /**
     * A "Matches" aloldal megnyitásakor hívódik (lásd resources/js/matches.js)
     * - egyszerre teszi olvasottá az ÖSSZES még olvasatlan "új match"
     * értesítést (ezért tűnnek el a harang-legördülőből, lásd
     * NotificationController::recent()), és visszaadja, MELYIK matchelt
     * userekhez tartozott ilyen (még olvasatlan) értesítés - a kliens ez
     * alapján jelöli "Új"-nak a megfelelő kártyákat, még mielőtt eltűnnének
     * a dropdownból.
     */
    public function markSeen(UserNotificationService $notificationService): JsonResponse
    {
        $newMatchUserIds = $notificationService->consumeUnreadOfType(auth()->id(), UserNotificationService::TYPE_NEW_MATCH);

        return response()->json([
            'new_match_user_ids' => $newMatchUserIds,
            'unread_count' => $notificationService->getUnreadCount(auth()->id()),
        ]);
    }

    /**
     * Lájk a bejelentkezett user (auth()->id()) részéről az URL-ben kapott
     * $matchedUser-re (lásd MatchesService::likeUser()): ha a másik fél már
     * lájkolta a usert, a match létrejön (`matched: true`), különben csak a
     * lájk kerül rögzítésre (`matched: false`).
     *
     * Csak olyan userrel lehet matchelni, aki a user Discoverében
     * megjelenhet (DiscoverService::isCandidate(): körzet - Platinum kézi
     * helyzetnél ahhoz képest -, felfüggesztés, kölcsönös preferencia).
     * Korábban bármely user-ID elfogadott volt, így egy közvetlen kéréssel
     * bárkivel létrejöhetett a match, és ezzel a chat-hozzáférés is. Az
     * elutasítás ugyanazt az üzenetet adja, mint a letiltás/korlátozás - a
     * válasz ne áruljon el semmit a másik userről.
     *
     * A $matchedUser csak az ID (nincs route model binding): az isCandidate()
     * lekérdezése a cél user létezését is ellenőrzi, így egy nem létező ID-re
     * sem jöhet létre "szellem" match a DynamoDB-ben (ami a havi keretet is
     * fogyasztaná). A nem létező userre adott 404 megmarad, de a létezést
     * külön csak az elutasító ágban kérdezzük le - a lájkonkénti
     * users-olvasás (a korábbi binding) így elmarad.
     */
    public function store(Request $request, int $matchedUser, DiscoverLikeService $discoverLikes): RedirectResponse|JsonResponse
    {
        $user = auth()->user();

        try {
            $outcome = $discoverLikes->like($user, $matchedUser);
            $matched = $outcome === LikeOutcome::Matched;
            $message = $matched ? __('matches.success') : __('matches.liked');

            if ($request->wantsJson()) {
                return response()->json(['message' => $message, 'matched' => $matched]);
            }

            return redirect()->back()->with('success', $message);

        } catch (MonthlyLikeLimitReachedException $e) {
            if ($request->wantsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return redirect()->back()->with('error', $e->getMessage());

        } catch (MatchAlreadyExistsException $e) {
            if ($request->wantsJson()) {
                return response()->json(['message' => __('matches.already_matched')], 409);
            }

            return redirect()->back()->with('info', __('matches.already_matched'));

        } catch (InvalidArgumentException $e) {
            if ($request->wantsJson()) {
                return response()->json(['message' => __('matches.cannot_match_self')], 422);
            }

            return redirect()->back()->with('error', __('matches.cannot_match_self'));

        } catch (UserBlockedException $e) {
            if ($request->wantsJson()) {
                return response()->json(['message' => __('matches.cannot_match_user')], 403);
            }

            return redirect()->back()->with('error', __('matches.cannot_match_user'));

        } catch (UserRestrictedException|UserNotCandidateException $e) {
            if ($request->wantsJson()) {
                return response()->json(['message' => __('matches.cannot_match_user')], 403);
            }

            return redirect()->back()->with('error', __('matches.cannot_match_user'));

        } catch (ModelNotFoundException $e) {
            // A nem létező user 404-es válasza nem "váratlan hiba".
            throw $e;
        } catch (Exception $e) {
            report($e);

            if ($request->wantsJson()) {
                return response()->json(['message' => __('matches.unexpected_error')], 500);
            }

            return redirect()->back()->with('error', __('matches.unexpected_error'));
        }
    }

    /**
     * A "Matches" aloldal kártyáinak "Leválasztás" menüpontja - a
     * letiltással (UserSafetyController::block(), ami a MatchesService::
     * unmatch()-hoz hasonlóan szintén törli a köztük lévő matchet) szemben
     * ez NEM tiltja le a másik felet, csak a matchet szünteti meg - lásd
     * MatchesService::unmatch() docblockját.
     */
    public function unmatch(Request $request, User $matchedUser, MatchesService $matchesService): RedirectResponse|JsonResponse
    {
        $matchesService->unmatch(auth()->id(), $matchedUser->id);

        // A Matchek oldal axios-szal hívja (resources/js/matches.js): JSON-kérésre nem
        // irányítunk át, mert az axios követné, és a hivatkozó oldal teljes HTML-jét letöltené.
        if ($request->expectsJson()) {
            return response()->json(['message' => __('matches.unmatched')]);
        }

        return redirect()->back()->with('success', __('matches.unmatched'));
    }
}
