<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>Az Adatbázis-naplók (DB-naplók) oldal azt mutatja meg, hogy az alkalmazás egy-egy oldalbetöltése közben milyen adatbázis-lekérdezések futottak le, és mennyi ideig tartottak. Ez teljesítmény-hibakeresésre való: ha egy oldal lassú, itt látszik, hogy melyik lekérdezés (vagy túl sok lekérdezés) a ludas.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Ha egy oldal lassú, és tudni szeretnéd, hány lekérdezést futtat.</li>
<li>Fejlesztés/teszt közben, új funkció kipróbálása után, hogy ellenőrizd a lekérdezések számát.</li>
<li>Éles üzemben <strong>nem használható</strong>: ott a gyűjtés ki van kapcsolva (lásd lent). Éles teljesítmény-elemzéshez a <a href="{{ route('admin.docs.request-io') }}">Kérésenkénti I/O-térkép</a> és a Kérés-napló valók.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Nyisd meg az oldalt, és hajts végre a felületen egy műveletet (pl. töltsd be a lassú oldalt) <em>ugyanabban a környezetben</em>.</li>
<li>A lista fordított időrendben (legújabb elöl) mutatja a kéréseket; kattints egy kérésre a részletekért: minden lekérdezés SQL-je, paraméterei, a végrehajtás ideje (ms) és az adatbáziskapcsolat neve.</li>
<li>Az "Összes törlése" gombbal ürítheted a naplót.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Az oldal a <strong>Cache-naplóval közös tárolót</strong> használ: az "Összes törlése" gomb a cache-naplót is törli.</li>
<li>A naplók automatikusan 7 napig maradnak meg (konfigurálható), utána a napi takarító parancs törli őket.</li>
<li>A saját admin-oldalak (<code>/admin*</code>) kérései nem kerülnek naplózásra.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A fejlesztővel: az adatok értelmezése szakmai tudást igényel (index hiány, N+1 lekérdezés).</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>GET /admin/db-log</code> (<code>admin.db-log.index</code>), <code>GET /admin/db-log/{traceId}</code> (<code>.show</code>), <code>DELETE /admin/db-log</code> (<code>.clear</code>); kontroller: <code>AdminDbLogController</code>. Middleware: <code>auth</code> + <code>admin</code> (csak Superadmin).</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li>Gyűjtés: a <code>SqlCacheAdminLogServiceProvider</code> a <code>QueryExecuted</code> eseményre feliratkozik, és a <code>SqlCacheRequestContext</code> singletonba gyűjti az SQL-t, a kötéseket, az időt és a kapcsolat nevét. Csak HTTP kérésben (vagy PHPUnit alatt) és csak ha a <code>sql-cache-admin-log.enabled</code> igaz.</li>
<li>Mentés: a <code>TrackSqlCacheRequestLifecycle</code> middleware <code>terminate()</code> fázisában (a válasz kiküldése után) egy kérésenként egy JSON fájl kerül a <code>storage/sql-cache-admin-log/</code> könyvtárba (<code>{ms-időbélyeg}_{traceId}.json</code>, az <code>SqlCacheLogStorage</code>-gel).</li>
<li>Be/ki kapcsolás: <code>SQL_CACHE_ADMIN_LOG_ENABLED</code>; alapértéke: be minden olyan környezetben, ahol az <code>APP_ENV</code> nem tartalmazza a "prod" szót. A middleware regisztrálása (<code>bootstrap/app.php</code>) ugyanerre a feltételre épül, így élesben nem fut.</li>
<li>Megőrzés: a <code>sql-cache-admin-log:prune-logs</code> parancs naponta (<code>routes/console.php</code>) törli a <code>SQL_CACHE_ADMIN_LOG_RETENTION_DAYS</code> (alapból 7) napnál régebbi fájlokat (a fájl módosítási ideje alapján).</li>
<li>Megjelenítés: a lista a fájlokat módosítási idő szerint rendezi és lapozza (oldalanként 15), a részletek a trace-azonosítót tartalmazó fájlnévből keresik meg a bejegyzést.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>Fájlrendszer: <code>storage/sql-cache-admin-log/*.json</code> (nem adatbázis, nem Redis).</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li>Kód: <code>app/Http/Controllers/Admin/AdminDbLogController.php</code>, <code>app/Support/SqlCacheAdminLog/*</code>, <code>app/Http/Middleware/TrackSqlCacheRequestLifecycle.php</code>; beállítás: <code>config/sql-cache-admin-log.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>A napló <strong>a lekérdezések paramétereit is tartalmazza</strong> (e-mail címek, azonosítók, keresési értékek) - személyes adatot is rögzíthet. Ezért élesben nincs bekapcsolva; ne kapcsold be az éles környezetben (<code>SQL_CACHE_ADMIN_LOG_ENABLED=true</code>), és a fájlokat ne oszd meg.</li>
<li>A tárolás <strong>kiszolgálónként helyi fájl</strong>: több webszerver esetén mindegyiknek külön naplója van, és csak az látszik, amelyik épp kiszolgálja az oldalt. Teljesítményre is hat (minden kérés után fájlírás) - csak fejlesztésre/stagingre való.</li>
<li>Az "Összes törlése" a cache-naplót is törli, és nem visszavonható.</li>
<li>A napi takarítás csak akkor tart ki, ha fut a scheduler; enélkül a mappa korlátlanul nő.</li>
<li>Élesben az oldal üres lesz, ez nem hiba.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>A gyűjtéshez <code>SQL_CACHE_ADMIN_LOG_ENABLED=true</code> (vagy nem éles <code>APP_ENV</code>), írható <code>storage/sql-cache-admin-log</code> könyvtár és futó scheduler a takarításhoz.</li>
<li>Jogosultság: Superadmin szerepkör (+ MFA).</li>
</ul>
