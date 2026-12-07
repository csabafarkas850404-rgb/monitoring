<?php

namespace Tests\Concerns\Monitoring;

use App\Enums\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * A tesztekben egy felhasználót adott csomagra állít: a csomag-gyorsítótárat (lásd
 * SubscriptionPlan::cachedForUser) tölti fel, valódi Stripe-előfizetés nélkül.
 */
trait GivesPlans
{
    protected function userOn(SubscriptionPlan $plan, array $attributes = []): User
    {
        return $this->putOnPlan(User::factory()->create($attributes), $plan);
    }

    protected function putOnPlan(User $user, SubscriptionPlan $plan): User
    {
        Cache::memo()->put(SubscriptionPlan::planCacheKey($user->id), $plan, 3600);

        return $user;
    }
}
