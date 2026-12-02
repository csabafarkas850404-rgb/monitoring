<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/**
 * Havi AI (Claude) token-keret riasztás (lásd App\Console\Commands\
 * CheckAiTokenUsageBudgetCommand és config/ai-usage.php) - üzemeltetési
 * email, nem egy konkrét User-nek szól, ezért sima Mailable (nem
 * Notification), ugyanaz a minta, mint App\Mail\InvoiceReconciliationAlert.
 */
class AiTokenUsageAlert extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $usedTokens,
        public readonly int $budget,
        public readonly float $usedPercent,
        public readonly int $thresholdPercent,
    ) {}

    public function build(): self
    {
        return $this
            ->subject(__('mail-notifications.ai_token_usage_alert.subject', ['app' => config('app.name')]))
            ->markdown('emails.ai-token-usage-alert', [
                'usedTokens' => $this->usedTokens,
                'budget' => $this->budget,
                'usedPercent' => $this->usedPercent,
                'thresholdPercent' => $this->thresholdPercent,
            ]);
    }
}
