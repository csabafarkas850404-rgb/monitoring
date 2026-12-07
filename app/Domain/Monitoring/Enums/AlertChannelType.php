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
}
