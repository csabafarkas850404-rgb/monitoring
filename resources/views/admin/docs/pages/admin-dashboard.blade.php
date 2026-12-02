<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Vezérlőpult (<code>/admin</code>) a Superadmin nyitóoldala: egyetlen képernyőn mutatja, <strong>mi vár azonnali beavatkozásra</strong>, és hogyan alakul az elmúlt két hét (regisztrációk, számlázott bevétel, bejelentések), valamint a felhasználók nemek szerinti megoszlása. Alatta csoportonként csempék vezetnek az összes admin funkcióhoz.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Minden munkanap elején: a "Teendők" panel megmondja, mit kell elintézni (ez a napi indulóoldal).</li>
<li>Gyors állapotfelméréshez: nő-e a regisztráció, hozott-e bevételt az elmúlt két hét, megugrott-e a bejelentések száma.</li>
<li>Navigációhoz: a csoport-csempékről érhető el minden admin oldal.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li><strong>Teendők:</strong> minden sor egy teendő darabszámmal; kattints rá, és a megfelelő admin oldalra jutsz. A piros sor sürgős (pl. kritikus bejelentés, számlázási hiba), a sárga figyelmeztetés. Ha nincs teendő, a panel nem jelenik meg.</li>
<li><strong>Grafikonok:</strong> az elmúlt 14 nap napi értékei oszlopdiagramon.</li>
<li><strong>Csoport-csempék:</strong> kattints egy csoportra (Felhasználói fiókok, Pénzügy, Moderáció és megfelelőség, Naplók, Naplózás és monitorozás, Útmutatók, Dokumentáció, Admin funkciók leírása, valamint nem éles környezetben a Teszt eszközök), ott a csoport oldalai csempeként jelennek meg.</li>
<li>Minden admin oldal tetején van egy összecsukható <strong>Útmutató</strong> kártya: ez a funkció üzleti és programozói leírása.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>A vezérlőpult <strong>csak olvas</strong>, nem módosít semmit.</li>
<li>A "Teendők" a következő forrásokból épülnek: függő bejelentések (kiemelve a kritikusakat), függő fellebbezések, nyitott support jegyek, nyitott hibabejelentések (error reporter), nyitott queue job / parancs hibák (Naplózott események) és a számla-egyeztetés eltérései (beleértve a számla nélküli sikeres fizetést).</li>
<li>A <strong>számla-egyeztetési teendők 15 percig</strong>, a nemek megoszlása 10 percig gyorsítótárban van: egy javítás után a teendő legfeljebb ennyi ideig látszhat még. Ha az egyeztetés hibára fut (pl. a DynamoDB nem elérhető), a többi panel működik, egyetlen piros "A számla-egyeztetés nem futott le" teendő jelenik meg, és 2 percig nem próbálja újra.</li>
<li>A bevétel-grafikon a ténylegesen <strong>kiállított vagy kiküldött számlák</strong> napi összege (nem a Stripe-fizetéseké); a függő (még ki nem állított) számla nem számít, és a visszatérítések (helyesbítő számlák) nem csökkentik.</li>
<li>Csak a Superadmin éri el. A szűkebb jogkörű adminok (felhasználó-admin, számlázási admin) az oldalmenüből közvetlenül a saját csoportjaikat nyitják meg.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A pénzügyi felelőssel, ha a bevétel-grafikon vagy a számla-teendők eltérést mutatnak; a moderációs csapattal a függő bejelentések és fellebbezések sorsáról.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route: <code>GET /admin</code> (<code>admin.dashboard</code>, <code>AdminDashboardController</code>); middleware: <code>auth</code> + <code>admin</code> (csak Superadmin). A nézet: <code>resources/views/admin/dashboard.blade.php</code>.</li>
<li>Csoport-oldalak: <code>GET /admin/group/{group}</code> (<code>admin.group.show</code>, <code>AdminGroupController</code>): csak <code>auth</code>, a jogosultságot itemenként szűri az <code>AdminNav::visibleItems()</code>; ha nincs elérhető item, 403.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li>A kontroller a változókat az <code>AdminDashboardSummaryService</code>-ből adja át a nézetnek: <code>todos()</code>, <code>registrationsChartData()</code>, <code>revenueChartData()</code>, <code>reportsChartData()</code>, <code>genderBreakdown()</code>.</li>
<li><code>todos()</code>: <code>UserReport</code> (függő, kritikus AI-prioritással kiemelve), <code>UserReportAppeal</code> (függő), <code>SupportTicket</code> (nyitott), <code>ReportedError</code> (nyitott), <code>LoggedEvent::openJobErrors()</code> (csak a kézzel naplózott, a Hibabejelentésekben nem szereplő háttérfeladat-hibák - a handler által rögzítettek ott vannak, nem számolódnak kétszer), és a <code>InvoiceReconciliationService::reconcile()</code> kategóriái (<code>failed_invoices</code>, <code>stuck_pending</code>, <code>unarchived</code>, <code>unsent</code>, <code>failed_cancellations</code>, <code>failed_sends</code>, <code>failed_partial_credit_notes</code>, <code>stuck_pending_partial_credit_notes</code>, <code>orphaned_payments</code>), <code>admin_dashboard_reconciliation_summary</code> cache-kulcson 15 percig (a teljes egyeztetés DynamoDB-olvasást is tartalmaz). Kivételnél <code>report()</code>, a kulcsra 2 percre a <code>failed</code> jelző kerül, és a <code>reconciliationFailedTodo()</code> teendő jelenik meg.</li>
<li>Grafikonok (14 nap, a hiányzó napok 0-val): regisztrációk (<code>users.created_at</code>), bevétel (<code>invoices.total</code> összege <code>type = invoice</code>, <code>status</code> Issued/Sent, <code>issued_at</code> szerint), bejelentések (<code>user_reports.created_at</code>); nemek megoszlása (<code>profiles.gender</code>, a "nincs megadva" az összes user mínusz férfi és nő), 10 percig cache-elve (<code>admin_dashboard_gender_counts</code>).</li>
<li>A menü, csempék és a breadcrumb egyetlen forrásból épülnek: <code>config/admin-nav.php</code> → <code>App\Support\AdminNav</code>.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>MySQL (<code>users</code>, <code>invoices</code>, <code>user_reports</code>, <code>user_report_appeals</code>, <code>support_tickets</code>, <code>reported_errors</code>, <code>profiles</code>), DynamoDB (<code>payments</code>, az egyeztetés miatt), Cache.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Services/AdminDashboardSummaryService.php</code>, <code>app/Support/AdminNav.php</code>, <code>config/admin-nav.php</code>, <code>app/Http/Controllers/Admin/AdminGroupController.php</code>; tesztek: <code>tests/Feature/AdminDashboardTest.php</code>, <code>tests/Feature/Admin/AdminNavLinksSmokeTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>A bevétel-grafikon <strong>csak az alap pénznemben</strong> (<code>invoicing.currency</code>) kiállított számlákat összegzi; más pénznemben kiállított számla nem szerepel rajta. Több pénznemű bevételhez használd a Tranzakciók és a Napi statisztika oldalakat (pénznemenként bontva).</li>
<li>A grafikon a kiállított számlákat mutatja, nem a beérkezett pénzt; a visszatérítések nem csökkentik. Ne használd könyvelési adatként.</li>
<li>A "Teendők" üresen állása nem garancia a hibamentességre: a számla-teendők akár 15 percet késhetnek, és a lista csak a felsorolt forrásokat nézi (pl. a külső API-hibák, naplózott események nem szerepelnek).</li>
<li>Az egyeztetés első betöltésekor (cache hiányában) a vezérlőpult lassabb lehet, mert DynamoDB-t is olvas.</li>
<li>A felhasználó-admin és a számlázási admin nem látja a vezérlőpultot: ők a menüből érik el a saját oldalaikat.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Elérhető MySQL és DynamoDB; a bevétel-grafikonhoz kiállított számlák (Billingo/Fake provider).</li>
<li>Jogosultság: Superadmin szerepkör (+ MFA).</li>
</ul>
