<?php

namespace App\Domain\Monitoring\Enums;

/**
 * Riasztási csatorna típusa. A csatorna-specifikus beállítások (webhook
 * URL, bot token, e-mail cím) az AlertChannel::$config titkosított
 * mezőjében vannak.
 */
enum AlertChannelType: string
{
    case Email = 'email';
    case Telegram = 'telegram';
    case Slack = 'slack';
    case Discord = 'discord';
    case Webhook = 'webhook';
    case Sms = 'sms';

    public function label(): string
    {
        return __('monitoring.channels.types.'.$this->value);
    }

    public function icon(): string
    {
        return match ($this) {
            self::Email => 'envelope-at',
            self::Telegram => 'telegram',
            self::Slack => 'slack',
            self::Discord => 'discord',
            self::Webhook => 'link-45deg',
            self::Sms => 'chat-dots',
        };
    }

    /**
     * Ezek a típusok kaphatók most új csatornaként (az SMS az indulás utánra marad, lásd ROADMAP 9. pont).
     *
     * @return list<self>
     */
    public static function selectable(): array
    {
        $types = [self::Email, self::Slack, self::Discord, self::Webhook];

        if (filled(config('monitoring.telegram.bot_token'))) {
            $types[] = self::Telegram;
        }

        return $types;
    }
}
