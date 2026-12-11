<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Hibabejelentések oldal azt mutatja, hogy az alkalmazásban (és a hibát jelentő külső szolgáltatásokban) milyen <strong>egyedi hibák</strong> keletkeztek, melyik útvonalon, hány felhasználó iratkozott fel az adott hibára, és hogy a hiba még <em>nyitott</em> vagy már <em>lezárt</em>. Ha egy felhasználó 500-as hibaoldalt kap, ott feliratkozhat a hibára az e-mail címével: ilyenkor értesítést kap, amikor a hibát megoldottuk. Ez az oldal az a hely, ahol ezt a kört le lehet zárni.</p>
<p>Egy hiba egy sor: azonos kivétel-típus és azonos <strong>első saját kódsor</strong> (nem a külső csomagbeli dobás helye) ugyanannak a hibának számít, akárhányszor fordul elő; a sor az előfordulások számát és az utolsó előfordulás idejét is mutatja.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Rendszeresen (pl. naponta egyszer) áttekinteni, van-e új vagy ismétlődő nyitott hiba.</li>
<li>Amikor egy felhasználó hibát jelentett az ügyfélszolgálatnak, és meg kell találni a hozzá tartozó hibasort (a hibaoldalon látható azonosítóval, útvonal-névvel vagy az időponttal).</li>
<li>Amikor egy hibát kijavítottunk (kiadtuk a javítást), és értesíteni szeretnénk az érintett, feliratkozott felhasználókat.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>A listában a legutóbb előfordult hiba van legelöl (egy régi, de percenként ismétlődő hiba is felül marad): azonosító, forrás (<code>monitoring</code> vagy <code>booker-node</code>), útvonal-név, kivétel-osztály, előfordulások száma, utolsó előfordulás, feliratkozók száma és állapot.</li>
<li>A <em>Részletek megtekintése</em> gombbal megnyílik a hiba: kivétel-osztály, fájl és sor (az első saját kódsor), kérés-azonosító (trace id; az alkalmazás saját azonosítója, megegyezik a CloudWatch-naplósorokéval), előfordulások, a hibaüzenet és a hívási lánc (stack trace, argumentumok nélkül).</li>
<li><strong>Csak lezárás:</strong> ha a hibát megoldottad vagy nem releváns, nyomd meg a <em>Hiba feloldása</em> gombot.</li>
<li><strong>Lezárás és értesítés:</strong> a feliratkozók nyelvei szerint megjelennek szövegmezők; írd meg mindegyik nyelven az értesítő szöveget (pl. "a hibát kijavítottuk"), majd nyomd meg a <em>Hiba feloldása és értesítések küldése</em> gombot. Akinek a nyelvéhez nem írtál szöveget, az az angol szöveget kapja (az angol mező mindig megjelenik; ha az is üres, az első kitöltött szöveg a tartalék), így senki sem marad ki csendben. Ha még vannak nem értesített feliratkozók, de minden szövegmező üres, a hiba <strong>nem záródik le</strong>, hanem hibaüzenetet kapsz (különben a hiba lezárulna értesítés nélkül, és utólag nem lehetne pótolni). Csak a még nem értesített feliratkozók kapnak levelet.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>A lezárás csak a hiba állapotát módosítja <em>RESOLVED</em>-ra - a kódot nem javítja. Ha ugyanaz a hiba (ugyanaz a kivétel-osztály, fájl és sor) később újra előfordul, a sor <strong>automatikusan újra nyitott</strong> lesz.</li>
<li>A feliratkozások e-mail-címet tárolnak: a fióktörlés törli őket, és a GDPR-exportban is szerepelnek (lásd <a href="{{ route('admin.docs.account-deletion') }}">{{ __('admin-docs.pages.account-deletion.title', [], 'hu') }}</a>).</li>
<li>Az értesítő levél a feliratkozás pillanatában megadott e-mail címre megy, a tárgya és a fejléce a feliratkozó nyelvén (<code>NotifySubscribersJob</code> a <code>locale</code>-t is megkapja), a törzse az admin által megadott szöveg; a küldés a háttérben (queue) történik, tehát nem azonnal, hanem a queue worker feldolgozása után érkezik meg.</li>
<li>Az <strong>automatikus javítás (Claude auto-fix)</strong> a nyitott hibákból indul ki: ha be van állítva, 5 percenként a még nem továbbított nyitott hibákat átadja a <code>booker-commands</code> repo workflow-jának, ami javítási PR-t nyit (lásd az AI integrációk dokumentációt). A hiba a PR után is nyitott marad, amíg te le nem zárod.</li>
<li>A felhasználók a "Saját feliratkozásaim" oldalon (<code>/error-reporter/my-subscriptions</code>) látják a feliratkozásaikat és a lezáráskor kapott üzenetet.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>Lezárás előtt a fejlesztővel, hogy a javítás tényleg élesben van-e.</li>
<li>Az értesítő szöveg tartalmáról (mit ígérünk a felhasználónak) az ügyfélszolgálattal.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Az admin felület: <code>App\Http\Controllers\Admin\AdminReportedErrorsController</code> (<code>index</code>, <code>show</code>, <code>resolve</code>), route-ok: <code>admin.error-reporter.index</code>, <code>.show</code>, <code>.resolve</code> (<code>admin/error-reporter</code>). A nézetek: <code>resources/views/admin/error-reporter/*</code>.</li>
<li>Middleware: <code>auth</code>, <code>admin</code> - csak Superadmin.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><strong>Rögzítés:</strong> az exception handler <code>reportable()</code> callbackje (<code>ErrorReportingServiceProvider</code>) minden jelentett kivételt az <code>ExceptionRecorder</code>-rel a <code>reported_errors</code> táblába ír: web/API kérés, queue job, artisan parancs egyaránt. A <code>signature</code> = <code>md5(osztály | SQLSTATE | első saját kódsor)</code> (<code>App\Support\ErrorReporting\ExceptionOrigin</code>): ha a kivételt külső csomag dobja, a hívási lánc első <code>base_path()</code> alatti, <code>vendor/</code>-on kívüli frame-je a hely; <code>ViewException</code>-nél a mögötte lévő eredeti kivétel, <code>QueryException</code>-nél az SQLSTATE és a driver-kód is számít. Ugyanahhoz a signature-höz nincs új sor, az üzenet és a hívási lánc az <strong>első</strong> előfordulásé marad; az <code>occurrences</code>/<code>last_seen_at</code>/<code>trace_id</code> egyetlen atomi UPDATE-tel frissül (újranyitásnál a státusz és a <code>reopened_at</code> is ugyanabban), aláírásonként fékezve (<code>logging.db_write_throttle_seconds</code>, az ablakon belüli előfordulásokat Redisben számolja és később hozzáadja; a lezárt hiba újranyitása sosem fékezett). Az üzenet 8000, a hívási lánc 8000 bájtra vágott és érvényes UTF-8-ra tisztított (egy 70 000 karakteres vagy hibás kódolású üzenet korábban elbuktatta a mentést). A <code>trace_id</code> az <code>AuditContext</code> Context-azonosítója, nem a kliens <code>X-Trace-Id</code> fejléce. <strong>Queue jobnál</strong> az újrapróbálandó (visszatett) kivétel nem rögzítődik, csak a végleges elbukás, vagy az <code>ERROR_REPORTER_JOB_RETRY_RECORD_AFTER_ATTEMPTS</code>. (alapból 5.) próbálkozás - a teljes napló (<code>logged_events</code>, stderr) minden próbálkozást megtart. A rögzítés soha nem dobhat kivételt, és adatbázis-kiesésnél sem szorozza a várakozást: az a kivétel-példány, amelynek a rögzítése elbukott, vagy amelyet eleve adatbázis-kapcsolati hiba okozott (<code>LostConnectionException</code>, a Laravel által elveszett kapcsolatnak ismert üzenet, SQLSTATE <code>08</code> osztály, MySQL 2002/2006/2013), egyszer sem próbálkozik újra (a middleware is azonnal <code>null</code>-t kap), és a <code>logged_events</code> írást is kihagyjuk hozzá - a stderr naplósor megmarad. <strong>Személyes adat:</strong> a tárolt <code>message</code> írás előtt maszkolt (<code>SensitiveDataMasker</code>: SQL-literálok, e-mail, telefonszám, token), a nyers szöveg csak a stderr/CloudWatch naplósorban él; a hívási lánc argumentumot nem tartalmaz, ezért nem maszkolt. A <code>booker-node</code> a hibához opcionális <code>stack_trace</code> mezőt is küld (<code>POST /api/internal/errors/report</code>, legfeljebb 20 000 karakter, 8000 bájtra vágva).</li>
<li><strong>Hibaoldal:</strong> az <code>InterceptInternalErrors</code> middleware a web 500-as válaszát barátságos, feliratkozó formos oldalra cseréli (vendégnek is). JSON-t váró kérésnél nem cserél. A feliratkozás: <code>POST /error-reporter/subscribe</code> (<code>error-reporter.subscribe</code>, <code>ErrorSubscriptionController</code>; nincs <code>auth</code>-ja, vendég is feliratkozhat); siker (vagy "már feliratkoztál") után a bejelentkezett user a "Saját feliratkozásaim" oldalra, a vendég a nyitóoldalra kerül (nem <code>back()</code>: a Referer a hibás kérés URL-je, és ha az POST-only útvonal volt, 405-öt adna; mindkét oldal a layout flash-üzenetében mutatja az eredményt). A tárolt <code>locale</code> a user nyelve vagy az aktuális app-locale. Védelme (a végpont levelet küldet a domain nevében, SES-hírnév): <code>throttle:error-subscribe</code> (IP-nként 3/perc és 15/óra); a hibaoldal formja egy titkosított, 24 órán át érvényes <code>error_token</code>-t hordoz (<code>ErrorSubscriptionToken</code>), így csak arra a hibára lehet feliratkozni, amelynek az oldalát a látogató megkapta (hamis/lejárt jegy vagy ismeretlen hiba: 422-es validációs hiba, nem 500); egy cím (kisbetűsítve) egyszer iratkozhat fel ugyanarra a hibára (egyedi index: <code>reported_error_id, email</code>), az ismétlés a meglévő sort adja vissza; bejelentkezett usernél a fiók e-mail címe a cél, a beküldött érték nem számít. Vendégnél a cím nincs megerősítve - a korlátok ezért fontosak.</li>
<li><strong>Regresszió:</strong> <code>EloquentErrorRepository::findOrCreate()</code> a <em>RESOLVED</em> hibát újra <em>OPEN</em>-re állítja, ha újra előfordul (<code>reopened_at</code> beállítva, a sikertelen küldések számlálója nullázva); a 10 perces összefoglaló a visszatérőket (<code>reopened_at</code>) külön levélben jelzi az újaktól.</li>
<li><strong>Lezárás:</strong> <code>markAsResolved()</code> feltételes UPDATE-tel (<code>WHERE status = OPEN</code>), csak a nyitott &rarr; megoldott átmenet ad igazat: egy dupla beküldés vagy egy már lezárt hiba újbóli lezárása <code>info</code> üzenetet kap, és nem küld újra levelet. A szövegek validáltak (<code>translations.*</code>, max. 2000 karakter), ismeretlen azonosító 404. A lezárás <code>error_resolved</code> eseményként az audit naplóba kerül (ki, honnan, hány feliratkozó kapott levelet; típus: Hibabejelentés). A lista 50-esével lapoz (<code>paginateAggregated()</code>). <code>resolve_and_notify</code> esetén nyelvenként a megadott szöveget (tartalékként az angolt) <code>saveResolutionMessage()</code> elmenti a feliratkozásra (<code>notified_at</code> is beáll), és <code>NotifySubscribersJob</code> (queue) küldi el <code>ErrorFixedNotificationMail</code>-ként a feliratkozó nyelvén. A <code>notified_at</code> miatt egy újranyílt és újra lezárt hibánál a korábban értesített feliratkozó nem kap másodszor levelet, hacsak újra fel nem iratkozik.</li>
<li><strong>Auto-fix:</strong> <code>errors:dispatch-to-github</code> (5 percenként, <code>routes/console.php</code>) → <code>App\Services\ErrorDispatchService</code> → <code>getOpenUndispatched()</code> (nyitott, <code>claude_dispatched_at</code> üres vagy a cooldown lejárt, kizárt kivétel-osztályok és üzenetrészek nélkül, <code>dispatch_attempts</code> a plafon alatt) → <code>repository_dispatch</code> (maszkolt, csonkolt üzenettel és hívási lánccal; napi plafon); a <code>claude_dispatched_at</code> csak a duplikáció ellen véd, a sikertelen küldés a <code>dispatch_attempts</code>-t növeli (a GitHub elérhetetlensége - időtúllépés, kapcsolati hiba - ugyanígy: figyelmeztetés a naplóba, a próbálkozás számlálóval, a batch többi hibája tovább megy). Részletek: AI integrációk oldal. A booker-node a hibáit a <code>POST /api/internal/errors/report</code> végponton jelenti (<code>source = booker-node</code>).</li>
<li>Az <code>error-reporter:send-summary</code> és <code>error-reporter:send-sub-summary</code> parancs (alapból 10 percenkénti összesítő e-mail az új és visszatérő hibákról / feliratkozásokról; az intervallum az <code>ERROR_REPORTER_SUMMARY_INTERVAL_MINUTES</code> (ez adja a cron-kifejezést is, <code>SummaryWindow::cron()</code>); az ablak félig nyitott, <code>[az előző sikeres ablak vége, startOfMinute)</code>, a vége a <code>scheduler_watermarks</code> táblában van (az új hibák, az újranyílt hibák és a feliratkozások külön sorban), és csak a levél sorba állítása után lép: egy kimaradt futás (deploy, átfedés, régióváltás) sorai a következő levélbe kerülnek, nincs rés és nincs dupla számolás; a visszanézés felső korlátja az <code>ERROR_REPORTER_SUMMARY_MAX_LOOKBACK_MINUTES</code> (alapból 1 nap), az első futás ablaka az intervallum; <code>withoutOverlapping()</code>, <code>onOneServer()</code>) alapból ütemezve van (az infra nem állít be env-et, ezért az alapérték a bekapcsolt), az <code>ERROR_REPORTER_COMMANDS_ENABLED=false</code> kapcsolja ki. A címzett a többi üzemeltetési riasztással közös <code>MAIL_ERROR_ADDRESSES</code>; ha az üres, a parancs nem küld semmit. Az összesítő levél (<code>ErrorAdminSummaryMail</code>) <code>ShouldQueue</code>, a <code>mail</code> soron megy, így a ténylegesen kimenő küldést a queue-worker végzi (SES, újrapróbálkozással); korábban az ütemező taskból szinkron ment, ahol nem volt mailer-konfig, és a <code>log</code> mailerre esett vissza, tehát sosem ért célba. (Korábban egy külön, sehol be nem állított <code>ERROR_REPORTER_ADMIN_EMAIL</code> volt, alapból <code>admin@example.com</code>.)</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>MySQL: <code>reported_errors</code> (signature, source, route_name, trace_id, exception_class, message, file, line, stack_trace, status, occurrences, last_seen_at, reopened_at, claude_dispatched_at, dispatch_attempts), <code>error_subscriptions</code> (reported_error_id, user_id nullable, email, locale, resolution_message, notified_at).</li>
<li>Queue worker (értesítő levelek), levélküldő szolgáltatás, opcionálisan GitHub (<code>GITHUB_DISPATCH_TOKEN</code>).</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Support/ErrorReporting/ExceptionRecorder.php</code>, <code>app/Http/Middleware/InterceptInternalErrors.php</code>, <code>app/Repositories/EloquentErrorRepository.php</code>, <code>app/Jobs/NotifySubscribersJob.php</code>, <code>app/Providers/ErrorReportingServiceProvider.php</code>; <code>app/Services/ErrorDispatchService.php</code>.</li>
<li>Tesztek: <code>tests/Feature/AdminReportedErrorsControllerTest.php</code>, <code>ErrorReporterDatabaseOutageTest.php</code>, <code>ErrorReporterRecordingTest.php</code>, <code>Repositories/EloquentErrorRepositoryTest.php</code>, <code>GuestErrorSubscriptionTest.php</code>, <code>ErrorReporterUserViewsTest.php</code>, <code>DispatchOpenErrorsCommandTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>A "Hiba feloldása és értesítések küldése" gomb <strong>valódi e-mailt küld</strong> a feliratkozóknak - csak akkor használd, ha a javítás élesben van. Egy már elküldött levél nem vonható vissza.</li>
<li>A hiba üzenete (a "message" mező) az első előforduláskor mentett, <em>maszkolt</em> szöveg (SQL-értékek, e-mail, token nélkül - a nyers szöveget a CloudWatch-naplósor őrzi): változó paraméterű üzeneteknél (pl. azonosítók) a későbbi előfordulások más üzenettel is érkezhettek. Az azonosítás a kivétel-osztály + az első saját kódsor (+ SQLSTATE) alapján történik; egy külső csomagon átmenő, <em>különböző</em> hiba is egybeolvadhat, ha ugyanabból a saját kódsorból és ugyanazzal az osztállyal/SQLSTATE-tel jön.</li>
<li>A hibaüzenetek belső részleteket (fájlútvonal, SQL-részlet) tartalmazhatnak - ne oszd meg felhasználókkal.</li>
<li>A <strong>lezárt hibák 90 nap után törlődnek</strong> (a napi <code>model:prune</code>, <code>ERROR_REPORTER_PRUNE_AFTER_DAYS</code>), a feliratkozásaikkal és a nekik küldött javítási üzenettel együtt - a felhasználó "Saját feliratkozásaim" oldaláról is eltűnnek. A nyitott hiba sosem törlődik. (<code>ReportedError::prunable()</code>: <code>status = RESOLVED</code> és az <code>updated_at</code>, vagyis a lezárás ideje, régebbi.)</li>
<li>Az újra nyitott (regressziós) hiba a feliratkozók listájával együtt visszajön: egy korábban értesített felhasználó nem kap újabb levelet, csak ha újra feliratkozik; az újonnan feliratkozók a következő lezáráskor kapnak.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Futó queue worker és beállított levélküldés (az értesítő levelekhez).</li>
<li>Az automatikus javításhoz: <code>GITHUB_DISPATCH_TOKEN</code> és a <code>booker-commands</code> repo beállításai (lásd az AI integrációk oldalt); enélkül az <code>errors:dispatch-to-github</code> parancs nem csinál semmit.</li>
<li>Az <code>ERROR_REPORTER_ENABLED=true</code> (alapból bekapcsolt) a rögzítéshez és a barátságos hibaoldalhoz.</li>
</ul>
