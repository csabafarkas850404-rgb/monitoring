@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Tranzakciók oldal a fizetési napló (minden Stripe-os fizetési esemény: egyszeri fizetés, előfizetés indítása, megújulás, csomagváltás, lemondás, visszatérítés, vitatás) időbeli alakulását mutatja grafikonon és összesítésben. Megmutatja, hány fizetés sikerült és hány nem, mennyi a sikeres forgalom pénznemenként, és milyen állapotokban vannak a tranzakciók; alul a legutóbbi tételek listája.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Ha látni szeretnéd, hogyan alakul a bevétel és a sikertelen fizetések aránya egy időszakban (pl. az elmúlt 24 órában vagy 30 napban).</li>
<li>Ha egy kampány, kiadás vagy Stripe-incidens után ellenőrizni akarod, hirtelen megnőtt-e a sikertelen fizetések száma.</li>
<li>Ha egy konkrét felhasználó fizetési előzményeit akarod gyorsan látni időrendben (az e-mail szűrővel).</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Add meg az időablakot: egy számot és egy egységet (perc, óra, nap, hét, hónap, év) - pl. 24 óra. Az ablak mindig "mostantól visszafelé" számolódik, legfeljebb 366 napra: hosszabb ablaknál az oldal levágja, és ezt egy kék tájékoztató jelzi.</li>
<li>Opcionálisan szűrj egy felhasználóra (pontos e-mail cím vagy azonosító) és/vagy egy pénznemre.</li>
<li>Nyomd meg a szűrés gombot: a vonaldiagram a sikeres, sikertelen és egyéb tranzakciók számát mutatja időszeletenként (kb. 40 szelet), az oszlopdiagram a sikeres forgalmat pénznemenként, a megoszlás pedig az állapotok arányát.</li>
<li>Az alsó lista a legutóbbi legfeljebb 200 tételt mutatja (dátum, felhasználó azonosító, típus, összeg, állapot).</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Az oldal <strong>csak olvas</strong>, nem módosít semmit.</li>
<li>Az adatforrás a <strong>belső fizetési napló</strong> (DynamoDB), nem maga a Stripe: ami a webhookból nem jutott be a naplóba, az itt nem látszik. A Stripe-pal való egyezéshez a Számla-egyeztetés és a Banki kiutalás-egyeztetés oldalak valók.</li>
<li>A forgalom a <strong>sikeres</strong> tételek összege pénznemenként, a legkisebb pénznemegységben összesítve (nem forintra átszámolva, a pénznemek nem keverednek).</li>
<li>Az összesítés a beolvasott teljes halmazra vonatkozik, a lista viszont csak 200 sorig megy - ilyenkor a lista fölött jelzés látszik, hogy csonkolt.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A pénzügyi/könyvelési felelőssel, ha a számok eltérnek a Stripe Dashboardon vagy a számlázóban látottaktól (a forrás más).</li>
<li>A fejlesztővel, ha szokatlan sikertelen-fizetés hullámot látsz.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route: <code>GET /admin/transactions</code> (<code>admin.transactions.index</code>); kontroller: <code>App\Http\Controllers\Admin\AdminTransactionController</code>; nézet: <code>resources/views/admin/transactions/index.blade.php</code>; kliens: <code>resources/js/admin-transactions.js</code> (Chart.js).</li>
<li>Middleware: <code>auth</code> + <code>admin.permission:billing</code> - Superadmin és BillingAdmin.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li>Egyetlen szerver-oldali render (nincs külön JSON végpont): <code>TransactionAnalyticsService::query($amount, $unit, $email, $currency)</code> - <code>amount</code> legalább 1, az egység a <code>UNITS</code> listából (egyébként <code>hour</code>). A <code>windowStart()</code> az ablakot <code>MAX_WINDOW_DAYS</code> (366) napra vágja (a szorzót előbb, a dátum-túlcsordulás ellen); a válasz <code>window_clamped</code> jelzője kapcsolja a tájékoztatót.</li>
<li><strong>Felhasználóra szűrve:</strong> <code>User::findByEmailOrId()</code> → egyetlen DynamoDB <code>Query</code> a <code>user_id</code> partícióra (olcsó), az időablak és a pénznem PHP-ban szűr. Ismeretlen felhasználónál "nem található" üzenet.</li>
<li><strong>Összes felhasználó:</strong> <code>scanAll()</code>: naptári naponként egy <code>Query</code> a <code>day_bucket-index</code> GSI-n (<code>DynamoDayBuckets::between()</code>), <code>created_at BETWEEN</code> és opcionális <code>currency</code> <code>FilterExpression</code>-nel, <code>DynamoDbPaginator</code>-ral. A költség az érintett napok számával arányos (a tábla méretétől független).</li>
<li><code>summarize()</code>: állapot-számlálók, a sikeres tételek összege pénznemenként, időszeletek (kb. <code>TARGET_BUCKETS</code> = 40), a lista legfeljebb <code>MAX_LISTED_ITEMS</code> = 200 tétel, legújabb elöl.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>DynamoDB <code>payments</code> tábla (<code>day_bucket-index</code> GSI), amit a <code>PaymentRecordService</code> és a <code>StripeWebhookController</code> ír. MySQL csak a felhasználó-kereséshez.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Services/TransactionAnalyticsService.php</code> (a <code>DailyDigestService</code> is használja), <code>app/Models/DynamoPaymentRecord.php</code>, <code>app/Support/DynamoDayBuckets.php</code>.</li>
<li>Teszt: <code>tests/Feature/TransactionAnalyticsServiceTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>Hosszú időablak (hónapok, legfeljebb egy év) <strong>sok DynamoDB-lekérdezést</strong> indít (egyet minden érintett napra) - lassú lehet és költséget jelent. Használj a szükségesnél nem hosszabb ablakot.</li>
<li>Az "összes felhasználó" nézet a <code>day_bucket</code> mezőre épül (a <code>PaymentRecordService</code> minden új rekordnál beírja): olyan rekord, amelyből ez a mező hiányzik, ebben a nézetben nem jelenik meg, a felhasználóra szűrt nézetben igen.</li>
<li>Az oldal számai a belső naplót tükrözik, nem a Stripe végleges állapotát - pénzügyi döntés előtt vesd össze a Stripe Dashboarddal.</li>
<li>A grafikonok Chart.js-t használnak, ezért a böngészőben JavaScript szükséges.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Elérhető DynamoDB (<code>payments</code> tábla és a <code>day_bucket-index</code> GSI létezik: <code>php artisan dynamodb:create-payments-table</code>).</li>
<li>Jogosultság: Superadmin vagy BillingAdmin szerepkör (+ MFA).</li>
</ul>
