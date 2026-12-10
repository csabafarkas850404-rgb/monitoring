<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Auth\Events\Registered;

/**
 * Regisztrációkor a /r/{kód} linkkel a sessionbe került meghívó-kódból meghívást rögzít. Szinkron
 * fut (a kérés sessionjére van szükség).
 */
class AttributeReferral
{
    public function __construct(private readonly ReferralService $referrals) {}

    public function handle(Registered $event): void
    {
        $code = session()->pull(ReferralService::SESSION_KEY);

        if (is_string($code) && $event->user instanceof User) {
            $this->referrals->attribute($event->user, $code, request()->ip(), request()->cookie(ReferralService::DEVICE_COOKIE));
        }
    }
}
