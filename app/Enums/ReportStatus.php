<?php

namespace App\Enums;

enum ReportStatus: string
{
    case Pending = 'pending';
    case Reviewed = 'reviewed';
    case Actioned = 'actioned';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Elbírálásra vár',
            self::Reviewed => 'Megnézve',
            self::Actioned => 'Intézkedés történt',
            self::Dismissed => 'Elutasítva',
        };
    }
}
