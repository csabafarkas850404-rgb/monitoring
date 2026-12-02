<?php

namespace App\Console\Commands;

use App\Jobs\RecordHybridAuditLogJob;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Kiüríti a RecordHybridAuditLogJob által Redisben pufferelt (S3_BUFFER_KEY)
 * audit eseményeket, napi (Hive-partícionált) bontásban egy-egy batch S3
 * objektumba írva - lásd RecordHybridAuditLogJob osztály docblockja, miért
 * nem eseményenként külön objektum.
 *
 * Ütemezve fut (lásd routes/console.php) - a szerveren futnia kell a Laravel
 * scheduler cron belépési pontjának (`* * * * * php artisan schedule:run`).
 */
class FlushAuditLogsToS3Command extends Command
{
    protected $signature = 'audit-logs:flush-s3';

    protected $description = 'A pufferelt audit eseményeket batch-elve S3-ra írja (5000-es adagonként napi Hive-partíciónként egy objektum).';

    /**
     * Egy adag (egy LRANGE, adagonként napi partíciónként egy S3 objektum)
     * legfeljebb ennyi bejegyzés - ez korlátozza a parancs memóriáját és az
     * objektumok méretét.
     */
    private const int MAX_BATCH_SIZE = 5000;

    /**
     * A futtatás elején a pufferben lévő ÖSSZES bejegyzést kiírja,
     * MAX_BATCH_SIZE-os adagokban. Korábban futtatásonként csak egy adag
     * ment ki (5 percenként 5000, kb. 16 esemény/mp) - e fölötti forgalomnál
     * a puffer korlátlanul nőtt volna a Redisben (a listának nincs TTL-je,
     * memóriahiánykor sem dobható el). Az induláskor mért hossznál többet
     * nem dolgoz fel, így a futtatás közben érkező bejegyzések miatt sem
     * futhat a végtelenségig - azok a következő futtatásra várnak.
     */
    public function handle(): int
    {
        $key = RecordHybridAuditLogJob::S3_BUFFER_KEY;
        $remaining = (int) Redis::llen($key);
        $flushedEntries = 0;
        $writtenObjects = 0;

        // A puffer hosszát akkor is ellenőrizzük, ha a kiírás kivétellel áll le: éppen a
        // tartósan hibázó flush miatt nő a lista korlátlanul a Redis memóriájában.
        try {
            while ($remaining > 0) {
                $count = min($remaining, self::MAX_BATCH_SIZE);
                [$entryCount, $objectCount] = $this->flushBatch($key, $count);

                $remaining -= $count;
                $flushedEntries += $entryCount;
                $writtenObjects += $objectCount;
            }
        } finally {
            $this->reportOversizedBufferOnce($key);
        }

        if ($writtenObjects > 0) {
            $this->info(sprintf(
                '%d audit esemény kiírva S3-ra (%d napi batch-ben).',
                $flushedEntries,
                $writtenObjects,
            ));
        }

        return self::SUCCESS;
    }

    /**
     * Ha a flush után is több elem marad a pufferben, mint a config('audit.s3_buffer_alert_length')
     * küszöb, óránként egyszer jelez a hibajelentőn át (0 = kikapcsolva). Az óránkénti
     * korlát miatt a 5 percenkénti ütemezés sem árasztja el a hibabejelentőt.
     */
    private function reportOversizedBufferOnce(string $key): void
    {
        $threshold = (int) config('audit.s3_buffer_alert_length');

        if ($threshold <= 0) {
            return;
        }

        $length = (int) Redis::llen($key);

        if ($length <= $threshold || ! Cache::add('audit_s3_buffer_reported', true, now()->addHour())) {
            return;
        }

        report(new RuntimeException(sprintf(
            'Az audit S3-puffer (%s) a kiírás után is %d elemet tartalmaz (küszöb: %d, audit.s3_buffer_alert_length): az audit-logs:flush-s3 tartósan hibázik vagy nem bírja a forgalmat, a lista pedig korlátlanul nő a Redis memóriájában.',
            $key,
            $length,
            $threshold,
        )));
    }

    /**
     * A puffer első $count bejegyzésének kiírása, majd levágása.
     *
     * @return array{0: int, 1: int} a kiírt bejegyzések és S3 objektumok száma
     */
    private function flushBatch(string $key, int $count): array
    {
        // Csak "megnézzük" (nem távolítjuk el) az első $count bejegyzést - ha
        // az S3 írás közben bármi hiba történik (kivétel dobódik), a lenti
        // ltrim() sosem fut le, tehát a legközelebbi futtatás újra
        // megpróbálja ugyanezt a batch-et. Ez idempotens: a DynamoDB oldali
        // másolat ettől függetlenül, azonnal elmentődött (lásd
        // RecordHybridAuditLogJob::writeToDynamoDb()) - legrosszabb esetben
        // az S3 archívumban kerül be kétszer ugyanaz a pár sor, ami
        // ártalmatlan az Athena-lekérdezésekben. Adagonként vágunk (nem a
        // futtatás végén), hogy egy későbbi adag hibája ne írja újra a már
        // kiírt adagokat.
        $entries = collect(Redis::lrange($key, 0, $count - 1))
            ->map(fn (string $json) => json_decode($json, true))
            ->filter();

        $batchesByDay = $entries->groupBy(
            fn (array $entry) => Carbon::parse($entry['created_at'])->format('Y-m-d')
        );

        foreach ($batchesByDay as $day => $dayEntries) {
            $this->writeBatch($day, $dayEntries->values()->all());
        }

        Redis::ltrim($key, $count, -1);

        return [$entries->count(), $batchesByDay->count()];
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     */
    private function writeBatch(string $day, array $entries): void
    {
        [$year, $month, $dayOfMonth] = explode('-', $day);

        $path = sprintf(
            'audits/year=%s/month=%s/day=%s/%s.json',
            $year,
            $month,
            $dayOfMonth,
            (string) Str::uuid(),
        );

        // JSON Lines: soronként egy audit esemény - ugyanúgy Athena JSON
        // SerDe-kompatibilis, mint korábban (eseményenként külön fájl volt),
        // csak most egy fájlban több sor van.
        $body = implode("\n", array_map(
            fn (array $entry) => json_encode($entry, JSON_THROW_ON_ERROR),
            $entries,
        ))."\n";

        $written = Storage::disk('s3_audits')->put($path, $body);

        if (! $written) {
            throw new RuntimeException("Nem sikerült a(z) \"{$path}\" audit batch fájlt S3-ra írni.");
        }
    }
}
