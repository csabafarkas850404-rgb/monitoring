<?php

namespace App\Domain\Monitoring\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A státuszoldal és a monitor kapcsolótáblájának sora: a monitor sorrendje és
 * a státuszoldalon megjelenő neve.
 *
 * @property int $sort_order
 * @property string|null $display_name
 */
class StatusPageMonitor extends Pivot
{
    protected $table = 'status_page_monitor';

    public $incrementing = false;
}
