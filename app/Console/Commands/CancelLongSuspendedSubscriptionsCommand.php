<?php

namespace App\Console\Commands;

use App\Services\SuspensionBillingService;
use Illuminate\Console\Command;

/**
 * Naponta: a config('moderation.suspension_cancel_after_days') napnál régebben felfüggesztett,
 * elbírálandó fellebbezés nélküli userek előfizetését lemondja, a kifizetett időszak díját
 * nem téríti vissza - lásd SuspensionBillingService.
 */
class CancelLongSuspendedSubscriptionsCommand extends Command
{
    protected $signature = 'suspensions:cancel-subscriptions';

    protected $description = 'A hosszan (config: moderation.suspension_cancel_after_days nap) felfüggesztett userek előfizetését lemondja, visszatérítés nélkül.';

    public function handle(SuspensionBillingService $billing): int
    {
        $cancelled = $billing->cancelLongSuspended();

        $this->info("Lemondott előfizetés: {$cancelled}.");

        return self::SUCCESS;
    }
}
