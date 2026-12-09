<?php

namespace App\Contracts;

use App\Enums\VatVerification;

/**
 * EU-s közösségi adószám élő ellenőrzése (VIES). Cserélhető, hogy a tesztek ne hívjanak külső szolgáltatást.
 */
interface VatNumberVerifier
{
    /**
     * @param  string  $country  a VIES tagállami előtagja (pl. "DE", "EL")
     * @param  string  $number  az adószám az országelőtag NÉLKÜL
     */
    public function verify(string $country, string $number): VatVerification;
}
