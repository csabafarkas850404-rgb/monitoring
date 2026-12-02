<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiFeatureException;
use App\Exceptions\NotMatchedException;
use App\Exceptions\UserBlockedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListChatMessagesRequest;
use App\Http\Requests\SendChatMessageRequest;
use App\Http\Resources\ChatMarkedReadResource;
use App\Http\Resources\ChatMessageResource;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Chat a mobil API-n (a webes ChatController megfelelője), közös
 * App\Services\ChatService mögött. A beszélgetések listája (áttekintő) a
 * GET /api/v1/chat/overview, ami a MatchController::index() kurzoros listája
 * a chat kapuival; a valós idejű csatorna tokenje a GET /api/v1/realtime/token.
 *
 * A hibák: nincs match a két user között → 403 not_matched; letiltás →
 * 403 user_blocked. Váratlan hiba esetén az egységes 500-as API-hiba jön (a
 * kezelő jelenti is).
 */
class ChatController extends Controller
{
    /**
     * Egy beszélgetés üzenetei időrendben (legrégebbi elöl). A "before" (egy
     * korábban kapott üzenet id-ja) az annál régebbi lapot adja, ha a user
     * felfelé görget; az "after" az annál újabb üzenetekat - ezt hívja az app egy
     * valós idejű "új üzenet" esemény vagy push után. A kettő kizárja egymást. A
     * meta.has_more jelzi, van-e még régebbi üzenet (a lapméretet a szerver
     * adja: config chat.max_conversation_messages).
     */
    public function messages(ListChatMessagesRequest $request, int $user, ChatService $chatService): AnonymousResourceCollection
    {
        $validated = $request->validated();

        try {
            $result = $chatService->getConversation(
                $request->user()->id,
                $user,
                $validated['before'] ?? null,
                $validated['after'] ?? null,
            );
        } catch (NotMatchedException) {
            throw ApiFeatureException::notMatched();
        }

        return ChatMessageResource::collection(
            $result['messages']->map(fn ($message) => $chatService->presentMessage($message))->values()
        )->additional(['meta' => ['has_more' => $result['has_more']]]);
    }

    /**
     * Üzenet küldése. A válasz a létrehozott üzenet (201); a címzett értesítését
     * (valós idejű esemény, ennek hiányában push) a ChatService intézi.
     */
    public function send(SendChatMessageRequest $request, int $user, ChatService $chatService): JsonResponse
    {
        try {
            $message = $chatService->sendMessage($request->user()->id, $user, $request->validated('body'));
        } catch (NotMatchedException) {
            throw ApiFeatureException::notMatched();
        } catch (UserBlockedException) {
            throw ApiFeatureException::userBlocked();
        }

        return (new ChatMessageResource($chatService->presentMessage($message)))->response()->setStatusCode(201);
    }

    /**
     * A beszélgetés partnertől kapott üzeneteit olvasottnak jelöli; a válasz
     * megmondja, hány üzenet lett olvasott.
     */
    public function markRead(Request $request, int $user, ChatService $chatService): ChatMarkedReadResource
    {
        try {
            $count = $chatService->markConversationAsRead($request->user()->id, $user);
        } catch (NotMatchedException) {
            throw ApiFeatureException::notMatched();
        }

        return new ChatMarkedReadResource(['marked_read' => $count]);
    }

    /**
     * A user összes olvasatlan üzenete az összes beszélgetésből, időrendben.
     */
    public function unread(Request $request, ChatService $chatService): AnonymousResourceCollection
    {
        return ChatMessageResource::collection(
            $chatService->getUnreadMessages($request->user()->id)->map(fn ($message) => $chatService->presentMessage($message))->values()
        );
    }
}
