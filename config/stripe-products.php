<?php

use App\Enums\EventInvitePlan;
use App\Enums\SubscriptionPlan;

/*
|--------------------------------------------------------------------------
| App\Console\Commands\SyncStripePlanCurrenciesCommand katalógusa
|--------------------------------------------------------------------------
|
| Csomag-létránként (App\Enums\SubscriptionPlan - "match", App\Enums\
| EventInvitePlan - "event_invites") és szintenként (standard/premium/
| platinum) a Stripe termék NÉV-előtagja és az alap (HUF) havi ár - ez
| alapján hozza létre a "stripe:sync-plan-prices" parancs a HIÁNYZÓ Stripe
| Product+Price-okat, ill. ez alapján számolja ki a currency_options
| (lásd 'target_currencies') összegeket a MÁR LÉTEZŐ price-oknál is.
|
| FONTOS a "event_invites" szekcióról: ehhez MÁR léteznek valós Stripe
| price-ok (STRIPE_PRICE_EVENT_INVITE_* env, lásd App\Enums\EventInvitePlan
| ::stripePriceId()) - ott az itteni 'amount_huf' CSAK arra az esetre
| tartalék, ha a price ID-t (env-ből vagy név-egyezés útján) mégsem
| találná meg a parancs - amíg megtalálja, a Stripe-on ténylegesen
| beállított unit_amount-ot tekinti hitelesnek, nem ezt az értéket.
|
| FONTOS a "match" szekcióról: ehhez MÉG NINCS Stripe price (a
| STRIPE_PRICE_STANDARD/PREMIUM/PLATINUM env-ek üresek) - itt az
| 'amount_huf' az ELSŐDLEGES forrás, ebből jön létre a Product+Price. Az
| itt megadott alapértékek SZÁNDÉKOSAN megegyeznek az event_invites
| árszinteivel (nincs máshol rögzített üzleti döntés a match-csomagok
| áráról) - FUTTATÁS ELŐTT érdemes felülvizsgálni/módosítani, ha ezek nem
| a ténylegesen kívánt árak.
|
| A currency_options (EUR/USD) összege ALAPBÓL a mai árfolyammal (lásd
| 'exchange_rate_api_url') van kiszámolva a 'amount_huf'-ból - ha egy adott
| szinthez/pénznemhez ehelyett egy KÉZZEL rögzített ("kerek") árat
| szeretnél (pl. marketing/pszichológiai árazás miatt), add meg az
| 'amounts' kulcs alatt, a target_currencies-ben szereplő kóddal (nagy
| EUR/USD teljes, "nagy" pénznemegységben, NEM Stripe-fillérben/centben,
| ugyanúgy, mint az 'amount_huf') - amit ott NEM adsz meg, azt a parancs
| továbbra is a mai árfolyamból számolja.
|
*/

return [

    'ladders' => [
        'match' => [
            'plan_class' => SubscriptionPlan::class,
            'product_name_prefix' => 'Meccs-csomag',
            'env_prefix' => 'STRIPE_PRICE_',
            'tiers' => [
                // Példa fix (nem árfolyamból számolt) EUR/USD árra:
                // 'standard' => ['amount_huf' => 9990, 'amounts' => ['EUR' => 27.99, 'USD' => 29.99]],
                'standard' => ['amount_huf' => 9990, 'amounts' => []],
                'premium' => ['amount_huf' => 19990, 'amounts' => []],
                'platinum' => ['amount_huf' => 49990, 'amounts' => []],
            ],
        ],
        'event_invites' => [
            'plan_class' => EventInvitePlan::class,
            'product_name_prefix' => 'Esemény-meghívás',
            'env_prefix' => 'STRIPE_PRICE_EVENT_INVITE_',
            'tiers' => [
                'standard' => ['amount_huf' => 9990, 'amounts' => ['EUR' => 29.90, 'USD' => 34.90]],
                'premium' => ['amount_huf' => 19990, 'amounts' => ['EUR' => 59.90, 'USD' => 64.90]],
                'platinum' => ['amount_huf' => 49990, 'amounts' => ['EUR' => 139.90, 'USD' => 159.90]],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Céldevizák a Stripe Price currency_options mezőjéhez
    |--------------------------------------------------------------------------
    */
    'target_currencies' => ['EUR', 'USD'],

    /*
    |--------------------------------------------------------------------------
    | Árfolyam-forrás a currency_options összegeinek kiszámításához
    |--------------------------------------------------------------------------
    |
    | Frankfurter.app - ingyenes, API-kulcs nélküli szolgáltatás, az Európai
    | Központi Bank (ECB) hivatalos, munkanaponta frissülő "középárfolyamait"
    | szolgáltatja (ugyanolyan jellegű hivatalos referencia-árfolyam, mint
    | amit az MNB is publikál). Az MNB saját, régi SOAP webszolgáltatása
    | (www.mnb.hu/arfolyamok.asmx) egy WAF/bot-védelem mögött programozott
    | POST kérésre 404-et ad (böngészőből/GET-tel elérhető, de a tényleges
    | SOAP-hívás blokkolva van), ezért NEM azt használjuk.
    |
    */
    'exchange_rate_api_url' => env('EXCHANGE_RATE_API_URL', 'https://api.frankfurter.app/latest'),

];
