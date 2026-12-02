<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Ország -> megjelenítendő pénznem a /payment (csomagválasztó) oldalon
    |--------------------------------------------------------------------------
    |
    | App\Services\LocalizedPriceService::currencyForCountry() ebből olvassa
    | ki, milyen pénznemben mutassa a csomagok árát - a kulcs a
    | X-Country-Code fejléc értéke (lásd App\Services\LegalComplianceService::
    | getRequestCountry(), ugyanaz a mechanizmus, amit a legal-compliance
    | csomag is használ az ország-alapú jogi dokumentum-választáshoz).
    |
    | EGYSZERŰSÍTÉS: MINDEN EU-tagállamot EUR-ra képezünk le, még a nem
    | eurozóna-tagokat is (pl. PL, SE, CZ, DK, RO, BG) - a cél most az
    | EU/US/AU 3 fő pénznem (EUR/USD/AUD) lefedése, nem mind a 27
    | tagállam saját valutája. Ha egy adott ország saját pénznemét is
    | támogatni kell, ide egy sort kell hozzáadni - DE a Stripe Price(ok)on
    | is fel kell venni a hozzá tartozó currency_option-t (Stripe Dashboard
    | > Products > az adott Price > "Add another currency"), különben
    | LocalizedPriceService::localizedPrice() a Price alap pénznemére esik
    | vissza.
    |
    | A HU (a saját, HUF-os hazai piac) SZÁNDÉKOSAN nem EUR - ez az
    | egyetlen ország, ami nem a "külföldi" logikát követi.
    |
    */
    'currency_by_country' => [
        'AT' => 'EUR', 'BE' => 'EUR', 'BG' => 'EUR', 'HR' => 'EUR', 'CY' => 'EUR',
        'CZ' => 'EUR', 'DK' => 'EUR', 'EE' => 'EUR', 'FI' => 'EUR', 'FR' => 'EUR',
        'DE' => 'EUR', 'GR' => 'EUR', 'IE' => 'EUR', 'IT' => 'EUR', 'LV' => 'EUR',
        'LT' => 'EUR', 'LU' => 'EUR', 'MT' => 'EUR', 'NL' => 'EUR', 'PL' => 'EUR',
        'PT' => 'EUR', 'RO' => 'EUR', 'SK' => 'EUR', 'SI' => 'EUR', 'ES' => 'EUR',
        'SE' => 'EUR',

        'HU' => 'HUF',
        'US' => 'USD',
        'AU' => 'AUD',
    ],

    /*
    |--------------------------------------------------------------------------
    | Pénznem -> ICU locale a szám/pénznem-formázáshoz
    |--------------------------------------------------------------------------
    |
    | Laravel\Cashier\Cashier::formatAmount()-nek kell (NumberFormatter) - ha
    | egy pénznemhez itt nincs bejegyzés, a cashier.currency_locale
    | alapértelmezésre esik vissza.
    */
    'locale_by_currency' => [
        'HUF' => 'hu_HU',
        'EUR' => 'de_DE',
        'USD' => 'en_US',
        'AUD' => 'en_AU',
    ],

    /*
    |--------------------------------------------------------------------------
    | "Nulla tizedesjegyben MEGJELENÍTENDŐ" pénznemek
    |--------------------------------------------------------------------------
    |
    | FONTOS, korábban tévesen dokumentált pont: a Stripe API a HUF-ot IS a
    | szokásos 2-tizedesjegyű (100-as szorzós) pénznemként kezeli - a
    | Price.unit_amount/Payout.amount/BalanceTransaction.amount HUF-nál is
    | fillérben (unit_amount = forint * 100) érkezik, NEM egész forintban.
    | Ez élesben ellenőrizve lett (egy 9990 Ft-os Price API-ból lekérdezve
    | unit_amount=999000-et adott vissza) - a HUF NINCS a Stripe hivatalos
    | zero-decimal pénznem-listáján.
    |
    | Ez a lista tehát NEM azt jelenti, hogy az itt felsorolt pénznemeknél a
    | Stripe-tól kapott összeg már eleve egész egységben van - App\Services\
    | LocalizedPriceService::formatAmount() ILYENKOR IS eloszt 100-zal,
    | csak utána a végeredményt tizedesjegy nélkül, ezres tagolással jeleníti
    | meg (mert a hétköznapi HUF-használatban nincs forgalomban fillér-érme).
    | Ha ez a lista valaha bővül, minden benne szereplő pénznemnél
    | ellenőrizd a moneyphp/money ISO adatait (vendor/moneyphp/money/
    | resources/currency.php "minorUnit" mezője) - ha az nem 2, a
    | formatAmount()-beli "/ 100" osztás ahhoz igazítandó.
    */
    'zero_decimal_currencies' => [
        'HUF',
    ],

];
