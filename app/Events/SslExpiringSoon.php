<?php

namespace App\Events;

use App\Models\Monitor;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Egy monitor SSL-tanúsítványa lejárat közelébe ért (a konfigurált küszöbök egyikénél; küszöbönként egyszer).
 */
class SslExpiringSoon
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Monitor $monitor,
        public readonly int $daysLeft,
        public readonly int $threshold,
    ) {}
}
