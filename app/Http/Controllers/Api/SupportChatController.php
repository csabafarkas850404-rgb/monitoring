<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SendSupportChatMessageRequest;
use App\Http\Resources\SupportChatReplyResource;
use App\Models\FaqCategory;
use App\Services\SupportChatbotService;

/**
 * A támogatási AI-chatbot a mobil API-n (a webes SupportChatController
 * megfelelője). Az app a beszélgetés előzményét (history) minden kérésben
 * visszaküldi; a 'reply' null, ha az AI nincs konfigurálva vagy hibázott - ilyenkor
 * az app a jegy beküldését ajánlja fel, sosem blokkolja a usert.
 */
class SupportChatController extends Controller
{
    public function message(SendSupportChatMessageRequest $request, SupportChatbotService $chatbot): SupportChatReplyResource
    {
        $validated = $request->validated();
        $category = isset($validated['category_key'])
            ? FaqCategory::where('key', $validated['category_key'])->firstOrFail()
            : null;

        return new SupportChatReplyResource([
            'reply' => $chatbot->respond($validated['history'] ?? [], $category, $validated['message']),
        ]);
    }
}
