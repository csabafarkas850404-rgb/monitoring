<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Minimum frissítési gyakoriság percben
    |--------------------------------------------------------------------------
    |
    | A kliens oldali geolocation-heartbeat (resources/js/app.js
    | initLocationHeartbeat()) ennél gyakrabban is hívhatja a POST /location
    | végpontot - App\Services\UserLocationService::recordLocation() ennél
    | ritkábban ír csak ténylegesen az adatbázisba.
    |
    */
    'min_update_interval_minutes' => (int) env('LOCATION_MIN_UPDATE_INTERVAL_MINUTES', 5),

    /*
    |--------------------------------------------------------------------------
    | Minimum elmozdulás km-ben az intervallum letelte után
    |--------------------------------------------------------------------------
    |
    | Ha a minimum intervallum már letelt, de a user az előző tárolt
    | ponthoz képest ennél kevesebbet mozdult, a frissítés akkor sem
    | történik meg - lásd App\Services\UserLocationService::recordLocation().
    |
    */
    'min_update_distance_km' => (float) env('LOCATION_MIN_UPDATE_DISTANCE_KM', 1),

    /*
    |--------------------------------------------------------------------------
    | /discover sugár km-ben
    |--------------------------------------------------------------------------
    |
    | Lásd App\Http\Controllers\DiscoverController::list().
    |
    */
    'discover_radius_km' => (float) env('LOCATION_DISCOVER_RADIUS_KM', 100),

    /*
    |--------------------------------------------------------------------------
    | /discover találatok max. száma
    |--------------------------------------------------------------------------
    |
    | App\Http\Controllers\DiscoverController::list() ennyi jelöltet ad
    | vissza legfeljebb egy lapon (ORDER BY RAND() + LIMIT) - védőháló a
    | lekérdezés költsége ellen, ha a közeli, még nem matchelt/blokkolt
    | jelöltek száma nagyon megnőne. A jelenlegi userszámnál (lásd
    | EnsureUserPoolSeeder) ez a korlát a gyakorlatban nem vág le semmit.
    |
    */
    'discover_max_candidates' => (int) env('LOCATION_DISCOVER_MAX_CANDIDATES', 200),

    /*
    |--------------------------------------------------------------------------
    | /discover: a Postgres-ből lekért legközelebbi userek max. száma
    |--------------------------------------------------------------------------
    |
    | App\Services\UserLocationService::nearbyUserIds() a sugáron belül
    | ennyi legközelebbi usert ad vissza (KNN, távolság szerint). Ebből
    | szűr tovább a MySQL (match, blokkolás, preferencia, felfüggesztés) és
    | választ véletlenszerűen `discover_max_candidates` darabot - ezért
    | ennek jóval nagyobbnak kell lennie annál.
    |
    */
    'discover_nearby_limit' => (int) env('LOCATION_DISCOVER_NEARBY_LIMIT', 2000),

    /*
    |--------------------------------------------------------------------------
    | Megmutatott Discover-jelöltek élettartama (perc)
    |--------------------------------------------------------------------------
    |
    | Ennyi ideig a lájk egy kiadott Discover-lista jelöltjére nem kérdezi le
    | újra a Postgres-távolságot - lásd App\Services\DiscoverService::isCandidate().
    */
    'discover_shown_candidates_ttl_minutes' => (int) env('LOCATION_DISCOVER_SHOWN_CANDIDATES_TTL_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | /discover: a tárolt koordináta max. kora napokban
    |--------------------------------------------------------------------------
    |
    | Ennél régebben frissített koordinátájú userek nem jelennek meg a
    | Discoverben - lásd UserLocationService::nearbyUserIds().
    |
    */
    'discover_max_location_age_days' => (int) env('LOCATION_DISCOVER_MAX_LOCATION_AGE_DAYS', 30),

    /*
    |--------------------------------------------------------------------------
    | Az updated_at "életjel" frissítése órában
    |--------------------------------------------------------------------------
    |
    | Ha a user nem mozdult (lásd min_update_distance_km), a koordináta nem
    | íródik, de ennyi óránként az updated_at frissül, hogy a
    | discover_max_location_age_days szűrő ne zárja ki - lásd
    | UserLocationService::recordLocation().
    |
    */
    'freshness_touch_hours' => (int) env('LOCATION_FRESHNESS_TOUCH_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | A helyadat megőrzési ideje napban
    |--------------------------------------------------------------------------
    |
    | Az ennél régebben frissült user_locations sort (= ennyi napja inaktív
    | user) a napi locations:prune-stale törli - lásd App\Console\Commands\
    | PruneStaleLocationsCommand. Ne legyen kisebb a freshness_touch_hours-nál,
    | különben aktív userek helye is törlődne.
    |
    */
    'retention_days' => (int) env('LOCATION_RETENTION_DAYS', 30),

];
