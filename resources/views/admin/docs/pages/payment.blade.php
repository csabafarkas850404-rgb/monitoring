@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb', 'databases', 's3']])
<p>Ez a dokumentum a fizetési modul (egyszeri fizetés + előfizetés) működését, teszt
környezetben történő kipróbálását, illetve az élesítéshez szükséges teendőket
foglalja össze.</p>
<h2>1. Hogyan működik</h2>
<h3>1.1 Architektúra dióhéjban</h3>
<p>Két adattár van érintve, tudatosan elválasztva:</p>
<ul>
<li><strong>MySQL (Laravel Cashier saját táblái)</strong> - a <code>users</code> tábla stripe-oszlopai
(<code>stripe_id</code>, <code>pm_type</code>, <code>pm_last_four</code>, <code>trial_ends_at</code>) és a <code>subscriptions</code> /
<code>subscription_items</code> táblák. Ezt <strong>Cashier tartja karban automatikusan</strong>, ez az
"igazság forrása" arról, hogy egy usernek épp aktív-e az előfizetése. Ide nem
nyúlunk kézzel.</li>
<li><strong>DynamoDB (<code>payments</code> tábla)</strong> - alkalmazás-szintű fizetési napló/előzmény.
Minden fizetési eseményről (egyszeri fizetés, előfizetés-indítás,
-megújítás, -lemondás, sikertelen fizetés) készül egy bejegyzés, <code>user_id</code>
alapján lekérdezhetően. Ez NEM helyettesíti Cashier SQL-es állapotát, hanem
kiegészíti - erre épülhet pl. egy "fizetési előzmények" felület a usernek.</li>
</ul>
<h3>1.2 Fájltérkép</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Fájl</th>
<th>Szerep</th>
</tr>
</thead>
<tbody>
<tr>
<td><code class="doc-ref" title="app/Http/Controllers/PaymentController.php">app/Http/Controllers/PaymentController.php</code></td>
<td>Dummy választó oldal + checkout indítása (egyszeri / előfizetés), ill. meglévő előfizetés csomagváltása</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Http/Controllers/SubscriptionController.php">app/Http/Controllers/SubscriptionController.php</code></td>
<td>"Már fut az előfizetésem" self-service felület: állapot-oldal, lemondás, önkéntes (időarányos) visszatérítés kérése, Stripe Billing Portal-ra irányítás</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Services/VoluntaryRefundService.php">app/Services/VoluntaryRefundService.php</code></td>
<td>Az önkéntes visszatérítés: időarányos összeg (DefaultRefundPolicy), Stripe-visszautalás, helyesbítő számla, az előfizetés azonnali lezárása, napló és <code>refunds</code> sor. Az eredményt <code>VoluntaryRefundOutcome</code>-ként adja vissza, a controller csak az üzenetet választja ki</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Http/Controllers/StripeWebhookController.php">app/Http/Controllers/StripeWebhookController.php</code></td>
<td>Cashier <code>WebhookController</code> kiterjesztése, saját eseménykezelőkkel</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Enums/SubscriptionPlan.php">app/Enums/SubscriptionPlan.php</code></td>
<td>Csomagok (Free/Standard/Premium/Platinum), Stripe price ID + havi lájk-keret (<code>monthlyLikeLimit()</code>: a Felfedezés lájkjai és az elfogadott QR-meghívók; a matchek száma nincs korlátozva) + sorrend (upgrade/downgrade eldöntéséhez)</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Enums/EventInvitePlan.php">app/Enums/EventInvitePlan.php</code></td>
<td>Az esemény-meghívás keret (QR-kódos meghívás) saját, a match-csomagoktól FÜGGETLEN csomag-létrája - saját Stripe price ID-k és saját Cashier subscription type (<code>event_invites</code>), lásd 1.4d</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Contracts/PurchasablePlan.php">app/Contracts/PurchasablePlan.php</code></td>
<td>A két csomag-enum közös szerződése - a <code>PaymentController::checkoutPlan()</code> generikus checkout-útja ezen dolgozik</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Services/LocalizedPriceService.php">app/Services/LocalizedPriceService.php</code></td>
<td>A user pénznemében (HUF/EUR/USD/AUD) mutatott ár, a Stripe Price <code>currency_options</code>-ből (lásd 2.3 és <code>config/pricing.php</code>)</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Models/DynamoPaymentRecord.php">app/Models/DynamoPaymentRecord.php</code></td>
<td>DynamoDB modell (<code>payments</code> tábla)</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Services/PaymentRecordService.php">app/Services/PaymentRecordService.php</code></td>
<td><code>payments</code> tábla írása/olvasása</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Console/Commands/DynamoDbCreatePaymentsTable.php">app/Console/Commands/DynamoDbCreatePaymentsTable.php</code></td>
<td><code>payments</code> DynamoDB tábla létrehozása (<code>php artisan dynamodb:create-payments-table</code>)</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Jobs/CreateInvoiceJob.php">app/Jobs/CreateInvoiceJob.php</code>, <code class="doc-ref" title="app/Jobs/CancelInvoiceJob.php">CancelInvoiceJob.php</code></td>
<td>Számla kiállítása/sztornózása a providernél (Billingo)</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Jobs/ArchiveInvoicePdfJob.php">app/Jobs/ArchiveInvoicePdfJob.php</code></td>
<td>A kiállított számla PDF-jének letöltése és saját S3 archívumba mentése (lásd 3. pont)</td>
</tr>
<tr>
<td><code class="doc-ref" title="resources/views/payment/choose.blade.php">resources/views/payment/choose.blade.php</code></td>
<td>Választó oldal ("Egyszeri fizetés" / csomagok kiválasztása és checkout indítása)</td>
</tr>
<tr>
<td><code class="doc-ref" title="resources/views/payment/success.blade.php">resources/views/payment/success.blade.php</code></td>
<td>Sikeres fizetés utáni landing oldal</td>
</tr>
<tr>
<td><code class="doc-ref" title="resources/views/payment/history.blade.php">resources/views/payment/history.blade.php</code></td>
<td>A bejelentkezett user fizetési előzményei (DynamoDB <code>payments</code> alapján)</td>
</tr>
<tr>
<td><code class="doc-ref" title="resources/views/subscription/index.blade.php">resources/views/subscription/index.blade.php</code></td>
<td>Meglévő előfizetés self-service felülete (állapot, lemondás, visszatérítés, Billing Portal gomb) - lásd 1.3/1.4b</td>
</tr>
<tr>
<td><code class="doc-ref" title="config/cashier.php">config/cashier.php</code></td>
<td>Cashier config (kulcsok, webhook, pénznem)</td>
</tr>
<tr>
<td><code class="doc-ref" title="config/services.php">config/services.php</code></td>
<td><code>services.stripe.subscription_price_id</code> (régi, egy-csomagos), <code>services.stripe.plans.{standard,premium,platinum}</code></td>
</tr>
</tbody>
</table></div>
<h3>1.3 Route-ok</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Metódus</th>
<th>URI</th>
<th>Név</th>
<th>Leírás</th>
</tr>
</thead>
<tbody>
<tr>
<td>GET</td>
<td><code>/payment</code></td>
<td><code>payment.choose</code></td>
<td>Választó oldal (egyszeri fizetés, csomagok, lemondás, visszatérítés)</td>
</tr>
<tr>
<td>POST</td>
<td><code>/payment/one-time</code></td>
<td><code>payment.checkout.one-time</code></td>
<td>Stripe Checkout Session indítása (egyszeri fizetés)</td>
</tr>
<tr>
<td>POST</td>
<td><code>/payment/subscription</code></td>
<td><code>payment.checkout.subscription</code></td>
<td><code>plan</code> paraméterrel: új előfizetés Checkout Session-je, VAGY - ha már van aktív előfizetés - a meglévő swapAndInvoice()-olása az új csomagra</td>
</tr>
<tr>
<td>POST</td>
<td><code>/payment/event-invite-subscription</code></td>
<td><code>payment.checkout.event-invite-subscription</code></td>
<td>Ugyanez az esemény-meghívás csomagokra (<code>EventInvitePlan</code>, lásd 1.4d); <code>EVENT_INVITES_ENABLED=false</code> (alapérték) mellett 404</td>
</tr>
<tr>
<td>GET</td>
<td><code>/payment/success</code></td>
<td><code>payment.success</code></td>
<td>Sikeres visszairányítás</td>
</tr>
<tr>
<td>GET</td>
<td><code>/payment/status</code></td>
<td><code>payment.status</code></td>
<td>JSON: a "pending" rekord aktuális állapota (a success oldal pollingjához, mert a webhook aszinkron dolgozza fel a checkoutot)</td>
</tr>
<tr>
<td>GET</td>
<td><code>/payment/cancel</code></td>
<td><code>payment.cancel</code></td>
<td>Megszakított fizetés</td>
</tr>
<tr>
<td>GET</td>
<td><code>/payment/history</code></td>
<td><code>payment.history</code></td>
<td>A bejelentkezett user fizetési előzményei</td>
</tr>
<tr>
<td>GET</td>
<td><code>/payment/history/{paymentRecordId}</code></td>
<td><code>payment.history.show</code></td>
<td>Egy előzmény-sor részletei (ugyanaz a nézet, mint a success oldal; más user rekordjára 404)</td>
</tr>
<tr>
<td>GET</td>
<td><code>/subscription</code></td>
<td><code>subscription.index</code></td>
<td>Meglévő előfizetés self-service állapot-oldala (lemondás/visszatérítés/Billing Portal gombokkal)</td>
</tr>
<tr>
<td>POST</td>
<td><code>/subscription/cancel</code></td>
<td><code>subscription.cancel</code></td>
<td>Meglévő előfizetés lemondása (a jelenlegi időszak végéig aktív marad)</td>
</tr>
<tr>
<td>POST</td>
<td><code>/subscription/refund</code></td>
<td><code>subscription.refund</code></td>
<td>Önkéntes, időarányos visszatérítés kérése + az előfizetés azonnali lezárása</td>
</tr>
<tr>
<td>GET</td>
<td><code>/subscription/portal</code></td>
<td><code>subscription.portal</code></td>
<td>Átirányítás a Stripe-hosztolt Billing Portal-ra (fizetési mód csere, Stripe-oldali számlák) - lásd 1.4b</td>
</tr>
<tr>
<td>POST</td>
<td><code>/stripe/webhook</code></td>
<td><code>cashier.webhook</code></td>
<td>Stripe webhook végpont (CSRF-mentes)</td>
</tr>
<tr>
<td>GET</td>
<td><code>/stripe/payment/{id}</code></td>
<td><code>cashier.payment</code></td>
<td>Cashier saját fizetés-megerősítő oldala (3D Secure stb.)</td>
</tr>
</tbody>
</table></div>
<p>Mind a <code>/payment/*</code>, mind a <code>/subscription/*</code> route <code>auth</code> middleware mögött van.
A Stripe-hívást indító végpontok <code>throttle.light:10,1</code> limitet kapnak (a három checkout
közös <code>payment-checkout</code>, a lemondás/visszatérítés/portál közös
<code>subscription-stripe</code> előtaggal). Az egyszeri fizetés végpontja
(<code>POST /payment/one-time</code>) a <code>STRIPE_ONE_TIME_PAYMENT_ENABLED</code> kapcsoló mögött
van: amíg ki van kapcsolva (alapból), a <code>/payment</code> oldalon nem jelenik meg és
404-et ad (lásd 3. pont).</p>
<h3>1.4 Folyamat lépésről lépésre</h3>
<p><strong>Egyszeri fizetés:</strong></p>
<ol>
<li>User a <code>/payment</code> oldalon "Egyszeri fizetés"-t választ.</li>
<li><code>PaymentController::checkoutOneTime()</code> létrehoz egy <strong>"pending"</strong> <code>DynamoPaymentRecord</code>-ot
DynamoDB-ben (<code>PaymentRecordService::createPending()</code>), majd Stripe Checkout
Session-t nyit <code>$user-&gt;checkoutCharge()</code>-dzsal (ad-hoc <code>price_data</code>, nem kell
előre létrehozott Stripe Price). A session <code>metadata</code>-jában elküldi a
DynamoDB rekord <code>id</code>-ját és a <code>user_id</code>-t.</li>
<li>User átirányításra kerül a Stripe-hosted Checkout oldalra, ott fizet.</li>
<li>Sikeres fizetés után Stripe elküldi a <strong><code>checkout.session.completed</code></strong>
webhookot → <code>StripeWebhookController::handleCheckoutSessionCompleted()</code> a
metadata alapján (plusz DB-lekérdezés nélkül) megtalálja a "pending" rekordot,
és <code>succeeded</code>-re állítja, kitöltve a Stripe azonosítókat, összeget, pénznemet.
<strong>Késleltetett fizetési módnál</strong> (pl. SEPA-terhelés, átutalás: a Checkout a Stripe Dashboardon bekapcsolt
módokat kínálja, a kód nem rögzíti őket) a session lezárul, de a pénz még nem érkezett meg
(<code>payment_status=unpaid</code>): ilyenkor a rekord <code>pending</code> marad, és számla sem megy. A kimenetelt a
<code>checkout.session.async_payment_succeeded</code> (ugyanaz, mint a fizetett lezárás: <code>succeeded</code>,
azonnali teljesítés visszaigazolása, számla) vagy a <code>checkout.session.async_payment_failed</code>
(<code>PaymentRecordService::markFailedIfPending()</code>: <code>failed</code>) hozza. Az előfizetés állapotát
ettől függetlenül a Stripe adja (<code>customer.subscription.*</code>, Cashier).</li>
<li><strong>Ha a user "vissza"/"mégse" gombbal elhagyja a Checkout oldalt</strong>, Stripe a
<code>cancel_url</code>-re irányítja (<code>payment_record_id</code>-vel a query stringben) -
<code>PaymentController::cancel()</code> ez alapján <code>canceled</code>-re zárja a "pending"
rekordot (<code>PaymentRecordService::markCanceledIfPending()</code>).</li>
<li><strong>Ha a user egyszerűen otthagyja az oldalt</strong> (sem nem fizet, sem nem
kattint semmire), a Stripe Checkout Session 24 óra után magától lejár -
ekkor Stripe elküldi a <strong><code>checkout.session.expired</code></strong> webhookot, amit
<code>StripeWebhookController::handleCheckoutSessionExpired()</code> kezel, ugyanúgy
<code>markCanceledIfPending()</code>-re támaszkodva. Mindkét eset (5. és 6. pont) csak
akkor módosít, ha a rekord MÉG <code>pending</code> - egy közben (pl. késve) beérkező
<code>checkout.session.completed</code> <code>succeeded</code> állapotát nem írja felül. A feltételt maga a
DynamoDB-írás ellenőrzi (<code>DynamoPaymentRecord::updateIf()</code>, feltételes <code>UpdateItem</code>), nem
egy előzetes olvasás; és mindkét írás csak a saját mezőit írja, nem a beolvasott teljes elemet (a csomag
<code>save()</code>-je feltétel nélküli <code>PutItem</code>, ami egy közbeni módosítást felülírna).</li>
</ol>
<p><strong>Előfizetés (első vásárlás):</strong></p>
<ol>
<li>User a <code>/payment</code> oldalon kiválaszt egy csomagot (Standard/Premium/Platinum).</li>
<li><code>PaymentController::checkoutSubscription()</code> - mivel a usernek még nincs
(érvényes) <code>default</code> előfizetése - létrehoz egy "pending" rekordot, majd
<code>$user-&gt;newSubscription('default', $priceId)-&gt;checkout()</code>-tal Stripe
Checkout Session-t nyit <strong>subscription módban</strong> (ehhez <strong>valós, Stripe
Dashboardon létrehozott recurring Price ID kell</strong> csomagonként, lásd 3. pont).</li>
<li>Sikeres fizetés → <code>checkout.session.completed</code> → ugyanaz, mint fent, a rekord
<code>succeeded</code>-re áll, benne a <code>stripe_subscription_id</code>-vel. Subscription módú session
<code>payment_intent</code> mezője null (csak payment módban van kitöltve), és az Invoice objektumon sincs
(API 2025-03-31.basil óta): a webhook ezért az első számla (<code>session.invoice</code>) kifizetéséből kéri le
(<code>invoicePayments-&gt;all()</code>, <code>StripeWebhookController::paymentIntentIdForInvoice()</code>), és a rekordra
meg a számlára is ráírja (<code>stripe_payment_intent_id</code>, <code>stripe_invoice_id</code>). Enélkül az előfizetéses
számlák nem voltak visszatéríthetők (elállás, admin visszatérítés), helyesbítő számla sem készült hozzájuk, és a
napi számla-egyeztetés sem vizsgálta őket. Ha ez a Stripe-hívás elhasal, a webhook 5xx-et ad, és a Stripe újraküldi
(addig a rekord „pending” marad, számla sem indul). Megszakítás/lejárat
esetén ugyanaz a <code>cancel_url</code>/<code>checkout.session.expired</code> mechanizmus zárja
<code>canceled</code>-re, mint az egyszeri fizetésnél (lásd fent az 5-6. pontot).</li>
<li>Cashier magától létrehozza/karbantartja a <code>subscriptions</code> SQL sort
(<code>customer.subscription.created/updated</code> eseményekből, ezt a modul nem
módosítja, csak hallgatja).</li>
<li><strong>Megújuláskor</strong> (<code>invoice.payment_succeeded</code>, <code>billing_reason=subscription_cycle</code>)
új DynamoDB naplóbejegyzés (<code>type=subscription_renewal, status=succeeded</code>) és számla készül, a
PaymentIntent-et ugyanúgy a számla kifizetéséből kérjük le, mint a checkoutnál.</li>
<li><strong>Csomagváltáskor</strong> (<code>invoice.payment_succeeded</code>, <code>billing_reason=subscription_update</code>,
a <code>swapAndInvoice()</code> azonnal számlázott különbözete) <code>type=subscription_change</code> rekord és számla
készül. Korábban csak a megújítás kapott számlát: a csomagváltáskor levont különbözetről nem készült, és a
napi egyeztetés sem vette észre. A rekord azonosítója a Stripe-számlából képzett
(<code>PaymentRecordService::recordStripeInvoicePayment()</code>), mert a <code>PaymentController</code> is ezt a sort hozza létre
(a user azonnali teljesítésre vonatkozó kérésével) - a kettő tetszőleges sorrendben érkezhet, egy sor marad.</li>
<li><strong>Más okból kifizetett Stripe-számlánál</strong> (<code>invoice.payment_succeeded</code>, pl. <code>billing_reason=manual</code> -
a Dashboardon kézzel kiállított számla - vagy <code>subscription_threshold</code>; a <code>subscription_create</code>-et a checkout kezeli)
<code>type=one_time</code> rekord készül <code>stripe_billing_reason</code> mezővel, számla nem, és a hibajelentő azonnal jelez. A napi
egyeztetés így számla nélküli fizetésként mutatja, amíg kézzel ki nem állítják. Korábban nyom nélkül maradt.</li>
<li><strong>Sikertelen megújuláskor</strong> (<code>invoice.payment_failed</code>) egy <code>failed</code> státuszú
bejegyzés jön létre, és felszólító levél megy. A csomagváltás különbözetének sikertelen levonása
(<code>billing_reason=subscription_update</code>) nem megújítás: a user épp a megerősítő oldalon van, ezért levél nem
megy, és a „pending” csomagváltás-rekord státusza sem változik (a fizetés még teljesülhet).</li>
<li><strong>Lemondáskor</strong> (<code>customer.subscription.deleted</code>, azaz amikor a lemondott
előfizetés időszaka ténylegesen lejár) Cashier lezárja a SQL subscription
sort (<code>parent::</code> hívás), és emellett egy <code>canceled</code> státuszú DynamoDB
bejegyzés is készül.</li>
</ol>
<p>Minden saját (DynamoDB-t érintő) logika külön try/catch-ben fut a webhook
kezelőben: ha a DynamoDB-írás elhasal, azt <code>Log::error()</code>-ral naplózzuk, de a
webhook válasza továbbra is 200 marad, mert Cashier saját (SQL) állapota már
addigra rendben lefutott - így nem generálunk felesleges Stripe-retry-kat egy
csak-napló hiba miatt.</p>
<p><strong>Ismételt kézbesítés:</strong> a Stripe ugyanazt az eseményt többször is elküldheti (újraküldés timeout vagy
hálózati hiba után). A <code>StripeWebhookController::handleWebhook()</code> az aláírás-ellenőrzés után az esemény
id-ja (<code>evt_...</code>) alapján két lépésben dolgozik: a feldolgozás idejére egy 5 perces zárat vesz, és csak a <strong>sikeres</strong> feldolgozás után jelöli az eseményt feldolgozottnak. Mindkettő a <strong>közös MySQL</strong> <code>stripe_webhook_events</code> táblájában van (<code>App\Models\StripeWebhookEvent</code>, egyedi <code>event_id</code>, atomi insert-or-ignore foglalás; a sorok 7 nap után törlődnek a <code>model:prune</code>-nal), nem a régió Redisében, így az esemény két régióba kézbesítve is egyszer fut le. Egy közben érkező párhuzamos kézbesítés 409-et kap, és a Stripe később újraküldi; feldolgozás közben kivétel esetén a sor törlődik. Utána minden kézbesítés feldolgozás nélkül 200-at kap, így nem
keletkezik dupla fizetési napló-sor (megújítás, sikertelen fizetés, lemondás, vita) és dupla felszólító levél. Ha a
feldolgozás kivétellel elhasal (a Stripe 5xx-et kap), nincs jelölés, és a Stripe újraküldése újra feldolgozza. Ha a
PHP-folyamat menet közben <strong>leáll</strong> (időtúllépés, deploy, memóriahiba), a zár legkésőbb 5 perc múlva
lejár, és a következő újraküldés feldolgozza. Korábban a jelölés a feldolgozás előtt került fel, és csak kivételnél
törlődött: egy leállás után az esemény 7 napig elveszett (pl. a kifizetett előfizetés sora nem jött létre). Ezért a handlerek a saját fizetési
napló-írásuk hibáját (checkout lezárása/lejárta, megújítás, sikertelen fizetés, lemondás, visszatérítés, vita)
naplózás után továbbdobják, nem nyelik el: korábban egy átmeneti DynamoDB-hiba után a webhook 200-at adott, és a
kifizetett checkout rekordja örökre „pending” maradt. Csak a kiegészítő lépések (felszólító levél, kártya-ujjlenyomat,
az azonnali teljesítés visszaigazolása) hibája marad elnyelve, mert ezek újrafuttatása duplikálna. A számla ettől függetlenül is
idempotens (<code>idempotency_key</code>, lásd <a href="{{ route('admin.docs.invoicing') }}">{{ __('admin-docs.pages.invoicing.title', [], 'hu') }}</a>).</p>
<h3>1.4b Meglévő előfizetés kezelése (csomagváltás, lemondás, visszatérítés)</h3>
<p>A csomagok sorrendje (<code>App\Enums\SubscriptionPlan::sortOrder()</code>):
Free &lt; Standard &lt; Premium &lt; Platinum.</p>
<p><strong>Csomag-cache.</strong> A gyakran kérdezett csomagfüggő döntések (lájk-keret, QR-keret, Platinum kézi helyzet a
helyzet-heartbeaten és az értesítési oldalon) a <code>SubscriptionPlan::cachedForUser()</code>-t használják: legfeljebb 1
napig cache-elt (memón át), a lemondott/próbaidős előfizetés végénél nem tovább. Az előfizetés minden mentése és törlése
(<code>App\Models\Subscription::booted()</code>) és a Stripe webhook (<code>QrService::forgetCachedPlan()</code>) törli,
mindkét csomag-létrára (<code>SubscriptionPlan</code>, <code>EventInvitePlan</code>). Pénzügyi döntés (checkout,
elállás, fióktörlés) továbbra is a friss <code>forUser()</code>-ből.</p>
<p><strong>Self-service állapot-oldal, <code>GET /subscription</code> (<code>SubscriptionController::index()</code>):</strong>
a bejelentkezett user aktuális csomagja, előfizetés-állapota (aktív / lemondás
alatt / nincs) alapján rendereli a <code>subscription/index.blade.php</code>-t, ahonnan a
lemondás/visszatérítés/Billing Portal gombok indulnak. Ez a "már fut az
előfizetésem, mit tehetek vele" felület - nem tévesztendő össze a
<code>/payment</code> (<code>payment.choose</code>) oldallal, ami az ÚJ előfizetés/egyszeri
fizetés indítására és a csomagváltásra (upgrade) szolgál.</p>
<p><strong>Stripe Billing Portal, <code>GET /subscription/portal</code> (<code>SubscriptionController::portal()</code>):</strong>
a Stripe-hosztolt, PCI-kompatibilis Customer Portal-ra irányít át, ahol a
user önkiszolgálóan cserélheti a fizetési módját (kártyáját), vagy letöltheti
a Stripe-oldali számláit. Ha a usernek még nincs Stripe customer ID-ja
(<code>hasStripeId()</code> hamis), tájékoztató üzenettel visszairányít a
<code>/subscription</code> oldalra Stripe-hívás nélkül. <strong>Előfeltétel élesítéskor</strong>: @include('admin.docs.partials.stripe-customer-portal')</p>
<p><strong>Csomagválasztás és „Fizetés indítása” szekció (<code>/payment</code>):</strong>
a csomag kártyáján a „Csomag kiválasztása” nem indít fizetést: rádiógomb, ami a kártyák alatti
„Fizetés indítása” szekció űrlapjához tartozik (<code>form</code> attribútum,
<code>payment/partials/checkout-panel.blade.php</code>). A szekció (csomag-létrásként külön: match-keret és
esemény-meghívó) inaktív, amíg nincs csomag kiválasztva (<code>resources/js/payment-choose.js</code>); kiválasztás után
mutatja a csomag nevét/árát, és a <code>POST /payment/subscription</code> (illetve
<code>/payment/event-invite-subscription</code>) csak itt indul. A jogszabályi elállási joggal
rendelkező (EU) usernél a szekció az „azonnali teljesítés” kérését is rögzíti (2011/83/EU 8. cikk (8), 14. cikk (3)):
a checkbox <strong>az ÁSZF elfogadási módjától (<code>LEGAL_COMPLIANCE_ACCEPTANCE_MODE</code>) függetlenül</strong> mindig megjelenik és kötelező (a szerver is ellenőrzi,
<code>immediate_performance</code>, névvel ellátott hibacsomag), mert az irányelv kifejezett kérést vár. Akit az elállás nem illet meg, annál a szekció kérés nélkül, simán
fizetést indít. A kérés (időpont + <code>checkbox</code>/<code>button</code> mód) a fizetési rekordra kerül
(<code>immediate_performance_acknowledged_at</code>, <code>immediate_performance_plan</code>), új előfizetésnél a
pending, csomagváltásnál a <code>subscription_change</code> rekordra, és a sikeres fizetés után (webhook; csomagváltásnál azonnal, vagy ha a fizetés megerősítést kért, a megerősítés után a webhookból) visszaigazoló e-mail megy a nyilatkozat szövegével (<code>ImmediatePerformanceConfirmationNotification</code>, rekordonként egyszer); a számlázási címhez tett kitérőt a
<code>checkout_intent</code> (<code>immediate_performance</code> kulcs) viszi át.</p>
<p><strong>Csomagváltás (upgrade), <code>POST /payment/subscription</code>, <code>plan</code> paraméterrel:</strong></p>
<ul>
<li>Ha a usernek van érvényes (<code>$subscription-&gt;valid()</code>) <code>default</code> előfizetése,
a <code>checkoutSubscription()</code> NEM új Checkout Session-t indít, hanem a meglévő
Stripe subscription-t <strong><code>pendingIfPaymentFails()-&gt;swapAndInvoice($priceId)</code></strong>-jal váltja az új árra.
Ez a Stripe oldalán azonnal kiszámolja és leszámlázza a két csomag közti
<strong>időarányos különbözetet</strong> (proration) - a usert tehát nem a teljes új ár
terheli meg, csak a különbség.</li>
<li><strong>A váltás csak sikeres fizetéssel lép érvénybe</strong> (<code>payment_behavior=pending_if_incomplete</code>). Ha a
különbözet levonása 3D Secure megerősítést kér, vagy elbukik (pl. elutasított kártya), a Stripe a váltást
legfeljebb 23 óráig függőben tartja (<code>pending_update</code>), a user a régi csomagján marad, és a Cashier
megerősítő oldalára (<code>cashier.payment</code>) kerül, ahol jóváhagyhatja vagy másik kártyával fizetheti ki. Ekkor a
Stripe végrehajtja a váltást, a csomagot a <code>customer.subscription.updated</code>, a rekordot és a számlát az
<code>invoice.payment_succeeded</code> webhook intézi. Korábban (<code>default_incomplete</code>) a váltás a fizetés előtt érvénybe
lépett: a helyi ár már az új csomagé lett, az állapot <code>past_due</code>, így a user a már kifizetett csomagját is
elveszítette (Free-re esett), a Stripe a drágább áron folytatta volna, és a dobott <code>IncompletePayment</code>-et semmi nem
kapta el (500-as oldal).</li>
<li>Lemondott, de még futó (türelmi időszakos) előfizetés sikeres csomagváltása visszavonja a lemondást (külön
<code>cancel_at_period_end=false</code> hívás, mert a Stripe pending update mellett nem fogadja el). Ha a váltás csak később,
a megerősítő oldalon teljesül, az előfizetés lemondva marad: a különbözetet a hátralévő időszakra fizeti meg.</li>
<li>A váltás <strong>csak nagyobb csomagra</strong> engedélyezett
(<code>$requestedPlan-&gt;isHigherTierThan($currentPlan)</code>) - kisebb vagy azonos
csomagra váltást a controller Stripe-hívás <strong>előtt</strong> elutasítja, hibaüzenettel
("Kisebb vagy azonos csomagra nem lehet váltani..."). Kisebb csomagra váltani
csak úgy lehet, ha előbb lemondja a jelenlegit (lásd lentebb), és a jelenlegi
időszak lejárta után újra feliratkozik az alacsonyabb csomagra.</li>
<li>A váltás után egy <code>type=subscription_change</code> DynamoDB bejegyzés készül (érvénybe lépett váltásnál
<code>succeeded</code>, függőnél <code>pending</code>), a váltáshoz kiállított Stripe-számlához kötve (<code>stripe_invoice_id</code>,
lásd fent a webhookot): a kifizetett összeget és a PaymentIntent-et a webhook írja bele.</li>
<li><strong>Dupla kattintás, két fül:</strong> a <code>checkoutPlan()</code> userenként és
előfizetés-típusonként <code>Cache::lock()</code> alatt fut, és az előfizetéseket a zár megszerzése után,
az írási kapcsolatról olvassa újra. A második kérés így már az új csomagot látja, és
„már ezen a csomagon vagy” tájékoztatást kap (nem fut le kétszer a váltás).</li>
<li><strong>Egy nyitott Checkout Session típusonként</strong> (<code>App\Support\OpenCheckoutSession</code>,
cache, a session lejártáig): ugyanarra a csomagra a meglévő session-re kerül vissza a user; ha azt már
kifizette, de a webhook még nem érkezett meg, „feldolgozás alatt” üzenetet kap; másik csomagnál a régi
session-t lejártatjuk (<code>checkout-&gt;sessions-&gt;expire()</code>). A bejegyzést a
<code>checkout.session.completed</code>/<code>expired</code> webhook törli (a session metadata
<code>subscription_type</code> mezője alapján). Így a fizetés és a webhook közti percekben sem indulhat
második előfizetés. Biztonsági hálóként a <code>customer.subscription.created</code> webhook a
hibajelentőn át jelez, ha egy usernek mégis két érvényes, azonos típusú előfizetése lett (dupla
terhelés: az egyiket kézzel kell lemondani és visszatéríteni).</li>
<li><strong>Lejárt fizetésű előfizetés mellett új előfizetés</strong>: ha a usernek ugyanilyen típusú, már nem érvényes,
de a Stripe-ban még élő előfizetése van (<code>past_due</code> - sikertelen megújítás után, <code>unpaid</code>, <code>incomplete</code>), a
user Free-t lát, de a Stripe tovább próbálja beszedni a nyitott számlát. Új Checkout előtt a
<code>PaymentController::cancelStaleSubscriptions()</code> ezt lemondja (jóváírás nélkül), a nyitott számláját
érvénytelenítjük (<code>voidInvoice</code>). Korábban, ha a régi kártya közben újra működött, a régi előfizetés is
újraindult, és a user két előfizetésért fizetett. Ha a lemondás elhasal, új előfizetés nem indul. A dupla
előfizetés jelzése (lásd fent) a <code>customer.subscription.updated</code> eseménynél is fut, mert egy korábban nem
érvényes előfizetés ott válik újra érvényessé.</li>
</ul>
<p><strong>Lemondás, <code>POST /subscription/cancel</code> (<code>SubscriptionController::cancel()</code>):</strong></p>
<ul>
<li>A Cashier <code>Subscription::cancel()</code> alapértelmezett viselkedését használja:
ez <strong>NEM</strong> szünteti meg azonnal a hozzáférést, csak beállítja az <code>ends_at</code>-ot
a jelenlegi számlázási időszak végére (Stripe <code>cancel_at_period_end=true</code>).
A user a jelenlegi időszak végéig továbbra is használhatja az előfizetést,
és nem újul meg automatikusan.</li>
<li>Egy <code>type=subscription, status=canceled</code> DynamoDB bejegyzés készül a
lemondás <strong>kéréséről</strong> (ezt ne keverd össze a webhook 7. pontjában leírt,
a tényleges Stripe-oldali megszűnéskor készülő bejegyzéssel - a kettő két
külön időpontban történő esemény).</li>
<li>Ha az előfizetés már amúgy is lemondva van (<code>onGracePeriod()</code>), a végpont
csak egy tájékoztató üzenetet ad vissza, Stripe-hívás nélkül.</li>
</ul>
<p><strong>Önkéntes visszatérítés, <code>POST /subscription/refund</code> (<code>SubscriptionController::refund()</code> → <code>VoluntaryRefundService::refundCurrentPeriod()</code>):</strong></p>
<ul>
<li>A jelenlegi számlázási időszak (<code>currentPeriodStart()</code>) <strong>minden</strong> kifizetését
összegyűjti az előfizetés kifizetett Stripe-számláiból (<code>invoices-&gt;all(['subscription' =&gt; ..., 'status' =&gt; 'paid',
'expand' =&gt; ['data.payments']])</code>): az időszak díját és a közben végrehajtott csomagváltások időarányos
különbözetét (<code>swapAndInvoice()</code>). Egy kifizetés a számlája tételeinek időszakát fedi le (a megújító számla a
teljes időszakot, a csomagváltásé a váltástól az időszak végéig); amelyik számla tételei az időszak kezdetéig
véget érnek, az az előző időszaké, és kimarad. Minden kifizetésből a fel nem használt arányát téríti vissza -
összesen így a jelenlegi csomag árának hátralévő része jár vissza. Korábban csak a legutóbbi kifizetésből
(<code>latestPayment()</code>) számolt: csomagváltás után ez csak a különbözet volt, az időszak díjának hátralévő
részét a user nem kapta vissza.</li>
<li>A visszautalást kifizetésenként a Stripe Refunds API-n keresztül indítja
(<code>Cashier::stripe()-&gt;refunds-&gt;create(['payment_intent' =&gt; ..., 'amount' =&gt; ...])</code>),
az adott payment intent eredeti fizetési módjára. Ha egy kifizetés visszautalása elbukik, de egy másiké
sikerült, az előfizetés így is lezárul, a hiányzó összeg a hibajelentőbe kerül (kézzel kell pótolni a
Visszatérítések oldalon), a user pedig erről tájékoztatást kap. Ha egyik sem sikerült, semmi nem változik.</li>
<li>Mivel a hátralévő időért pénzt kapott vissza, az előfizetés <strong>azonnal</strong>
lezárul (<code>noProrate()-&gt;cancelNow()</code>, NEM az időszak végén, ellentétben az egyszerű
lemondással), <strong>időarányos Stripe-jóváírás nélkül</strong>: korábban a <code>cancelNow()</code> alapból
jóváírást is létrehozott a fel nem használt időre, amit a user következő számlája (pl. egy új előfizetés) még
egyszer levont - a visszautalás mellett tehát kétszer kapta vissza ugyanazt. Ha a lemondás elhasal, a
<code>CancelSubscriptionJob</code> (<code>external</code> queue, 8 próbálkozás) a háttérben újrapróbálja, és ha végleg
elbukik, a hibajelentő jelez; korábban az előfizetés ilyenkor tovább futott, és a következő hónapban újra
terhelt. Ugyanez a háttér-újrapróbálás fut az elállásnál (<code>WithdrawalRequestService::submit()</code>).</li>
<li>Ha a hátralévő időarányos összeg 0 (pl. az időszak épp lejárt), nem indul
Stripe-hívás, csak egy tájékoztató üzenet.</li>
<li>Sikeres visszatérítés után egy <code>type=subscription_refund, status=refunded</code>
DynamoDB bejegyzés készül (<code>amount</code> = a ténylegesen visszautalt összeg).</li>
<li>Ha a visszatérített kifizetéshez (<code>stripe_payment_intent_id</code> alapján)
található saját <code>Invoice</code> sor, a visszatérített összeg nagyságától függően
kétféle helyesbítés indul (kifizetésenként, a saját számlájához):
<ul>
<li><strong>Ha a visszatérített összeg eléri (vagy meghaladja) az eredeti számla
teljes összegét</strong> (jellemzően akkor fordul elő, ha a user szinte
közvetlenül a fizetés után kéri a visszatérítést, így az időarányos
hátralévő rész gyakorlatilag a teljes összeg) - <strong>TELJES sztornó</strong> indul
a <code>CancelInvoiceJob</code>-on keresztül (aszinkron, ugyanaz a minta, mint a
<code>CreateInvoiceJob</code>-nál): ez ténylegesen meghívja a provider (Billingo)
sztornózó API-ját is (<code>InvoiceService::cancelInvoice()</code>), és a sikeres
sztornó PDF-jét is archiválja (<code>ArchiveInvoicePdfJob</code>).</li>
<li><strong>Egyébként RÉSZLEGES helyesbítő (módosító) számla</strong> készül, két
fázisban: <code>InvoiceService::createPendingPartialCreditNote()</code> szinkron
létrehoz egy "pending" <code>type=credit_note, related_invoice_id</code> -&gt; eredeti
számla sort (<code>total</code> = pontosan a visszautalt összeg negáltja), majd a
<code>CreatePartialCreditNoteJob</code> (aszinkron, ugyanaz a minta, mint a
<code>CreateInvoiceJob</code>-nál) meghívja a provider (Billingo) <code>POST /documents/{id}/create-modification-document</code> végpontját
(<code>InvoiceService::issuePartialCreditNote()</code>) - ez <strong>valódi,
NAV-kompatibilis dokumentumot hoz létre a Billingo-nál is</strong>, az eredeti
számla MELLETT (nem helyettesítve azt, ellentétben a teljes sztornóval).
A sikeres helyesbítés PDF-jét is archiválja (<code>ArchiveInvoicePdfJob</code>).</li>
</ul>
</li>
</ul>
<h3>1.4d Esemény-meghívás csomagok, Stripe Tax, pénznem</h3>
<ul>
<li><strong>Esemény-meghívás csomagok.</strong> A <code>SubscriptionPlan</code> (lájk-keret) mellett az
<code>EventInvitePlan</code> egy teljesen független csomag-létra a QR-kódos meghívás
keretéhez (<code>App\Services\EventInviteQuotaService</code>). Saját Stripe price ID-k
(<code>STRIPE_PRICE_EVENT_INVITE_STANDARD/PREMIUM/PLATINUM</code>,
<code>services.stripe.event_invite_plans</code>) és saját Cashier subscription type
(<code>event_invites</code>) tartozik hozzá, így egy usernek egyszerre lehet mindkettőből
aktív előfizetése. A checkout-folyamat (új előfizetés / csomagváltás
<code>swapAndInvoice()</code>-szal / kisebb csomagra váltás tiltása) mindkettőnél
ugyanaz (<code>PaymentController::checkoutPlan()</code>). Az önkiszolgáló
lemondás/visszatérítés (<code>SubscriptionController</code>) jelenleg csak a <code>default</code>
típusú előfizetésre készült.
<strong>Az esemény/meghívás funkció maga (Event modell, QR-os meghívás, elfogadás) még nincs implementálva</strong> -
az <code>EventInviteQuotaService::reserveSlotForInvite()</code> egyelőre csak tesztből hívódik. Ezért a
csomagok az <code>EVENT_INVITES_ENABLED</code> kapcsoló mögött vannak (<code>services.stripe.event_invites_enabled</code>,
alapból <strong>ki</strong>): kikapcsolva a <code>/payment</code> és a <code>/subscription</code> oldalon nem jelenik meg a kártya
(a keret-számlálók Redis-olvasása sem fut), a checkout-végpont 404-et ad; a már aktív event_invites előfizetéssel
rendelkező user a <code>/subscription</code> oldalon továbbra is látja és kezelheti (Stripe portál). Csak az
esemény-funkció elkészülte után kapcsold be.</li>
<li><strong>Számlázási adat checkout előtt.</strong> Mindhárom checkout-indítás előtt a
<code>PaymentController</code> megköveteli a kitöltött számlázási címet
(<code>BillingAccount::hasCompleteBillingDetails()</code>); ha hiányzik, a <code>/billing</code>
oldalra irányít, a szándékolt checkoutot a sessionben megőrzi
(<code>BillingController::update()</code> folytatja a cím mentése után).</li>
<li><strong>Stripe Tax.</strong> A <code>STRIPE_AUTOMATIC_TAX_ENABLED</code> kapcsoló (alapból ki) az
ÚJ Checkout Session-ökön <code>automatic_tax</code>-ot kapcsol be (<code>PaymentController::taxCheckoutOptions()</code>) - csak
akkor kapcsold be, ha a Stripe fiókban a Tax és az adó-regisztrációk már
be vannak állítva. A Stripe a <strong>Stripe Customer címe</strong> alapján adóz, ez a <code>/billing</code> számlázási cím
(<code>User::stripeAddress()</code>): a checkout előtt és a cím mentésekor (<code>BillingController::update()</code>, meglévő
Stripe-ügyfélnél) átkerül a Stripe-ba. A Checkout nem kér külön címet - korábban kért
(<code>billing_address_collection</code>), és az eltérhetett a számlára kerülő címtől. A Stripe által számolt
kulcs csak lezárt számításból (<code>automatic_tax.status = complete</code>) kerül a számlára, EU-s vevőnél 0%-ként sosem
(lásd <a href="{{ route('admin.docs.invoicing') }}">{{ __('admin-docs.pages.invoicing.title', [], 'hu') }}</a> 3.).
A checkout indításakor felismert ország (<code>LegalComplianceService::detectedRequestCountry()</code>) a fizetési rekord
<code>request_country</code> mezőjébe kerül: a számla helybizonyítéka (<code>invoices.ip_country</code>).</li>
<li><strong>Pénznem.</strong> Új előfizetésnél a Checkout Session pénznemét a user
számlázási címe szerinti pénznem adja (<code>LocalizedPriceService</code>), ha a kért
Price-on van hozzá <code>currency_option</code>; különben a Price alap-pénzneme (HUF)
marad.</li>
</ul>
<h3>1.4c Egyéb Stripe webhook események (visszatérítés/vitatás safety-net)</h3>
<p><strong><code>refund.failed</code></strong> - utólag meghiúsult visszatérítés (pl. a bank visszautasította): a helyesbítő számla ekkor már kiment, a pénz viszont nem ment vissza.
A <code>handleRefundFailed()</code> a <code>Refund</code>-sort <code>failed</code>-re állítja (<code>metadata.failure_reason</code>), és azonnal riaszt (<code>report()</code>); az Egyeztetés oldal
addig listázza, amíg az admin át nem nézi. Idempotens. <strong>Fel kell iratni a már létező Stripe endpointra</strong> (lásd a Teendők oldalt); új endpointnál a <code>cashier:webhook</code> felveszi.
Ha mégsem érkezik meg, a napi Stripe-oldali egyeztetés (<code>stripe_refund_mismatches</code>) a helyesbítők és a visszautalt összeg eltéréseként jelzi.</p>
<p>A fenti (1.4/1.4b) folyamatokon felül a <code>StripeWebhookController</code> az alábbi,
a saját Stripe-műveleteinktől (checkout, <code>swapAndInvoice</code>, <code>refunds-&gt;create</code>)
függetlenül is bármikor beérkezhető eseményeket is kezeli:</p>
<ul>
<li><strong><code>charge.succeeded</code></strong> - sikeres kártyás terhelés. A payload
<code>payment_method_details.card.fingerprint</code> mezőjét (ugyanaz a kártyaszám mindig ugyanazt
adja) a <code>StripeWebhookController::handleChargeSucceeded()</code> a user visszaélés elleni jelei közé
menti hash-ként (<code>user_abuse_signals</code>, <code>kind=card</code>) - extra Stripe-hívás nélkül. Tiltott
fiók kártyájával fizető új fiók korlátozott állapotba kerül (admin ellenőrzésre), a vásárlással rendelkező
törölt fiók kártyájával fizető pedig nem kér újabb önkiszolgáló visszatérítést. Hibánál a webhook attól
még sikeres (kiegészítő védelem). Lásd <a href="{{ route('admin.docs.account-deletion') }}">{{ __('admin-docs.pages.account-deletion.title', [], 'hu') }}</a>.
Példa a payloadra és a mentett sorra: <a href="{{ route('admin.docs.account-deletion') }}#s4-6">{{ __('admin-docs.pages.account-deletion.title', [], 'hu') }} 4.6</a>.
<strong>Fel kell iratni a Stripe endpointra</strong>: új endpointnál a <code>php artisan cashier:webhook</code>
a <code>config/cashier.php</code> listájából megteszi; <em>már létező</em> endpointnál (dev/prod) a Dashboardon
(Developers &gt; Webhooks &gt; az endpoint &gt; Select events) kézzel hozzá kell adni a <code>charge.succeeded</code>-et.</li>
<li><strong><code>charge.refunded</code></strong> - a naplózáson túl 10 perc késleltetéssel elindítja a
<code>DocumentExternalRefundsJob</code>-ot, ami az appon kívül (Stripe Dashboardon) indított visszatérítéshez
helyesbítő számlát és <code>Refund</code>-sort készít (kiállított számla hiányában csak <code>invoice_id</code> nélküli <code>Refund</code>-sort, a helyesbítés a számla kiállításakor indul) (lásd <a href="{{ route('admin.docs.invoicing') }}">{{ __('admin-docs.pages.invoicing.title', [], 'hu') }}</a> 12.4). A naplózás
safety-net a <code>VoluntaryRefundService::refundCurrentPeriod()</code>
saját, szinkron naplózása mellé: (1) ha az elhasalna, ez pótolja; (2) az
egyszeri fizetésre (<code>checkoutOneTime</code>) az appban NINCS saját
visszatérítés-flow, tehát ha valaki a Stripe Dashboardból kézzel ad vissza
pénzt egy egyszeri fizetésre, kizárólag ez a webhook naplózza (<code>type=refund, status=refunded</code>). Idempotens: ha már van ugyanarra a
<code>stripe_payment_intent_id</code>-re, ugyanakkora összeggel meglévő
(<code>subscription_refund</code> vagy <code>refund</code> típusú) bejegyzés, nem duplikál -
lásd <code>PaymentRecordService::logRefundIfNotAlreadyLogged()</code>.</li>
<li><strong><code>charge.dispute.created</code></strong> / <strong><code>charge.dispute.closed</code></strong> - bankkártya-vitatás
(chargeback) megnyitása/lezárása, <code>type=dispute</code> bejegyzésként naplózva
(<code>status=disputed</code> megnyitáskor, lezáráskor <code>succeeded</code> ha a kereskedő
nyert, egyébként <code>refunded</code> - a pontos Stripe-végállapotot a
<code>dispute_outcome</code> attribútum őrzi). <strong>Elvesztett vitánál</strong> (<code>status=lost</code>) a hibajelentő az adminnak
jelez (a user érvényes előfizetéseivel): a bank visszaadta a pénzt, de az előfizetés magától tovább fut, és a
számla sem helyesbítődik - a lemondásról és a könyvelésről döntés kell (lásd <a href="{{ route('admin.docs.todo') }}">{{ __('admin-docs.pages.todo.title', [], 'hu') }}</a>). A
pénzmozgás-handlerek (kifizetés, megújítás, visszatérítés, vita) a törölt (soft-deleted) fiókot is megtalálják
(<code>getBillableIncludingDeleted()</code>): a törlés előtt kifizetett, de csak utána feldolgozott fizetésről is számla
jár. A Stripe Dispute objektum nem
tartalmaz közvetlen <code>customer</code> mezőt, ezért a user beazonosításához egy
plusz <code>Cashier::stripe()-&gt;charges-&gt;retrieve()</code> hívás szükséges - emiatt (a
<code>SubscriptionControllerTest</code>-hez hasonlóan) ennek a két handler-nek csak a
guard-ágait fedik automata tesztek, a sikeres ágat Stripe CLI-vel/kézi
payloaddal érdemes ellenőrizni (lásd 2.4).</li>
</ul>
<p><strong>Nem lekezelt, de Stripe/Cashier alapból ismert események, amik ebben az
appban jelenleg NEM relevánsak</strong> (nincs hozzájuk tartozó funkció): előfizetés
próbaidőszak (<code>customer.subscription.trial_will_end</code> - az app nem használ
trialt), a számla-életciklus finomabb lépései (<code>invoice.created/finalized/ upcoming/voided/marked_uncollectible</code> - a "sikeres/sikertelen fizetés"
kimenetelt már lefedi az <code>invoice.payment_succeeded/failed</code>), direkt
<code>payment_intent.*</code> események (az app kizárólag Checkout Session-ön/Invoice-on
megy, nincs külön Payment Element flow), valamint csalás-elleni/kártyakezelő
események (<code>radar.early_fraud_warning.created</code>, <code>customer.source.expiring</code>,
<code>payment_method.attached/detached</code>).</p>
<h3>1.5 Fizetési előzmények oldal</h3>
<p>A <code>/payment/history</code> (<code>payment.history</code>) a bejelentkezett user összes
DynamoDB <code>payments</code> rekordját listázza (<code>PaymentRecordService::getForUser()</code>),
natívan (DynamoDB <code>ScanIndexForward=false</code> Query) a legfrissebbel kezdve - lásd
a service docblockját. Típus és státusz magyar címkével és színes badge-dzsel
jelenik meg (<code>succeeded</code> = zöld, <code>pending</code> = sárga, <code>failed</code>/<code>disputed</code> = piros,
<code>canceled</code> = szürke, <code>refunded</code> = kék). Ha a DynamoDB-lekérdezés elhasal, a
controller nem 500-at ad, hanem üres listát renderel egy flash hibaüzenettel.
A <code>/payment</code> oldalról egy gombbal érhető el.</p>
<h3>1.6 Hibakezelés</h3>
<ul>
<li><strong>Checkout indításkor</strong> (<code>PaymentController</code>): <code>Stripe\Exception\ApiErrorException</code>
külön elkapva (pl. hibás API kulcs, Stripe API hiba) barátságos üzenettel,
minden más <code>Exception</code> egy generikus üzenettel - egyik esetben sincs nyers
500-as hiba a usernek, mindkettő <code>report()</code>-tal naplózva.</li>
<li><strong>Webhook feldolgozáskor</strong>: érvénytelen Stripe-aláírás → Cashier saját
<code>VerifyWebhookSignature</code> middleware-je automatikusan <strong>403</strong>-at ad. Ha a <code>STRIPE_WEBHOOK_SECRET</code>
üres, a Cashier az ellenőrzést csendben kihagyja - ezért lokál/teszt/Dusk környezeten kívül a
<code>handleWebhook()</code> titok nélkül semmit nem dolgoz fel: 500-at ad (a Stripe 3 napig újraküldi) és a hibajelentő
jelez. Korábban hamis eseménnyel ingyenes előfizetés vagy tetszőleges usernek számla lett volna kérhető. Ismeretlen
metadata (pl. hiányzó <code>payment_record_id</code>) esetén a kezelő csendben, hiba
nélkül tér vissza (200), nincs crash.</li>
<li><strong>Duplikált/hiányzó előfizetés-csomag</strong>: ha a kért csomaghoz (<code>services.stripe.plans.*</code>)
nincs beállítva price ID, a controller Stripe-hívás <strong>előtt</strong> visszairányít
barátságos üzenettel.</li>
<li><strong>Kisebb/azonos csomagra váltás</strong>: a controller Stripe-hívás <strong>előtt</strong>
elutasítja, barátságos üzenettel (lásd 1.4b).</li>
<li><strong>Csomagváltás/lemondás/visszatérítés Stripe-hibája</strong> (<code>ApiErrorException</code>,
pl. lejárt kártya): ugyanúgy <code>report()</code>-tal naplózva, barátságos üzenettel,
nincs nyers 500-as hiba.</li>
<li><strong>Admin átjelentkezése alatt</strong> (<code>not-impersonating</code>, <code>App\Http\Middleware\PreventDuringImpersonation</code>) a
checkout, a csomagváltás, a lemondás, a visszatérítés, az elállás, a Stripe-portál és a számlázási adatok
módosítása tiltott - korábban egy admin a user nevében csomagot válthatott, ami a mentett kártyáját azonnal
terhelte.</li>
</ul>
<h2>2. Tesztelés teszt/helyi környezetben</h2>
<h3>2.1 Előfeltételek (docker)</h3>
<p>A <code>docker-compose.yml</code> tartalmazza a helyi DynamoDB-t és a hozzá tartozó admin
felületet:</p>
<pre class="doc-code"><code class="language-bash">docker compose up -d base-saas-dynamodb base-saas-dynamodb-admin base-saas-mysql base-saas-php base-saas-nginx
</code></pre>
<ul>
<li>DynamoDB Local admin GUI: <a href="http://localhost:8001" target="_blank" rel="noopener noreferrer">http://localhost:8001</a></li>
<li>A <code>payments</code> tábla létrehozása (egyszer szükséges):</li>
</ul>
<pre class="doc-code"><code class="language-bash">docker compose exec base-saas-php php artisan dynamodb:create-payments-table
</code></pre>
<h3>2.2 .env beállítások teszteléshez</h3>
<p>A <code>.env</code> már tartalmazza az alap DynamoDB-kapcsolatot. A Stripe rész:</p>
<pre class="doc-code"><code>STRIPE_KEY=pk_test_...          # Stripe Dashboard &gt; Developers &gt; API keys (test mode)
STRIPE_SECRET=sk_test_...       # ugyanonnan
STRIPE_WEBHOOK_SECRET=whsec_... # lásd 2.4 pont
STRIPE_SUBSCRIPTION_PRICE_ID=price_...  # régi, egy-csomagos teszthez - lásd 2.3 pont
STRIPE_PRICE_STANDARD=price_...  # Standard csomag - lásd 2.3 pont
STRIPE_PRICE_PREMIUM=price_...   # Premium csomag
STRIPE_PRICE_PLATINUM=price_...  # Platinum csomag
CASHIER_CURRENCY=huf
CASHIER_CURRENCY_LOCALE=hu
</code></pre>
<p>A <code>STRIPE_KEY</code> / <code>STRIPE_SECRET</code> nélkül a checkout-indítás Stripe API hívása
hibázni fog (ezt a controller lekezeli, barátságos hibaüzenetet kapsz a
<code>/payment</code> oldalon) - valós teszteléshez <strong>Stripe teszt módú kulcsok kellenek</strong>
(ingyenesen elérhető egy Stripe fiókkal, nem kell éles/valódi kártya).</p>
<h3>2.3 Teszt Price-ok létrehozása az előfizetéshez</h3>
<p>Az egyszeri fizetéshez NEM kell előre Stripe Price (ad-hoc összeggel megy), de
az <strong>előfizetéshez igen</strong> - csomagonként egy recurring (ismétlődő) Price:</p>
<ol>
<li>Stripe Dashboard (teszt mód) &gt; Product catalog &gt; + Add product.</li>
<li>Hozz létre 3 terméket/árat (Standard, Premium, Platinum), mindegyiket
<strong>más havi összeggel</strong>, hogy a csomagváltás (2.5a) tesztelhető legyen -
pl. Standard 2000 HUF/hó, Premium 3500 HUF/hó, Platinum 6000 HUF/hó.</li>
<li>A létrejött Price ID-ket (<code>price_...</code>) másold a <code>.env</code> megfelelő
<code>STRIPE_PRICE_STANDARD</code> / <code>STRIPE_PRICE_PREMIUM</code> / <code>STRIPE_PRICE_PLATINUM</code>
változóiba.</li>
<li><strong>Árcsere később:</strong> a csomagot az előfizetés price ID-ja azonosítja (<code>TieredPlan::fromStripePrice()</code>).
Ha egy csomag árát új Price-ra cseréled, a <strong>régi</strong> price ID-t írd a <code>STRIPE_PRICE_STANDARD_LEGACY</code> /
<code>_PREMIUM_LEGACY</code> / <code>_PLATINUM_LEGACY</code> (esemény-meghívásnál <code>STRIPE_PRICE_EVENT_INVITE_*_LEGACY</code>)
vesszővel elválasztott listájára: a régi áron futó előfizetések így megtartják a csomagjukat, új checkout pedig már az új áron
indul. Enélkül csendben Free csomagra esnének, pedig fizetnek. A napi ops-összesítő (<code>ops:daily-digest</code>) jelzi, ha van
aktív előfizetés olyan price ID-n, amit egyik csomag sem ismer fel.</li>
</ol>
<p>Ehelyett kézzel a Dashboardon, a fenti 1-3. lépés automatizálva is elvégezhető
a <code>php artisan stripe:sync-plan-prices</code> paranccsal (lásd
<code>App\Console\Commands\SyncStripePlanCurrenciesCommand</code> és
<code>config/stripe-products.php</code>) - ez a hiányzó Product+Price-okat létrehozza
(a <code>config/stripe-products.php</code>-ban beállított alap HUF árral), a MÁR meglévő
Price-okon (pl. a fenti event_invite csomagoknál) pedig beállítja az EUR/USD
<code>currency_options</code>-t is, a mai árfolyam alapján (lásd <code>--dry-run</code> a
kockázatmentes előnézethez, mielőtt ténylegesen Stripe-hívást tenne).</p>
<h3>2.4 Webhook fogadása helyben</h3>
<p>Két lehetőség:</p>
<p><strong>A) Stripe CLI-vel (valós Stripe teszt eseményekkel, ajánlott)</strong></p>
<p>A <code>docker-compose.yml</code> tartalmaz egy <code>base-saas-stripe-cli</code> szolgáltatást
(hivatalos <code>stripe/stripe-cli</code> image), így NEM kell a Stripe CLI-t a host
gépre telepíteni, és a webhook signing secretet sem kell kézzel átmásolni:</p>
<pre class="doc-code"><code class="language-bash">docker compose up -d base-saas-stripe-cli
docker compose logs -f base-saas-stripe-cli
</code></pre>
<p>Az induláskor lefutó <code class="doc-ref" title="docker/stripe-cli/entrypoint.sh">docker/stripe-cli/entrypoint.sh</code>
<code>stripe listen --print-secret</code>-tel lekéri a webhook signing secretet, és
<strong>automatikusan beírja</strong> a <code>.env</code> <code>STRIPE_WEBHOOK_SECRET</code> sorába (a <code>.env</code>
be van mountolva a konténerbe), mielőtt elindítaná a tényleges forward-olást.
A secret a <code>STRIPE_SECRET</code> API key-hez van kötve és <strong>stabil</strong> - nem
generálódik újra minden induláskor -, de mivel a script minden indításkor
frissen lekéri és felülírja vele a <code>.env</code>-et, akkor is naprakész marad, ha
menet közben más API key-re váltasz. A logban ("STRIPE_WEBHOOK_SECRET
frissitve...") látod, hogy megtörtént. A <code>--api-key</code>-t a konténer a
projekt-gyökér <code>.env</code> <code>STRIPE_SECRET</code> értékéből kapja, így külön <code>stripe login</code>-ra sincs szükség.</p>
<p>Előfeltétel: a <code>.env</code> fájlnak léteznie kell a projekt gyökerében (a
<code>STRIPE_SECRET</code>-tel kitöltve), mielőtt ezt a konténert elindítod - enélkül a
script hibaüzenettel leáll.</p>
<p>Ezután a <code>docker compose exec base-saas-stripe-cli stripe trigger checkout.session.completed</code> (vagy a <code>/payment</code> oldalon végigvitt valódi
teszt-fizetés, lásd 2.5) valós webhookot küld a helyi appnak. A
<code>checkout.session.expired</code>-et a Stripe CLI <code>trigger</code> parancsa nem tudja
szimulálni (a session ténylegesen csak 24 óra után jár le) - ezt helyben a
B) módszerrel (kézzel összeállított payload) vagy a
<code>test_checkout_session_expired_*</code> automata tesztekkel érdemes ellenőrizni.
A "megszakítás" ág (<code>cancel_url</code>) viszont egyszerűen tesztelhető: a Checkout
oldalon kattints a "Vissza" linkre - ez nem külön webhook, hanem a
<code>PaymentController::cancel()</code> route-ra való visszairányítás.</p>
<p><em>Alternatíva</em>: ha mégis a host gépeden van/akarod a Stripe CLI-t, ugyanez
<code>stripe listen --forward-to localhost/stripe/webhook</code> paranccsal is működik
(feltéve, hogy a <code>base-saas-nginx</code> a hoszt <code>localhost</code>-ján figyel, lásd
docker-compose.yml portmapping).</p>
<p><strong>B) Kézzel összeállított, aláírt payloaddal (ha nincs internet/Stripe CLI)</strong></p>
<p>A fejlesztés során így ellenőriztük a teljes láncot Stripe API hívás nélkül is:
egy PHP scripttel Stripe-formátumú JSON payloadot építünk, a <code>STRIPE_WEBHOOK_SECRET</code>
alapján HMAC-SHA256 aláírást számolunk (<code>t={timestamp},v1={signature}</code>), majd
<code>curl</code>-lal POST-oljuk a <code>/stripe/webhook</code> route-ra a <code>Stripe-Signature</code> headerrel.
Ez a webhook-kezelő logikáját (metadata-feldolgozás, DynamoDB írás, hibakezelés)
teszteli, magát a Stripe Checkout felületet nem.</p>
<h3>2.5 Végigvitt teszt fizetés</h3>
<ol>
<li>Jelentkezz be egy meglévő (vagy tinker-rel létrehozott teszt-) userrel.</li>
<li>Nyisd meg a <code>/payment</code> oldalt.</li>
<li>Kattints "Egyszeri fizetés"-re → átirányít a Stripe Checkout oldalra.
Használj <a href="https://docs.stripe.com/testing#cards" target="_blank" rel="noopener noreferrer">Stripe teszt kártyát</a>,
pl. <code>4242 4242 4242 4242</code>, tetszőleges jövőbeli lejárat, tetszőleges CVC.</li>
<li>Sikeres fizetés után visszairányít a <code>/payment/success</code> oldalra.</li>
<li>Ellenőrizd a DynamoDB admin GUI-n (<a href="http://localhost:8001" target="_blank" rel="noopener noreferrer">http://localhost:8001</a> &gt; <code>payments</code> tábla),
hogy a rekord <code>status=succeeded</code>-re állt-e, illetve tinkerrel:</li>
</ol>
<pre class="doc-code"><code class="language-bash">docker compose exec base-saas-php php artisan tinker --execute="
app(\App\Services\PaymentRecordService::class)-&gt;getForUser(&lt;user_id&gt;)-&gt;each(fn (\$r) =&gt; print_r(\$r-&gt;getAttributes()));
"
</code></pre>
<ol start="6">
<li>Valamelyik csomag gombjával (pl. "Standard") ugyanez, csak Checkout
subscription módban - sikeres fizetés után nézd meg a <code>subscriptions</code> MySQL
táblát is (<code>stripe_status</code> legyen <code>active</code>, <code>stripe_price</code> a Standard price ID-ja).</li>
<li>A <code>/payment</code> oldal "Fizetési előzmények" gombjával (<code>/payment/history</code>)
közvetlenül a felületen is ellenőrizhető, hogy a rekordok megjelennek-e a
helyes típus/összeg/státusz címkékkel.</li>
</ol>
<h3>2.5a Csomagváltás, lemondás, visszatérítés tesztelése</h3>
<p>Ehhez már aktív előfizetés kell (lásd 2.5/6. pont).</p>
<ol>
<li><strong>Upgrade</strong>: a <code>/payment</code> oldalon kattints egy magasabb csomagra (pl.
Standard → Premium). Nem irányít át Stripe Checkout-ra - azonnal
visszatér egy sikerüzenettel. Ellenőrizd a Stripe Dashboard &gt; Customers &gt;
(a user) &gt; az előfizetésen, hogy megjelent-e egy <strong>proration</strong> tétel a
következő számlán (vagy egy azonnali számla, a <code>swapAndInvoice()</code> miatt),
és hogy a <code>subscriptions.stripe_price</code> az új csomag price ID-jára állt.</li>
<li><strong>Downgrade-tiltás</strong>: próbálj visszaváltani egy alacsonyabb csomagra (pl.
Premium → Standard) - hibaüzenetet kell kapnod, és a Stripe oldalon
<strong>semmi nem történik</strong> (nincs API hívás).</li>
<li><strong>Lemondás</strong>: nyisd meg a <code>/subscription</code> (<code>subscription.index</code>) oldalt,
és kattints "Előfizetés lemondása"-ra. A <code>subscriptions</code> táblában az
<code>ends_at</code> a jelenlegi időszak végére áll be, <code>stripe_status</code> marad
<code>active</code> egészen az időszak végéig (Stripe Dashboardon <code>Cancels on &lt;dátum&gt;</code>
jelzés látszik az előfizetésen).</li>
<li><strong>Visszatérítés</strong>: a <code>/subscription</code> oldalon, friss (nem lemondott)
előfizetésen kattints "Visszatérítés kérése"-re. Ellenőrizd a Stripe
Dashboard &gt; Payments alatt, hogy létrejött-e egy <code>Refund</code> a legutóbbi
kifizetéshez, az összege kb. a hátralévő időarányos rész (a pontos összeg
a Stripe Dashboardon, a kifizetés dátuma és a következő számlázási dátum
közti arányból visszaszámolható), és hogy a <code>subscriptions.stripe_status</code>
<code>canceled</code>-re állt-e (a <code>cancelNow()</code> miatt azonnal, nem az időszak végén).</li>
<li><strong>Billing Portal</strong>: a <code>/subscription</code> oldalon kattints a "Fizetési mód
kezelése" (vagy hasonló) gombra - átirányít a Stripe-hosztolt Customer
Portal-ra. Előfeltétel: @include('admin.docs.partials.stripe-customer-portal')</li>
</ol>
<h2>3. Éles (production) teendők</h2>
<ul>
<li><input disabled type="checkbox"> <strong>Valós Stripe élő kulcsok</strong>: <code>STRIPE_KEY</code> / <code>STRIPE_SECRET</code> (Stripe
Dashboard, <strong>Live mode</strong>, ne a teszt módú kulcsok kerüljenek éles
környezetbe).</li>
<li><input disabled type="checkbox"> <strong>Webhook endpoint regisztrálása Stripe-nál</strong>: Dashboard &gt; Developers &gt;
Webhooks &gt; Add endpoint, URL: <code>https://&lt;domain&gt;/stripe/webhook</code>, vagy
parancssorból: <code>php artisan cashier:webhook</code> (a <code>config/cashier.php</code>
<code>webhook.events</code> listája alapján hozza létre - ebben a <code>charge.succeeded</code> és a <code>checkout.session.async_payment_succeeded</code>/<code>_failed</code> is benne van; kézi Dashboard-regisztrációnál, vagy egy <em>már meglévő</em> endpointnál ezeket is ki kell választani (az async eseményeket a késleltetett fizetési módokhoz, lásd 1.4), különben nem keletkezik kártya-jel a visszaélés elleni védelemhez, lásd <a href="{{ route('admin.docs.account-deletion') }}">{{ __('admin-docs.pages.account-deletion.title', [], 'hu') }}</a>). Az onnan kapott
<strong>signing secret</strong>-et állítsd be <code>STRIPE_WEBHOOK_SECRET</code>-ként. Az URL a
user-facing forgalomtól változatlanul UGYANAZON a domainen/ALB-n megy -
infra oldalon a <code>/stripe/webhook</code> path egy KÜLÖN, saját Fargate
service-re (<code>booker-production-stripe-webhook</code>) van routolva, hogy egy
Stripe webhook-burst (pl. retry-vihar egy incidens után) ne a
felhasználó-forgalmat kiszolgáló "web" service kapacitását egye - lásd
booker-infra/ecs_stripe_webhook.tf.</li>
<li><input disabled type="checkbox"> <strong>Valós recurring Price-ok</strong> létrehozása élő módban a 3 csomaghoz,
<code>STRIPE_PRICE_STANDARD</code> / <code>STRIPE_PRICE_PREMIUM</code> / <code>STRIPE_PRICE_PLATINUM</code>
frissítése.</li>
<li><input disabled type="checkbox"> <strong>Egyszeri fizetés valós ára/terméke</strong>: jelenleg dummy placeholder van
hardkódolva (<code class="doc-ref" title="app/Http/Controllers/PaymentController.php">PaymentController.php</code>
<code>checkoutOneTime()</code>, <code>2000</code> legkisebb egység + "Dummy egyszeri fizetés"
név) - ezért a <code>STRIPE_ONE_TIME_PAYMENT_ENABLED</code> kapcsoló (alapból ki)
mögött van. Valós termék/ár logikára kell cserélni, mielőtt a kapcsolót
élesben bekapcsolod.</li>
<li><input disabled type="checkbox"> <strong><code>CASHIER_CURRENCY</code></strong> és <strong><code>CASHIER_CURRENCY_LOCALE</code></strong> ellenőrzése az
éles üzleti pénznemhez igazítva (jelenleg <code>huf</code> / <code>hu</code>).</li>
<li><input disabled type="checkbox"> <strong>DynamoDB éles tábla</strong>: állítsd <code>DYNAMODB_CONNECTION=aws</code>-re (a helyi
DynamoDB Local helyett), és futtasd le éles környezetben is a
<code>php artisan dynamodb:create-payments-table</code> parancsot (idempotens, ha
már létezik a tábla, csak jelzi és kilép). Ellenőrizd, hogy az AWS
hozzáférés (IAM user/role) rendelkezik-e a szükséges DynamoDB
jogosultságokkal (<code>PutItem</code>, <code>Query</code>, <code>DescribeTable</code>, <code>CreateTable</code>).</li>
<li><input disabled type="checkbox"> <strong>Számlázás</strong>: Cashier tud PDF számlát generálni (<code>dompdf</code>, lásd
<code>config/cashier.php</code> <code>invoices</code> szekció) - ha jogi/számviteli
követelmény, ezt be kell kötni/tesztelni éles adatokkal, illetve a magyar
ÁFA-s számlázási kötelezettségeket (pl. NAV Online Számla) külön kell
megoldani, Cashier ezt nem biztosítja.</li>
<li><input disabled type="checkbox"> <strong>Kiállított számlák PDF-archívuma</strong>: minden sikeresen kiállított
számla (és sztornó) PDF-jét <code>App\Jobs\ArchiveInvoicePdfJob</code> automatikusan
letölti a Billingo-tól és elmenti az <code>s3_invoices</code> diszkre (lásd
<code>config/filesystems.php</code>) - ez a <code>public_url</code>-től (ami a Billingo-nál
hosztolt, providerfüggő link) független, tartós saját másolat, a
számviteli törvény szerinti megőrzési kötelezettség miatt. Élesítés
előtt:
<ul>
<li>Állítsd be az <code>AWS_INVOICES_BUCKET</code>-et (vagy hagyd üresen, ekkor az <code>AWS_BUCKET</code>-et használja - lásd <code>s3_audits</code> ugyanezen mintáját).</li>
<li><strong>FONTOS</strong>: @include('admin.docs.partials.aws-key-check')</li>
<li>Ha a jelenlegi (Billingo) provider helyett egy másikra váltanátok, ami nem implementálja az <code>InvoicePdfProvider</code>-t, a job csendben no-op lesz (nem hiba) - lásd a job docblockját.</li>
</ul>
</li>
<li><input disabled type="checkbox"> <strong>Stripe Customer Portal bekapcsolása</strong>: @include('admin.docs.partials.stripe-customer-portal')</li>
<li><input disabled type="checkbox"> <strong>Monitorozás</strong>: a webhook-kezelőben minden saját (DynamoDB) hiba
<code>Log::error()</code>-ral kerül naplózásra - érdemes ezekre riasztást kötni
(pl. a meglévő hibabejelentőn, a <code>logged_events</code> táblán keresztül), hogy egy
tartósan hibázó DynamoDB írás ne maradjon észrevétlen.</li>
</ul>
<h2>4. DynamoDB <code>payments</code> tábla séma</h2>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Attribútum</th>
<th>Típus</th>
<th>Szerep</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>user_id</code></td>
<td>N (szám)</td>
<td>Hash key</td>
</tr>
<tr>
<td><code>id</code></td>
<td>S (string)</td>
<td>Range key - <code>{13 jegyű epoch millisec}#{uuid}</code> formátum (<code>App\Support\SortableId::make()</code>, a <code>PaymentRecordService::write()</code> hívja); Stripe-számlához kötött rekordnál (megújítás, csomagváltás) <code>{a számla létrehozási ideje}#{in_...}</code> (<code>SortableId::forStripeObject()</code>), hogy több író ugyanazt a sort találja meg; mindkettő úgy készül, hogy a lekérdezés eredménye eleve időrendben érkezzen, ugyanaz a minta, mint a chat <code>sort_key</code>-jénél (lásd <a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a>)</td>
</tr>
<tr>
<td><code>type</code></td>
<td>S</td>
<td><code>one_time</code> / <code>subscription</code> / <code>subscription_renewal</code> / <code>subscription_change</code> / <code>subscription_refund</code> / <code>refund</code> / <code>dispute</code></td>
</tr>
<tr>
<td><code>status</code></td>
<td>S</td>
<td><code>pending</code> / <code>succeeded</code> / <code>failed</code> / <code>canceled</code> / <code>refunded</code> / <code>disputed</code></td>
</tr>
<tr>
<td><code>stripe_checkout_session_id</code></td>
<td>S</td>
<td></td>
</tr>
<tr>
<td><code>stripe_invoice_id</code></td>
<td>S</td>
<td>a kifizetett Stripe-számla (<code>in_...</code>) - előfizetésnél (checkout, megújítás, csomagváltás)</td>
</tr>
<tr>
<td><code>stripe_payment_intent_id</code></td>
<td>S</td>
<td>előfizetésnél a Stripe-számla kifizetéséből (<code>invoicePayments</code>) - lásd 1.4</td>
</tr>
<tr>
<td><code>stripe_subscription_id</code></td>
<td>S</td>
<td></td>
</tr>
<tr>
<td><code>stripe_customer_id</code></td>
<td>S</td>
<td></td>
</tr>
<tr>
<td><code>stripe_dispute_id</code></td>
<td>S</td>
<td>csak <code>type=dispute</code> rekordokon</td>
</tr>
<tr>
<td><code>stripe_billing_reason</code></td>
<td>S</td>
<td>csak a saját folyamaton kívül kifizetett Stripe-számla rekordján (pl. <code>manual</code>; <code>type=one_time</code>, számla nélkül)</td>
</tr>
<tr>
<td><code>dispute_outcome</code></td>
<td>S</td>
<td>csak lezárt (<code>charge.dispute.closed</code>) vitákon - a Stripe pontos végállapota (<code>won</code>/<code>lost</code>/stb.), a saját <code>status</code> mezőnk ennek egyszerűsített (<code>succeeded</code>/<code>refunded</code>) leképezése</td>
</tr>
<tr>
<td><code>amount</code></td>
<td>N</td>
<td>legkisebb pénznem-egységben (pl. fillér)</td>
</tr>
<tr>
<td><code>currency</code></td>
<td>S</td>
<td></td>
</tr>
<tr>
<td><code>created_at</code> / <code>updated_at</code></td>
<td>S (ISO8601)</td>
<td></td>
</tr>
<tr>
<td><code>day_bucket</code></td>
<td>S</td>
<td><code>Y-m-d</code> - a <code>day_bucket-index</code> GSI hash kulcsa, a napi Query-khez (<code>InvoiceReconciliationService::orphanedPayments()</code>, <code>TransactionAnalyticsService</code>)</td>
</tr>
</tbody>
</table></div>

