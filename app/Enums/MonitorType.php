<?php

namespace App\Enums;

/**
 * A monitor ellenőrzésének módja. A Heartbeat fordított irányú: nem mi ellenőrzünk, hanem a figyelt feladat
 * (cron, mentés...) jelez nekünk a titkos címen, és ha elmarad a jelzés, a monitor leáll. Ping (ICMP) szándékosan nincs: az ECS
 * Fargate nem engedi a raw socketet, ezért a "TCP port" ellenőrzés a
 * helyettesítője.
 */
enum MonitorType: string
{
    case Http = 'http';
    case Keyword = 'keyword';
    case TcpPort = 'tcp_port';
    case Heartbeat = 'heartbeat';

    /**
     * Az ellenőrzés URL-t használ (host+port helyett).
     */
    public function usesUrl(): bool
    {
        return match ($this) {
            self::Http, self::Keyword => true,
            self::TcpPort, self::Heartbeat => false,
        };
    }

    public function label(): string
    {
        return __('monitoring.type.'.$this->value);
    }
}
