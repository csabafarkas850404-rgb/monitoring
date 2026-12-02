<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Naplózott események oldal az alkalmazás <strong>figyelmeztetéseit és hibáit</strong> gyűjti egybe: minden, amit a kód <em>warning</em> vagy annál súlyosabb szinten naplózott (figyelmeztetés, hiba, kritikus hiba), csoportosítva és összeszámolva. Azonos esemény nem jelenik meg újra és újra külön sorként, hanem a számlálója nő. Ez a "mi történik a háttérben" nézet: a háttérfeladatok (queue job, ütemezett parancsok) hibái itt is látszanak, amelyeket a felhasználó nem is lát.</p>
<p>Különbség a Hibabejelentésektől: a <a href="{{ route('admin.docs.admin-error-reporter') }}">Hibabejelentések</a> a felhasználónak megjelenő hibaoldalakhoz (500-as hibák) tartoznak, feliratkozással; a Naplózott események a teljes naplózott forgalmat mutatják, felhasználói értesítés nélkül.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Rendszeresen (pl. naponta), hogy lásd, nincs-e új, ismétlődő figyelmeztetés vagy háttérhiba (pl. sikertelen számla-kiállítás, külső szolgáltatás hibája).</li>
<li>Egy felhasználói panasz után, ha a hiba a háttérben történt (pl. nem érkezett meg értesítés, nem készült el egy számla).</li>
<li>Új kiadás után, hogy észrevedd az új, váratlan hibákat.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>A lista a legutóbb előfordult eseménnyel kezdődik: azonosító, szint (WARNING/ERROR/CRITICAL…), csatorna, üzenet, előfordulások száma, utolsó előfordulás ideje, állapot.</li>
<li>A <em>Részletek</em>re kattintva látod a fájlt és sort, az előfordulások számát és a környezeti adatokat (kontextus; pl. kivétel osztálya, azonosítók).</li>
<li>Ha az eseményt kivizsgáltad vagy megoldottad (vagy nem releváns), nyomd meg a lezáró gombot. Az állapot <em>feloldott</em> lesz.</li>
<li>Ha ugyanaz az esemény később újra előfordul, a sor <strong>magától újra nyitott</strong> lesz.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>A lezárás csak a megjelölést változtatja: nem javít ki semmit, és nem küld senkinek értesítést. Egy már lezárt bejegyzés újbóli lezárása csak tájékoztat. A lezárás (ki, mikor) az audit naplóba kerül.</li>
<li>A nyitott, error vagy súlyosabb szintű queue job / parancs hibák a vezérlőpult teendői között és a napi üzemeltetési összefoglalóban is megjelennek.</li>
<li>A <strong>lezárt bejegyzések 90 nap után törlődnek</strong>, ahogy a 90 napja nem látott figyelmeztetés-szintűek is (ezeket senki nem zárja le); a nyitott error+ szintű bejegyzés sosem törlődik (napi <code>model:prune</code>, <code>LoggedEvent::prunable()</code>, <code>ERROR_REPORTER_PRUNE_AFTER_DAYS</code>).</li>
<li>Az azonos eseményt (azonos szint, csatorna, kód-hely és kivétel-típus) a rendszer egy sorba vonja össze; az üzenet és a kontextus mindig a <strong>legutóbbi</strong> előfordulásé.</li>
<li>Az automatikus hibajavító (AI-integráció, ha be van állítva) a háttérfeladatokból (konzol) származó, kivétellel járó <em>error</em> vagy súlyosabb eseményeket is feldolgozhatja, és javítási kérést nyithat belőlük (lásd az AI integrációk leírását).</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A fejlesztővel minden ismétlődő vagy kritikus eseményről, lezárás előtt.</li>
<li>Az üzemeltetéssel/infrastruktúra-felelőssel, ha a hiba külső szolgáltatásra (AWS, Stripe, Billingo, e-mail) utal.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Az admin felület: <code>App\Http\Controllers\Admin\AdminLoggedEventsController</code> - route-ok: <code>GET /admin/error-reporter/logs</code> (<code>admin.logged-events.index</code>), <code>GET /admin/error-reporter/logs/{id}</code> (<code>.show</code>), <code>POST /admin/error-reporter/logs/{id}/resolve</code> (<code>.resolve</code>). Middleware: <code>auth</code>, <code>admin</code> (csak Superadmin). A lista 50-esével lapoz (<code>paginateAggregated()</code>); a <code>resolve()</code> ismeretlen azonosítóra 404, a <code>markAsResolved()</code> feltételes UPDATE (csak a nyitott &rarr; megoldott átmenet), és <code>error_resolved</code> audit-eseményt ír (típus: Naplózott esemény). A <code>LoggedEvent::openJobErrors()</code> scope (nyitott, <code>origin = console</code>, <code>LoggedEvent::ERROR_LEVELS</code>, <code>handler_reported = false</code>) adja a vezérlőpult és a napi összefoglaló számát. Az exception handler minden jelentett kivételt (queue job és artisan parancs is) a Hibabejelentések közé is rögzít, ezt a <code>handler_reported</code> jelzi, és ott számolja a vezérlőpult - itt csak a kézzel naplózott (<code>Log::error()</code>) és a rögzítésből kimaradt (újrapróbálandó job) bejegyzések maradnak. A <code>http</code> eredetű, kézzel naplózott hibák nem számítanak ide.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><strong>Gyűjtés:</strong> a <code>db</code> log-csatorna (<code>config/logging.php</code>, <code>DatabaseLoggerFactory</code> → <code>DatabaseLogHandler</code>, szint: <code>LOG_DB_LEVEL</code>, alap <code>warning</code>) minden warning+ rekordot a <code>logged_events</code> táblába ír. Hogy ez aktív legyen, a <code>LOG_STACK</code> tartalmazza a <code>db</code> csatornát (<code>.env.example</code>: <code>daily,db</code>). A handler hibája <strong>sosem</strong> törheti meg a kérést (elnyelt kivétel; a fájl-csatorna ilyenkor is megkapja a bejegyzést). Ha az <code>ExceptionRecorder</code> már megállapította, hogy az adott kivétel-példány rögzítése elbukott vagy adatbázis-kapcsolati hiba miatt ki lett hagyva (<code>wasSkippedOrFailed()</code>), a handler a <code>logged_events</code> írást is kihagyja (az adatbázis ismerten nem elérhető, a második kör csak újabb időtúllépés).</li>
<li><strong>Deduplikáció:</strong> <code>LogEventData::fromMonologRecord()</code> aláírás (md5): forrás + szint + csatorna + tárgy (kivételnél a kivétel osztálya, egyébként az üzenet) + fájl:sor. Kivételnél a fájl/sor a <em>kivétel keletkezési helye</em>. Ismétlődésnél (<code>EloquentLogRepository::record</code>) az <code>occurrences</code> nő, a <code>context</code>, <code>origin</code> és <code>last_seen_at</code> frissül; egy <code>RESOLVED</code> sor újra <code>OPEN</code>-re vált (regresszió), a <code>claude_dispatched_at</code> nullázása nélkül.</li>
<li><strong>Kontextus tisztítás:</strong> a <code>ContextSanitizer</code> a kontextust JSON-ba menthető alakra hozza (a kivételeket osztály/üzenet/fájl/sor tömbbé, az objektumokat szöveggé alakítja), a szövegeket (és a kivétel üzenetét) <strong>maszkolja</strong> (<code>SensitiveDataMasker</code>: SQL-literál, e-mail, telefonszám, token; az egész számok és logikai értékek érintetlenek), majd érvényes UTF-8-ra tisztítja és levágja (2000 bájt/érték, legfeljebb 5 mélység és 50 elem, a végeredmény legfeljebb ~30 KB; túlméretnél csak az <code>exception</code> marad), az üzenetet is maszkolja és 8000 bájtra vágja. A <strong>csoportosítás aláírása a nyers tárgyat használja</strong> (változatlanul), csak a tárolt szöveg maszkolt; a nyers szöveg kizárólag a stderr/CloudWatch naplósorban él.</li>
<li><strong>Eredet:</strong> <code>origin</code> = <code>console</code> (queue job/artisan) vagy <code>http</code>; a legutóbbi előfordulásé. Az automatikus hibajavító (Claude auto-fix) a naplózott eseményeket <strong>nem</strong> küldi: csak a <code>reported_errors</code> sorokat. A <code>LogRepository::getOpenUndispatched()</code>/<code>markDispatched()</code> és a <code>claude_dispatched_at</code> oszlop ezért jelenleg nincs használatban (törlésük jóváhagyásra vár).</li>
<li>Lezárás: <code>LogRepository::markAsResolved($id)</code> → <code>status = RESOLVED</code>, visszairányítás a listára.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>MySQL <code>logged_events</code> (alap adatbázis-kapcsolat).</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Support/ErrorReporting/DatabaseLog*.php</code>, <code>app/Repositories/EloquentLogRepository.php</code>, <code>app/DTOs/LogEventData.php</code>, <code>app/Models/LoggedEvent.php</code>, <code>resources/views/admin/logged-events/*</code>; a projekt <code>config/logging.php</code> és <code>config/error-reporter.php</code> fájlja.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>A <code>logged_events</code> táblát a napi <code>model:prune</code> takarítja (<code>LoggedEvent::prunable()</code>): a <code>ERROR_REPORTER_PRUNE_AFTER_DAYS</code> (alapból 90) napja lezárt, és az ennyi ideje nem látott figyelmeztetés-szintű sorokat törli; a nyitott, <code>error</code>+ szintű sor sosem törlődik.</li>
<li>A nem feloldott (OPEN) sorok száma nem jelent automatikusan hibát: sok egyszeri figyelmeztetés (pl. sikertelen Turnstile-ellenőrzés) üzemi jelzés. A feloldás csak megjelölés - rendezetlen sor újrafelbukkanásakor újra megnyílik.</li>
<li>A <strong>kontextus azonosítókat tartalmazhat</strong>; az e-mail, telefonszám, token és SQL-literál a mentés előtt maszkolt, de a kulcs szerinti szűrés nincs (egy nem mintázatra illő érzékeny érték megmaradhat), ezért a részleteket csak szükség szerint nézd, és ne oszd meg. Dinamikus adatot (pl. user ID) a naplóüzenet helyett a kontextusba tegyél: az üzenet az aláírás része.</li>
<li>Ha a <code>db</code> csatorna nincs a <code>LOG_STACK</code>-ben, az oldal üres marad - ez nem azt jelenti, hogy nincs hiba. Ha az adatbázis nem elérhető, az esemény a fájl-naplóba még bekerül, az oldalra viszont nem.</li>
<li>Kritikus (<em>CRITICAL/ALERT/EMERGENCY</em>) szintű eseményt ne csak lezárjál: azonnal egyeztess a fejlesztővel.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Futó <code>logged_events</code> migráció, <code>LOG_STACK</code> a <code>db</code> csatornával, elérhető adatbázis.</li>
<li>Jogosultság: Superadmin szerepkör (+ MFA).</li>
</ul>
