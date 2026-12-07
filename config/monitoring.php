<?php

/*
|--------------------------------------------------------------------------
| Monitoring termék beállításai
|--------------------------------------------------------------------------
|
| Az ellenőrző motor (App\Domain\Monitoring) közös beállításai. A
| felhasználó által megadott URL-ekre MI küldünk kéréseket, ezért minden
| kimenő kérés a SafeHttpClienten megy át (SSRF-védelem), ennek a
| korlátai vannak itt.
|
*/

return [
    /*
     | A kimenő ellenőrző kérések User-Agentje. A hivatkozott /bot oldal
     | leírja, ki és miért küld kéréseket (lásd ROADMAP 6. fázis).
     */
    'user_agent' => 'MonitoringBot/1.0 (+'.rtrim((string) env('APP_URL', 'https://monitoring.test'), '/').'/bot)',

    /*
     | HTTP(S) ellenőrzésnél engedélyezett célportok. TCP port típusnál a
     | felhasználó bármilyen portot megadhat, de csak publikus IP-re.
     */
    'http_allowed_ports' => [80, 443, 8080, 8443],

    /*
     | Legfeljebb ennyi átirányítást követünk, minden ugrásnál újra
     | ellenőrizve a célt.
     */
    'max_redirects' => 5,

    /*
     | Ennél nagyobb választ nem olvasunk be (bájt), a kapcsolatot megszakítjuk.
     */
    'max_response_bytes' => 2 * 1024 * 1024,
];
