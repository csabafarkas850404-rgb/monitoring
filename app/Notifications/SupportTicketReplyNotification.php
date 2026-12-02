<?php

namespace App\Notifications;

use App\Models\SupportTicketReply;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A hibabejelentésre (App\Models\SupportTicket) érkezett admin-válasz
 * kiküldése - lásd App\Http\Controllers\Admin\AdminSupportTicketController::
 * reply(). Regisztrált usernél normál Notifiable-en keresztül, vendégnél
 * on-demand routing-gal (Notification::route('mail', $email)->notify(...))
 * küldhető, mindkét esetben a hívó `Notification::locale(...)`-lal állítja
 * be a nyelvet (lásd App\Models\SupportTicket::recipientLocale()), mert
 * vendégnél nincs HasLocalePreference-et implementáló modell.
 */
class SupportTicketReplyNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly SupportTicketReply $reply) {}

    /**
     * @return array<int, string>
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail-notifications.support_ticket_reply.subject'))
            ->markdown('emails.support-ticket-reply', [
                'reply' => $this->reply,
                'ticket' => $this->reply->ticket,
            ]);
    }
}
