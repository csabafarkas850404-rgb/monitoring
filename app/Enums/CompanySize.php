<?php

namespace App\Enums;

/**
 * A profilban megadott cégméret (létszám szerinti sáv).
 */
enum CompanySize: string
{
    case Solo = '1';
    case Small = '2_10';
    case Medium = '11_50';
    case Large = '51_200';
    case Enterprise = '201_plus';

    public function label(): string
    {
        return __('profile.company_size.'.$this->value);
    }
}
