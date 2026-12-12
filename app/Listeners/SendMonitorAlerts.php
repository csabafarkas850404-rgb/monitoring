<?php

namespace App\Listeners;

use App\Enums\AlertChannelType;
use App\Events\DomainExpiringSoon;
use App\Events\MonitorCheckRecovered;
use App\Events\MonitorCheckWentDown;
use App\Events\MonitorRecovered;
use App\Events\MonitorWentDown;
use App\Events\SslExpiringSoon;
use App\Jobs\SendChannelAlertJob;
use App\Models\AlertChannel;
use App\Models\Monitor;
use App\Models\User;
use App\Notifications\DomainExpiringSoonNotification;
use App\Notifications\MonitorAlertNotification;
use App\Notifications\MonitorCheckDownNotification;
use App\Notifications\MonitorCheckRecoveredNotification;
use App\Notifications\MonitorDownNotification;
use App\Notifications\MonitorRecoveredNotification;
use App\Notifications\SslExpiringSoonNotification;
use App\Services\MonitorPlanLimits;
use App\Services\UserNotificationService;
use App\Support\MonitorLinks;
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

    public function handleCheckWentDown(MonitorCheckWentDown $event): void
    {
        $this->send($event->check->monitor, new MonitorCheckDownNotification($event->check), 'monitor_check_down');
    }

    public function handleCheckRecovered(MonitorCheckRecovered $event): void
    {
        $this->send($event->check->monitor, new MonitorCheckRecoveredNotification($event->check, $event->failingSince), 'monitor_check_recovered');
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
