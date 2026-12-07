<?php

namespace App\Domain\Monitoring\Checks;

use App\Domain\Monitoring\Models\Monitor;

/**
 * Egy monitoron futtatható ellenőrzés. A hálózati hibákat (időtúllépés,
 * elutasított kapcsolat, tiltott cél) a megvalósítás CheckOutcome::failed()-ként
 * adja vissza, kivételt csak programozási hibánál dob.
 */
interface Check
{
    /**
     * Értelmezhető-e az ellenőrzés az adott monitorra (pl. SSL csak https-nél).
     */
    public function appliesTo(Monitor $monitor): bool;

    public function run(Monitor $monitor): CheckOutcome;
}
