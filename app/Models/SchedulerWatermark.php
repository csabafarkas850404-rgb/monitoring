<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Egy ütemezett összefoglaló ablak "eddig feldolgoztam" jelzője (scheduler_watermarks):
 * a név az ablak azonosítója, a watermark a legutóbb sikeresen lezárt ablak vége.
 * Lásd App\Support\ErrorReporting\SummaryWindow.
 *
 * @property string $name
 * @property Carbon $watermark
 */
class SchedulerWatermark extends Model
{
    protected $primaryKey = 'name';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['name', 'watermark'];

    protected function casts(): array
    {
        return ['watermark' => 'datetime'];
    }
}
