<?php

namespace App\Http\Requests;

use App\Enums\SubscriptionPlan;
use App\Exceptions\ApiFeatureException;

/**
 * A Platinum csomag kézi helyzet-választója a mobil API-n (POST
 * /api/v1/location/manual). A szabályok a webes SetManualLocationRequest-éi; a
 * csomag hiánya itt egységes plan_required hibakód (link nélkül).
 */
class ApiSetManualLocationRequest extends SetManualLocationRequest
{
    public function authorize(): bool
    {
        if (! SubscriptionPlan::forUser($this->user())->canChangeLocation()) {
            throw ApiFeatureException::planRequired();
        }

        return true;
    }
}
