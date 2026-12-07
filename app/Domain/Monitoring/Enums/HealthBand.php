<?php

namespace App\Domain\Monitoring\Enums;

/**
 * A health score sávja: 90 fölött egészséges, 70-89 figyelmeztetés, alatta kritikus.
 */
enum HealthBand: string
{
    case Healthy = 'healthy';
    case Warning = 'warning';
    case Critical = 'critical';

    public const int HEALTHY_FROM = 90;

    public const int WARNING_FROM = 70;

    public static function fromScore(int $score): self
    {
        return match (true) {
            $score >= self::HEALTHY_FROM => self::Healthy,
            $score >= self::WARNING_FROM => self::Warning,
            default => self::Critical,
        };
    }

    public function label(): string
    {
        return __('monitoring.health.'.$this->value);
    }

    /**
     * Bootstrap szín-osztály a jelzéshez.
     */
    public function color(): string
    {
        return match ($this) {
            self::Healthy => 'success',
            self::Warning => 'warning',
            self::Critical => 'danger',
        };
    }
}
