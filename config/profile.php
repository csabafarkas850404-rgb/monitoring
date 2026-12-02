<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Profil cache TTL (Time To Live)
    |--------------------------------------------------------------------------
    |
    | App\Models\Profile::cachedByUserId() ennyi másodpercig tartja Redisben
    | (ill. a default cache store-ban) a profil nyers attribútumait - lásd
    | App\Http\Middleware\EnsureProfileIsComplete, ami ezt minden
    | bejelentkezett oldalbetöltésen meghívja. A Profile model booted()
    | saved()/deleted() hookja explicit törli a bejegyzést minden íráskor,
    | tehát a TTL itt csak védőháló, nem az egyetlen frissességi garancia.
    |
    */
    'cache_ttl' => (int) env('PROFILE_CACHE_TTL', 86400),

];
