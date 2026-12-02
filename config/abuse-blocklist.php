<?php

/*
|--------------------------------------------------------------------------
| Visszaélés elleni jelek megőrzése (hash-ként)
|--------------------------------------------------------------------------
|
| Lásd App\Services\AbuseBlocklistService. A tiltott fiókok jelei a tiltás
| feloldásáig megmaradnak; a vásárlással rendelkező, törölt fiókoké csak
| `retention_months` hónapig.
|
| Jelek: e-mail (regisztráció tiltás), Stripe kártya-ujjlenyomat és igazolt
| telefonszám (automatikus korlátozás + admin ellenőrzés). Lásd AbuseBlocklistService és
| AbuseSignalService.
|
| `deny_repeat_refund`: ha igaz, az ilyen címmel újraregisztrált fiók a
| megőrzési időn belül nem kérhet önkiszolgáló visszatérítést. A kötelező
| (törvényi) elállási jogot ez NEM érinti - azt az admin egyedileg bírálja el
| (figyelmeztetéssel). Jogi jóváhagyás kell az éles bekapcsolás előtt.
*/

return [
    'retention_months' => 12,
    'deny_repeat_refund' => true,
];
