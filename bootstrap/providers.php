<?php

use App\Providers\AppServiceProvider;
use App\Providers\BillingServiceProvider;
use App\Providers\DynamoDbAdminLogServiceProvider;
use App\Providers\ErrorReportingServiceProvider;
use App\Providers\ExternalApiLogServiceProvider;
use App\Providers\LegalComplianceServiceProvider;
use App\Providers\SqlCacheAdminLogServiceProvider;

return [
    AppServiceProvider::class,
    BillingServiceProvider::class,
    LegalComplianceServiceProvider::class,
    DynamoDbAdminLogServiceProvider::class,
    ErrorReportingServiceProvider::class,
    ExternalApiLogServiceProvider::class,
    SqlCacheAdminLogServiceProvider::class,
];
