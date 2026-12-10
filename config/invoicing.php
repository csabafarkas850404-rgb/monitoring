<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Aktív invoice provider
    |--------------------------------------------------------------------------
    |
    | Ez dönti el, melyik InvoiceProvider implementáció legyen bekötve az
    | InvoiceProvider interfészhez (lásd App\Providers\BillingServiceProvider).
    | Új provider hozzáadásakor csak ezt kell átírni (+ a saját szekcióját
    | lentebb kitölteni) - a domain/application kódot nem kell módosítani.
    |
    | Támogatott: "billingo", "null" (teszteléshez, lásd FakeInvoiceProvider)
    |
    */

    'provider' => env('INVOICE_PROVIDER', 'billingo'),

    /*
    |--------------------------------------------------------------------------
    | Számla alapadatok
    |--------------------------------------------------------------------------
    */

    'currency' => env('INVOICE_CURRENCY', 'HUF'),
    // A számla nyelve a vevő app-locale-ja (User::$locale), ha a Billingo
    // ismeri - ez csak a tartalék, pl. es/ar locale-nál (lásd
    // BillingoInvoiceProvider::resolveLanguage()). Angol, mert a külföldi
    // vevő azt nagyobb eséllyel érti, mint a magyart.
    'language' => env('INVOICE_LANGUAGE', 'en'),
    'due_days' => env('INVOICE_DUE_DAYS', 8),

    // A számlák (és a könyvelői napi/heti/havi összesítők, illetve azok
    // ütemezése) naptári napjait a Billingo és a NAV magyar helyi idő szerint
    // értelmezi, az app viszont UTC-ben fut. Szándékosan NEM env-ből jön:
    // ez jogi/számviteli tény, nem telepítési beállítás.
    'timezone' => 'Europe/Budapest',
    'default_vat_rate' => env('INVOICE_DEFAULT_VAT_RATE', '27%'),

    /*
    |--------------------------------------------------------------------------
    | Országonkénti ÁFA-kulcsok
    |--------------------------------------------------------------------------
    |
    | EU-s magánszemély vevőknek nyújtott elektronikus szolgáltatásnál (ide
    | tartozik ez az előfizetéses szolgáltatás is) a "helyszín szerinti"
    | ÁFA-szabály él: NEM a saját (HU) kulcsot kell felszámítani, hanem a
    | VEVŐ országáé (lásd EU VAT/OSS szabályozás) - ezt a táblát
    | App\Services\VatRateResolver használja a vevő BillingAccount::
    | billing_address->countryCode-ja alapján (lásd App\Jobs\
    | CreatePendingInvoiceJob::handle()).
    |
    | Sorrend a tényleges kulcs kiválasztásánál (lásd VatRateResolver):
    | 0. EU-n KÍVÜLI vevő (ország nincs az 'eu_member_states' listán): a
    |    magyar áfa tárgyi hatályán kívüli kód ('outside_eu_vat_code'), a
    |    Stripe által esetleg beszedett helyi adótól (US sales tax, AU GST,
    |    CA GST/HST) függetlenül - az nem magyar áfa,
    | 1. a Stripe automatic_tax által ténylegesen kiszámolt kulcs (ha be van
    |    kapcsolva, lásd 'services.stripe.automatic_tax_enabled' - ez a
    |    LEGPONTOSABB forrás, mert magát a Stripe Tax motort kérdezi le) -
    |    csak lezárt számításból (automatic_tax.status = complete), és nem
    |    0%: azt a Stripe nem szedte be (pl. hiányzó adó-regisztráció),
    | 2. ELTÉRŐ esetén ez a config-tábla, a vevő országa alapján,
    | 3. ha egyik sem elérhető (pl. a vevő országa nincs ebben a
    |    táblában), a fenti 'default_vat_rate'.
    |
    | FONTOS, KÉZI KARBANTARTÁST IGÉNYEL: ez egy statikus, ide feltöltött
    | referenciatábla, NEM szinkronizálódik automatikusan sehonnan (nincs rá
    | hivatalos, ingyenes, gépileg lekérdezhető EU API) - az itt szereplő
    | kulcsokat időnként (pl. évente) érdemes egyeztetni a hivatalos EU
    | ÁFA-kulcs listával, mert országonként változhatnak.
    |
    | A Billingo API Vat enumja KIZÁRÓLAG 0-27 közötti EGÉSZ százalékot
    | fogad el (lásd App\Http\Controllers\StripeWebhookController::
    | vatRatePercentage() docblockja) - egy ide felvett TÖRT kulcsú ország
    | (pl. Finnország 25,5%-a) emiatt csak kerekítve adható meg, ami nem
    | jogilag pontos érték - ilyen országnál egyenlőre inkább hagyd ki a
    | táblából (ilyenkor a 'default_vat_rate'-re esik vissza), amíg nincs
    | könyvelői döntés arról, hogyan kezelendő. Emiatt hiányzik most
    | Finnország (25,5% 2024-09-01 óta), lásd /admin/docs/todo.
    |
    | Utolsó egyeztetés: 2026-11-21 (SK 23%, EE 24%, RO 21% frissítve).
    |
    */
    'vat_rates' => [
        'AT' => '20%', // Ausztria
        'BE' => '21%', // Belgium
        'BG' => '20%', // Bulgária
        'HR' => '25%', // Horvátország
        'CY' => '19%', // Ciprus
        'CZ' => '21%', // Csehország
        'DK' => '25%', // Dánia
        'EE' => '24%', // Észtország
        'FR' => '20%', // Franciaország
        'DE' => '19%', // Németország
        'GR' => '24%', // Görögország
        'HU' => '27%', // Magyarország
        'IE' => '23%', // Írország
        'IT' => '22%', // Olaszország
        'LV' => '21%', // Lettország
        'LT' => '21%', // Litvánia
        'LU' => '17%', // Luxemburg
        'MT' => '18%', // Málta
        'NL' => '21%', // Hollandia
        'PL' => '23%', // Lengyelország
        'PT' => '23%', // Portugália
        'RO' => '21%', // Románia
        'SK' => '23%', // Szlovákia
        'SI' => '22%', // Szlovénia
        'ES' => '21%', // Spanyolország
        'SE' => '25%', // Svédország
    ],

    /*
    |--------------------------------------------------------------------------
    | EU-tagállamok és az EU-n kívüli vevők áfakódja
    |--------------------------------------------------------------------------
    |
    | Az EU-n kívüli (pl. US, CA, AU) magánszemély vevőnek nyújtott
    | elektronikus szolgáltatás teljesítési helye a vevő országa, így magyar
    | áfa nem terheli: a számlára az áfa tárgyi hatályán kívüli kód kerül
    | (Billingo Vat enum: 'ÁTHK'). A tagállam-lista külön áll a 'vat_rates'
    | táblától, mert abból egy tagállam szándékosan hiányozhat (pl. FI,
    | tört kulcs) - az ettől még EU-s vevő, nem kaphat 'ÁTHK'-t.
    |
    | A kód könyvelői megerősítést igényel (lásd /admin/docs/todo), ezért
    | env-ből felülírható.
    |
    */
    'eu_member_states' => [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE',
        'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
    ],
    'outside_eu_vat_code' => env('INVOICE_OUTSIDE_EU_VAT_CODE', 'ÁTHK'),

    /*
    | Fordított adózás (EU-s adóalany cég, VIES-sel megerősített közösségi adószámmal): a számlán
    | az ÁFA helyett ez a Billingo áfakód szerepel (Vat enum: 'EU' = EU-n belüli, nem belföldi teljesítési
    | helyű szolgáltatás). KÖNYVELŐI MEGERŐSÍTÉST IGÉNYEL, hogy ez a helyes kód a NAV-adatszolgáltatáshoz
    | (lásd /admin/docs/todo); eltérő kódot az INVOICE_REVERSE_CHARGE_VAT_CODE env állít.
    */
    // A VIES-sel megerősített közösségi adószámot ennyi naponként ellenőrzi újra a billing:reverify-vat.
    'vat_reverify_days' => (int) env('INVOICE_VAT_REVERIFY_DAYS', 30),

    'reverse_charge_vat_code' => env('INVOICE_REVERSE_CHARGE_VAT_CODE', 'EU'),

    /*
    |--------------------------------------------------------------------------
    | Egyeztetés (App\Console\Commands\ReconcileInvoicesCommand)
    |--------------------------------------------------------------------------
    |
    | Az automatikus javítás (InvoiceReconciliationService::autoFix()) csak
    | DISPATCH-eli az újrapróbáló jobokat (aszinkron queue) - a parancs ennyi
    | ideig, ennyi mp-enként újraellenőrizve vár, mielőtt eldönti, mi maradt
    | admin-figyelmet igénylő. Teszteknél 0-ra állítva a várakozás kimarad.
    |
    */

    'reconciliation' => [
        'settle_wait_seconds' => (int) env('INVOICE_RECONCILIATION_SETTLE_WAIT_SECONDS', 120),
        'settle_poll_interval_seconds' => (int) env('INVOICE_RECONCILIATION_SETTLE_POLL_INTERVAL_SECONDS', 15),
        // A számla nélküli fizetéseket és az összegeltéréseket ennyi napra
        // visszamenőleg keresi a napi egyeztetés (lásd InvoiceReconciliationService::reportWindowDays()).
        'report_window_days' => (int) env('INVOICE_RECONCILIATION_REPORT_WINDOW_DAYS', 30),
        // A Stripe-oldali egyeztetés (StripeLedgerReconciliationService) be van-e
        // kapcsolva - a napi parancs ilyenkor a Stripe utolsó N napjának
        // terheléseit és visszatérítéseit is összeveti a számlákkal.
        'stripe_check_enabled' => (bool) env('INVOICE_RECONCILIATION_STRIPE_CHECK_ENABLED', true),
        // Ennyi napra visszamenőleg olvassa a Stripe-ot (alapból: report_window_days).
        // A Stripe 100 elemet ad oldalanként, nagy forgalomnál ez határozza meg a futásidőt.
        'stripe_window_days' => (int) env('INVOICE_RECONCILIATION_STRIPE_WINDOW_DAYS', 0),
    ],

    /*
    |--------------------------------------------------------------------------
    | Billingo
    |--------------------------------------------------------------------------
    |
    | A block_id és bank_account_id a Billingo fiókodban előre beállított
    | "számlatömb" / bankszámla azonosítója (Billingo Dashboard > Beállítások) -
    | ezek NEM API-n keresztül, hívásonként megadható értékek, hanem
    | fiók-szintű, egyszer beállítandó konfiguráció.
    |
    */

    'billingo' => [
        'api_key' => env('BILLINGO_API_KEY'),
        'block_id' => env('BILLINGO_BLOCK_ID'),
        'bank_account_id' => env('BILLINGO_BANK_ACCOUNT_ID'),
        // HTTP timeout (mp): korábban nem volt, egy beragadt kérés a queue
        // worker job-timeoutjáig fogta a workert. A kiállítás újrapróbálása a
        // timeout után is biztonságos (lásd InvoiceService::createAtProvider()).
        'connect_timeout' => (float) env('BILLINGO_HTTP_CONNECT_TIMEOUT', 5),
        'timeout' => (float) env('BILLINGO_HTTP_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Később: Számlázz.hu (vagy más provider)
    |--------------------------------------------------------------------------
    |
    | 'szamlazz' => [
    |     'api_key' => env('SZAMLAZZ_API_KEY'),
    | ],
    |
    */

];
