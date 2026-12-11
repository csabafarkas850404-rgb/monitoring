@include('admin.docs.partials.aws-ref', ['services' => ['s3', 'databases']])
<p>Ez a dokumentum a számlázási modul architektúráját, a Billingo integrációt, a
tesztelést, és egy jövőbeli provider (pl. Számlázz.hu) hozzáadásának menetét
foglalja össze.</p>
<h2>1. Architektúra</h2>
<h3>1.1 Függőségi irány</h3>
<pre class="doc-code"><code>Domain / Application (Invoice, InvoiceItem, BillingAccount, InvoiceService)
        ↓ csak ismeri
InvoiceProvider contract (+ kapacitás-interfészek)
        ↑ implementálja
BillingoInvoiceProvider  (infrastructure, "plug-in")
        ↓
Billingo API
</code></pre>
<p>A domain/application réteg <strong>sosem</strong> importál semmit a <code>Swagger\Client\*</code>
névtérből (a Billingo SDK-ból) - kizárólag az <code>App\Contracts\*</code>
interfészeket és az <code>App\DTOs\*</code> value objecteket ismeri. Az egyetlen
hely, ami a Billingo SDK-t importálja: <code>App\Services\BillingoInvoiceProvider</code>.</p>
<h3>1.2 Miért MySQL, nem DynamoDB?</h3>
<p>A projektben korábban épült <code>payments</code>/<code>audit_logs</code>/<code>notifications</code> DynamoDB táblák
mind <code>user_id</code>-alapú, nem-relációs naplók/eseménysorok. A számla ezzel szemben
egy <strong>relációs, könyvelési jelentőségű core business record</strong>: kapcsolódik a
userhez, a Cashier <code>subscriptions</code> SQL táblájához, tételekhez, sztornókhoz,
és tipikusan SQL-es összegzést/riportolást igényel (pl. "havi bevétel",
"kiállított számlák egy időszakban"). Ez pontosan az az eset, amire a
relációs adatbázis a jó eszköz - ezért az <code>invoices</code>/<code>invoice_items</code>/
<code>billing_accounts</code> MySQL-ben van, a projekt már meglévő <code>users</code> és Cashier
<code>subscriptions</code> tábláihoz hasonlóan.</p>
<h3>1.3 Fájltérkép</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Réteg</th>
<th>Fájl</th>
<th>Szerep</th>
</tr>
</thead>
<tbody>
<tr>
<td>Domain modell</td>
<td><code class="doc-ref" title="app/Models/BillingAccount.php">app/Models/BillingAccount.php</code></td>
<td>User számlázási profilja (név, adószám, cím, providerenkénti ügyfél-referencia)</td>
</tr>
<tr>
<td>Domain modell</td>
<td><code class="doc-ref" title="app/Models/Invoice.php">app/Models/Invoice.php</code></td>
<td>Saját "source of truth" egy számláról</td>
</tr>
<tr>
<td>Domain modell</td>
<td><code class="doc-ref" title="app/Models/InvoiceItem.php">app/Models/InvoiceItem.php</code></td>
<td>Számlatételek</td>
</tr>
<tr>
<td>Value object cast</td>
<td><code class="doc-ref" title="app/Casts/BillingAddressCast.php">app/Casts/BillingAddressCast.php</code></td>
<td><code>BillingAccount::$billing_address</code> ⇄ <code>BillingAddressData</code></td>
</tr>
<tr>
<td>Enum</td>
<td><code class="doc-ref" title="app/Enums/InvoiceStatus.php">app/Enums/InvoiceStatus.php</code></td>
<td>pending / issued / sent / cancelled / failed</td>
</tr>
<tr>
<td>Enum</td>
<td><code class="doc-ref" title="app/Enums/InvoiceType.php">app/Enums/InvoiceType.php</code></td>
<td>invoice / credit_note</td>
</tr>
<tr>
<td>Enum</td>
<td><code class="doc-ref" title="app/Enums/InvoicePaymentMethod.php">app/Enums/InvoicePaymentMethod.php</code></td>
<td>Provider-független fizetési mód</td>
</tr>
<tr>
<td>DTO</td>
<td><code class="doc-ref" title="app/DTOs">app/DTOs/*.php</code></td>
<td><code>CreateInvoiceData</code>, <code>InvoiceItemData</code>, <code>BillingCustomerData</code>, <code>BillingAddressData</code>, <code>TaxData</code>, <code>ProviderInvoiceResult</code></td>
</tr>
<tr>
<td>Contract</td>
<td><code class="doc-ref" title="app/Contracts/InvoiceProvider.php">app/Contracts/InvoiceProvider.php</code></td>
<td>create + retrieve (kötelező minden providernek)</td>
</tr>
<tr>
<td>Contract</td>
<td><code class="doc-ref" title="app/Contracts/InvoiceCancellationProvider.php">app/Contracts/InvoiceCancellationProvider.php</code></td>
<td>sztornózás (kapacitás-interfész)</td>
</tr>
<tr>
<td>Contract</td>
<td><code class="doc-ref" title="app/Contracts/InvoicePartialCreditNoteProvider.php">app/Contracts/InvoicePartialCreditNoteProvider.php</code></td>
<td>részleges helyesbítő (módosító) számla (kapacitás-interfész)</td>
</tr>
<tr>
<td>Contract</td>
<td><code class="doc-ref" title="app/Contracts/InvoicePdfProvider.php">app/Contracts/InvoicePdfProvider.php</code></td>
<td>PDF letöltés / publikus link (kapacitás-interfész)</td>
</tr>
<tr>
<td>Contract</td>
<td><code class="doc-ref" title="app/Contracts/InvoiceSendingProvider.php">app/Contracts/InvoiceSendingProvider.php</code></td>
<td>e-mailes kiküldés (kapacitás-interfész)</td>
</tr>
<tr>
<td>Adapter</td>
<td><code class="doc-ref" title="app/Services/BillingoInvoiceProvider.php">app/Services/BillingoInvoiceProvider.php</code></td>
<td>A Billingo API v3 implementáció</td>
</tr>
<tr>
<td>Teszt double</td>
<td><code class="doc-ref" title="app/Services/FakeInvoiceProvider.php">app/Services/FakeInvoiceProvider.php</code></td>
<td>In-memory fake, tesztekhez</td>
</tr>
<tr>
<td>Application service</td>
<td><code class="doc-ref" title="app/Services/InvoiceService.php">app/Services/InvoiceService.php</code></td>
<td>Idempotencia, státuszgépezet, sztornó-mint-új-számla</td>
</tr>
<tr>
<td>Queue job</td>
<td><code class="doc-ref" title="app/Jobs/CreatePendingInvoiceJob.php">app/Jobs/CreatePendingInvoiceJob.php</code></td>
<td>Aszinkron "pending" Invoice-létrehozás a webhookból, retry/backoff</td>
</tr>
<tr>
<td>Queue job</td>
<td><code class="doc-ref" title="app/Jobs/CreateInvoiceJob.php">app/Jobs/CreateInvoiceJob.php</code></td>
<td>Aszinkron kiállítás, retry/backoff</td>
</tr>
<tr>
<td>Queue job</td>
<td><code class="doc-ref" title="app/Jobs/CancelInvoiceJob.php">app/Jobs/CancelInvoiceJob.php</code></td>
<td>Aszinkron sztornózás</td>
</tr>
<tr>
<td>Queue job</td>
<td><code class="doc-ref" title="app/Jobs/CreatePartialCreditNoteJob.php">app/Jobs/CreatePartialCreditNoteJob.php</code></td>
<td>Aszinkron részleges helyesbítő számla kiállítása (<code>InvoiceService::createPendingPartialCreditNote()</code> + <code>issuePartialCreditNote()</code>) a részleges visszatérítéseknél</td>
</tr>
<tr>
<td>Queue job</td>
<td><code class="doc-ref" title="app/Jobs/ArchiveInvoicePdfJob.php">app/Jobs/ArchiveInvoicePdfJob.php</code></td>
<td>A kiállított számla PDF-jének letöltése (<code>InvoicePdfProvider::downloadPdf()</code>) és mentése az <code>s3_invoices</code> diszkre - lásd 11. pont</td>
</tr>
<tr>
<td>Queue job</td>
<td><code class="doc-ref" title="app/Jobs/SendInvoiceJob.php">app/Jobs/SendInvoiceJob.php</code></td>
<td>A kiállított számla (vagy credit note) e-mailes kiküldése a vevőnek (<code>InvoiceSendingProvider::sendInvoice()</code>), az <code>Invoice::$status</code>-t <code>sent</code>-re állítja</td>
</tr>
<tr>
<td>Kivételek</td>
<td><code class="doc-ref" title="app/Exceptions">app/Exceptions/*.php</code></td>
<td><code>InvoiceProviderException</code> (+ Unavailable/Validation/NotFound), <code>MissingBillingDetailsException</code></td>
</tr>
<tr>
<td>Binding</td>
<td><code class="doc-ref" title="app/Providers/BillingServiceProvider.php">app/Providers/BillingServiceProvider.php</code></td>
<td><code>InvoiceProvider::class</code> → konkrét implementáció, config alapján</td>
</tr>
<tr>
<td>Config</td>
<td><code class="doc-ref" title="config/invoicing.php">config/invoicing.php</code></td>
<td>Provider-választás, Billingo credentials, alapértékek</td>
</tr>
<tr>
<td>Bekötés</td>
<td><code class="doc-ref" title="app/Http/Controllers/StripeWebhookController.php">app/Http/Controllers/StripeWebhookController.php</code></td>
<td><code>queueInvoiceForPayment()</code> - a meglévő Stripe fizetési eseményekből hoz létre számlát</td>
</tr>
<tr>
<td>UI</td>
<td><code class="doc-ref" title="app/Http/Controllers/BillingController.php">app/Http/Controllers/BillingController.php</code></td>
<td>Számlázási adatok űrlap + számlalista</td>
</tr>
<tr>
<td>UI</td>
<td><code class="doc-ref" title="resources/views/billing/edit.blade.php">resources/views/billing/edit.blade.php</code></td>
<td>Számlázási adatok (név, adószám, cím) megadása/szerkesztése (<code>GET</code>/<code>POST /billing</code>)</td>
</tr>
<tr>
<td>UI</td>
<td><code class="doc-ref" title="resources/views/billing/invoices.blade.php">resources/views/billing/invoices.blade.php</code></td>
<td>A bejelentkezett user eddigi számlái, MySQL-ből (<code>GET /billing/invoices</code>)</td>
</tr>
<tr>
<td>Egyeztetés</td>
<td><code class="doc-ref" title="app/Services/InvoiceReconciliationService.php">app/Services/InvoiceReconciliationService.php</code></td>
<td>Stripe-fizetés ⇄ helyi számla-állapot egyeztetése - lásd 12. pont</td>
</tr>
<tr>
<td>Egyeztetés</td>
<td><code class="doc-ref" title="app/Console/Commands/ReconcileInvoicesCommand.php">app/Console/Commands/ReconcileInvoicesCommand.php</code></td>
<td><code>invoices:reconcile</code>, naponta ütemezve - lásd 12. pont</td>
</tr>
<tr>
<td>Egyeztetés</td>
<td><code class="doc-ref" title="app/Mail/InvoiceReconciliationAlert.php">app/Mail/InvoiceReconciliationAlert.php</code></td>
<td>Eltérés esetén kiküldött riasztó email</td>
</tr>
<tr>
<td>Admin UI</td>
<td><code class="doc-ref" title="app/Http/Controllers/Admin/AdminReconciliationController.php">app/Http/Controllers/Admin/AdminReconciliationController.php</code></td>
<td>Élő betekintés az egyeztetés eredményébe (<code>GET /admin/reconciliation</code>)</td>
</tr>
<tr>
<td>Admin UI</td>
<td><code class="doc-ref" title="app/Http/Controllers/Admin/AdminRefundController.php">app/Http/Controllers/Admin/AdminRefundController.php</code></td>
<td>Kézi (tetszőleges összegű) admin visszatérítés support-esetekhez (<code>GET</code>/<code>POST /admin/refunds</code>) - lásd 12. pont és <a href="{{ route('admin.docs.refund-policy') }}">{{ __('admin-docs.pages.refund-policy.title', [], 'hu') }}</a></td>
</tr>
</tbody>
</table></div>
<p>A számlázással kapcsolatos jobok (<code>CreateInvoiceJob</code>, <code>CancelInvoiceJob</code>,
<code>CreatePartialCreditNoteJob</code>, <code>ArchiveInvoicePdfJob</code>, <code>SendInvoiceJob</code>) a lassú
külső hívások miatt az <code>external</code> queue-n futnak (<code>App\Support\Queues</code>, lásd
<a href="{{ route('admin.docs.queue') }}">{{ __('admin-docs.pages.queue.title', [], 'hu') }}</a>).</p>
<h3>1.4 Hogyan választódik ki a provider</h3>
<p><code>config/invoicing.php</code>:</p>
<pre class="doc-code"><code class="language-php">'provider' =&gt; env('INVOICE_PROVIDER', 'billingo'),
</code></pre>
<p>A <code>App\Providers\BillingServiceProvider::register()</code> ez alapján bindolja az
<code>InvoiceProvider::class</code>-t egy <code>match</code> kifejezéssel:</p>
<pre class="doc-code"><code class="language-php">$this-&gt;app-&gt;singleton(InvoiceProvider::class, fn () =&gt; match (config('invoicing.provider')) {
    'billingo' =&gt; new BillingoInvoiceProvider(config('invoicing.billingo')),
    'null' =&gt; new FakeInvoiceProvider(),
    default =&gt; throw new InvalidArgumentException(...),
});
</code></pre>
<p>Az alkalmazás minden más része (<code>InvoiceService</code>, a queue jobok, a webhook
controller) kizárólag <code>InvoiceProvider $provider</code> konstruktor-injektálást
használ - sosem <code>new BillingoInvoiceProvider(...)</code>-t közvetlenül.</p>
<h3>1.5 Adatbázis-kapcsolat</h3>
<p>A <code>billing_accounts</code>/<code>invoices</code>/<code>invoice_items</code> táblák (és a Laravel Cashier
<code>subscriptions</code>/<code>subscription_items</code> táblái) a <strong>sima alapértelmezett MySQL
connection-t</strong> használják, ugyanazt, mint minden más modell az
alkalmazásban (<code>config('database.default')</code>, lásd
<code class="doc-ref" title="config/database.php">config/database.php</code> - ez van rákötve az Aurora
Serverless v2-re, lásd <a href="{{ route('admin.docs.aurora') }}">{{ __('admin-docs.pages.aurora.title', [], 'hu') }}</a>) - nincs modellenkénti
vagy régiónkénti connection-választás.</p>
<p>(Volt egy korábbi kísérlet egy <code>RegionalConnectionResolver</code>/
<code>HasRegionalConnection</code> mechanizmusra, ami userenként, a
<code>default_region_code</code> alapján külön MySQL connection-t (és élesben külön
Aurora cluster-t) választott volna régiónként - ezt szándékosan
visszavontuk: egyetlen, kellően nagy Aurora cluster (lásd
<a href="{{ route('admin.docs.aurora') }}">{{ __('admin-docs.pages.aurora.title', [], 'hu') }}</a>) simán elbírja az összes régió forgalmát, a
régiónkénti sharding hozzáadott komplexitása enélkül nem volt indokolt.)</p>
<h2>2. Adatmodell</h2>
<pre class="doc-code"><code>billing_accounts               invoices                        invoice_items
------------------              ------------------              ------------------
id                              id                               id
user_id (FK, unique)            billing_account_id (FK)          invoice_id (FK)
name                            idempotency_key (UNIQUE)          name
tax_number                      type (invoice|credit_note)        quantity
email                           related_invoice_id (self-FK)      unit
billing_address (JSON)          provider                          unit_price
provider_customer_refs (JSON)   provider_invoice_id (UNIQUE)      unit_price_type (net|gross)
                                 provider_customer_ref             vat_rate (pl. "27%")
                                 provider_status                   net_amount
                                 provider_attempted_at (lásd 4.)
                                 invoice_number                    gross_amount
                                 public_url                        comment
                                 status (pending|issued|sent|
                                         cancelled|failed)
                                 currency
                                 payment_method
                                 subtotal / tax / total (előjeles!)
                                 stripe_payment_intent_id
                                 stripe_subscription_id
                                 tax_country / card_country /
                                 ip_country (helybizonyíték, 3.)
                                 location_evidence_reviewed_at
                                 issued_at / cancelled_at
                                 failure_reason
                                 pdf_path (lásd 11. pont)
                                 cancellation_failed_at /
                                 cancellation_failure_reason
                                 send_failed_at / send_failure_reason
</code></pre>
<ul>
<li><code>provider_invoice_id</code> <strong>sosem</strong> a saját elsődleges kulcs - csak egy külső
referencia (indexelt, unique).</li>
<li><code>subtotal</code>/<code>tax</code>/<code>total</code> <strong>előjeles</strong> (<code>bigInteger</code>, nem <code>unsigned</code>), mert
egy sztornó (credit_note) sor negatív összeget tárol.</li>
<li>A sztornó <strong>új</strong> <code>Invoice</code> sorként jön létre (<code>type=credit_note</code>,
<code>related_invoice_id</code> → eredeti), nem az eredeti sor felülírásával - így
mindkét dokumentum önállóan lekérdezhető marad, ahogy a providernél is két
külön dokumentum keletkezik.</li>
</ul>
<h2>3. Folyamat</h2>
<ol>
<li><code>StripeWebhookController::handleCheckoutSessionCompleted()</code> /
<code>handleInvoicePaymentSucceeded()</code> (a meglévő Stripe/Cashier flow) sikeres
fizetés esetén meghívja <code>queueInvoiceForPayment()</code>-et, ami (amount &gt; 0
esetén) dispatchol egy <code>CreatePendingInvoiceJob</code>-ot - a webhook válasza
ettől függetlenül azonnal visszatér. Számlát kap az első előfizetési/egyszeri fizetés
(<code>checkout.session.completed</code>), a megújítás (<code>billing_reason=subscription_cycle</code>) és a
csomagváltás azonnal levont különbözete (<code>billing_reason=subscription_update</code>) - ez utóbbi korábban
kimaradt. Előfizetésnél a számlára a Stripe-számla kifizetéséből lekért PaymentIntent kerül
(<code>stripe_payment_intent_id</code>, lásd <a href="{{ route('admin.docs.payment') }}">{{ __('admin-docs.pages.payment.title', [], 'hu') }}</a> 1.4): erre
épül a visszatérítés (elállás, admin, önkéntes) és a helyesbítő számla párosítása, valamint a napi
egyeztetés <code>orphaned_payments</code> ellenőrzése. Az ezeken kívüli, kifizetett Stripe-számla (pl. a Dashboardon kézzel
kiállított <code>billing_reason=manual</code>, vagy <code>subscription_threshold</code>; a <code>subscription_create</code>-et a checkout
számlázza) számlát nem kap, de <code>one_time</code> fizetési rekord készül róla (<code>stripe_billing_reason</code> mezővel) és azonnali
hibajelzés megy - így az egyeztetés számla nélküli fizetésként jelzi. Korábban nyom nélkül maradt.</li>
<li><strong>Áfakulcs</strong> (<code>VatRateResolver</code>, a vevő <code>BillingAccount</code> számlázási címének országa alapján):
EU-n kívüli vevő (<code>invoicing.eu_member_states</code>-en kívül, pl. US, CA, AU) a tárgyi hatályon kívüli kódot kapja
(<code>invoicing.outside_eu_vat_code</code>, alapból <code>ÁTHK</code>) - a Stripe által esetleg beszedett helyi adó
(sales tax, GST) nem magyar áfa. EU-s vevőnél: a Stripe Tax által számolt kulcs (ha a Checkout Session-ön / Stripe-számlán
be volt kapcsolva, és a számítás le is zárult: <code>automatic_tax.status = complete</code>), különben az
<code>invoicing.vat_rates</code> tábla, végül a 27%. A Stripe 0%-át EU-s vevőnél nem vesszük át (figyelmeztetés a naplóba, és a
táblabeli kulcs érvényes): azt a Stripe nem szedte be (pl. hiányzik az adó-regisztráció a Stripe-ban, vagy hiányos a vevő
címe - <code>requires_location_inputs</code>). Korábban ilyenkor 0% került a magyar számlára és a NAV-hoz. A Stripe-kulcs az adó és az adó nélküli
összeg hányadosa (Checkout Session: <code>amount_total - total_details.amount_tax</code>; Stripe-számla:
<code>total_taxes</code> összege / <code>total_excluding_tax</code>). Korábban az <code>amount_subtotal</code>-lal osztottunk
(bruttó árnál az adót is tartalmazza: 25%-ból 20% lett), a megújításnál a basil API-verzió óta megszűnt <code>tax</code>
mezőt olvastuk, és EU-n kívül 27% került a számlára. Tört kulcs (pl. FI 25,5%) nem kerül a számlára: ilyenkor az ország
táblabeli kulcsa, annak hiányában a 27% érvényes.</li>
<li><strong>Helybizonyíték</strong>: EU-s elektronikus szolgáltatásnál a teljesítés helye a vevő országa, ezt bizonyítékkal kell
alátámasztani (100 000 € határon átnyúló B2C forgalom alatt egy, harmadik féltől származó bizonyíték elég, felette két,
egymásnak nem ellentmondó kell). A számlázási címet a vevő maga adja meg, ezért a számla három országot őriz:
<code>tax_country</code> (a számlázási cím országa, amiből az áfakulcs készült - pillanatkép, a cím később változhat),
<code>card_country</code> (a kártyát kibocsátó bank országa: a <code>CreatePendingInvoiceJob</code> után a
<code>RecordInvoiceCardCountryJob</code> kéri le a PaymentIntent utolsó terheléséből, <code>external</code> queue; a Stripe-nál
nem létező PaymentIntent és a nem kártyás fizetés üresen hagyja) és <code>ip_country</code> (a checkout indításakor a
megbízható edge által felismert ország, <code>LegalComplianceService::detectedRequestCountry()</code>, a fizetési rekord
<code>request_country</code> mezőjén át; előfizetés megújításánál az előfizetés korábbi számlájáé, vagyis az indító
eszközé). Ha a számlázási országot egyik sem erősíti meg, a napi egyeztetés jelzi (<code>location_evidence_mismatches</code>, 12.2) -
az áfakulcs ettől nem változik automatikusan, az admin dönt. A három mező a fiókadat-exportban is szerepel.</li>
<li>A <code>CreatePendingInvoiceJob</code> <strong>aszinkron</strong> hozza létre a <code>pending</code>
<code>Invoice</code> + <code>InvoiceItem</code> sort (<code>InvoiceService::createPendingInvoice()</code>) -
idempotens, <code>idempotency_key</code>-vel védve (<code>"stripe_checkout_session:{id}"</code>
vagy <code>"stripe_invoice:{id}"</code>). Korábban ez a lépés szinkron volt, a
webhook-kezelőben, minden hibáját (a <code>MissingBillingDetailsException</code>
kivételével) csendben, retry nélkül elnyelve - egy tranziens helyi hiba
(pl. DB-kapcsolat pont akkor esik ki) emiatt a számlázást véglegesen,
nyomtalanul elveszíthette. Most, mint minden más lépés, ez is a queue
backoff-jával automatikusan újrapróbálásra kerül (lásd a job docblockját).</li>
<li>Sikeres létrehozás után a job dispatchol egy <code>CreateInvoiceJob</code>-ot - ez is
<strong>aszinkron</strong>.</li>
<li>A job <code>InvoiceService::issueInvoice()</code>-on keresztül hívja az
<code>InvoiceProvider::createInvoice()</code>-t (a Billingo adapter ilyenkor előbb
létrehoz/újrahasznál egy Billingo "Partner"-t, majd létrehozza a
dokumentumot). A kártyás számla kifizetettként megy ki (<code>paid=true</code>, a Stripe már beszedte -
korábban „fizetendő” állapotban, határidővel). A <strong>teljesítési dátum a fizetés napja</strong>
(<code>invoices.paid_at</code>: a checkout eseményének ideje, illetve a Stripe-számla <code>status_transitions.paid_at</code>-ja),
nem a kiállításé - a számla késhet (Billingo-kiesés, újrapróbálás, utólag pótolt számlázási adat); korábban mindig a
kiállítás napja volt. Fizetési időpont nélküli számlánál a kiállítás napja marad. A Billingónak átadott minden dátum
(teljesítés, határidő, árfolyam-nap, a dokumentum-keresés napjai) <strong>budapesti idő szerint</strong> megy
(<code>BillingoInvoiceProvider::localDate()</code>): az app UTC-ben fut, így a helyi éjfél utáni egy-két órában fizetett
számla teljesítési dátuma korábban egy nappal korábbi lett, az elveszett válasz utáni keresés pedig nem találta a helyi
idő szerint már másnapi keltű számlát. Devizás (nem HUF) számlán a dokumentum a teljesítés napjának
forintárfolyamát kapja a Billingo árfolyam-végpontjáról (<code>GET /currencies</code>, MNB-árfolyam,
<code>conversion_rate</code>), mert az áfát forintban is fel kell tüntetni (Áfa tv. 80. §); korábban fixen 1 volt. Ha
az árfolyam nem kérdezhető le, a kiállítás tranziens hibával később újrapróbálódik, nem megy ki hibás
árfolyammal.</li>
<li>Siker esetén az <code>Invoice</code> <code>issued</code>-re vált, elmentjük a
<code>provider_invoice_id</code>/<code>invoice_number</code>/<code>public_url</code>-t, és a
<code>BillingAccount</code>-on gyorsítótárazzuk a Billingo partner-referenciát
(elkerülve a duplikált ügyfél-létrehozást a következő számlánál). A referencia törlődik, amikor a
számlán megjelenő vevőadat (név, adószám, cím, számlázási e-mail) megváltozik (<code>BillingAccount::booted()</code>):
a következő számla a friss adatokkal új partnert kap. Korábban az első számla partnere örökre megmaradt, így
név- vagy címváltozás után is a régi adatokkal mentek ki a számlák. (A változatlan cím újramentése nem
számít változásnak: a MySQL a JSON oszlopot normalizálva adja vissza, ezért a cím értékként hasonlítódik.)</li>
<li>Sztornózás: <code>InvoiceService::cancelInvoice()</code> (vagy <code>CancelInvoiceJob</code>) →
<code>InvoiceCancellationProvider::cancelInvoice()</code> → új <code>credit_note</code> Invoice.</li>
<li>Sikeres kiállítás/sztornózás után a <code>CreateInvoiceJob</code>/<code>CancelInvoiceJob</code>
az <code>ArchiveInvoicePdfJob</code> mellett egy <code>SendInvoiceJob</code>-ot is dispatchol -
ez küldi ki a számlát (vagy credit note-ot) e-mailben a vevőnek
(<code>InvoiceSendingProvider::sendInvoice()</code>) - a <strong>küldés pillanatában</strong> érvényes számlázási
e-mail-címre, annak hiányában a fiók e-mail-címére (korábban üres címzettlistával, így a Billingo partnernél az
első számlakor eltárolt, azóta esetleg megváltozott címre ment) -, és <code>sent</code>-re állítja az
<code>Invoice::$status</code>-t. Csendes no-op, ha az aktív provider nem támogatja
(ugyanaz a kapacitás-interfész minta, mint a PDF-archiválásnál).</li>
</ol>
<p>Ha a usernek nincs (vagy hiányos) <code>BillingAccount</code>-ja (név+cím kötelező),
<code>MissingBillingDetailsException</code> dobódik a <code>CreatePendingInvoiceJob</code>-on belül -
ilyenkor a számlázás egyszerűen kimarad, <code>Log::info</code>-val jelezve, a job NEM
próbálja újra (ez egy végleges, nem tranziens állapot). A számlázási adatokat
a user a <code>/billing</code> oldalon adja meg (a checkout indítása előtt a
<code>PaymentController</code> is megköveteli, és a hiányzó adat esetén ide irányít). Ha a
user mégis fizetett számlázási adat nélkül, a hiányzó számlát az
<code>InvoiceReconciliationService</code> <code>orphaned_payments</code> ellenőrzése veszi észre
(lásd 12. pont) - de ezt (a szándékos, emberi átvizsgálást igénylő eset
lévén) az <code>autoFix()</code> nem rekonstruálja automatikusan.</p>
<h2>4. Idempotencia és hibakezelés</h2>
<ul>
<li>
<p><strong>DB unique constraint</strong> (<code>invoices.idempotency_key</code>) - konkurrens/duplikált
webhook-hívás esetén is csak egy <code>Invoice</code> jön létre; verseny-helyzetben a
<code>Illuminate\Database\UniqueConstraintViolationException</code>-t elkapva a már
létrehozott sort adjuk vissza (nem hibázunk, nem duplikálunk).</p>
</li>
<li>
<p><strong>Job-szintű idempotencia</strong>: <code>CreateInvoiceJob</code> az <code>Invoice::$status</code>
alapján no-op, ha már nem <code>pending</code> - biztonságos duplán/egyszerre lefutni.</p>
</li>
<li>
<p><strong>Duplikált providerhívás elleni védelem</strong> (<code>InvoiceService::issueInvoice()</code>/
<code>cancelInvoice()</code>): a fenti job-szintű ellenőrzés ÖNMAGÁBAN nem elég egy
konkrét réshez - ha a Billingo-hívás sikeres, de az EZT KÖVETŐ helyi
véglegesítés (a <code>status</code> átállítása) hasal el (pl. DB-kapcsolat megszakad
pont akkor), a számla helyi állapota "pending" marad, egy queue-retry pedig
ÚJRA meghívná a providert - mivel a Billingo <code>createDocument()</code> hívás nem
kap idempotency-kulcsot, ez egy VALÓDI, duplikált számlát hozott volna
létre. Két védelem zárja ezt:</p>
<ol>
<li><code>Cache::lock()</code> (Redis-alapú, 5 perces TTL) - kizárja, hogy két folyamat
egyszerre dolgozzon ugyanazon a számlán (pl. egy retry ÉS az
<code>InvoiceReconciliationService::autoFix()</code> egyszerre).</li>
<li>A <code>provider_invoice_id</code> azonnali, önálló mentése a sikeres providerhívás
UTÁN, MIELŐTT bármi mást csinálnánk - egy következő próbálkozás ez
alapján <code>retrieveInvoice()</code>-t hív <code>createInvoice()</code> helyett, ha látja,
hogy a dokumentum már létrejött Billingónál.</li>
</ol>
<p><strong>Elveszett válasz (timeout, 5xx) utáni újrapróbálás</strong>: a fenti két védelem csak a SIKERES
providerhívás utáni hibát fedi le. Ha a Billingo kiállította a számlát, de a válasz nem érkezett meg (kliensoldali
timeout, hálózati hiba, 5xx), korábban az újrapróbálás egy második, a NAV-nak is bejelentett számlát állított ki.
Ezt az <code>App\Contracts\InvoiceRecoveryProvider</code> képesség zárja (<code>InvoiceService::createAtProvider()</code>):</p>
<ol>
<li>az ügyfelet (Billingo partner) a kiállítás <strong>előtt</strong> oldjuk fel (<code>ensureCustomer()</code>) és mentjük el a
<code>BillingAccount</code>-on - az újrapróbálás így ugyanazt a partnert használja;</li>
<li>a kísérlet idejét a hívás előtt rögzítjük (<code>invoices.provider_attempted_at</code>);</li>
<li>a provider a dokumentum megjegyzésébe az <code>idempotency_key</code>-ből képzett rövid jelölőt ír (<code>Ref: </code> + a kulcs
SHA-256-jának első 16 karaktere - a nyers kulcs Stripe-azonosítókat tartalmaz, azok nem kerülnek a vevő
számlájára), és ha egy korábbi kísérlet után (<code>provider_attempted_at</code> megvan, <code>provider_invoice_id</code> még nincs)
újrapróbálunk, előbb a partner kísérlet óta kiállított dokumentumai között keres e jelölő alapján
(<code>findDocumentByReference()</code>, <code>GET /documents?partner_id=...&amp;start_date=...&amp;end_date=...</code>); ha megvan, azt
veszi át, és csak ha nincs, állít ki újat.</li>
</ol>
<p>Ugyanez a minta védi a részleges helyesbítő számlát (<code>issuePartialCreditNote()</code>, az eredeti számla
partnerénél keres). A Billingo HTTP-kliensnek timeoutja is van (<code>BILLINGO_HTTP_CONNECT_TIMEOUT</code>, alapból 5 mp,
<code>BILLINGO_HTTP_TIMEOUT</code>, alapból 30 mp) - korábban nem volt, egy beragadt kérés a queue worker
job-timeoutjáig fogta a workert.</p>
<p>Sztornózásnál (<code>cancelInvoice()</code>) a második védelem a credit note saját
<code>idempotency_key</code>-je (<code>{eredeti_key}:cancellation</code>) alapján működik - lásd
a metódus docblockját arról is, miért NEM azonos szintű a maradék kockázat
(egy nagyon ritka, tranzakció-közbeni összeomlás esetén a Billingo egy
ismételt sztornó-kísérletet BIZTONSÁGOSAN elutasít, nem duplikál). Ha a Billingo elvégezte a sztornót, de a válasz nem
ért vissza (timeout, 5xx), az újrapróbálás a sztornó hívás <strong>előtt</strong> megkeresi a már létező sztornó-dokumentumot
(<code>InvoiceRecoveryProvider::findCancellationDocument()</code>: a számla lekérdezése, <code>cancelled</code> jelző, majd a
partner <code>cancellation</code> típusú dokumentumai között az eredetire hivatkozó), és azt veszi át - nem sztornóz újra, így a számla
nem marad tartósan „sikertelen sztornó”. Ugyanígy átvesszük a Billingóban kézzel sztornózott számla sztornóját. Ha a számla
sztornózva van, de a sztornó-dokumentum nem található, a számla <code>cancellation_failed_at</code> jelzést kap (kézi rendezés), újabb sztornó hívás nem indul.
<strong>Sandboxban még ellenőrizendő</strong> (nem tesztelhető mockkal): hogy a Billingo a sztornó-dokumentum <code>related_documents</code> mezőjében
tényleg az eredeti számlára hivatkozik-e, és a <code>GET /documents</code> <code>type=cancellation</code> szűrője visszaadja-e a dokumentumot.
Lásd <code class="doc-ref" title="tests/Feature/Billing/InvoiceServiceTest.php">tests/Feature/Billing/InvoiceServiceTest.php</code>
a konkurencia- és retry-teszteket.</p>
</li>
<li>
<p><strong>Tranziens vs. permanens hiba</strong>: a <code>BillingoInvoiceProvider</code> a Billingo
válasz HTTP státuszkódja (<code>Swagger\Client\ApiException::getCode()</code>) alapján
dönt:</p>
<ul>
<li><code>0</code>, <code>408</code>, <code>429</code>, <code>5xx</code> → <code>InvoiceProviderUnavailableException</code>
(tranziens) - a job <strong>újradobja</strong>, a queue backoff szerint újrapróbálja
(<code>10s, 30s, 2perc, 10perc, 30perc, 1óra, 3óra, 6óra</code>, 8 próbálkozásig -
lásd <code>CreateInvoiceJob</code>/<code>CancelInvoiceJob</code> <code>$tries</code>/<code>backoff()</code>).</li>
<li><code>404</code> → <code>InvoiceNotFoundException</code>.</li>
<li>egyéb <code>4xx</code> → <code>InvoiceValidationException</code> (permanens) - a job <strong>nem</strong>
dobja tovább, hanem <code>failed</code> állapotba teszi az Invoice-t
(<code>failure_reason</code> mezővel), hogy emberi beavatkozással legyen kezelhető.</li>
</ul>
</li>
<li>
<p>A Billingo konkrét hibaüzenete/válasza <strong>sosem</strong> kerül ki a domain rétegbe -
csak a saját, provider-független kivétel-típusaink egyike, saját üzenettel.</p>
</li>
</ul>
<h2>5. Billingo-specifikus részletek</h2>
<ul>
<li>Csomag: <a href="https://github.com/deviddev/billingo-api-v3-php-sdk" target="_blank" rel="noopener noreferrer"><code>deviddev/billingo-api-v3-php-sdk</code></a>
(a Billingo hivatalos SwaggerHub OpenAPI spec-jéből generált PHP kliens,
<code>composer.json</code>-ban rögzítve <code>^0.3.0</code>).</li>
<li><strong>Nyers Swagger klienst használunk</strong> (nem a magasabb szintű
<code>deviddev/billingo-api-v3-wrapper</code> Laravel csomagot), mert az utóbbi minden
hibát egyetlen <code>BillingoApiException</code>-né olvaszt (elveszik a HTTP
státuszkód) - nekünk a pontos tranziens/permanens osztályozáshoz kell a
<code>Swagger\Client\ApiException::getCode()</code>.</li>
<li><code>BILLINGO_BLOCK_ID</code> / <code>BILLINGO_BANK_ACCOUNT_ID</code>: <strong>fiók-szintű</strong>
Billingo beállítások (Billingo Dashboard &gt; Beállítások &gt; Számlatömbök,
Bankszámlák) - nem API-n keresztül, hívásonként megadható értékek.</li>
<li>Fizetési mód leképezés: <code>InvoicePaymentMethod::Card</code> → Billingo
<code>online_bankcard</code> (mivel Stripe Checkout-on keresztüli kártyás fizetésről
van szó).</li>
</ul>
<h2>6. Tesztelés</h2>
<h3>6.1 Automatizált tesztek</h3>
<ul>
<li><code class="doc-ref" title="tests/Feature/Billing/InvoiceServiceTest.php">tests/Feature/Billing/InvoiceServiceTest.php</code> -
<code>InvoiceService</code> teljes viselkedése <code>FakeInvoiceProvider</code>-rel: hiányos
billing adat elutasítása, összeg-számítás (net/gross/áfa bontás),
idempotencia, kiállítás, sztornózás + credit note linkelés, "csak issued
számla sztornózható" szabály, "provider nem támogatja a sztornózást" eset.</li>
<li><code class="doc-ref" title="tests/Feature/Billing/CreateInvoiceJobTest.php">tests/Feature/Billing/CreateInvoiceJobTest.php</code>,
<code class="doc-ref" title="tests/Feature/Billing/CancelInvoiceJobTest.php">CancelInvoiceJobTest.php</code> -
a jobok idempotenciája, permanens hiba → <code>failed</code> (nem dob tovább), tranziens
hiba → továbbdobás (queue retry).</li>
<li><code class="doc-ref" title="tests/Feature/Billing/ArchiveInvoicePdfJobTest.php">tests/Feature/Billing/ArchiveInvoicePdfJobTest.php</code> -
a PDF letöltése/archiválása <code>Storage::fake('s3_invoices')</code>-zal, idempotencia
(már archivált számla no-op), "provider nem támogatja a PDF letöltést" eset,
"provider oldalon már nem létezik a dokumentum" eset, tranziens hiba →
továbbdobás.</li>
<li><code class="doc-ref" title="tests/Feature/Billing/SendInvoiceJobTest.php">tests/Feature/Billing/SendInvoiceJobTest.php</code> -
az e-mailes kiküldés + <code>status=sent</code> átállás, idempotencia (már elküldött
számla no-op), "provider nem támogatja a kiküldést" eset, "provider oldalon
már nem létezik a dokumentum" eset, tranziens hiba → továbbdobás.</li>
<li><code class="doc-ref" title="tests/Feature/Billing/CreatePendingInvoiceJobTest.php">tests/Feature/Billing/CreatePendingInvoiceJobTest.php</code> -
a "pending" Invoice aszinkron létrehozása, hiányos billing-profil eset,
nulla összeg, ismeretlen user, idempotencia.</li>
<li><code class="doc-ref" title="tests/Feature/Billing/InvoiceReconciliationServiceTest.php">tests/Feature/Billing/InvoiceReconciliationServiceTest.php</code> -
<code>autoFix()</code> mindegyik kategóriája (állapot-visszaállítás + job-újradispatch).</li>
<li><code class="doc-ref" title="tests/Feature/ReconcileInvoicesCommandTest.php">tests/Feature/ReconcileInvoicesCommandTest.php</code> -
a teljes parancs valódi (sync queue-val futó, nem fake-elt) önjavítási
forgatókönyvekkel: a mögöttes hiba megszűnt → néma önjavítás, tartósan
fennáll → riasztás.</li>
</ul>
<p>Egyik teszt sem hív valódi Billingo API-t/S3-at - mindegyik az
<code>App\Services\FakeInvoiceProvider</code>-t (vagy egy anonymous class
minimál-implementációt) köti be <code>$this-&gt;app-&gt;instance(InvoiceProvider::class, ...)</code>-tal.</p>
<p>Futtatás:</p>
<pre class="doc-code"><code class="language-bash">docker compose exec monitoring-php php artisan test --filter=Billing
</code></pre>
<h3>6.2 Amit NEM fed le automatizált teszt</h3>
<p>A <code>BillingoInvoiceProvider</code> valódi HTTP-hívásait (a Swagger SDK-n keresztül)
<strong>élőben, kézzel</strong> ellenőriztem érvénytelen API kulccsal (valós hálózati
hívás a <code>api.billingo.hu</code>-ra, elutasítás, helyes <code>InvoiceValidationException</code>
fordítás) - de ez nincs az automatizált suite-ban, mert valós hálózati
függőség + credential kellene hozzá. <strong>Éles bevezetés előtt javasolt</strong> a
Billingo tesztfiókjával (ha van ilyen náluk) vagy egy óvatos, korlátozott
éles teszttel egyszer végigfuttatni a teljes <code>createInvoice</code> → <code>cancelInvoice</code>
→ <code>downloadPdf</code> láncot.</p>
<h3>6.3 Ismert, ártalmatlan mellékhatás</h3>
<p>A <code>deviddev/billingo-api-v3-php-sdk</code> PHP 5.5+ célra generált kód, PHP 8.4/8.5
alatt több <code>E_DEPRECATED</code> figyelmeztetést dob (implicit nullable paraméterek,
<code>ArrayAccess</code> return type-ok). Ez <strong>nem hiba</strong>, a hívások helyesen lefutnak -
de ha a projekt hibabejelentője <code>E_DEPRECATED</code> szintet is
naplózza, ez zajt okozhat a hibakövetőben. Ha ez gondot okoz, érdemes a log
szűrést a Billingo SDK névterére (<code>Swagger\Client\*</code>) beállítani, vagy egy
frissebb (ha lesz) SDK verzióra váltani.</p>
<h2>7. Hogyan adj hozzá egy másik providert (pl. Számlázz.hu)</h2>
<ol>
<li>Hozz létre egy <code>App\Services\SzamlazzInvoiceProvider</code>
osztályt, ami implementálja az <code>InvoiceProvider</code> interfészt (+ opcionálisan
<code>InvoiceCancellationProvider</code> / <code>InvoicePdfProvider</code> / <code>InvoiceSendingProvider</code>-t,
amit a Számlázz.hu API ténylegesen támogat).</li>
<li>A <code>CreateInvoiceData</code> → Számlázz.hu API request leképezést <strong>kizárólag</strong>
ebben az osztályban végezd - a domain/application réteget nem érinti.</li>
<li><code>config/invoicing.php</code>-ban vegyél fel egy <code>'szamlazz' =&gt; ['api_key' =&gt; env('SZAMLAZZ_API_KEY')]</code>
szekciót.</li>
<li><code>App\Providers\BillingServiceProvider::register()</code>-ben egészítsd ki a
<code>match</code>-et egy <code>'szamlazz' =&gt; new SzamlazzInvoiceProvider(config('invoicing.szamlazz'))</code>
ággal.</li>
<li><code>.env</code>: <code>INVOICE_PROVIDER=szamlazz</code> + <code>SZAMLAZZ_API_KEY=...</code>.</li>
</ol>
<p><strong>Ennyi.</strong> Az <code>InvoiceService</code>, a queue jobok, a <code>StripeWebhookController</code>
egyetlen sora sem változik, mert mindenhol csak az <code>InvoiceProvider</code>
interfészt ismerik.</p>
<h2>8. Migrációk</h2>
<pre class="doc-code"><code class="language-bash">docker compose exec monitoring-php php artisan migrate
</code></pre>
<p>Táblák: <code>billing_accounts</code>, <code>invoices</code>, <code>invoice_items</code> (lásd a
<code>create_billing_accounts_table</code>, <code>create_invoices_table</code>,
<code>create_invoice_items_table</code> migrációkat).</p>
<h2>9. Szükséges env/config változók</h2>
<pre class="doc-code"><code>INVOICE_PROVIDER=billingo        # vagy "null" teszteléshez (FakeInvoiceProvider)
INVOICE_CURRENCY=HUF
INVOICE_LANGUAGE=en              # tartalék nyelv: alapból a vevő app-locale-ja (User::$locale) számít
INVOICE_DUE_DAYS=8
INVOICE_DEFAULT_VAT_RATE=27%
INVOICE_OUTSIDE_EU_VAT_CODE=ÁTHK

BILLINGO_API_KEY=                # Billingo Dashboard &gt; API kulcsok
BILLINGO_BLOCK_ID=                # Billingo Dashboard &gt; Számlatömbök
BILLINGO_BANK_ACCOUNT_ID=         # Billingo Dashboard &gt; Bankszámlák (opcionális)
BILLINGO_HTTP_CONNECT_TIMEOUT=5   # mp, lásd 4. pont
BILLINGO_HTTP_TIMEOUT=30          # mp, lásd 4. pont
</code></pre>
<h2>10. Éles bevezetés előtt még hátravan</h2>
<ul>
<li><input checked disabled type="checkbox"> <strong>Admin-jogosultság az <code>/admin/*</code> route-okra</strong> - kész, lásd 12.5 pont.</li>
<li><input checked disabled type="checkbox"> <strong>Billing-adat megadási felület</strong> - <code>/billing</code> (<code>billing.edit</code>/<code>billing.update</code>),
lásd fent. Enélkül továbbra is <code>MissingBillingDetailsException</code> miatt kimarad
a számlázás - de a user most már saját maga ki tudja tölteni.</li>
<li><input disabled type="checkbox"> Valós <code>BILLINGO_API_KEY</code>/<code>BILLINGO_BLOCK_ID</code>/<code>BILLINGO_BANK_ACCOUNT_ID</code>
beállítása éles Billingo fiókból.</li>
<li><input disabled type="checkbox"> A <code>CreateInvoiceJob</code>/<code>CancelInvoiceJob</code> valós worker-rel való
lefuttatásának ellenőrzése (<code>php artisan queue:work</code>), nem csak szinkron
<code>-&gt;handle()</code> hívással, ahogy a tesztek teszik.</li>
<li><input disabled type="checkbox"> Végigfuttatni egyszer a teljes láncot valódi (vagy Billingo teszt-)
API kulccsal, mielőtt élesben minden fizetés valódi számlát generál.</li>
<li><input disabled type="checkbox"> Ha jogi/számviteli követelmény, a magyar NAV Online Számla adatszolgáltatást
a Billingo maga intézi (automatikusan jelenti a NAV felé kiállított
magyar számlákat) - ezt érdemes megerősíteni a Billingo fiók
beállításaiban, ez a modul nem kezeli külön.</li>
<li><input disabled type="checkbox"> <strong><code>AWS_INVOICES_BUCKET</code></strong> beállítása (vagy hagyd üresen, ekkor az <code>AWS_BUCKET</code>-et használja) - lásd 11. pont. @include('admin.docs.partials.aws-key-check')</li>
</ul>
<h2>11. Számla PDF archívum (S3)</h2>
<p>Minden sikeresen kiállított számla (<code>CreateInvoiceJob</code>) és sztornó
(<code>CancelInvoiceJob</code>) után dispatch-elődik egy <span class="doc-ref" title="app/Jobs/ArchiveInvoicePdfJob.php"><code>ArchiveInvoicePdfJob</code></span>,
ami letölti a PDF-et a providertől (<code>InvoicePdfProvider::downloadPdf()</code>) és
elmenti az <code>s3_invoices</code> diszkre (lásd <code class="doc-ref" title="config/filesystems.php">config/filesystems.php</code>),
az <code>Invoice::pdf_path</code> mezőbe írva az elérési utat.</p>
<p><strong>Miért kell ez a <code>public_url</code> mellé</strong> (ami a Billingo-nál hosztolt, azonnal
elérhető linket tárolja, és a felhasználói felületen ("Megtekintés" gomb, lásd
<code class="doc-ref" title="resources/views/billing/invoices.blade.php">resources/views/billing/invoices.blade.php</code>)
továbbra is ezt használjuk, mert egyszerűbb/gyorsabb, mint egy saját
PDF-kiszolgáló végpontot építeni): a <code>public_url</code> és annak elérhetősége a
providernél (Billingo-nál) tárolt adat, aminek a hosszú távú megőrzése,
elérhetősége a mi kontrollunkon kívül eső tényezőktől függ (Billingo-oldali
megőrzési politika, API-kulcs visszavonás, providerváltás). Egy kiállított
számla viszont jogi megőrzési kötelezettség alá esik (Magyarországon a
számviteli törvény szerint jellemzően <strong>8 év</strong>) - ezért kell egy, a
providertől teljesen független, saját másolat is.</p>
<p><strong>Tervezési döntések:</strong></p>
<ul>
<li><strong>Külön job, nem a kiállítás/<code>InvoiceService</code> része</strong> - egy lassú/sikertelen
PDF-letöltés/S3-írás sose akadályozza vagy késleltesse magának a számlának a
tényleges kiállítását (ami a providernél már megtörtént, visszafordíthatatlan
esemény).</li>
<li><strong>Capability-check</strong> (<code>$provider instanceof InvoicePdfProvider</code>) - ha egy
jövőbeli provider (lásd 7. pont) nem támogatja a PDF-letöltést, a job
csendben no-op, nem hiba.</li>
<li><strong>Idempotens</strong> (<code>Invoice::$pdf_path</code> alapján no-op, ha már archiválva van) -
biztonságos duplán/egyszerre lefutni.</li>
<li><strong>Privát, nem publikus disk</strong> - a PDF személyes adatokat (név, cím) tartalmaz,
az <code>s3_invoices</code> disk nem publikus (nincs <code>visibility =&gt; public</code>), ugyanúgy,
mint az <code>s3_audits</code> audit log archívum.</li>
</ul>
<h2>12. Egyeztetés (reconciliation) és kézi admin visszatérítés</h2>
<h3>12.1 Miért kell egyeztetés</h3>
<p>A <code>StripeWebhookController</code> <strong>szándékosan</strong> elnyeli a saját (számla-kiállítás/
archiválás/kiküldés/sztornó) hibáit, és a webhook válaszát mindig 200-ra
állítja (lásd <a href="{{ route('admin.docs.payment') }}">{{ __('admin-docs.pages.payment.title', [], 'hu') }}</a> 1.6 pont) -
ez elkerüli a felesleges Stripe-retry-kat egy csak-naplózási hiba miatt, de
azzal a mellékhatással jár, hogy egy <strong>sikeres Stripe-fizetéshez tartozó
számla kiállítása/archiválása/kiküldése/sztornója csendben, véglegesen
elmaradhat</strong>, és eddig semmi nem vette ezt észre. Erre a "vak foltra" épül
az <code>InvoiceReconciliationService</code>.</p>
<h3>12.2 Mit ellenőriz</h3>
<p><code>InvoiceReconciliationService::reconcile()</code> tizenhat ellenőrzést fut le és ad
vissza egy tömbben (az utolsó három a Stripe-oldali egyeztetés eredménye, lásd 12.2a):</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Ellenőrzés</th>
<th>Módszer</th>
<th>Küszöb</th>
</tr>
</thead>
<tbody>
<tr>
<td>Véglegesen sikertelen számla-kiállítás</td>
<td><code>Invoice::status = failed</code></td>
<td>-</td>
</tr>
<tr>
<td>"Pending" állapotban ragadt</td>
<td><code>status = pending</code>, <code>created_at</code> régebbi</td>
<td>2 óra</td>
</tr>
<tr>
<td>Nincs archivált PDF</td>
<td><code>type = invoice</code>, <code>issued_at</code> régebbi, <code>pdf_path</code> üres</td>
<td>2 óra</td>
</tr>
<tr>
<td>Nincs kiküldve a vevőnek</td>
<td><code>type = invoice</code>, <code>status = issued</code>, <code>issued_at</code> régebbi</td>
<td>2 óra</td>
</tr>
<tr>
<td>Sikertelen sztornó</td>
<td><code>cancellation_failed_at</code> kitöltve</td>
<td>-</td>
</tr>
<tr>
<td>Véglegesen sikertelen kiküldés</td>
<td><code>send_failed_at</code> kitöltve</td>
<td>-</td>
</tr>
<tr>
<td>Véglegesen sikertelen részleges helyesbítő számla</td>
<td><code>type = credit_note</code>, <code>status = failed</code></td>
<td>-</td>
</tr>
<tr>
<td>"Pending" állapotban ragadt részleges helyesbítő számla</td>
<td><code>type = credit_note</code>, <code>status = pending</code>, <code>created_at</code> régebbi</td>
<td>2 óra</td>
</tr>
<tr>
<td>Sikeres fizetés, nincs számla</td>
<td>DynamoDB <code>payments</code> (<code>succeeded</code>) ⇄ MySQL <code>invoices</code> keresztellenőrzés</td>
<td>30 nap (ablak)</td>
</tr>
<tr>
<td>Visszatérítés helyesbítő számla nélkül</td>
<td><code>refunds.invoice_id</code> üres (a visszatérítéskor a kifizetésnek nem volt kiállított számlája), <code>created_at</code> régebbi</td>
<td>2 óra</td>
</tr>
<tr>
<td>A számla összege eltér a beszedettől</td>
<td><code>invoices.provider_total</code> (a Billingón kiállított bruttó végösszeg) ≠ <code>total</code> (a Stripe-on beszedett összeg)</td>
<td>30 nap (ablak)</td>
</tr>
<tr>
<td>A vevő helyét nem erősíti meg bizonyíték (<code>location_evidence_mismatches</code>)</td>
<td>kiállított számla, ahol a <code>tax_country</code>-t sem a <code>card_country</code>, sem az <code>ip_country</code> nem erősíti meg (eltér vagy üres), és nincs átnézve -
a vevő ugyanazon <code>tax_country</code> + <code>card_country</code> párosának átnézett számlája a későbbieket is lefedi; a bizonyíték nélküli (régebbi) sorokat nem vizsgálja</td>
<td>2 óra (a kártya-ország utólag kerül a sorra), 30 nap (ablak)</td>
</tr>
<tr>
<td>Utólag meghiúsult visszatérítés (<code>failed_refunds</code>)</td>
<td><code>refunds.status = failed</code> (a <code>refund.failed</code> webhook állítja be); az admin „Rendeztem” gombja <code>failed_reviewed</code>-re állítja</td>
<td>-</td>
</tr>
<tr>
<td>Stripe-terhelés, nincs hozzá számla (<code>stripe_unrecorded_charges</code>)</td>
<td>Stripe <code>charges</code> (sikeres, <code>amount &gt; 0</code>) ⇄ <code>invoices.stripe_payment_intent_id</code> - lásd 12.2a</td>
<td>2 óra, 30 nap (ablak)</td>
</tr>
<tr>
<td>Stripe-visszatérítés és helyesbítők eltérnek (<code>stripe_refund_mismatches</code>)</td>
<td>Stripe <code>refunds</code> összege ⇄ a számlához kiállított helyesbítők összege - lásd 12.2a</td>
<td>2 óra, 30 nap (ablak)</td>
</tr>
<tr>
<td>A Stripe-egyeztetés nem futott le (<code>stripe_check_errors</code>)</td>
<td>a Stripe-lekérdezés hibája (pl. hibás kulcs, hálózat)</td>
<td>-</td>
</tr>
</tbody>
</table></div>
<h3>12.2a Stripe-oldali egyeztetés</h3>
<p>A fenti ellenőrzések többsége a saját adatainkból (Invoice sor, DynamoDB fizetési napló) indul, ezért ha a webhook
<strong>egyáltalán nem érkezik meg</strong> (rossz <code>STRIPE_WEBHOOK_SECRET</code>, fel nem iratott esemény, vagy a Stripe
néhány nap hiba után letiltja a végpontot), a pénz beérkezik, de nálunk semmi nem jelez. Ezt fedi a
<code>StripeLedgerReconciliationService</code>: a napi parancs elején <strong>egyszer</strong> lefut (<code>refresh()</code>), a Stripe utolsó N napjának
(<code>INVOICE_RECONCILIATION_STRIPE_WINDOW_DAYS</code>, alapból a <code>report_window_days</code>, 30) terheléseit és visszatérítéseit olvassa
(100 elem/oldal, ezért nagy forgalomnál ez adja a futásidőt), és az eredményt 3 napra a cache-be teszi. A <code>reconcile()</code>, az admin oldal és a
„settle” ciklus csak ezt a cache-elt eredményt olvassa (Stripe-hívás nélkül), az admin oldal a futás idejét is mutatja.</p>
<ul>
<li><strong>Terhelések:</strong> minden sikeres, 2 óránál régebbi, pozitív összegű terheléshez kell lennie <code>invoices.stripe_payment_intent_id</code> sornak.
Ami az <code>orphaned_payments</code>-ben már szerepel, azt nem sorolja kétszer.</li>
<li><strong>Visszatérítések:</strong> az ablakban érintett PaymentIntent-ekre a Stripe-on visszautalt összeg (<code>succeeded</code>/<code>pending</code>) egyenlő kell legyen a számlához kiállított
helyesbítők (sztornó + részleges) összegével - mindkét irányban jelez (elmaradt helyesbítés; vagy több helyesbítve, mint ami ténylegesen visszament, pl. utólag meghiúsult visszatérítés).
Kihagyja, amit más ellenőrzés már jelez: helyesbítő nélküli (halasztott) visszatérítés, meghiúsult visszatérítés, ragadt/hibás helyesbítő vagy sztornó, számla nélküli kifizetés.</li>
<li><strong>Hibakezelés:</strong> ha a Stripe-lekérdezés elhasal, az eredménybe <code>stripe_check_errors</code> kerül (és riaszt) - nem „nincs eltérés”.</li>
<li>Nincs automatikus javítás: az admin a Stripe Dashboard Webhooks oldalán megnézi a végpont állapotát, a hiányzó eseményt újraküldi (Resend), vagy a számlát kézzel pótolja.</li>
<li>Kikapcsolható: <code>INVOICE_RECONCILIATION_STRIPE_CHECK_ENABLED=false</code> (a tesztek is így futnak); <code>STRIPE_SECRET</code> nélkül magától kimarad.</li>
</ul>
<h3>12.3 Hogyan fut, hogyan riaszt</h3>
<p><code>php artisan invoices:reconcile</code> (<code>app/Console/Commands/ReconcileInvoicesCommand.php</code>)
<strong>naponta ütemezve</strong> (<code class="doc-ref" title="routes/console.php">routes/console.php</code>,
<code>withoutOverlapping()-&gt;onOneServer()-&gt;runInBackground()</code>).</p>
<p>Ha bármelyik ellenőrzés talál eltérést, a parancs <strong>először automatikusan
megpróbálja javítani</strong> (<code>InvoiceReconciliationService::autoFix()</code>) - a
kiállítást/archiválást/kiküldést/sztornózást a meglévő (idempotens) jobokkal
(<code>CreateInvoiceJob</code>, <code>ArchiveInvoicePdfJob</code>, <code>SendInvoiceJob</code>,
<code>CancelInvoiceJob</code>) újra dispatch-eli:</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Kategória</th>
<th>Automatikus javítás</th>
</tr>
</thead>
<tbody>
<tr>
<td>Véglegesen sikertelen számla-kiállítás</td>
<td><code>status</code> → <code>pending</code>, <code>failure_reason</code> törlése, <code>CreateInvoiceJob</code> újra</td>
</tr>
<tr>
<td>"Pending" állapotban ragadt</td>
<td><code>CreateInvoiceJob</code> újra (állapot nem változik)</td>
</tr>
<tr>
<td>Nincs archivált PDF</td>
<td><code>ArchiveInvoicePdfJob</code> újra</td>
</tr>
<tr>
<td>Nincs kiküldve a vevőnek</td>
<td><code>SendInvoiceJob</code> újra</td>
</tr>
<tr>
<td>Sikertelen sztornó</td>
<td><code>cancellation_failed_at</code>/<code>_reason</code> törlése, <code>CancelInvoiceJob</code> újra</td>
</tr>
<tr>
<td>Véglegesen sikertelen kiküldés</td>
<td><code>send_failed_at</code>/<code>_reason</code> törlése, <code>SendInvoiceJob</code> újra</td>
</tr>
<tr>
<td>Sikertelen / ragadt részleges helyesbítő számla</td>
<td>lásd <code>autoFix()</code> docblockja (a meglévő <code>CreatePartialCreditNoteJob</code> újra-dispatchelése)</td>
</tr>
<tr>
<td>Sikeres fizetés, nincs számla</td>
<td><strong>NINCS automatizálva</strong> - lásd <code>autoFix()</code> docblockja: ehhez egy valós pénzügyi dokumentumot kellene utólag, emberi ellenőrzés nélkül rekonstruálni egy már eleve rendellenes esetből</td>
</tr>
<tr>
<td>Utólag meghiúsult visszatérítés / a Stripe-oldali ellenőrzések</td>
<td><strong>NINCS automatizálva</strong> - emberi döntés (a pénz másképp visszajuttatása, a helyesbítő egyeztetése a könyvelővel, a hiányzó webhook-esemény újraküldése); a meghiúsult visszatérítést az Egyeztetés oldal „Rendeztem” gombja jelöli átnézettnek (<code>POST /admin/reconciliation/refunds/{refund}/failure-reviewed</code>)</td>
</tr>
<tr>
<td>A számla összege eltér / a vevő helyét nem erősíti meg bizonyíték</td>
<td><strong>NINCS automatizálva</strong> - emberi döntés: sztornó és új számla (a vevő a <code>/billing</code> címét javítja), vagy a helybizonyítéknál
„Átnéztem, rendben” az Egyeztetés oldalon (<code>POST /admin/reconciliation/invoices/{invoice}/location-evidence-reviewed</code>,
<code>location_evidence_reviewed_at</code>, a módosítási naplóba kerül)</td>
</tr>
</tbody>
</table></div>
<p>A jobok aszinkronok (queue) - a parancs ezután rövid, korlátozott ideig vár
(<code>waitForFixesToSettle()</code>, alapból max. 120 mp, 15 mp-enként újraellenőrizve,
<code>config('invoicing.reconciliation.*')</code>-tal hangolható), majd <strong>csak azt</strong>
jelzi emailben (<code>config('mail.error_addresses')</code>, env <code>MAIL_ERROR_ADDRESSES</code>,
<code>InvoiceReconciliationAlert</code>), ami az automatikus javítás UTÁN is fennáll -
ha minden eltérés magától rendbe jött, egyáltalán nem küld emailt. Ha nincs
címzett beállítva (pl. lokál/dev környezetben), csak a konzol/log jelzi, a
parancs nem hasal el. Lásd <code class="doc-ref" title="tests/Feature/ReconcileInvoicesCommandTest.php">tests/Feature/ReconcileInvoicesCommandTest.php</code>
valódi (nem fake-elt queue-val futó) önjavítási forgatókönyvekkel.</p>
<p>Ugyanennek az (automatikus javítás előtti, nyers) eredménynek egy élő,
azonnali nézete a <code>GET /admin/reconciliation</code> (<code>AdminReconciliationController</code>)</p>
<ul>
<li>ez a GET-oldal szándékosan nem hívja az <code>autoFix()</code>-et (side-effect-mentes
marad egy egyszerű oldalmegtekintés).</li>
</ul>
<h3>12.4 Kézi admin visszatérítés (support-esetek)</h3>
<p>A <code>VoluntaryRefundService::refundCurrentPeriod()</code> (lásd <a href="{{ route('admin.docs.payment') }}">{{ __('admin-docs.pages.payment.title', [], 'hu') }}</a>
1.4b pont) önkiszolgáló, kizárólag az automatikusan számolt időarányos
összegre korlátozott. Support-esetekhez (téves duplikált terhelés,
jóindulati gesztus, jogvita rendezése), amikor <strong>tetszőleges</strong> összeget kell
visszatéríteni, az <code>AdminRefundController</code> (<code>GET</code>/<code>POST /admin/refunds</code>)
ugyanazt a Stripe-refund + helyesbítő számla + <code>PaymentRecordService</code>-napló
mintát követi, csak admin által megadott, tetszőleges összeggel.</p>
<p><strong>Appon kívül (a Stripe Dashboardon) indított visszatérítés:</strong> a <code>charge.refunded</code> webhook 10 perc
késleltetéssel elindítja a <code>DocumentExternalRefundsJob</code>-ot (<code>external</code> queue). A job lekéri a terhelés
visszatérítéseit (<code>refunds-&gt;all(['charge' =&gt; ...])</code>), és amelyikhez nincs <code>Refund</code>-sor (az appból indított
visszatérítés - önkéntes, elállás, admin - a Stripe-hívás után azonnal ír ilyet, és maga helyesbít), arra
<code>Refund</code>-sort ír (<code>reason=support</code>, <code>rule_code=ADMIN_DISCRETIONARY</code>, <code>metadata.source=stripe_dashboard</code>) és
helyesbítő számlát vagy teljes sztornót indít (<code>dispatchRefundDocument()</code>, kulcs: <code>stripe_refund:{re_...}</code>). A
késleltetés azért kell, hogy az appból indított visszatérítés <code>Refund</code>-sora addigra biztosan létrejöjjön (a
<code>provider_refund_id</code> egyedi, így egy párhuzamos futás sem helyesbít kétszer). Ha a számla már teljesen helyesbítve
van, a <code>Refund</code>-sor megmarad, dokumentum nem készül, és a hibajelentő jelez. Korábban ilyenkor csak egy fizetési
napló-sor készült, a számla helyesbítése elmaradt.</p>
<p><strong>Visszatérítés a számla kiállítása előtt:</strong> ha a visszatérítés (önkéntes vagy Stripe Dashboardon indított) idején a
kifizetésnek még nincs kiállított számlája (a számla-job még fut, a Billingo nem elérhető, vagy hiányzik a számlázási adat), a
<code>Refund</code>-sor <code>invoice_id</code> nélkül jön létre, és helyesbítés nem indul. A <code>CreateInvoiceJob</code> a kiállítás után
<code>InvoiceService::documentDeferredRefunds()</code>-szal elindítja ezek helyesbítését (kulcs: <code>stripe_refund:{re_...}</code>, a
<code>Refund</code>-sort feltételes update-tel foglalja, így nem helyesbít kétszer), és a napi egyeztetés (<code>undocumented_refunds</code>)
pótolja, ha ez elmaradt. Az <code>invoice_id</code> tehát azt jelzi, hogy a helyesbítés elindult. Korábban ilyenkor a helyesbítés elmaradt,
a később kiállított számla pedig a teljes, már visszautalt összegről szólt. Az elállás és az admin-visszatérítés eleve csak kiállított
számlához indul.</p>
<p><strong>Kiállított végösszeg:</strong> a kiállításkor a Billingo által visszaadott bruttó végösszeg (<code>gross_total</code>)
legkisebb pénznemegységben az <code>invoices.provider_total</code>-ba kerül. A napi egyeztetés (<code>amount_mismatches</code>)
jelzi, ha ez eltér a <code>total</code>-tól, vagyis a Stripe-on beszedett összegtől.</p>
<h3>12.5 Admin felületek jogosultsága</h3>
@include('admin.docs.partials.admin-permissions')
<p>A számlázási felületek (<code>AdminRefundController</code>, <code>AdminReconciliationController</code>) az <code>admin.permission:billing</code> mögött vannak, tehát a <code>BillingAdmin</code> is eléri őket; az <code>AdminAuditLogController</code> és az <code>AdminReportController</code> csak az <code>admin</code> mögött.</p>

<h2 id="ceges-vevok">Céges (B2B) vevők</h2>
<p>A számlázási adatoknál (<code>/billing</code>) a vevő <strong>magánszemély vagy cég</strong> (<code>billing_accounts.customer_type</code>). Cégnél a név a cégnév, és az adóazonosító (<code>tax_number</code>) a számlára kerül. Az azonosítót az ország szerint normalizáljuk és ellenőrizzük (<code>App\Services\TaxNumberValidator</code>):</p>
<ul>
<li><strong>Magyar cég:</strong> az adószám kötelező (checkout nélküle nem indul), formátuma 12345678-1-42, az ellenőrző számjegyet is vizsgáljuk. Belföldi számla, 27% ÁFA, a Billingo-partner <code>HAS_TAX_NUMBER</code>.</li>
<li><strong>EU-s (nem magyar) cég:</strong> a közösségi adószám (országelőtaggal, pl. DE123456789) nem kötelező. Megadva formailag ellenőrizzük, és <strong>élőben a VIES-sel</strong> (<code>App\Services\ViesVatNumberVerifier</code>, REST, kulcs nélkül). Érvényes szám esetén (<code>vat_verified_at</code>) <strong>fordított adózás</strong>: a számlára az ÁFA helyett a <code>invoicing.reverse_charge_vat_code</code> kód kerül (alapból <code>EU</code>). A VIES kiesésekor az adószám megerősítetlenül mentődik, és a számla ÁFÁ-val készül, a következő mentéskor újra ellenőrizzük. <strong>Időszakos újraellenőrzés:</strong> a <code>billing:reverify-vat</code> naponta (04:10) 30 naponként (<code>invoicing.vat_reverify_days</code>) újra ellenőrzi a megerősített számokat, mert a Stripe megújító számlái a mi közreműködésünk nélkül készülnek. Érvényes: frissül a megerősítés ideje. Érvénytelen: a fordított adózás megszűnik (a Stripe tax ID lekerül, a következő számla ÁFÁ-s), a vevő e-mailt kap. A VIES kiesése nem változtat semmin, másnap újra próbáljuk. A Stripe-ra csak megerősített EU-s adószám kerül.</li>
<li><strong>Amerikai cég (EIN) és ausztrál cég (ABN):</strong> az azonosító formailag ellenőrzött (az ABN ellenőrző összeggel), nem kötelező, a számlára kerül. A számla áfakódja a nem EU-s vevőknél megszokott (<code>ÁTHK</code>); a helyi adót (US sales tax, AU GST) a Stripe Tax kezeli.</li>
<li><strong>Más ország:</strong> az azonosító szabad szöveg, nem ellenőrzött.</li>
</ul>
<p><strong>Stripe:</strong> a cég adóazonosítója a Stripe Customerre is felkerül (tax ID: <code>hu_tin</code>, <code>eu_vat</code>, <code>us_ein</code>, <code>au_abn</code>; <code>User::syncStripeTaxId()</code>), így a Stripe Tax is fordított adózást alkalmaz az EU-s adóalanyra. Ha a Stripe mégis adót szedett be (pl. elutasította az azonosítót), a számla a ténylegesen beszedett kulcsot követi (<code>VatRateResolver::resolve()</code>), különben a számla és a kifizetett összeg eltérne. A Billingo-partner külföldi vevőnél <code>FOREIGN</code> (az azonosító a <code>taxcode</code> mezőben).</p>
<p><strong>Könyvelői megerősítés kell:</strong> a fordított adózás Billingo-kódja (<code>EU</code>) és a NAV-adatszolgáltatásban való megjelenése.</p>
<p><strong>Elállási jog:</strong> a fogyasztóvédelmi elállás cégre nem vonatkozik: a céges vevőnek (<code>BillingAccount::isCompany()</code>) a <code>WithdrawalRefundService::hasStatutoryRight()</code> hamis, így nincs elállási gomb és nincs azonnali teljesítési nyilatkozat a checkoutnál. Az önkéntes (goodwill) visszatérítés (<code>VoluntaryRefundService</code>) a cégeknek is elérhető, az admin kézi visszatérítés is. Az ÁSZF-tervezet ezt rögzíti; jogász hagyja jóvá.</p>

