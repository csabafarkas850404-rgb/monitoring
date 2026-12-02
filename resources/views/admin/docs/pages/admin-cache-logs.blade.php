<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Cache-naplók oldal azt mutatja, hogy egy oldalbetöltés közben milyen gyorsítótár-műveletek (cache) történtek: mi volt találat (HIT), mi hiányzott (MISSED), mi került beírásra (WRITE) és mi törlődött (FORGET). Ezzel ellenőrizhető, hogy a gyorsítótár ténylegesen tehermentesíti-e az adatbázist, vagy minden kérés újra kiszámolja ugyanazt.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Ha egy oldal lassú, és gyanítod, hogy a cache nem működik (sok MISSED, ugyanazt a kulcsot újra és újra írja).</li>
<li>Új cache-elés bevezetése után, hogy lásd, hogy a második kérés már HIT-et kap.</li>
<li>Fejlesztésben/tesztben. Élesen nem érhető el adat (a gyűjtés ki van kapcsolva).</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Hajts végre egy műveletet a felületen a fejlesztői/teszt környezetben.</li>
<li>Nyisd meg a Cache-naplókat: a kérések listájából válaszd ki a vizsgált kérést.</li>
<li>A részletek a műveleteket időrendben mutatják (művelet típusa, kulcs, címkék, időpont).</li>
<li>Az "Összes törlése" gombbal ürítheted a naplót.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Az oldal a <strong>DB-naplóval közös tárolót</strong> használ: a törlés mindkettőt üríti.</li>
<li>A napló nem módosítja a gyorsítótárat, csak megfigyeli az eseményeket.</li>
<li>Megőrzés 7 nap (konfigurálható); a saját <code>/admin*</code> kérések nem naplózódnak.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A fejlesztővel az eredmények értelmezésekor (mely kulcsok szándékosan nem cache-eltek, a memo-cache viselkedése).</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>GET /admin/cache-log</code> (<code>admin.cache-log.index</code>), <code>GET /admin/cache-log/{traceId}</code> (<code>.show</code>), <code>DELETE /admin/cache-log</code> (<code>.clear</code>); kontroller: <code>AdminCacheLogController</code>; middleware: <code>auth</code> + <code>admin</code> (csak Superadmin).</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li>Gyűjtés: az <code>AdminServiceProvider</code> a <code>CacheHit</code>, <code>CacheMissed</code>, <code>KeyWritten</code>, <code>KeyForgotten</code> eseményeket figyeli, és a <code>RequestContext</code>-be gyűjti (<code>CacheAction</code>: HIT, MISSED, WRITE, FORGET; kulcs, címkék, időbélyeg).</li>
<li>Mentés, megőrzés és be/kikapcsolás megegyezik a DB-naplóéval: kérésenként egy JSON fájl a <code>storage/sql-cache-admin-log/</code> alatt, a <code>TrackSqlCacheRequestLifecycle::terminate()</code>-ben; <code>SQL_CACHE_ADMIN_LOG_ENABLED</code> (nem éles környezetben alapból be), napi <code>sql-cache-admin-log:prune-logs</code> 7 napos megőrzéssel.</li>
<li>Ugyanaz a <code>SqlCacheLogStorage</code> szolgálja ki a DB- és Cache-nézetet; az <code>AdminCacheLogController::clear()</code> és az <code>AdminDbLogController::clear()</code> ugyanazt a <code>clear()</code>-t hívja.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>Fájlrendszer (<code>storage/sql-cache-admin-log</code>). A megfigyelt cache-tároló (Redis/adatbázis) nem módosul.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Http/Controllers/Admin/AdminCacheLogController.php</code>, <code>app/Providers/SqlCacheAdminLogServiceProvider.php</code>, <code>config/sql-cache-admin-log.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>A cache-kulcsok tartalmazhatnak azonosítókat (pl. felhasználó-azonosító), ezért ne oszd meg a naplót, és élesben ne kapcsold be a gyűjtést.</li>
<li>Kiszolgálónként helyi fájlokról van szó: több szerver esetén csak az aktuálisan kiszolgáló szerver naplója látszik.</li>
<li>Az "Összes törlése" a DB-naplót is törli.</li>
<li>Élesben (<code>APP_ENV</code> "prod") az oldal üres, ez nem hiba. Éles gyorsítótár-viselkedést a Redis monitorozás/AWS metrikák (AWS monitorozás oldal) mutatnak.</li>
<li>A cache-művelet-szám nagy lehet; a lista és a részletek lassabban töltenek be sok bejegyzésnél.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Bekapcsolt gyűjtés (<code>SQL_CACHE_ADMIN_LOG_ENABLED=true</code> / nem éles környezet), írható <code>storage/sql-cache-admin-log</code>, futó scheduler a takarításhoz.</li>
<li>Jogosultság: Superadmin szerepkör (+ MFA).</li>
</ul>
