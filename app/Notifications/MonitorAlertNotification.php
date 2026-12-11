<?php

namespace App\Notifications;

use App\Models\Monitor;
use App\Models\User;
use App\Notifications\Concerns\SendsOnMailQueue;
use App\Services\Delivery\AlertMessage;
use App\Support\MonitorLinks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Lang;

/**
 * A monitoring riasztó levelek közös váza: egy kulcs (down, recovered, ssl,
 * domain) a monitoring.alerts.* fordításokhoz, és az ehhez tartozó
 * cserélendő értékek. A levél a base e-mail sablonját használja, a mail
 * queue-n megy ki (lásd SendsOnMailQueue). A harang-értesítés szövege
 * (bellMessage) ugyanezekből a fordításokból készül.
 */
abstract class MonitorAlertNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsOnMailQueue, SerializesModels;

    public function __construct(public readonly Monitor $monitor) {}

    /**
     * A monitoring.alerts.{key}.* fordítások kulcsa.
     */
    abstract protected function key(): string;

    /**
     * A megjelenített időpontok időzónája: a monitor tulajdonosának profil-időzónája (a levél, a harang és a
     * további csatornák is a tulajdonosnak szólnak, ugyanazzal a szöveggel), a config('monitoring.timezone') helyett.
     * Profil nélkül a config érvényes.
     */
    protected function displayTimezone(): string
    {
        return ($this->monitor->user_id ? $this->monitor->user?->displayTimezone() : null) ?? (string) config('monitoring.timezone');
    }

    /**
     * @return array<string, string|int>
     */
    abstract protected function replacements(string $locale): array;

    /**
     * A bevezető után megjelenő további sorok fordításkulcsai (a key() alatt).
     *
     * @return list<string>
     */
    protected function lineKeys(): array
    {
        return [];
    }

    /**
     * @return array<int, string>
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $locale = app()->getLocale();

        return (new MailMessage)
            ->subject($this->text('subject', $locale))
            ->markdown('monitoring.emails.alert', [
                'heading' => $this->text('heading', $locale),
                'greeting' => $notifiable instanceof User
                    ? __('monitoring.alerts.greeting', ['name' => $notifiable->name], $locale)
                    : __('monitoring.alerts.greeting_generic', [], $locale),
                'intro' => $this->text('intro', $locale),
                'lines' => array_map(fn (string $line): string => $this->text($line, $locale), $this->lineKeys()),
                'outro' => Lang::has("monitoring.alerts.{$this->key()}.outro", $locale) ? $this->text('outro', $locale) : null,
                'action' => __('monitoring.alerts.action', [], $locale),
                'url' => MonitorLinks::show($this->monitor),
            ]);
    }

    /**
     * A harang-értesítés (és push) szövege a címzett nyelvén.
     *
     * @return array{title: string, body: string}
     */
    public function bellMessage(string $locale): array
    {
        return ['title' => $this->text('subject', $locale), 'body' => $this->text('intro', $locale)];
    }

    /**
     * Csatornafüggetlen riasztás (Slack, Discord, Telegram, webhook) a címzett nyelvén.
     */
    public function alertMessage(string $locale): AlertMessage
    {
        $message = $this->bellMessage($locale);

        return new AlertMessage(
            $this->key(),
            $message['title'],
            $message['body'],
            MonitorLinks::show($this->monitor),
            $this->monitor->id,
            $this->monitor->name,
            $this->monitor->targetLabel(),
            $this->monitor->displayStatus(),
        );
    }

    protected function text(string $part, string $locale): string
    {
        return __("monitoring.alerts.{$this->key()}.{$part}", [
            'monitor' => $this->monitor->name,
            'target' => $this->monitor->targetLabel(),
            ...$this->replacements($locale),
        ], $locale);
    }
}
