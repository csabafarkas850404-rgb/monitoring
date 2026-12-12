<?php

namespace App\Events;

use App\Models\MonitorCheck;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Egy hibássá vált egyedi ellenőrzés újra rendben van.
 */
class MonitorCheckRecovered
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly MonitorCheck $check,
        public readonly CarbonImmutable $failingSince,
    ) {}
}
