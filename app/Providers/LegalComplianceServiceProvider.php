<?php

namespace App\Providers;

use App\Contracts\LegalAcceptanceRepository;
use App\Repositories\DynamoLegalAcceptanceRepository;
use App\Repositories\EloquentLegalAcceptanceRepository;
use BaoPham\DynamoDb\DynamoDbModel;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

/**
 * A legal-compliance modul (korábban külön csafa/legal-compliance composer
 * csomag volt, lásd git history) routes/views/translations/blade-komponensei
 * mind a standard Laravel helyükre kerültek (routes/web.php, resources/views,
 * lang mappa, App\View\Components auto-discovery) - egyedül a driver-választós
 * LegalAcceptanceRepository binding
 * maradt ténylegesen "provider-feladat" (config('legal-compliance.acceptance.driver')
 * alapján dől el futásidőben, melyik implementáció legyen bekötve), ugyanaz a
 * minta, mint App\Providers\BillingServiceProvider-nél az InvoiceProvider-rel.
 */
class LegalComplianceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LegalAcceptanceRepository::class, function () {
            if (config('legal-compliance.acceptance.driver') === 'dynamodb') {
                if (! class_exists(DynamoDbModel::class)) {
                    throw new RuntimeException(
                        'legal-compliance: az "acceptance.driver" dynamodb-re van állítva, de a baopham/dynamodb csomag nincs telepítve. Futtasd: composer require baopham/dynamodb'
                    );
                }

                return new DynamoLegalAcceptanceRepository;
            }

            return new EloquentLegalAcceptanceRepository;
        });
    }
}
