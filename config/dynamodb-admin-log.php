<?php

return [
    /*
    |--------------------------------------------------------------------------
    | DynamoDB admin napló
    |--------------------------------------------------------------------------
    |
    | Az SQL/cache admin napló mintájára (lásd config/sql-cache-admin-log.php):
    | a DynamoDB-műveletek naplózása (App\Providers\DynamoDbAdminLogServiceProvider,
    | App\Http\Middleware\TrackDynamoDbRequestLifecycle).
    */
    'enabled' => env('DYNAMODB_ADMIN_LOG_ENABLED', true),
    'storage_path' => storage_path('dynamodb-admin-log'),
    'per_page' => 15,
    'retention_days' => (int) env('DYNAMODB_ADMIN_LOG_RETENTION_DAYS', 7),
];
