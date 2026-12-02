<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Viszonzatlan lájk élettartam (TTL)
    |--------------------------------------------------------------------------
    |
    | Ennyi napig él egy Felfedezésben leadott, még nem viszonzott lájk a
    | DynamoDB "likes" táblájában (lásd App\Models\DynamoUserLike), utána a
    | natív DynamoDB TTL automatikusan (ingyenesen, takarító job nélkül)
    | törli. Lejárat után a két user újra megjelenhet egymásnak a
    | Felfedezésben. Ugyanaz a minta, mint a notifications táblánál (lásd
    | config/notifications.php). A TTL-törlés akár 48 órát késhet, ezért az
    | olvasás az expires_at-et mindig maga is ellenőrzi.
    */

    'ttl_days' => (int) env('LIKES_TTL_DAYS', 90),

];
