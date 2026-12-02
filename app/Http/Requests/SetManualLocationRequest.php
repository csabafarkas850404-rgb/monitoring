<?php

namespace App\Http\Requests;

use App\Enums\SubscriptionPlan;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A Platinum csomag kézi helyzet-választója (LocationController::setManual()).
 */
class SetManualLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(SubscriptionPlan::forUser($this->user())->canChangeLocation(), 403, __('account.manual_location_platinum_only'));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'city_id' => ['required', 'integer'],
        ];
    }
}
