<?php

namespace App\Enums;

/**
 * Az admin "Lejáratok" oldal (App\Http\Controllers\Admin\AdminExpirationController)
 * tételeinek kategóriája - csak csoportosításra/megjelenítésre szolgál.
 */
enum ExpirationCategory: string
{
    case Certificate = 'certificate';
    case Domain = 'domain';
    case ApiKey = 'api_key';
    case Subscription = 'subscription';
    case Contract = 'contract';
    case Other = 'other';

    public function label(): string
    {
        return __('admin.expirations.categories.'.$this->value);
    }
}
