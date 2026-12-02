<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSupportTicketRequest;
use App\Services\FaqContentService;
use App\Services\SupportChatbotService;
use App\Services\SupportTicketService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * A publikus hibabejelentő oldal - kategória-választás -> GYIK-tételek
 * felkínálása (App\Services\FaqContentService, ugyanaz a tartalom mint a
 * GYIK oldalon) -> ha egyik sem segített, AI chatbot (App\Http\Controllers\
 * SupportChatController) -> végül maga a ticket beküldése (ez a
 * controller). Nem bejelentkezett usernél a kategória-választék a
 * `guest_reportable=true` kategóriákra + "Egyéb"-re szűkül - lásd
 * App\Models\FaqCategory::allowedKeysFor().
 */
class SupportReportController extends Controller
{
    public function index(FaqContentService $faqContentService, SupportChatbotService $chatbotService): View
    {
        $isGuest = ! auth()->check();
        $categories = $faqContentService->getLocalized();

        if ($isGuest) {
            $categories = array_values(array_filter($categories, fn (array $category) => $category['guest_reportable']));
        }

        return view('support.report', [
            'categories' => $categories,
            'isGuest' => $isGuest,
            // Amíg nincs ANTHROPIC_API_KEY beállítva, az AI-chatbot lépés
            // (resources/js/support.js escalate()) teljesen ki van kapcsolva
            // - korábban a chat gomb/doboz MINDIG megjelent bejelentkezett
            // usernek, és csak az első üzenetküldéskor (SupportChatController::
            // message() null reply-jánál) derült ki csendben, hogy nincs AI,
            // mire a user már beírt/elküldött valamit a "nem is létező"
            // asszisztensnek.
            'aiEnabled' => $chatbotService->isConfigured(),
        ]);
    }

    public function store(StoreSupportTicketRequest $request, SupportTicketService $tickets): RedirectResponse
    {
        $tickets->submit($request->user(), $request->validated(), app()->getLocale());

        return redirect()->route('support.report.index')->with('success', __('support.report.submitted'));
    }
}
