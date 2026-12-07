<?php

namespace App\Domain\Monitoring\Models;

use App\Domain\Monitoring\Enums\AlertChannelType;
use App\Domain\Monitoring\Policies\AlertChannelPolicy;
use App\Models\User;
use Database\Factories\Monitoring\AlertChannelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Felhasználói riasztási csatorna (e-mail, Telegram, Slack...). A
 * csatorna-specifikus beállítások (webhook URL, bot token) titkosítva
 * tárolódnak, és sosem szerializálódnak ki.
 *
 * Az is_verified és a user_id szándékosan nem tömegesen kitölthető.
 */
#[Fillable(['name', 'type', 'config'])]
#[Hidden(['config'])]
#[UseFactory(AlertChannelFactory::class)]
#[UsePolicy(AlertChannelPolicy::class)]
class AlertChannel extends Model
{
    /** @use HasFactory<AlertChannelFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => AlertChannelType::class,
            'config' => 'encrypted:array',
            'is_verified' => 'boolean',
        ];
    }

    /**
     * A csatorna célja a listában: az e-mail cím, URL-es csatornánál a host és a vége (a titkos
     * útvonal nem jelenik meg), Telegramnál az összekötés állapota.
     */
    public function targetLabel(): string
    {
        $config = $this->config;

        return match ($this->type) {
            AlertChannelType::Email => (string) ($config['address'] ?? ''),
            AlertChannelType::Slack, AlertChannelType::Discord, AlertChannelType::Webhook => $this->maskedUrl((string) ($config['webhook_url'] ?? '')),
            AlertChannelType::Telegram => isset($config['chat_id']) ? (string) ($config['chat_title'] ?? 'Telegram') : '',
            default => '',
        };
    }

    private function maskedUrl(string $url): string
    {
        $parts = parse_url($url);

        if (! isset($parts['host'])) {
            return '';
        }

        $path = $parts['path'] ?? '';

        return $parts['host'].($path === '' || $path === '/' ? '' : '/…'.mb_substr($path, -4));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsToMany<Monitor, $this>
     */
    public function monitors(): BelongsToMany
    {
        return $this->belongsToMany(Monitor::class, 'monitor_alert_channel');
    }
}
