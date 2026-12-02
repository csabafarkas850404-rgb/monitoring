<?php

namespace App\Models;

use App\Enums\ErrorStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class LoggedEvent extends Model
{
    use MassPrunable;

    /**
     * A "kódból javítandó" szintek - egy sima Log::warning() operatív jelzés, nem hiba.
     *
     * @var list<string>
     */
    public const array ERROR_LEVELS = ['error', 'critical', 'alert', 'emergency'];

    protected $fillable = [
        'signature', 'source', 'origin', 'channel', 'level', 'message', 'context',
        'file', 'line', 'handler_reported', 'occurrences', 'status', 'last_seen_at', 'claude_dispatched_at',
    ];

    protected $casts = [
        'status' => ErrorStatus::class,
        'context' => 'array',
        'handler_reported' => 'boolean',
        'last_seen_at' => 'datetime',
        'claude_dispatched_at' => 'datetime',
    ];

    /**
     * Nyitott, queue job / artisan parancs ('console' eredetű) hibák, amelyek NINCSENEK a
     * reported_errors-ban (Hibabejelentések). Az exception handler minden jelentett kivételt
     * oda is rögzít (lásd ExceptionRecorder), azt a 'handler_reported' jelzi - a vezérlőpult és
     * a napi összefoglaló a Hibabejelentéseknél már számolja, itt duplán számolnánk. Ide csak a
     * kézzel naplózott (Log::error()) bejegyzések és a rögzítésből kimaradt (pl. újrapróbálandó
     * job) kivételek tartoznak. A 'http' eredetű, kézzel naplózott hibák szándékosan nem.
     */
    public function scopeOpenJobErrors(Builder $query): Builder
    {
        return $query->where('status', ErrorStatus::Open)
            ->where('origin', 'console')
            ->where('handler_reported', false)
            ->whereIn('level', self::ERROR_LEVELS);
    }

    /**
     * A napi model:prune törli: a config('error-reporter.prune_after_days') napja lezárt
     * bejegyzéseket, és az ennyi ideje nem látott figyelmeztetés-szintűeket (operatív jelzések,
     * amelyeket senki nem zár le - enélkül a tábla korlát nélkül nőne). Mindkettő az updated_at
     * alapján: minden újabb előfordulás (occurrences növelése) és a lezárás is frissíti, a
     * last_seen_at pedig nullable. A nyitott, error+ szintű bejegyzés sosem törlődik.
     */
    public function prunable(): Builder
    {
        $cutoff = now()->subDays((int) config('error-reporter.prune_after_days'));

        return static::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $resolved) => $resolved->where('status', ErrorStatus::Resolved)->where('updated_at', '<=', $cutoff))
            ->orWhere(fn (Builder $staleWarning) => $staleWarning->whereNotIn('level', self::ERROR_LEVELS)->where('updated_at', '<=', $cutoff)));
    }
}
