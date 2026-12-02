<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Egy nap statisztikai pillanatképe - lásd App\Services\DailyStatsService.
 *
 * `payments_by_currency` alak: {"HUF": {"count": int, "unique_users": int,
 * "volume": int}, ...} - csak "succeeded" státuszú tranzakciók.
 */
class DailyStat extends Model
{
    protected $fillable = [
        'date',
        'new_registrations',
        'login_count',
        'unique_login_users',
        'matches_count',
        'account_deletions',
        'payments_by_currency',
    ];

    /**
     * `date` szándékosan NEM `date`-cast-olt: az Eloquent cast a MENTÉSKOR
     * a kapcsolat dátum-formátumát (teljes "Y-m-d H:i:s") használja, nem a
     * cast leíróét - ez eltérést okozna a DailyStatsService::
     * collectForDate()-ben használt `updateOrCreate(['date' => ...
     * toDateString()], ...)` keresési feltétele és a ténylegesen mentett
     * érték között, ami minden újrafuttatáskor duplikált sort hozna létre
     * ütközés helyett. Sima 'Y-m-d' string marad.
     */
    protected $casts = [
        'payments_by_currency' => 'array',
    ];
}
