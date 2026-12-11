<?php

/*
|--------------------------------------------------------------------------
| AWS költség (Cost Explorer) - /admin/aws-cost
|--------------------------------------------------------------------------
|
| Lásd App\Services\AwsCostService (Cost Explorer GetCostAndUsage, havi
| granularitás, SERVICE szerinti bontás, eltárolva) és a beállítás
| lépéseit: /admin/docs/aws-cost-explorer-setup.
|
| A Cost Explorer API HÍVÁSONKÉNT díjazott (kb. 0,01 USD), ezért az AWS-t
| az oldal megnyitása SOHA nem hívja: csak az admin "Lekérdezés/Frissítés"
| gombja (megerősítéssel), az eredményt pedig az app hónaponként eltárolja
| ('stored_days' napig), így a további megtekintések ingyenesek.
|
| Hitelesítés: ha 'key'/'secret' üres, az AWS SDK alapértelmezett
| credential chain-je dönt (élesben az ECS task role) - ez az ajánlott. A
| szükséges, csak-olvasó IAM jogok: ce:GetCostAndUsage,
| ce:GetDimensionValues. A Cost Explorer API csak us-east-1-ben érhető el,
| függetlenül attól, hol futnak a többi erőforrások.
|
| Opcionális szűrés: ha az AWS-fiókban más projekt is fut, a költség egy
| aktivált cost allocation taggel (pl. Project=monitoring) szűkíthető
| ('tag_key' + 'tag_value').
*/

return [
    'enabled' => (bool) env('AWS_COST_EXPLORER_ENABLED', false),
    'region' => env('AWS_COST_EXPLORER_REGION') ?: 'us-east-1',
    'key' => env('AWS_COST_EXPLORER_KEY'),
    'secret' => env('AWS_COST_EXPLORER_SECRET'),

    'tag_key' => env('AWS_COST_EXPLORER_TAG_KEY'),
    'tag_value' => env('AWS_COST_EXPLORER_TAG_VALUE'),

    // Az utoljára lekérdezett eredmény ennyi napig marad meg a cache-ben (a
    // Cost Explorer alapból ~13 hónapnyi adatot ad), utána újra le kell kérdezni.
    'stored_days' => (int) env('AWS_COST_EXPLORER_STORED_DAYS', 400),

    // A folyó hónap mellett ennyi korábbi hónap választható (a Cost Explorer
    // alapból 13 hónapnyi adatot ad: a folyó + az előző 12).
    'history_months' => 12,

    // Az ennél kisebb (abszolút értékű) szolgáltatás-tételek nem kerülnek a
    // listára (az összegben benne vannak) - az AWS rengeteg 0,00 USD-s sort ad.
    'hide_below' => 0.005,
];
