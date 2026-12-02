<?php

namespace App\Http\Controllers;

use App\Exceptions\NotMatchedException;
use App\Exceptions\UserBlockedException;
use App\Http\Requests\ListChatMessagesRequest;
use App\Http\Requests\SendChatMessageRequest;
use App\Services\ChatService;
use App\Services\MatchesService;
use App\Services\RealtimeSessionService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class ChatController extends Controller
{
    public function index(): View
    {
        return view('chat.index');
    }

    /**
     * A chat főoldal (top bar + bal oldali beszélgetéslista) adatforrása:
     * a bejelentkezett user összes matchje, kiegészítve a matchelt user
     * alapadataival és - ha van - a beszélgetés legutolsó üzenetével.
     *
     * A kliens ez alapján dönti el, hogy egy match a felső sávba (még nincs
     * üzenet) vagy a bal oldali listába (van beszélgetés, legutóbbi üzenet
     * szerint rendezve) kerüljön - lásd resources/js/chat.js.
     *
     * Az utolsó üzenet előnézetét KÖZVETLENÜL a match rekordról olvassuk
     * (lásd ChatService::updateLastMessagePreview()), NEM matchenkénti külön
     * DynamoMessage Query-vel - korábban itt minden matchre lefutott egy
     * külön "utolsó üzenet" Query (N+1 minta), ami a match-ek számával
     * arányosan sokszorozta a DynamoDB-olvasásokat minden oldalbetöltésnél.
     * Így a teljes válasz a MatchesService egyetlen Query-jéből (+ a
     * matchelt userek nevéhez MatchesService::cachedUserNames() cache-elt lekérdezéséből)
     * előáll.
     */
    public function overview(MatchesService $matchesService): JsonResponse
    {
        return response()->json([
            'matches' => $matchesService->getMatchesForUserWithDetails(auth()->user()->id),
        ]);
    }

    /**
     * Rövid élettartamú, aláírt token a booker-node real-time réteghez való
     * websocket-kapcsolódáshoz - lásd RealtimeAuthService és
     * ../booker-node/docs (README, src/ws/authenticate.js).
     *
     * A token kiadása és a presence-lista frissítése (kiknek az online-
     * státuszát figyelheti a user) a RealtimeSessionService-ben van, közösen
     * az API-s végponttal (Api\RealtimeTokenController).
     */
    public function realtimeToken(RealtimeSessionService $realtimeSessionService): JsonResponse
    {
        try {
            $token = $realtimeSessionService->issueFor(auth()->user()->id);

        } catch (RuntimeException $e) {
            report($e);

            return response()->json(['message' => __('chat.realtime_unavailable')], 503);
        }

        return response()->json($token);
    }

    /**
     * A "before" query paraméter (opcionális, egy korábban visszaadott
     * üzenet "id"-ja) esetén az annál korábbi lapot adja vissza - lásd
     * ChatService::getConversation() docblockja. A kliens (chat.js) ezt a
     * legrégebbi betöltött üzenet id-jával hívja, amikor a user felfelé
     * görget a beszélgetésben. Az "after" (a legújabb ismert üzenet id-ja)
     * az annál újabb üzeneteket adja - ezzel kéri le a kliens egy
     * "new_message" real-time esemény után csak az új üzenete(ke)t. A kettő
     * egymást kizárja.
     */
    public function messages(ListChatMessagesRequest $request, int $otherUserId, ChatService $chatService): JsonResponse
    {
        $validated = $request->validated();

        try {
            $result = $chatService->getConversation(
                auth()->user()->id,
                $otherUserId,
                $validated['before'] ?? null,
                $validated['after'] ?? null,
            );

            return response()->json([
                'messages' => $result['messages']->map(fn ($message) => $chatService->presentMessage($message))->values(),
                'has_more' => $result['has_more'],
            ]);

        } catch (NotMatchedException $e) {
            return response()->json(['message' => $e->getMessage()], 403);

        } catch (Exception $e) {
            report($e);

            return response()->json(['message' => __('chat.messages_load_failed')], 500);
        }
    }

    public function send(SendChatMessageRequest $request, int $otherUserId, ChatService $chatService): JsonResponse
    {
        $validated = $request->validated();

        try {
            $message = $chatService->sendMessage(auth()->user()->id, $otherUserId, $validated['body']);

            return response()->json(['message' => $chatService->presentMessage($message)], 201);

        } catch (NotMatchedException|UserBlockedException $e) {
            return response()->json(['message' => $e->getMessage()], 403);

        } catch (Exception $e) {
            report($e);

            return response()->json(['message' => __('chat.send_failed_unexpected')], 500);
        }
    }

    public function markRead(Request $request, int $otherUserId, ChatService $chatService): JsonResponse
    {
        try {
            $count = $chatService->markConversationAsRead(auth()->user()->id, $otherUserId);

            return response()->json(['marked_read' => $count]);

        } catch (NotMatchedException $e) {
            return response()->json(['message' => $e->getMessage()], 403);

        } catch (Exception $e) {
            report($e);

            return response()->json(['message' => __('chat.mark_read_failed')], 500);
        }
    }

    public function unread(Request $request, ChatService $chatService): JsonResponse
    {
        try {
            $messages = $chatService->getUnreadMessages(auth()->user()->id);

            return response()->json([
                'unread' => $messages->map(fn ($message) => $chatService->presentMessage($message))->values(),
            ]);

        } catch (Exception $e) {
            report($e);

            return response()->json(['message' => __('chat.unread_load_failed')], 500);
        }
    }
}
