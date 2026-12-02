<?php

namespace App\Services;

use App\Enums\SupportTicketStatus;
use App\Models\FaqCategory;
use App\Models\SupportTicket;
use App\Models\User;

/**
 * Támogatási jegy (hibabejelentés) létrehozása - a webes SupportReportController
 * és a mobil API (Api\SupportTicketController) közös szabálya. A nem magyar
 * nyelvű jegyek fordítása (App\Jobs\TranslateSupportTicketJob) SZÁNDÉKOSAN nem
 * itt indul: az admin a jegy megnyitásakor egy gombbal indítja (lásd
 * AdminSupportTicketController::translate()).
 */
class SupportTicketService
{
    /**
     * @param  array{category_key?: ?string, subject?: ?string, body: string, guest_email?: ?string, chat_transcript?: ?array<int, array{role: string, content: string}>}  $validated
     */
    public function submit(?User $user, array $validated, string $locale): SupportTicket
    {
        $category = ($validated['category_key'] ?? null)
            ? FaqCategory::where('key', $validated['category_key'])->first()
            : null;

        return SupportTicket::create([
            'user_id' => $user?->id,
            'guest_email' => $user ? null : ($validated['guest_email'] ?? null),
            'faq_category_id' => $category?->id,
            'subject' => $validated['subject'] ?? null,
            'original_locale' => $locale,
            'original_body' => $validated['body'],
            'chat_transcript' => $validated['chat_transcript'] ?? null,
            // Kifejezetten a DB-alapértelmezés: a létrehozott modell enélkül nem ismerné a státuszát.
            'status' => SupportTicketStatus::Open,
        ]);
    }
}
