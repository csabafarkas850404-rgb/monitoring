<?php

namespace App\Repositories;

use App\Contracts\ErrorRepository;
use App\DTOs\ErrorData;
use App\Enums\ErrorStatus;
use App\Models\ReportedError;
use App\Support\ErrorReporting\SignatureWriteThrottle;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class EloquentErrorRepository implements ErrorRepository
{
    private const string THROTTLE_KIND = 'error';

    public function __construct(private readonly SignatureWriteThrottle $throttle) {}

    /**
     * Új hibánál INSERT, ismétlődésnél EGYETLEN, atomi UPDATE (occurrences + 1,
     * last_seen_at, trace_id és - lezárt hibánál - az újranyitás együtt). Az
     * ismétlődő írást ugyanaz a hibaaláírásonkénti fék korlátozza, mint a
     * logged_events-et (SignatureWriteThrottle): az ablakon belüli előfordulásokat
     * csak megszámolja, és a következő engedélyezett írás adja hozzá. Egy lezárt
     * hiba újranyitása (regresszió) SOSEM fékezett.
     *
     * Regresszió: egy korábban RESOLVED-nek jelölt hiba (ugyanaz a signature,
     * tehát ugyanaz az osztály+első saját kódsor) megint előfordul - ez egy ÚJ
     * epizód, nem a régi folytatása, ezért visszanyitjuk, hogy a felhasználók/admin
     * ne lássák tévesen "megoldva" állapotban, a reopened_at pedig az összefoglaló
     * levélnek jelzi a visszatérőt. A claude_dispatched_at-et SZÁNDÉKOSAN nem
     * nullázzuk - a getOpenUndispatched() cooldown-ja dönti el, mikor válik újra
     * dispatch-elhetővé; a sikertelen küldések számlálóját viszont igen.
     */
    public function findOrCreate(ErrorData $data): ReportedError
    {
        $error = ReportedError::where('signature', $data->signature)->first();

        if ($error === null) {
            // Az első írás is elindítja az ablakot, így a közvetlenül utána jövők már fékezettek.
            $this->throttle->allows(self::THROTTLE_KIND, $data->signature);

            return $this->create($data);
        }

        $reopen = $error->status === ErrorStatus::Resolved;

        if (! $reopen && ! $this->throttle->allows(self::THROTTLE_KIND, $data->signature)) {
            $this->throttle->countSkipped(self::THROTTLE_KIND, $data->signature);

            return $error;
        }

        $increment = 1 + $this->throttle->pullSkipped(self::THROTTLE_KIND, $data->signature);

        $values = [
            'occurrences' => DB::raw('occurrences + '.$increment),
            'last_seen_at' => now(),
        ];

        if ($data->traceId !== null) {
            $values['trace_id'] = $data->traceId;
        }

        if ($reopen) {
            // Feltételes (a status-t az UPDATE maga nézi): ha közben valaki újra lezárta vagy
            // már egy másik kérés újranyitotta, nem írjuk felül. A reopened_at és a
            // dispatch_attempts a status ELŐTT áll, mert MySQL az értékadásokat balról
            // jobbra értékeli ki, és a status már az új értéket mutatná.
            $values['reopened_at'] = DB::raw("CASE WHEN status = 'RESOLVED' THEN CURRENT_TIMESTAMP ELSE reopened_at END");
            $values['dispatch_attempts'] = DB::raw("CASE WHEN status = 'RESOLVED' THEN 0 ELSE dispatch_attempts END");
            $values['status'] = DB::raw("CASE WHEN status = 'RESOLVED' THEN 'OPEN' ELSE status END");
        }

        ReportedError::whereKey($error->id)->update($values);

        // A frissített állapot a memóriabeli modellen is, külön SELECT nélkül.
        $error->forceFill(array_filter([
            'occurrences' => $error->occurrences + $increment,
            'last_seen_at' => now(),
            'trace_id' => $data->traceId,
            'status' => $reopen ? ErrorStatus::Open : null,
            'reopened_at' => $reopen ? now() : null,
        ], fn ($value) => $value !== null))->syncOriginal();

        return $error;
    }

    /**
     * Két egyidejű első előfordulásnál a másodiknak az egyedi signature-kulcs
     * ütközik: ilyenkor a nyertes sorát adjuk vissza.
     */
    private function create(ErrorData $data): ReportedError
    {
        try {
            return ReportedError::create([
                'signature' => $data->signature,
                'source' => $data->source,
                'route_name' => $data->routeName,
                'trace_id' => $data->traceId,
                'exception_class' => $data->exceptionClass,
                'message' => $data->message,
                'file' => $data->file,
                'line' => $data->line,
                'stack_trace' => $data->stackTrace,
                'status' => ErrorStatus::Open,
                'occurrences' => 1,
                'last_seen_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return ReportedError::where('signature', $data->signature)->firstOrFail();
        }
    }

    public function findById(int $id): ?ReportedError
    {
        return ReportedError::with('subscriptions')->find($id);
    }

    /**
     * Az admin lista a legutóbb előfordult hibával kezdődik: egy régi, de percenként
     * ismétlődő hiba elöl van, nem a lista alján.
     */
    public function paginateAggregated(int $perPage): LengthAwarePaginator
    {
        return ReportedError::withCount('subscriptions')->orderByDesc('last_seen_at')->orderByDesc('id')->paginate($perPage);
    }

    /**
     * Feltételes UPDATE (WHERE status = OPEN): két egyidejű kérésből csak az egyik kap igazat.
     */
    public function markAsResolved(int $id): bool
    {
        return ReportedError::whereKey($id)
            ->where('status', ErrorStatus::Open)
            ->update(['status' => ErrorStatus::Resolved]) === 1;
    }

    public function getOpenUndispatched(
        int $limit,
        array $excludeExceptionClasses = [],
        int $redispatchCooldownHours = 0,
        int $maxDispatchAttempts = 0,
        array $excludeMessagePatterns = [],
    ): Collection {
        return ReportedError::where('status', ErrorStatus::Open)
            ->when(
                $redispatchCooldownHours > 0,
                // Regresszió után (lásd findOrCreate()) egy már egyszer
                // dispatchelt hiba is újra eligible lehet, DE csak a
                // cooldown-on túl - így egy rövid időn belül (pl. hibás
                // resolve + azonnali visszatérés) ismétlődő eset nem generál
                // sorozatban új Claude-dispatch-kísérletet.
                fn ($query) => $query->where(fn ($q) => $q
                    ->whereNull('claude_dispatched_at')
                    ->orWhere('claude_dispatched_at', '<=', now()->subHours($redispatchCooldownHours))),
                fn ($query) => $query->whereNull('claude_dispatched_at')
            )
            // A tartósan sikertelenül küldött hiba egy idő után kimarad, különben a
            // mindig a legrégebbi $limit darab próbálkozna, és a sor beragadna.
            ->when($maxDispatchAttempts > 0, fn ($query) => $query->where('dispatch_attempts', '<', $maxDispatchAttempts))
            ->when(! empty($excludeExceptionClasses), fn ($query) => $query->whereNotIn('exception_class', $excludeExceptionClasses))
            ->when(! empty($excludeMessagePatterns), function ($query) use ($excludeMessagePatterns) {
                foreach ($excludeMessagePatterns as $pattern) {
                    $query->where('message', 'not like', '%'.addcslashes($pattern, '%_\\').'%');
                }
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    public function markDispatched(int $id): bool
    {
        return ReportedError::whereKey($id)->update(['claude_dispatched_at' => now(), 'dispatch_attempts' => 0]) === 1;
    }

    public function markDispatchFailed(int $id): void
    {
        ReportedError::whereKey($id)->update(['dispatch_attempts' => DB::raw('dispatch_attempts + 1')]);
    }

    public function countDispatchedSince(CarbonInterface $since): int
    {
        return ReportedError::where('claude_dispatched_at', '>=', $since)->count();
    }
}
