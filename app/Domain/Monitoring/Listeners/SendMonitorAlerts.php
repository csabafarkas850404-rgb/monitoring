<?php

namespace App\Domain\Monitoring\Listeners;

use App\Domain\Monitoring\Enums\AlertChannelType;
use App\Domain\Monitoring\Events\DomainExpiringSoon;
use App\Domain\Monitoring\Events\MonitorRecovered;
use App\Domain\Monitoring\Events\MonitorWentDown;
use App\Domain\Monitoring\Events\SslExpiringSoon;
use App\Domain\Monitoring\Jobs\SendChannelAlertJob;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Notifications\DomainExpiringSoonNotification;
use App\Domain\Monitoring\Notifications\MonitorAlertNotification;
use App\Domain\Monitoring\Notifications\MonitorDownNotification;
use App\Domain\Monitoring\Notifications\MonitorRecoveredNotification;
use App\Domain\Monitoring\Notifications\SslExpiringSoonNotification;
use App\Domain\Monitoring\Services\MonitorPlanLimits;
use App\Domain\Monitoring\Support\MonitorLinks;
use App\Models\User;
use App\Services\UserNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

/**
 * A monitoring események (leállás, helyreállás, lejárat közelsége) riasztássá
 * alakítása: e-mail a monitor tulajdonosának (a mail queue-n), és harang-
 * (valamint push-) értesítés. Queue-n fut, hogy a DynamoDB vagy a levélküldés
 * hibája ne akassza meg az ellenőrző jobot. A további csatornák (Telegram,
 * Slack...) a ROADMAP 3.4 lépésében ide kerülnek.
 */
class SendMonitorAlerts implements ShouldQueue
{
    public string $queue = 'default';

    public function __construct(private readonly UserNotificationService $bell) {}

    public function handleWentDown(MonitorWentDown $event): void
    {
        $this->send($event->monitor, new MonitorDownNotification($event->monitor, $event->incident), 'monitor_down');
    }

    public function handleRecovered(MonitorRecovered $event): void
    {
        $this->send($event->monitor, new MonitorRecoveredNotification($event->monitor, $event->incident), 'monitor_recovered');
    }

    public function handleSslExpiringSoon(SslExpiringSoon $event): void
    {
        $this->send($event->monitor, new SslExpiringSoonNotification($event->monitor, $event->daysLeft), 'monitor_ssl_expiring');
    }

    public function handleDomainExpiringSoon(DomainExpiringSoon $event): void
    {
        $this->send($event->monitor, new DomainExpiringSoonNotification($event->monitor, $event->daysLeft), 'monitor_domain_expiring');
    }

    private function send(Monitor $monitor, MonitorAlertNotification $notification, string $type): void
    {
        $user = $monitor->user;

        if ($user === null) {
            return;
        }

        $user->notify($notification);
        $this->notifyAssignedChannels($monitor, $user, $notification);

        $message = $notification->bellMessage($user->preferredLocale() ?? config('app.locale'));
        $this->bell->sendToUser($user, $type, $message['title'], $message['body'], MonitorLinks::show($monitor));
    }

    /**
     * A monitorhoz rendelt, megerősített csatornák is megkapják a riasztást (a tulajdonos
     * nyelvén): az e-mail címek levelet (a tulajdonos saját címe nem kap duplán), a többi
     * csatorna (Slack, Discord, Telegram, webhook) külön, újrapróbálkozó jobban kap üzenetet.
     */
    private function notifyAssignedChannels(Monitor $monitor, User $owner, MonitorAlertNotification $notification): void
    {
        $locale = $owner->preferredLocale() ?? config('app.locale');
        $limits = app(MonitorPlanLimits::class);
        $channels = $monitor->alertChannels()->where('is_verified', true)->get()
            ->filter(fn (AlertChannel $channel): bool => $limits->allowsChannel($owner, $channel));

        $addresses = $channels
            ->filter(fn (AlertChannel $channel): bool => $channel->type === AlertChannelType::Email)
            ->map(fn (AlertChannel $channel): string => strtolower((string) ($channel->config['address'] ?? '')))
            ->filter(fn (string $address): bool => $address !== '' && $address !== strtolower($owner->email))
            ->unique();

        foreach ($addresses as $address) {
            Notification::route('mail', $address)->notify((clone $notification)->locale($locale));
        }

        $message = $notification->alertMessage($locale)->toArray();

        foreach ($channels->reject(fn (AlertChannel $channel): bool => $channel->type === AlertChannelType::Email) as $channel) {
            SendChannelAlertJob::dispatch($channel->id, $message);
        }
    }
}
