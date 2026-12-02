<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SupportTicketAuthorType;
use App\Enums\SupportTicketStatus;
use App\Jobs\TranslateSupportTicketJob;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Notifications\SupportTicketReplyNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Notification;

/**
 * Admin review-felület a hibabejelentésekhez (App\Models\SupportTicket) -
 * lásd App\Http\Controllers\SupportReportController docblockja a teljes
 * folyamathoz (GYIK -> AI chatbot -> ez a ticket). Admin-jogosultsághoz
 * kötve (lásd App\Http\Middleware\EnsureUserIsAdmin) - ugyanaz a kör, mint
 * App\Http\Controllers\Admin\AdminReportController-nél.
 */
class AdminSupportTicketController extends Controller
{
    public function index(Request $request): View
    {
        $status = SupportTicketStatus::tryFrom((string) $request->query('status'));

        $tickets = SupportTicket::with(['user', 'category'])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->orderByRaw("status = 'closed'")
            ->orderBy('created_at')
            ->paginate(20);

        return view('admin.support-tickets.index', ['tickets' => $tickets, 'status' => $status]);
    }

    public function show(int $id): View
    {
        $ticket = SupportTicket::with(['user', 'category', 'replies.author'])->findOrFail($id);

        return view('admin.support-tickets.show', compact('ticket'));
    }

    public function reply(Request $request, int $id): RedirectResponse
    {
        $ticket = SupportTicket::findOrFail($id);
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:4000'],
            'close' => ['sometimes', 'boolean'],
        ]);

        $reply = SupportTicketReply::create([
            'support_ticket_id' => $ticket->id,
            'author_type' => SupportTicketAuthorType::Admin,
            'author_id' => auth()->id(),
            'body' => $validated['body'],
        ]);

        $ticket->update([
            'status' => ($validated['close'] ?? false) ? SupportTicketStatus::Closed : SupportTicketStatus::Answered,
            'closed_at' => ($validated['close'] ?? false) ? now() : null,
        ]);

        $recipientEmail = $ticket->recipientEmail();

        if ($recipientEmail !== null) {
            Notification::locale($ticket->recipientLocale())->send(
                $ticket->user ?? Notification::route('mail', $recipientEmail),
                new SupportTicketReplyNotification($reply),
            );
        }

        return redirect()->route('admin.support-tickets.show', $ticket->id)->with('success', __('support.admin.tickets.reply_sent'));
    }

    public function close(int $id): RedirectResponse
    {
        $ticket = SupportTicket::findOrFail($id);
        $ticket->update(['status' => SupportTicketStatus::Closed, 'closed_at' => now()]);

        return redirect()->route('admin.support-tickets.show', $ticket->id)->with('success', __('support.admin.tickets.closed'));
    }

    /**
     * A ticket eredeti szövegét fordítja magyarra, gombnyomásra (lásd
     * App\Jobs\TranslateSupportTicketJob docblockja, miért NEM automatikus).
     * dispatchSync(): az admin a redirect után azonnal látja az eredményt.
     */
    public function translate(int $id): RedirectResponse
    {
        $ticket = SupportTicket::findOrFail($id);

        TranslateSupportTicketJob::dispatchSync($ticket);

        if ($ticket->fresh()->translated_body === null) {
            return redirect()->route('admin.support-tickets.show', $ticket->id)->with('error', __('support.admin.tickets.translate_failed'));
        }

        return redirect()->route('admin.support-tickets.show', $ticket->id)->with('success', __('support.admin.tickets.translate_done'));
    }
}
