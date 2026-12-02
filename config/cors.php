<?php

/*
|--------------------------------------------------------------------------
| CORS (Cross-Origin Resource Sharing)
|--------------------------------------------------------------------------
|
| Szándékosan egyetlen útvonalra sincs CORS-engedély ('paths' => []). A
| keretrendszer alapkonfigurációja az 'api/*' útvonalakra minden származást
| ('*') engedett volna, így bármelyik weboldal látogatóinak böngészőjéből
| lehetett volna hitelesítő adatokat próbálgatni, SMS-t és e-mailt küldetni
| az API-n, és a válasz még olvasható is lett volna.
|
| Egyik kliensnek sincs rá szüksége:
|  - a webes felület ugyanarról a származásról (same-origin) hívja a saját
|    JSON-végpontjait (axios), ehhez nem kell CORS;
|  - a natív mobilappok (Android, iOS) nem böngészők, nem használnak CORS-t;
|  - a booker-node és a Stripe szerverek közötti hívás (server-to-server),
|    a böngésző same-origin policy-ja rájuk nem vonatkozik.
|
| Ha egyszer egy külső böngészős kliens kell (pl. önálló webapp), ide
| kizárólag a konkrét útvonalakat és a konkrét származást vedd fel, soha ne
| '*'-ot. Lásd még App\Http\Middleware\RequireJsonBody (a "simple request"-ek
| elleni második védvonal).
|
*/

return [
    'paths' => [],

    'allowed_methods' => ['*'],

    'allowed_origins' => [],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,
];
