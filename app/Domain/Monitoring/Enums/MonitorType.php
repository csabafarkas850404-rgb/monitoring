<?php

namespace App\Domain\Monitoring\Enums;

/**
 * A monitor ellenőrzésének módja. Ping (ICMP) szándékosan nincs: az ECS
 * Fargate nem engedi a raw socketet, ezért a "TCP port" ellenőrzés a
 * helyettesítője.
 */
enum MonitorType: string
{
    case Http = 'http';
    case Keyword = 'keyword';
    case TcpPort = 'tcp_port';

    /**
     * Az ellenőrzés URL-t használ (host+port helyett).
     */
    public function usesUrl(): bool
    {
        return match ($this) {
            self::Http, self::Keyword => true,
            self::TcpPort => false,
        };
    }

    public function label(): string
    {
        return __('monitoring.type.'.$this->value);
    }
}
