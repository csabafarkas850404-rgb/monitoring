<?php

/*
|--------------------------------------------------------------------------
| Elállás (Előfizetés oldal "Elállok" gomb)
|--------------------------------------------------------------------------
|
| Lásd App\Services\WithdrawalRequestService és WithdrawalRefundService.
|
| `auto_refund`: ha igaz, a jogszabályi elállási joggal rendelkező (EU)
| felhasználó nyilatkozata után a rendszer a visszajáró összeget azonnal,
| admin nélkül visszautalja: ha a user a checkoutnál kifejezetten kérte az
| azonnali teljesítést, a fel nem használt időszak arányos részét, egyébként
| a teljes befizetett összeget (lásd EuWithdrawalRefundPolicy). Kivétel az
| ismételt vásárló (lásd config('abuse-blocklist.deny_repeat_refund')): nála
| a kérelem admin-ellenőrzésre vár, arányos javaslattal. Kikapcsolva minden
| nyilatkozat admin feldolgozásra vár (Visszatérítések oldal).
*/

return [
    'auto_refund' => true,
];
