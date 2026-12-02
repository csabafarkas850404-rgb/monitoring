@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Stripe fizetés teszt egy <strong>fejlesztői és tesztelői eszköz</strong>, amellyel a fizetési folyamat kulcspontjai kipróbálhatók valódi pénzmozgás és Stripe-oldali beavatkozás nélkül:</p>
<ul>
<li><strong>Átirányítás szimulálása</strong>: a fizetés utáni "sikeres" és "megszakított" oldalak működése (mint amikor a vásárló a Stripe Checkoutból visszatér).</li>
<li><strong>Webhook szimulálása</strong>: egy tetszőleges Stripe-esemény (sikeres/lejárt fizetés, megújítás, sikertelen fizetés, lemondás, sikeres kártyás terhelés kártya-ujjlenyomattal, visszatérítés, vitatás) elküldése az alkalmazás webhook-végpontjának, a valódi aláírás-ellenőrzéssel együtt.</li>
</ul>
<p><strong>Éles környezetben nem érhető el</strong> (404), és a menüből is eltűnik.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Új környezet átvételekor ("Első lépések"): a fizetés-feldolgozás végigpróbálása (webhook → fizetési napló → számla-kérés).</li>
<li>Webhook-kezelés fejlesztésekor vagy hibakeresésekor, ha nincs Stripe CLI vagy webhook-továbbító.</li>
<li>Ha egy megszakított/lejárt fizetés utáni viselkedést kell reprodukálni.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li><strong>Saját átirányítás:</strong> hozz létre egy "függő" tesztfizetést a saját fiókodhoz, majd a megjelenő hivatkozásokkal próbáld ki a sikeres vagy megszakított visszatérést.</li>
<li><strong>Felhasználóhoz:</strong> keress rá egy felhasználóra (e-mail vagy azonosító), hozz létre neki függő fizetési rekordot (egyszeri vagy előfizetés).</li>
<li><strong>Webhook:</strong> válaszd ki az esemény típusát, add meg a szükséges azonosítókat (felhasználó, fizetési rekord, Stripe-ügyfél / előfizetés / fizetés / terhelés / vitatás azonosítója), összeget, pénznemet; eseménytípustól függően számlázási okot vagy a vitatás kimenetelét. Küldés után az eredmény (HTTP-státusz, válasz) megjelenik.</li>
<li>Ellenőrizd a hatást a Tranzakciók, a Külső API napló és a Számla-egyeztetés oldalakon.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>A szimulált webhook a <strong>valódi feldolgozást futtatja</strong> (nem külön tesztkódot): fizetési napló-bejegyzés frissül, e-mail értesítés mehet a felhasználónak (pl. sikertelen fizetésnél), előfizetés lemondás-feldolgozás, visszatérítés/vitatás naplózása.</li>
<li>Sikeres fizetés-eseménynél (<code>checkout.session.completed</code>, megfelelő felhasználóval és rekorddal) a rendszer <strong>számla-kérést is indít</strong> (a háttérben, a konfigurált számlázó szolgáltatón keresztül).</li>
<li>A vitatás- és visszatérítés-események a <strong>valódi Stripe API-t</strong> is hívhatják (a terhelés lekérdezése), kitalált azonosítóra ez hibát adhat - ez a naplóban jelenik meg.</li>
<li>A hívás az alkalmazáson belül fut (nem hálózaton át), cookie nélkül, mintha a Stripe hívta volna; az admin munkamenete nem érintett.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A pénzügyi felelőssel, mielőtt számlázó szolgáltatóval (Billingo) összekötött környezetben szimulálsz; a fejlesztővel az eredmények értelmezésekor.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>GET /admin/test/stripe-payment</code> (<code>.index</code>), <code>POST .../own-pending</code> (<code>.own-pending</code>), <code>POST .../user-pending</code> (<code>.user-pending</code>), <code>POST .../webhook</code> (<code>.webhook</code>); kontroller: <code>AdminTestStripePaymentController</code>. Middleware: <code>non-production</code> (<code>EnsureNotProduction</code>, az <code>auth</code> előtt, így productionben vendégnek is 404) + <code>auth</code> + <code>admin</code> (csak Superadmin). Korábban a konstruktorban volt <code>abort_if()</code>, amitől productionben a <code>php artisan route:list</code> is elszállt.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><strong>Függő rekord:</strong> <code>PaymentRecordService::createPending(userId, típus)</code> (egyszeri vagy előfizetés) - DynamoDB <code>payments</code> tábla; a saját rekord azonosítója a session-ben (<code>admin_test_stripe.own_pending_record_id</code>) marad. A felhasználó-keresés a függő rekordjait listázza (<code>User::findByEmailOrId</code>).</li>
<li><strong>Webhook:</strong> a <code>buildEventPayload()</code> az eseménytípus szerinti <code>data.object</code> alakot építi (<code>checkout.session.completed|expired</code>, <code>invoice.payment_succeeded|failed</code>, <code>customer.subscription.deleted</code>, <code>charge.succeeded</code> (az opcionális <code>card_fingerprint</code> mezővel: üresen véletlen <code>fp_test_…</code>), <code>charge.refunded</code>, <code>charge.dispute.created|closed</code>); az azonosítók, ha üresek, <code>*_test_…</code> véletlen értéket kapnak. Az aláírás Stripe-séma szerinti (<code>t=…,v1=HMAC-SHA256</code> a <code>cashier.webhook.secret</code> kulccsal).</li>
<li><code>dispatchWebhookRequest()</code>: a valódi <code>/stripe/webhook</code> route-ot futtatja a teljes HTTP kerneltel (<code>Kernel::handle</code> + <code>terminate</code>), így a middleware-ek és az aláírás-ellenőrzés (Cashier <code>VerifyWebhookSignature</code>) is lefutnak; a végén az eredeti admin kérést visszaállítja a konténerbe.</li>
<li>A feldolgozás: <code>StripeWebhookController</code> (<code>handleCheckoutSessionCompleted</code> → fizetési rekord <code>succeeded</code> + <code>CreatePendingInvoiceJob</code>; <code>handleInvoicePaymentFailed</code> → <code>PaymentFailedNotification</code>; <code>handleChargeDispute</code> → <code>Cashier::stripe()->charges->retrieve()</code>).</li>
<li>Az eredmény (HTTP-státusz + a válasz első 300 karaktere) flash üzenetként jelenik meg.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>DynamoDB <code>payments</code>; MySQL (felhasználók, számlák); queue (számla-kérés); mail; opcionálisan valódi Stripe API-hívás (teszt-kulccsal) a vitatás/visszatérítés-ágakban.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Http/Controllers/Admin/AdminTestStripePaymentController.php</code>, <code>app/Http/Controllers/StripeWebhookController.php</code>, <code>app/Services/PaymentRecordService.php</code>, <code>resources/views/admin/test/stripe-payment.blade.php</code>; teszt: <code>tests/Feature/AdminTestStripePaymentControllerTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li><strong>Soha ne kapcsold be élesen.</strong> A védelem az <code>APP_ENV</code> értékén múlik; olyan környezetben, amely valódi felhasználói adatot tartalmaz, a szimuláció <strong>valós mellékhatásokat</strong> okoz (e-mail a felhasználónak, fizetési napló, előfizetés lemondása, számla-kérés).</li>
<li><strong>Billingo-hoz kötött környezetben valódi számla keletkezhet.</strong> Ha a számlázó szolgáltató élő kulccsal van beállítva, egy szimulált sikeres fizetés valódi, adóügyi számlát állíthat ki. A tesztkörnyezetben a számlázó legyen a teszt-szolgáltatóra állítva (<code>INVOICE_PROVIDER=null</code>, <code>FakeInvoiceProvider</code>).</li>
<li>A <code>customer.subscription.deleted</code>, <code>invoice.payment_failed</code> stb. események bármely felhasználóra kiválthatják a valós hatásokat, ha ismered a Stripe-ügyfélazonosítóját - csak teszt-felhasználókkal használd.</li>
<li>A webhook titkának (<code>STRIPE_WEBHOOK_SECRET</code>) be kell lennie állítva, különben az aláírás-ellenőrzés elutasítja a szimulált kérést. Az eszköz nem kerüli meg a titkot, ezért éles titkot ne tegyél teszt-környezetbe.</li>
<li>A szimuláció nem teszteli a Stripe Checkout oldalát, a kártya-hitelesítést (3DS), a Stripe-tól való tényleges kézbesítést és újrapróbálkozást - ezekhez Stripe teszt-módú fizetés vagy Stripe CLI kell.</li>
<li>A kitalált azonosítókkal küldött vitatás/visszatérítés események a valódi Stripe-ban nem létező objektumokat keresnek; hibák a naplóban jelennek meg.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Nem éles környezet (<code>APP_ENV</code> ≠ <code>production</code>), Superadmin szerepkör (+ MFA), beállított <code>STRIPE_WEBHOOK_SECRET</code>, elérhető DynamoDB <code>payments</code> tábla, és (a számla-kérés teszteléséhez) futó queue worker.</li>
</ul>
