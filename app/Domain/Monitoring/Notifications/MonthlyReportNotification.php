<?php

namespace App\Domain\Monitoring\Notifications;

use App\Domain\Monitoring\Models\MonitorGroup;
use App\Domain\Monitoring\Services\ReportData;
use App\Domain\Monitoring\Services\ReportPdf;
use App\Domain\Monitoring\Support\ReportMonth;
use App\Models\User;
use App\Notifications\Concerns\SendsOnMailQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A havi riport összefoglalója e-mailben (ügynökségi csomagok): egy levél csoportonként (és egy a
 * csoport nélküli monitorokról), a részletes, nyomtatható riport linkjével.
 */
class MonthlyReportNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsOnMailQueue;

    /**
     * @param  list<string>  $lines  monitoronkénti összefoglaló sorok
     * @param  string|null  $pdfMonth  ha meg van adva (ÉÉÉÉ-HH), a levélhez a riport PDF-je is csatolódik
     * @param  string|null  $groupFilter  a riport csoportszűrője (a ReportData szerint: azonosító vagy "none")
     */
    public function __construct(
        public readonly string $monthLabel,
        public readonly ?string $groupName,
        public readonly array $lines,
        public readonly string $url,
        public readonly ?string $pdfMonth = null,
        public readonly ?string $groupFilter = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $scope = $this->groupName ?? __('monitoring.reports.ungrouped');

        $message = (new MailMessage)
            ->subject(__('monitoring.reports.mail_subject', ['month' => $this->monthLabel, 'group' => $scope]))
            ->markdown('monitoring.emails.alert', [
                'heading' => __('monitoring.reports.heading', ['month' => $this->monthLabel]),
                'greeting' => $notifiable instanceof User ? __('monitoring.alerts.greeting', ['name' => $notifiable->name]) : __('monitoring.alerts.greeting_generic'),
                'intro' => __('monitoring.reports.mail_intro', ['group' => $scope]),
                'lines' => $this->lines,
                'outro' => __('monitoring.reports.note'),
                'action' => __('monitoring.reports.mail_action'),
                'url' => $this->url,
            ]);

        if ($this->pdfMonth !== null && $notifiable instanceof User) {
            $month = ReportMonth::parse($this->pdfMonth);

            if ($month !== null) {
                $group = ctype_digit((string) $this->groupFilter) ? MonitorGroup::query()->where('user_id', $notifiable->id)->find((int) $this->groupFilter) : null;
                $pdf = app(ReportPdf::class);
                $data = app(ReportData::class)->forMonth($notifiable, $month, $this->groupFilter);
                $message->attachData($pdf->render($data, $group), $pdf->filename($month, $group), ['mime' => 'application/pdf']);
            }
        }

        return $message;
    }
}
