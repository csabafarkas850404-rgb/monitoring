@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb', 's3']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Számla-egyeztetés oldal azt ellenőrzi, hogy minden sikeres fizetéshez tartozik-e rendben kiállított, archivált és kiküldött számla. A rendszer a webhook-feldolgozás hibáit szándékosan nem dobja vissza a Stripe-nak (hogy ne induljon felesleges újrapróbálkozás), ezért egy sikeres fizetéshez tartozó számla kiállítása csendben elmaradhat - ez az oldal teszi láthatóvá az ilyen eseteket.</p>
<p>Ugyanezt az ellenőrzést naponta automatikusan is lefuttatja a rendszer, először megpróbálja kijavítani a hibákat, és csak azt jelzi e-mailben, ami ezután is fennáll. Ez az oldal az "élő" nézet: a most fennálló eltéréseket mutatja, anélkül, hogy bármit javítana. Megnyitáskor a vezérlőpult egyeztetési teendői is frissülnek (nem kell kivárni a 15 perces gyorsítótárat).</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Ha e-mail riasztást kaptál számla-egyeztetési eltérésről, és látni akarod a részleteket.</li>
<li>Ha egy ügyfél azt mondja, hogy fizetett, de nem kapott számlát.</li>
<li>Rendszeres ellenőrzésként (pl. hetente), főleg a számlázó (Billingo) vagy a queue worker incidense után.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Nyisd meg az oldalt: tizenkét ellenőrzés eredménye jelenik meg kártyákon. Ahol nincs eltérés, zöld jelzés van.</li>
<li>Az eltérést mutató kártyán megkapod az érintett számlák listáját (azonosító, felhasználó, dátum, ok).</li>
<li>Az automatikus javítás a következő napi futáskor magától újrapróbál; sürgős esetben a fejlesztő a <code>php artisan invoices:reconcile</code> paranccsal azonnal lefuttathatja.</li>
<li>A <strong>"Sikeres fizetés, nincs hozzá számla"</strong> kártya tételeit emberi átvizsgálással kell kezelni (lásd lent).</li>
<li>A <strong>"A vevő helyét nem erősíti meg bizonyíték"</strong> kártyán a számlázási cím, a kártya és a vásárláskori IP országa látszik. Ha a vevő valójában máshol él, a számlán rossz az áfakulcs: kérd meg, hogy javítsa a számlázási címét, és a könyvelővel egyeztetve sztornó + új számla kell. Ha rendben van (pl. külföldi bank kártyája, utazás közbeni vásárlás), nyomd meg az <strong>"Átnéztem, rendben"</strong> gombot: a jelölés a módosítási naplóba kerül, és a vevő ugyanazon ország- és kártya-ország-párosára a későbbi számlák sem jelennek meg.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Az oldal <strong>csak olvas</strong> (nem javít és nem küld semmit) - egyetlen kivétel a helybizonyíték "Átnéztem, rendben" jelölése. Az automatikus javítás és a riasztás a napi ütemezett parancsé.</li>
<li>Az ellenőrzések: véglegesen sikertelen számla-kiállítás; 2 óránál régebben "függőben" ragadt számla; kiállított, de 2 órája nincs archivált PDF-je; kiállított, de 2 órája nincs kiküldve; sikertelen sztornó; sikertelen kiküldés; sikertelen részleges helyesbítő számla; 2 óránál régebben függő helyesbítő számla; 2 óránál régebbi visszatérítés, aminek a helyesbítése nem indult el (a kifizetésnek akkor még nem volt kiállított számlája); az elmúlt 30 napban kiállított számla, amelynek a Billingón szereplő végösszege eltér a Stripe-on beszedett összegtől; az elmúlt 30 napban kiállított számla, amelynek a számlázási országát sem a kártya, sem a vásárláskori IP országa nem erősíti meg; és az elmúlt 30 napban sikeresen lezajlott fizetés, amihez egyáltalán nincs számla.</li>
<li>A hiányzó számla kiállítása hivatalos pénzügyi dokumentum létrehozása - ezt a rendszer szándékosan nem automatizálja az "egyáltalán nincs számla" esetben.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A könyvelővel/pénzügyi felelőssel, ha számla véglegesen nem állítható ki, vagy a hiányzó számla pótlásáról kell dönteni (késedelmes kiállítás, NAV).</li>
<li>A fejlesztővel, ha ugyanaz a hiba ismétlődik (pl. hibás adószám-formátum permanens hibát okoz).</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route: <code>GET /admin/reconciliation</code> (<code>admin.reconciliation.index</code>), <code>POST /admin/reconciliation/invoices/{invoice}/location-evidence-reviewed</code> (<code>admin.reconciliation.location-evidence.review</code>: <code>location_evidence_reviewed_at</code> beállítása <code>forceFill()</code>-lel, Invoice audit); kontroller: <code>App\Http\Controllers\Admin\AdminReconciliationController</code>. Middleware: <code>auth</code> + <code>admin.permission:billing</code> (Superadmin, BillingAdmin).</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li>A nézet <code>InvoiceReconciliationService::reconcile()</code> eredményét rendereli; <strong>nem</strong> hívja az <code>autoFix()</code>-et (az oldal-megtekintés mellékhatás-mentes).</li>
<li>Ellenőrzések (<code>reconcile()</code> kulcsai): <code>failed_invoices</code> (<code>type=invoice</code>, <code>status=failed</code>), <code>stuck_pending</code> (pending, 2 óránál régebbi), <code>unarchived</code> (issued/sent, <code>pdf_path</code> üres, 2 óra), <code>unsent</code> (issued, 2 óra), <code>failed_cancellations</code> (<code>cancellation_failed_at</code>), <code>failed_sends</code> (<code>send_failed_at</code>), <code>failed_partial_credit_notes</code>, <code>stuck_pending_partial_credit_notes</code>, <code>undocumented_refunds</code> (<code>refunds.invoice_id</code> üres, <code>provider_refund_id</code> kitöltve, 2 óránál régebbi - lásd lent), <code>amount_mismatches</code> (<code>invoices.provider_total</code> ≠ <code>total</code>, kiállított számla, 30 nap), <code>location_evidence_mismatches</code> (kiállított számla, a <code>tax_country</code>-t sem a <code>card_country</code>, sem az <code>ip_country</code> nem erősíti meg, <code>location_evidence_reviewed_at</code> üres, és a vevő ugyanazon <code>tax_country</code> + <code>card_country</code> párosának nincs átnézett számlája; 2 óránál régebbi, 30 nap), <code>failed_refunds</code> (<code>refunds.status = failed</code>, a <code>refund.failed</code> webhook állítja; a „Rendeztem” gomb <code>failed_reviewed</code>-re állítja: <code>POST /admin/reconciliation/refunds/{refund}/failure-reviewed</code>, Refund audit), a Stripe-oldali <code>stripe_unrecorded_charges</code>, <code>stripe_refund_mismatches</code>, <code>stripe_check_errors</code> (a napi parancs futtatja a <code>StripeLedgerReconciliationService</code>-szel, az eredmény 3 napra cache-ben van, az oldal ezt olvassa és a futás idejét mutatja - lásd <a href="{{ route('admin.docs.invoicing') }}">{{ __('admin-docs.pages.invoicing.title', [], 'hu') }}</a> 12.2a), <code>orphaned_payments</code>: a DynamoDB <code>payments</code> <code>day_bucket-index</code> GSI-ján, naponként Query-vel az elmúlt 30 nap (<code>INVOICE_RECONCILIATION_REPORT_WINDOW_DAYS</code>; korábban 48 óra, így napi futásnál egy tétel legfeljebb kétszer jelent meg) <code>succeeded</code> tételei (egyszeri fizetés, előfizetés, megújulás, csomagváltás, <code>stripe_payment_intent_id</code>-vel), amelyekhez nincs <code>invoices.stripe_payment_intent_id</code> sor. Előfizetésnél a PaymentIntent a Stripe-számla kifizetéséből kerül a rekordra (lásd <a href="{{ route('admin.docs.payment') }}">{{ __('admin-docs.pages.payment.title', [], 'hu') }}</a> 1.4) - korábban hiányzott, így az előfizetéses fizetések (és a csomagváltás) kimaradtak ebből az ellenőrzésből.</li>
<li><strong>Napi parancs:</strong> <code>invoices:reconcile</code> (<code>routes/console.php</code>, naponta, <code>withoutOverlapping</code>, <code>onOneServer</code>, <code>runInBackground</code>): <code>reconcile()</code> → <code>autoFix()</code> (a meglévő idempotens jobok újradispatchelése: <code>CreateInvoiceJob</code>, <code>ArchiveInvoicePdfJob</code>, <code>SendInvoiceJob</code>, <code>CancelInvoiceJob</code>, <code>CreatePartialCreditNoteJob</code>; a helyesbítés nélküli visszatérítéshez <code>InvoiceService::documentDeferredRefunds()</code>, ha a kifizetésnek időközben lett kiállított számlája) → rövid várakozás (alapból max. 120 mp, 15 mp-es lépésekkel: <code>INVOICE_RECONCILIATION_SETTLE_*</code>) → újraellenőrzés → a megmaradó eltérésekről <code>InvoiceReconciliationAlert</code> e-mail a <code>MAIL_ERROR_ADDRESSES</code> címekre.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>MySQL <code>invoices</code>/<code>billing_accounts</code>/<code>users</code>/<code>refunds</code>; DynamoDB <code>payments</code>; (javításkor) Billingo, S3 <code>s3_invoices</code>, queue.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Services/InvoiceReconciliationService.php</code>, <code>app/Console/Commands/ReconcileInvoicesCommand.php</code>, <code>app/Mail/InvoiceReconciliationAlert.php</code>, <code>resources/views/admin/reconciliation/index.blade.php</code>.</li>
<li>Tesztek: <code>tests/Feature/Billing/InvoiceReconciliationServiceTest.php</code>, <code>tests/Feature/ReconcileInvoicesCommandTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>Az <strong>"orphaned payment" (sikeres fizetés, nincs számla) a legsúlyosabb eltérés</strong>: a vevő fizetett, de számlát nem kapott. A rendszer ezt nem javítja automatikusan; kézzel kell kivizsgálni (hiányzó számlázási adat? hiba a webhookban?) és pótolni.</li>
<li>A tartósan hibás számlát (pl. rossz adószám) az automatikus javítás naponta újra megpróbálja, és ugyanúgy elhasal - a riasztás addig ismétlődik, amíg a mögöttes adat ki nem javul.</li>
<li>Az oldal nem frissül magától, és az 2 órás küszöbök miatt egy friss, még folyamatban lévő számla nem számít eltérésnek.</li>
<li>A 30 napos ablakon kívüli, számla nélküli fizetést és összegeltérést ez az ellenőrzés már nem találja meg.</li>
<li>Az <strong>összegeltérés</strong> nem javítható automatikusan: a kiállított számlát sztornózni és újat kiállítani kell, a könyvelővel egyeztetve. A riasztás a 30 napos ablakon belül naponta ismétlődik.</li>
<li>A <strong>helyesbítés nélküli visszatérítésnél</strong> a pénz már visszament: ha a kifizetésnek nincs kiállított számlája, a hiányzó számlát kell előbb pótolni, utána a helyesbítést a következő napi futás magától indítja.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>A napi ellenőrzéshez fut a Laravel scheduler (<code>schedule:run</code>/<code>schedule:work</code>) és a queue worker; a riasztáshoz <code>MAIL_ERROR_ADDRESSES</code> be van állítva (nélküle a parancs nem küld levelet, csak a kimenetén jelzi az eltérést).</li>
<li>Elérhető DynamoDB és MySQL; a javításhoz működő Billingo-kapcsolat.</li>
</ul>
