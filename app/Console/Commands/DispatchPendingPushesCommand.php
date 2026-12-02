<?php

namespace App\Console\Commands;

use App\Services\OfflinePushDispatcher;
use Illuminate\Console\Command;

/**
 * A másik régióból (több régiós futtatásnál) érkezett push-kéréseket állítja
 * sorba helyben - a címzett FCM-tokenjei ebben a régióban vannak, ezért a
 * push-t itt kell kiküldeni. Lásd App\Services\OfflinePushDispatcher.
 *
 * Ütemezve, néhány másodpercenként fut (lásd routes/console.php), de csak
 * akkor, ha az APP_REGION be van állítva - single-region futtatásnál a lista
 * sosem kap elemet.
 */
class DispatchPendingPushesCommand extends Command
{
    protected $signature = 'push:dispatch-pending';

    protected $description = 'A másik régióból érkezett push-kéréseket sorba állítja (több régiós futtatásnál).';

    public function handle(OfflinePushDispatcher $offlinePushDispatcher): int
    {
        $dispatched = $offlinePushDispatcher->dispatchPending();

        if ($dispatched > 0) {
            $this->info("{$dispatched} push-kérés sorba állítva.");
        }

        return self::SUCCESS;
    }
}
