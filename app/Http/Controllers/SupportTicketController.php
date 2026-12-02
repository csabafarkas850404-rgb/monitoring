<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

/**
 * "Saját hibabejelentéseim" - bejelentkezett user csak olvassa a saját
 * ticketjeit (és a megerősített e-mail-címéről vendégként beküldötteket,
 * lásd App\Models\User::visibleSupportTickets()) + az admin válaszait (App\Models\SupportTicketReply), nem tud
 * bennük tovább írni - a self-service/AI kör (App\Http\Controllers\
 * SupportReportController) mindig megelőzi egy ticket létrejöttét, ezért
 * nincs szükség egy második, in-app oda-vissza csatornára is.
 */
class SupportTicketController extends Controller
{
    public function index(): View
    {
        $tickets = auth()->user()->visibleSupportTickets()
            ->with('category')
            ->latest()
            ->paginate(20);

        return view('support.my-tickets.index', compact('tickets'));
    }

    public function show(int $id): View
    {
        $ticket = auth()->user()->visibleSupportTickets()
            ->with(['category', 'replies'])
            ->findOrFail($id);

        return view('support.my-tickets.show', compact('ticket'));
    }
}
