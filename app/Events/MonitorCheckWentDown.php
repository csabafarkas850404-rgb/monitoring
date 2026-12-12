<?php

namespace App\Events;

use App\Models\MonitorCheck;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Egy egyedi ellenőrzés (a weboldal saját állapot-végpontja) hibássá vált: a konfigurált számú egymást követő
 * hibás futás után. A monitor maga ettől még elérhető lehet (pl. csak az adatbázis-ellenőrzés bukik).
 */
class MonitorCheckWentDown
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly MonitorCheck $check) {}
}
