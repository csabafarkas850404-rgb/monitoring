<?php

/*
|--------------------------------------------------------------------------
| Lejáratok (admin "Lejáratok" oldal) emlékeztetői
|--------------------------------------------------------------------------
|
| App\Console\Commands\CheckExpirationsCommand naponta fut, és minden
| tételről, ami a lent felsorolt napszámnál már közelebb jár a lejárathoz,
| EGYSZER emailt küld (App\Mail\ExpirationReminder) a MAIL_ERROR_ADDRESSES
| címzetteknek. Ha egy tétel lejárati dátuma módosul (megújítás), az
| emlékeztetők újraindulnak.
|
| 'tls_hosts': ezeknek a hostoknak a HTTPS-tanúsítvány lejáratát a parancs
| automatikusan kiolvassa és tételként felveszi/frissíti (alapból az
| APP_URL hostja). Vesszővel elválasztott lista az EXPIRATION_TLS_HOSTS
| env-ben. 'tls_connect_address' (EXPIRATION_TLS_CONNECT_ADDRESS, pl.
| "monitoring-nginx:443"): ha a host a szerverről nem oldható fel (helyben a
| csak /etc/hosts-ban szereplő fejlesztői domain), ide csatlakozik.
|
*/

return [
    'notify_days_before' => [14, 7],

    'tls_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'EXPIRATION_TLS_HOSTS',
        parse_url((string) env('APP_URL'), PHP_URL_HOST) ?: ''
    ))))),

    'tls_connect_address' => env('EXPIRATION_TLS_CONNECT_ADDRESS'),
];
