<?php

namespace App\Repositories;

use App\Contracts\LogRepository;
use App\DTOs\LogEventData;
use App\Enums\ErrorStatus;
use App\Models\LoggedEvent;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class EloquentLogRepository implements LogRepository
{
    /**
     * Új bejegyzésnél INSERT, ismétlődésnél (ugyanaz a signature) EGYETLEN, atomi
     * UPDATE: az occurrences + 1, az utolsó előfordulás adatai és - lezárt
     * bejegyzésnél - az újranyitás együtt. A rekord NEM duplikálódik, ugyanúgy,
     * ahogy az EloquentErrorRepository is teszi. Az origin minden előforduláskor
     * frissül (last-write-wins) - lásd LogEventData::fromMonologRecord()
     * docblockját, miért nem kell ennél kifinomultabb követés.
     *
     * Regresszió: egy RESOLVED-nek jelölt bejegyzés újbóli előfordulása új
     * epizódnak számít, visszanyitjuk, a claude_dispatched_at-et viszont nem
     * nullázzuk (a cooldown dönt az újra-dispatchról).
     */
    public function record(LogEventData $data): LoggedEvent
    {
        $event = LoggedEvent::where('signature', $data->signature)->first();

        if ($event === null) {
            return $this->create($data);
        }

        $reopened = $event->status === ErrorStatus::Resolved;

        // A status feltételes (az UPDATE maga nézi), így egy közben történt lezárást sem ír felül.
        LoggedEvent::whereKey($event->id)->update([
            'origin' => $data->origin,
            'occurrences' => DB::raw('occurrences + 1'),
            'context' => json_encode($data->context, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR),
            'last_seen_at' => now(),
            'handler_reported' => $data->handlerReported || $event->handler_reported,
            'status' => DB::raw("CASE WHEN status = 'RESOLVED' THEN 'OPEN' ELSE status END"),
        ]);

        return $event->forceFill([
            'origin' => $data->origin,
            'occurrences' => $event->occurrences + 1,
            'context' => $data->context,
            'last_seen_at' => now(),
            'handler_reported' => $data->handlerReported || $event->handler_reported,
            'status' => $reopened ? ErrorStatus::Open : $event->status,
        ])->syncOriginal();
    }

    /**
     * Két egyidejű első előfordulásnál a másodiknak az egyedi signature-kulcs
     * ütközik: ilyenkor a nyertes sorát adjuk vissza.
     */
    private function create(LogEventData $data): LoggedEvent
    {
        try {
            return LoggedEvent::create([
                'signature' => $data->signature,
                'source' => $data->source,
                'origin' => $data->origin,
                'channel' => $data->channel,
                'level' => $data->level,
                'message' => $data->message,
                'context' => $data->context,
                'file' => $data->file,
                'line' => $data->line,
                'handler_reported' => $data->handlerReported,
                'occurrences' => 1,
                'status' => ErrorStatus::Open,
                'last_seen_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return LoggedEvent::where('signature', $data->signature)->firstOrFail();
        }
    }

    public function findById(int $id): ?LoggedEvent
    {
        return LoggedEvent::find($id);
    }

    /**
     * Az admin lista a legutóbb előfordult bejegyzéssel kezdődik.
     */
    public function paginateAggregated(int $perPage): LengthAwarePaginator
    {
        return LoggedEvent::orderByDesc('last_seen_at')->paginate($perPage);
    }

    /**
     * Feltételes UPDATE (WHERE status = OPEN): két egyidejű kérésből csak az egyik kap igazat.
     */
    public function markAsResolved(int $id): bool
    {
        return LoggedEvent::whereKey($id)
            ->where('status', ErrorStatus::Open)
            ->update(['status' => ErrorStatus::Resolved]) === 1;
    }

    public function getOpenUndispatched(int $limit, array $excludeExceptionClasses = [], int $redispatchCooldownHours = 0): Collection
    {
        return LoggedEvent::where('status', ErrorStatus::Open)
            // Csak a 'console' eredetű (queue job/artisan parancs) sorok -
            // a 'http' eredetűeket a reported_errors amúgy is dispatcheli
            // (lásd App\Services\ErrorDispatchService), ide véve duplikáció
            // lenne. Lásd LoggedEvent tábla docblockja/migrációja.
            ->where('origin', 'console')
            // Csak a ténylegesen kivétel-alapú, error+ szintű bejegyzések -
            // egy sima Log::warning() (nincs mögötte Throwable, pl. "Turnstile
            // ellenőrzés sikertelen") nem "kódból javítandó hiba", hanem
            // operatív jelzés, azt nem küldjük AI-dispatch-re.
            ->whereIn('level', LoggedEvent::ERROR_LEVELS)
            ->whereNotNull('context->exception->class')
            ->when(! empty($excludeExceptionClasses), fn ($query) => $query->whereNotIn('context->exception->class', $excludeExceptionClasses))
            ->when(
                $redispatchCooldownHours > 0,
                fn ($query) => $query->where(fn ($q) => $q
                    ->whereNull('claude_dispatched_at')
                    ->orWhere('claude_dispatched_at', '<=', now()->subHours($redispatchCooldownHours))),
                fn ($query) => $query->whereNull('claude_dispatched_at')
            )
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    public function markDispatched(int $id): bool
    {
        $event = LoggedEvent::find($id);
        if ($event) {
            return $event->update(['claude_dispatched_at' => now()]);
        }

        return false;
    }
}
