<?php

use App\Enums\SubscriptionPlan;

/*
|--------------------------------------------------------------------------
| App\Console\Commands\SyncStripePlanCurrenciesCommand katalógusa
|--------------------------------------------------------------------------
|
| Csomag-létránként (App\Enums\SubscriptionPlan - "subscription") és
| szintenként (standard/premium/platinum) a Stripe termék NÉV-előtagja és az
| alap (HUF) havi ár - ez alapján hozza létre a "stripe:sync-plan-prices"
| parancs a HIÁNYZÓ Stripe Product+Price-okat, ill. ez alapján számolja ki a
| currency_options (lásd 'target_currencies') összegeket a MÁR LÉTEZŐ
| price-oknál is.
|
| FONTOS: ha a Stripe price ID-k (STRIPE_PRICE_STANDARD/PREMIUM/PLATINUM
| env-ek) üresek, az 'amount_huf' az ELSŐDLEGES forrás, ebből jön létre a
| Product+Price. Ha a price-ot a parancs megtalálja (env-ből vagy név-egyezés
| útján), a Stripe-on ténylegesen beállított unit_amount a hiteles, nem ez az
| érték. Az alapértékek helyőrzők - FUTTATÁS ELŐTT állítsd be a ténylegesen
| kívánt árakat.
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
        'subscription' => [
            'plan_class' => SubscriptionPlan::class,
            'product_name_prefix' => 'Csomag',
            'env_prefix' => 'STRIPE_PRICE_',
            'tiers' => [
                // Példa fix (nem árfolyamból számolt) EUR/USD árra:
                // 'standard' => ['amount_huf' => 9990, 'amounts' => ['EUR' => 27.99, 'USD' => 29.99]],
                'standard' => ['amount_huf' => 3990, 'amounts' => []],
                'premium' => ['amount_huf' => 12900, 'amounts' => []],
                'platinum' => ['amount_huf' => 29990, 'amounts' => []],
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
