<?php

namespace App\Console\Commands;

use App\Services\ErrorDispatchService;
use Illuminate\Console\Command;

/**
 * Minden OPEN, még nem dispatchelt hibabejelentő (reported_errors) hibához
 * repository_dispatch jelzést küld a booker-commands repónak, hogy a
 * .github/workflows/auto-fix-reported-error.yml workflow Claude Code-dal
 * javítást készítsen és PR-t nyisson a monitoring main branch-ére - lásd
 * App\Services\ErrorDispatchService docblockja.
 *
 * Amíg a GITHUB_DISPATCH_TOKEN env nincs beállítva, csendben no-op
 * (fejlesztői/staging környezetben nincs is szükség rá).
 */
class DispatchOpenErrorsCommand extends Command
{
    protected $signature = 'errors:dispatch-to-github';

    protected $description = 'OPEN, még nem dispatchelt hibák elküldése a Claude auto-fix GitHub Actions workflow-nak.';

    public function handle(ErrorDispatchService $dispatcher): int
    {
        if (! $dispatcher->isConfigured()) {
            $this->comment('GITHUB_DISPATCH_TOKEN nincs beállítva - nincs teendő.');

            return self::SUCCESS;
        }

        $dispatched = $dispatcher->dispatchOpenErrors();

        if ($dispatched->isEmpty()) {
            $this->info('Nincs dispatchelendő hiba.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            '%d hiba dispatchelve: #%s',
            $dispatched->count(),
            $dispatched->pluck('id')->implode(', #')
        ));

        return self::SUCCESS;
    }
}
