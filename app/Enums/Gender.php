<?php

namespace App\Enums;

enum Gender: string
{
    case Male = 'male';
    case Female = 'female';

    public function label(): string
    {
        return match ($this) {
            self::Male => __('profile.gender_male'),
            self::Female => __('profile.gender_female'),
        };
    }
}
