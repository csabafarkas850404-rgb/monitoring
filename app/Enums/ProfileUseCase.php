<?php

namespace App\Enums;

/**
 * A profilban megadott felhasználási cél: mit monitoroz a user.
 */
enum ProfileUseCase: string
{
    case OwnWebsites = 'own_websites';
    case ClientWebsites = 'client_websites';
    case SaasProduct = 'saas_product';
    case Ecommerce = 'ecommerce';
    case Other = 'other';

    public function label(): string
    {
        return __('profile.use_case.'.$this->value);
    }
}
