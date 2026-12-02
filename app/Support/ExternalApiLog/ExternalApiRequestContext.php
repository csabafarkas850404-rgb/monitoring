<?php

namespace App\Support\ExternalApiLog;

/**
 * Egy HTTP kérésen vagy queue jobon belül felgyülemlő külső API forgalom -
 * lásd App\Support\DynamoDbAdminLog\DynamoDbRequestContext ugyanezt a
 * mintát. SZÁNDÉKOSAN `scoped()` binding (lásd
 * App\Providers\ExternalApiLogServiceProvider), NEM `singleton()`, mint a
 * DynamoDbRequestContext - az utóbbi csak HTTP kérésekhez van bekötve
 * (ahol egy PHP-FPM worker élettartama == egy kérés, ezért a singleton
 * gyakorlatilag ugyanazt tudja), de ez a kontextus queue jobokban IS
 * gyűjt (lásd a Billingo-hívások szinte kizárólag jobokból mennek) - egy
 * hosszú életű queue worker processz esetén egy sima singleton a jobok
 * között FELHALMOZÓDNA, `scoped()`-del viszont a keretrendszer minden
 * HTTP kérés/job végén automatikusan új példányt ad.
 */
final class ExternalApiRequestContext
{
    private array $entries = [];

    public function addEntry(ExternalApiLogEntry $entry): void
    {
        $this->entries[] = $entry;
    }

    /** @return ExternalApiLogEntry[] */
    public function getEntries(): array
    {
        return $this->entries;
    }

    /**
     * A felgyűlt hívások kiadása ÉS a kontextus ürítése - így ugyanazt a
     * hívást egy job két eseménye (JobExceptionOccurred, majd JobFailed)
     * sem menti el kétszer.
     *
     * @return ExternalApiLogEntry[]
     */
    public function flush(): array
    {
        $entries = $this->entries;
        $this->entries = [];

        return $entries;
    }
}
