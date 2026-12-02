<?php

namespace App\Providers;

use App\Support\DynamoDbAdminLog\DynamoDbLogStorage;
use App\Support\DynamoDbAdminLog\DynamoDbRequestContext;
use App\Support\DynamoDbAdminLog\LoggingDynamoDbClientService;
use BaoPham\DynamoDb\DynamoDbClientInterface;
use Illuminate\Support\ServiceProvider;

/**
 * A DynamoDB admin napló bekötése - lásd
 * App\Support\DynamoDbAdminLog\LoggingDynamoDbClientService docblockja.
 *
 * A container extend()-je itt, register()-ben történik (nem boot()-ban):
 * a BaoPham\DynamoDb\DynamoDbServiceProvider::boot()-ja hívja meg először
 * a DynamoDbClientInterface::class-t feloldó app()->make()-et (lásd
 * DynamoDbModel::setDynamoDbClientService()) - az extend()-nek ez előtt
 * regisztrálva kell lennie, a register()-fázis pedig minden providernél
 * megelőzi a boot()-fázist, a providerek regisztrálási sorrendjétől
 * függetlenül.
 */
class DynamoDbAdminLogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DynamoDbRequestContext::class);
        $this->app->singleton(DynamoDbLogStorage::class);

        // Szándékosan szűkebb, mint az SQL/cache admin napló
        // (App\Providers\SqlCacheAdminLogServiceProvider) "nem production" feltétele (lásd bootstrap/app.php) -
        // a 'testing' környezetet is kizárjuk. A DynamoDbClientInterface
        // dekorálása minden AWS SDK híváshoz egy extra middleware-réteget
        // told be (lásd LoggingDynamoDbClientService), ami Xdebug step-debug
        // móddal és a projekt szűk (128M) teszt memory_limit-jével
        // kombinálva egy, sok DynamoDB-hívást végző tesztet a limit fölé
        // tolt - a naplózás maga (dev/staging diagnosztikai eszköz) nem ad
        // hozzá értéket egy automatizált teszt-futáshoz.
        if (! config('dynamodb-admin-log.enabled', true) || ! app()->environment('local', 'staging')) {
            return;
        }

        $this->app->extend(DynamoDbClientInterface::class, function (DynamoDbClientInterface $service, $app) {
            return new LoggingDynamoDbClientService($service, $app->make(DynamoDbRequestContext::class));
        });
    }
}
