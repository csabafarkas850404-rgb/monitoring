<?php

/*
|--------------------------------------------------------------------------
| Megbízható proxyk (Illuminate\Http\Middleware\TrustProxies)
|--------------------------------------------------------------------------
|
| Csak azoktól a proxyktól fogadjuk el az X-Forwarded-* fejléceket, akik
| ténylegesen előttünk állnak - a kliens-IP (request()->ip(): IP-alapú
| throttle-ok, audit-napló) a láncnak a legutolsó NEM megbízható eleme.
|
| Korábban `trustProxies(at: '*')` állt a bootstrap/app.php-ban, ami ebben a
| Laravel-verzióban MINDEN IP-t megbízhatónak jelöl (0.0.0.0/0) - a
| Symfony ilyenkor a lánc legelső elemét adja kliens-IP-nek, azt pedig maga
| a kliens küldi: egy "X-Forwarded-For: 1.2.3.4" fejléccel bármelyik
| IP-alapú limit (belépés, regisztráció, SMS, API-login) megkerülhető volt.
|
| - REMOTE_ADDR: a közvetlen hívó, élesben az ALB (a taszkot csak az ALB
|   éri el, lásd booker-infra security_groups.tf), az ALB a valódi
|   kliens-IP-t fűzi a lánc végére.
| - Cloudflare mögött (BEHIND_CLOUDFLARE, alapból a TRUST_COUNTRY_HEADER
|   értéke, amit a booker-infra az enable_cloudflare-ből állít) az ALB
|   hívója egy Cloudflare-edge: annak az IP-tartományait is megbízhatónak
|   kell tekinteni, különben minden kliens a Cloudflare-edge IP-jén
|   osztozna. A tartományok forrása: https://www.cloudflare.com/ips-v4 és
|   /ips-v6 (2026-10-09-i állapot) - ritkán változnak, de időnként érdemes
|   összevetni.
|
| Az X-Forwarded-Host fejlécet szándékosan nem fogadjuk el (lásd
| bootstrap/app.php trustProxies headers) - sem az ALB, sem a Cloudflare
| nem állítja, csak a kliens küldhetné.
|
*/

$cloudflareRanges = [
    '173.245.48.0/20',
    '103.21.244.0/22',
    '103.22.200.0/22',
    '103.31.4.0/22',
    '141.101.64.0/18',
    '108.162.192.0/18',
    '190.93.240.0/20',
    '188.114.96.0/20',
    '197.234.240.0/22',
    '198.41.128.0/17',
    '162.158.0.0/15',
    '104.16.0.0/13',
    '104.24.0.0/14',
    '172.64.0.0/13',
    '131.0.72.0/22',
    '2400:cb00::/32',
    '2606:4700::/32',
    '2803:f800::/32',
    '2405:b500::/32',
    '2405:8100::/32',
    '2a06:98c0::/29',
    '2c0f:f248::/32',
];

$behindCloudflare = (bool) env('BEHIND_CLOUDFLARE', env('TRUST_COUNTRY_HEADER', false));

return [

    'proxies' => $behindCloudflare ? ['REMOTE_ADDR', ...$cloudflareRanges] : ['REMOTE_ADDR'],

];
