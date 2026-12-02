<?php

namespace App\Console\Commands;

use App\Enums\LegalResetMode;
use App\Services\LocalEnvironmentResetService;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Parancssori megfelelője az admin "Lokális reset" oldalnak (lásd
 * App\Services\LocalEnvironmentResetService): csak APP_ENV=local alatt, DynamoDB
 * Local mellett fut.
 */
class LocalResetCommand extends Command
{
    protected $signature = 'local:reset {--legal=keep : A jogi alapadatok kezelése: keep (törlés előtti tartalom visszatöltése), seed (LegalComplianceSeeder) vagy none} {--force : Megerősítés kérése nélkül}';

    protected $description = 'Lokális környezet tiszta lapra állítása: minden tábla, DynamoDB, Redis és cache kiürítése, majd a kezdő admin újraseedelése.';

    public function handle(LocalEnvironmentResetService $reset): int
    {
        $legalMode = LegalResetMode::tryFrom((string) $this->option('legal'));

        if (! $legalMode) {
            $this->error('Érvénytelen --legal érték (keep, seed vagy none).');

            return self::FAILURE;
        }

        try {
            $reset->assertSafeToReset();

            if (! $this->option('force') && ! $this->confirm('Biztosan MINDEN adatot törölsz a lokális környezetből?')) {
                return self::FAILURE;
            }

            foreach ($reset->reset($legalMode) as $step) {
                $this->info($step);
            }
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
