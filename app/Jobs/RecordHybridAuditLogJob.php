<?php

namespace App\Jobs;

use App\Models\DynamoAuditLog;
use App\Support\AuditContext;
use App\Support\JobBackoff;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Throwable;

/**
 * Egy Eloquent modell-esemény (created/updated/deleted) audit naplózása KÉT
 * helyre - lásd App\Traits\HasQueuedAudits (ami diszpécseli) és
 * App\Services\AuditLogService (ami az UI-hoz olvassa vissza):
 *
 * A) DynamoDB ("audit_logs" tábla, App\Models\DynamoAuditLog) - friss (30 napos
 *    TTL-lel automatikusan törlődő) másolat, milliszekundumos admin UI
 *    elérésre. Ez minden eseménynél KÖZVETLENÜL, szinkron módon (a job
 *    handle()-jén belül) történik.
 * B) S3 (Hive-partícionált, Athena-kompatibilis JSON) - hosszú távú
 *    archívum, nincs TTL. Ez NEM közvetlen írás: a payloadot egy Redis
 *    listába pufferli (S3_BUFFER_KEY), amit a FlushAuditLogsToS3Command
 *    ürít ki rendszeres időközönként (lásd routes/console.php), több
 *    esemény batch-elésével EGY S3 objektumba. Enélkül (eseményenként egy
 *    külön kis S3 objektum) nagy forgalomnál (pl. a DynamoUserMatch minden
 *    matchnél 2 audit eseményt generál) rendkívül sok apró fájl
 *    keletkezne - ez nemcsak PUT-kérésenkénti költség, hanem az Athena
 *    "sok apró fájl" jelenség miatt a lekérdezési teljesítményt is rontja.
 *
 * A két írás szándékosan NEM egy tranzakcióban/atomi módon történik (a
 * DynamoDB és a Redis-puffer külön szolgáltatás, nincs köztük elosztott
 * tranzakció) - ha az egyik írás sikertelen, a queue retry-backoff
 * mechanizmusa mindkét írást újra megpróbálja (lásd handle() - mindkét ág
 * lefut minden retrynél). Az audit_id a dispatchkor készül (lásd $auditId),
 * így a DynamoDB-írás idempotens: a retry ugyanazt az itemet írja felül. Az
 * S3-pufferbe egy sikeres RPUSH utáni retry ugyanazzal az audit_id-vel még
 * egyszer bekerülhet - az archívum olvasója audit_id szerint szűrje.
 */
class RecordHybridAuditLogJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /**
     * A FlushAuditLogsToS3Command ezt a Redis listát üríti ki - ide kerül
     * minden audit esemény JSON payload-ja, amíg a batch-elt S3 írás meg
     * nem történik.
     */
    public const string S3_BUFFER_KEY = 'audit_logs:s3_buffer';

    /**
     * A konstruktorban (dispatchkor) képzett azonosító, ami a job payloadjával
     * együtt szerializálódik. Ha a handle()-ben készülne, minden retry új
     * azonosítóval (és így új sort_key-jel) egy MÁSODIK DynamoDB itemet írna
     * - duplikált bejegyzés az admin felületen, és login eseménynél a napi
     * login-számlálásban is.
     */
    public readonly string $auditId;

    /**
     * Ki, honnan, milyen eszközről (impersonator, user agent, trace id,
     * forrás) - szintén dispatchkor rögzítve, lásd App\Support\AuditContext.
     *
     * @var array{impersonator_id: ?int, user_agent: ?string, trace_id: ?string, source: ?string}
     */
    public readonly array $context;

    public function __construct(
        public readonly string $auditableType,
        public readonly string $auditableId,
        public readonly string $event,
        public readonly ?int $userId,
        public readonly ?string $ipAddress,
        public readonly array $oldValues,
        public readonly array $newValues,
        /**
         * ISO8601 string ezredmásodperccel - a HasQueuedAudits trait a
         * modell-esemény pillanatában, szinkron módon rögzíti
         * (now()->toRfc3339String(true)),
         * hogy a tényleges esemény-időpont (nem a worker által ténylegesen
         * feldolgozott, esetlegesen késleltetett időpont) kerüljön a
         * naplóba.
         */
        public readonly string $timestamp,
    ) {
        $this->auditId = (string) Str::uuid();
        $this->context = app(AuditContext::class)->metadata();
    }

    /**
     * Exponenciálisan növekvő backoff tranziens AWS hibákra (10s, 30s,
     * 2perc, 10perc, 30perc) - SZÁNDÉKOSAN rövidebb, mint az App\Jobs\
     * CreateInvoiceJob-féle invoice-jobok (azok 6 óráig is elmennek, mert
     * ritka, alacsony forgalmú eseményekről van szó) - ez a job minden
     * modell-eseménynél (gyakorlatilag minden mentésnél/matchnél) lefut,
     * ilyen magas forgalom mellett egy több órás backoff-ablak a Redis
     * queue-ban felhalmozódó, késleltetett jobok tömegét eredményezné egy
     * elhúzódó AWS-incidens esetén.
     */
    public function backoff(): array
    {
        return JobBackoff::SHORT;
    }

    public function handle(): void
    {
        $createdAt = Carbon::parse($this->timestamp);

        $this->writeToDynamoDb($createdAt);
        $this->bufferForS3($createdAt);
    }

    private function writeToDynamoDb(Carbon $createdAt): void
    {
        // Ezredmásodperces created_at: az egy másodpercen belüli események
        // (pl. created + updated) sorrendje így a sort_key-ben is helyes.
        $attributes = [
            'auditable_key' => DynamoAuditLog::auditableKey($this->auditableType, $this->auditableId),
            'sort_key' => $createdAt->toRfc3339String(true)."#{$this->auditId}",
            'audit_id' => $this->auditId,
            'auditable_type' => $this->auditableType,
            'auditable_id' => $this->auditableId,
            'event' => $this->event,
            'user_id' => $this->userId,
            'ip_address' => $this->ipAddress,
            ...$this->context,
            'old_values' => $this->oldValues,
            'new_values' => $this->newValues,
            'created_at' => $createdAt->toRfc3339String(true),
            'ttl' => $createdAt->clone()->addDays((int) config('audit.dynamodb_ttl_days'))->timestamp,
        ];

        // A day_shard-index GSI hash kulcsa, naponkénti Query-hez - csak a
        // bejelentkezések kapják (ritka/sparse GSI: a többi audit-írás így nem
        // ír a GSI-be), lásd App\Models\DynamoAuditLog docblockja.
        if ($this->event === DynamoAuditLog::LOGIN_EVENT) {
            $attributes['day_shard'] = DynamoAuditLog::dayShard($createdAt, $this->auditId);
        }

        DynamoAuditLog::create($attributes);
    }

    /**
     * A tényleges S3 írás helyett a payloadot a Redis pufferbe (RPUSH) teszi -
     * lásd FlushAuditLogsToS3Command, ami ezt rendszeres időközönként több
     * eseményt egyetlen S3 objektumba batch-elve írja ki (lásd az osztály
     * docblockját, miért nem eseményenként külön objektum).
     */
    private function bufferForS3(Carbon $createdAt): void
    {
        $payload = [
            'audit_id' => $this->auditId,
            'auditable_type' => $this->auditableType,
            'auditable_id' => $this->auditableId,
            'event' => $this->event,
            'user_id' => $this->userId,
            'ip_address' => $this->ipAddress,
            ...$this->context,
            'old_values' => $this->oldValues,
            'new_values' => $this->newValues,
            'created_at' => $createdAt->toRfc3339String(true),
        ];

        Redis::rpush(self::S3_BUFFER_KEY, json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public function failed(Throwable $e): void
    {
        // Az audit log elvesztése nem szabad, hogy megállítsa magát az üzleti
        // folyamatot (a HasQueuedAudits trait ezért aszinkron Jobbal indítja
        // ezt) - végleges (minden retry kimerült utáni) hibánál nem dobunk
        // tovább.
        //
        // A handle() a DynamoDB-írással kezd: ha az minden próbálkozásnál
        // elhasalt (pl. elhúzódó AWS-incidens), a Redis-pufferig el sem jutott,
        // vagyis az esemény az S3-archívumból is hiányozna. A puffer a
        // DynamoDB-től független, ezért legalább oda most beírjuk. Ha maga a
        // puffer volt a hiba oka, ez is elbukhat - akkor marad a log.
        $bufferedForS3 = true;

        try {
            $this->bufferForS3(Carbon::parse($this->timestamp));
        } catch (Throwable) {
            $bufferedForS3 = false;
        }

        Log::error('Audit log rögzítése véglegesen sikertelen', [
            'audit_id' => $this->auditId,
            'auditable_type' => $this->auditableType,
            'auditable_id' => $this->auditableId,
            'event' => $this->event,
            'buffered_for_s3' => $bufferedForS3,
            'exception' => $e->getMessage(),
        ]);
    }
}
