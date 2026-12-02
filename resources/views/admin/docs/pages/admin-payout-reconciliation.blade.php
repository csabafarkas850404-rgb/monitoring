<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Banki kiutalás-egyeztetés azt a kérdést válaszolja meg, ami a banki kivonat olvasásakor felmerül: <em>"Miből áll ez az egy jóváírás?"</em> A Stripe a fizetéseket nem egyenként, hanem köteg (payout) formájában utalja a bankszámlára, a kivonaton pedig ez egyetlen sorként látszik. Az oldal feloldja ezt a kötegét az egyes fizetésekre, visszatérítésekre és Stripe-díjakra, és megmutatja, hogy a fizetésekhez/visszatérítésekhez van-e helyi számla.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>A havi (vagy heti) banki egyeztetéskor, amikor egy Stripe-jóváírást kell beazonosítani a könyvelésben.</li>
<li>Ha a bankba érkező összeg nem az, amit vártál - a "nettó összeg egyezik a kiutalással" ellenőrzés mutatja, hogy a tételek összege kiadja-e a kiutalt összeget.</li>
<li>Ha egy sikeres fizetéshez nem találsz számlát, és ki akarod deríteni, melyik kiutalásban szerepelt a pénz.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Nyisd meg az oldalt: a legutóbbi 25 kiutalás listája jelenik meg (összeg, állapot, létrehozás és érkezés dátuma). Régebbiekhez lapozz a "következő" gombbal.</li>
<li>Kattints a vizsgálandó kiutalásra: a részletes nézet megmutatja az összes tételt (dátum, típus, leírás, bruttó, díj, nettó, payment intent, helyi számla).</li>
<li>Nézd meg a két összesítő jelzést: <strong>(1)</strong> a nettó tételek összege megegyezik-e a kiutalás összegével; <strong>(2)</strong> hány fizetés/visszatérítés tartozik, amelyhez nincs helyi számla.</li>
<li>A hiányzó számla tételeket a Számla-egyeztetés oldalon és a Tranzakciók oldalon tudod tovább vizsgálni (payment intent azonosító alapján).</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Az oldal <strong>csak olvas</strong>: a Stripe-ból kérdez le, nem módosít sem a Stripe-ban, sem az adatbázisban.</li>
<li>Az adatok <strong>közvetlenül a Stripe-ból</strong> jönnek (nem a belső naplóból), tehát a Stripe aktuális állapotát tükrözik.</li>
<li>A tételek típusai nem mind kapcsolhatók számlához: Stripe-díjak, korrekciók, vitatási díjak nem fizetéshez tartoznak, ezért "nincs payment intent" jelzést kapnak, és nem számítanak hiányzó számlának.</li>
<li>A kiutalás nettó összege a tételek nettójának összege (bruttó mínusz díjak); ez a banki kivonaton látott összeg.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A könyvelővel: a banki kivonat soraihoz ezen az oldalon találod a részletezést, a hiányzó számlákat velük együtt kell rendezni.</li>
<li>A Stripe-fiók felelősével, ha a nettó összeg nem egyezik a kiutalással (pl. kézi korrekció, tartalék visszatartás).</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Routes: <code>GET /admin/payout-reconciliation</code> (<code>admin.payout-reconciliation.index</code>) és <code>GET /admin/payout-reconciliation/{payoutId}</code> (<code>admin.payout-reconciliation.show</code>); kontroller: <code>App\Http\Controllers\Admin\AdminPayoutReconciliationController</code>. Middleware: <code>auth</code> + <code>admin.permission:billing</code> (Superadmin, BillingAdmin).</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><strong>Lista:</strong> <code>PayoutReconciliationService::listPayouts($startingAfter, 25)</code> → <code>Cashier::stripe()->payouts->all(['limit' => 25, 'starting_after' => ...])</code>; a lapozás a Stripe kurzorával (<code>starting_after</code> query paraméter) működik, a <code>has_more</code> dönti el, hogy van-e következő oldal.</li>
<li><strong>Részletek:</strong> <code>reconcilePayout($payoutId)</code>: <code>payouts->retrieve()</code> + <code>balanceTransactions->all(['payout' => ..., 'limit' => 100, 'expand' => ['data.source']])</code> automatikus lapozással, legfeljebb <code>MAX_TRANSACTIONS_PER_PAYOUT</code> = 1000 tételig (védelem a rendkívül nagy kiutalások ellen).</li>
<li><code>buildReport()</code> (tiszta függvény, Stripe nélkül tesztelhető): minden tételhez kinyeri a payment intent azonosítót (a <code>source</code> <code>Charge</code> vagy <code>Refund</code> objektumából), majd <strong>egyetlen</strong> MySQL <code>whereIn</code> lekérdezéssel megkeresi a hozzájuk tartozó <code>invoices.stripe_payment_intent_id</code> sorokat. Eredmény: sorok, összegek (bruttó/díj/nettó), <code>unmatched_count</code> (payment intent van, számla nincs) és <code>net_matches_payout</code> (<code>totals.net === payout.amount</code>, a legkisebb pénznemegységben).</li>
<li>Hibakezelés: <code>StripeExceptionInterface</code> elkapva és <code>report()</code>-olva; a lista hibaüzenetet jelenít meg, a részletek visszairányítanak a listára hibaüzenettel (ismeretlen payout azonosítónál is).</li>
<li><strong>Csendes kikapcsolás:</strong> ha a <code>STRIPE_SECRET</code> (<code>cashier.secret</code>) üres, a lista nem hív Stripe-ot, hanem "Stripe nincs beállítva" jelzést mutat.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>Stripe API (<code>payouts</code>, <code>balanceTransactions</code>); MySQL <code>invoices</code>. DynamoDB-t és Redis-t nem érint.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Services/PayoutReconciliationService.php</code>, <code>resources/views/admin/payout-reconciliation/{index,show}.blade.php</code>.</li>
<li>Teszt: <code>tests/Feature/Billing/PayoutReconciliationServiceTest.php</code> (a <code>buildReport()</code> kézzel összeállított balance transaction-ökkel).</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>Minden oldalbetöltés <strong>élő Stripe API-hívás</strong> (a részletes nézet akár több tucat hívás nagy kiutalásnál) - ne frissítgesd feleslegesen; Stripe-hiba esetén az oldal hibaüzenetet ad.</li>
<li>Ha a tételek száma eléri az 1000-et, a lista <strong>csonkolt</strong>, így a nettó összeg nem fog egyezni a kiutalással - ilyenkor a Stripe Dashboardon kell tovább vizsgálni.</li>
<li>A "hiányzó számla" jelzés csak fizetésekre és visszatérítésekre vonatkozik; a helyi számla payment intent alapján keresődik, ezért régi, más módon rögzített számlák hiányt mutathatnak.</li>
<li>Az összegek a kiutalás pénznemében jelennek meg; a Stripe díjai levonódnak (nettó ≠ bruttó), ezt ne tévesszük hiánynak.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Beállított <code>STRIPE_SECRET</code> (éles kulcs az éles kiutalásokhoz; teszt kulccsal csak a teszt-kiutalások látszanak).</li>
<li>Jogosultság: Superadmin vagy BillingAdmin szerepkör (+ MFA).</li>
</ul>
