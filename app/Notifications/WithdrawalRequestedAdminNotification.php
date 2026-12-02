<?php

namespace App\Notifications;

use App\Models\WithdrawalRequest;
use App\Notifications\Concerns\SendsOnMailQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Értesítés az adminnak (MAIL_ERROR_ADDRESSES) egy új elállási nyilatkozatról -
 * a feldolgozás a Visszatérítések oldalon történik. Magyar nyelvű (belső levél).
 */
class WithdrawalRequestedAdminNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsOnMailQueue;

    public function __construct(public readonly WithdrawalRequest $withdrawalRequest) {}

    /**
     * @return array<int, string>
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $request = $this->withdrawalRequest->loadMissing('user');
        $mail = (new MailMessage)
            ->subject(__('admin.withdrawals.mail.subject', [], 'hu'))
            ->line(__('admin.withdrawals.mail.intro', ['email' => $request->user->email, 'plan' => $request->plan_label], 'hu'))
            ->line(__('admin.withdrawals.mail.dates', [
                'started' => $request->contract_started_at->format('Y.m.d.'),
                'requested' => $request->requested_at->format('Y.m.d. H:i'),
            ], 'hu'))
            ->action(__('admin.withdrawals.mail.action', [], 'hu'), route('admin.refunds.index', ['user_query' => $request->user->email]));

        $mail->line(__($request->isPending() ? 'admin.withdrawals.mail.needs_action' : 'admin.withdrawals.mail.auto_refunded', [], 'hu'));

        if ($request->note) {
            $mail->line($request->note);
        }

        return $mail;
    }
}
