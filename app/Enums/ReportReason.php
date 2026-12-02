<?php

namespace App\Enums;

enum ReportReason: string
{
    case Spam = 'spam';
    case Harassment = 'harassment';
    case FakeProfile = 'fake_profile';
    case InappropriateContent = 'inappropriate_content';
    case Underage = 'underage';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Spam => 'Spam',
            self::Harassment => 'Zaklatás',
            self::FakeProfile => 'Hamis profil',
            self::InappropriateContent => 'Nem megfelelő tartalom',
            self::Underage => 'Kiskorú felhasználó',
            self::Other => 'Egyéb',
        };
    }

    /**
     * A felhasználói bejelentő űrlapon megjelenő, az aktuális nyelvre fordított
     * címke. A label() szándékosan magyar marad: az a tárolt felfüggesztési ok,
     * az admin nézetek, az AI promptok és az értesítések forrása.
     */
    public function localizedLabel(): string
    {
        return __('safety.reasons.'.$this->value);
    }
}
