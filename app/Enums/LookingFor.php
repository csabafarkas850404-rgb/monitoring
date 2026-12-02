<?php

namespace App\Enums;

enum LookingFor: string
{
    case Male = 'male';
    case Female = 'female';
    case Both = 'both';

    public function label(): string
    {
        return match ($this) {
            self::Male => __('profile.looking_for_male'),
            self::Female => __('profile.looking_for_female'),
            self::Both => __('profile.looking_for_both'),
        };
    }

    /**
     * Igaz, ha ez a preferencia elfogadja a megadott nemű usert - a "Both"
     * mindkét nemre illeszkedik, lásd DiscoverController::list() kölcsönös
     * szűrését.
     */
    public function matches(Gender $gender): bool
    {
        return $this === self::Both || $this->value === $gender->value;
    }
}
