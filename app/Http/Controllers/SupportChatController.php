<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendSupportChatMessageRequest;
use App\Models\FaqCategory;
use App\Services\SupportChatbotService;
use Illuminate\Http\JsonResponse;

/**
 * A hibabejelentő oldal AI-chatbot végpontja - csak azután hívódik, hogy a
 * kiválasztott kategória GYIK-tételei (App\Services\FaqContentService) nem
 * oldották meg a felhasználó problémáját. Lásd App\Services\
 * SupportChatbotService docblockját a system prompt / history-kezelés
 * részleteiért.
 */
class SupportChatController extends Controller
{
    public function message(SendSupportChatMessageRequest $request, SupportChatbotService $chatbot): JsonResponse
    {
        $validated = $request->validated();
        $category = isset($validated['category_key'])
            ? FaqCategory::where('key', $validated['category_key'])->firstOrFail()
            : null;

        $reply = $chatbot->respond($validated['history'] ?? [], $category, $validated['message']);

        return response()->json([
            // null = az AI nincs konfigurálva vagy hibázott - a kliens
            // ilyenkor egyből az emailes ticket-írást ajánlja fel, sosem
            // blokkolja a felhasználót (lásd resources/js/support.js).
            'reply' => $reply,
        ]);
    }
}
