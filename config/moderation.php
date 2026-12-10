<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Felfüggesztés utáni automatikus lemondás (nap)
    |--------------------------------------------------------------------------
    |
    | Felfüggesztés alatt az előfizetés számlázása szünetel (lásd
    | App\Services\SuspensionBillingService). Ha a felfüggesztés ennyi napnál
    | tovább tart, és nincs elbírálandó fellebbezés, a napi
    | suspensions:cancel-subscriptions parancs lemondja az előfizetést - a kifizetett
    | időszak díját nem térítjük vissza. Az admin fellebbezés-elutasítása azonnal
    | lemondja.
    */
    'suspension_cancel_after_days' => env('MODERATION_SUSPENSION_CANCEL_AFTER_DAYS', 30),
];
