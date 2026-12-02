@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Kérés-napló egyetlen nézetben mutatja egy-egy kérés (oldalbetöltés vagy API-hívás) teljes adatbázis-terhelését: a MySQL-lekérdezéseket, a gyorsítótár-műveleteket <em>és</em> a DynamoDB-műveleteket együtt. Ez a "mi történt ebben a kérésben" kényelmi összefoglaló a három különálló napló (DB, Cache, DynamoDB) fölött.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Lassú vagy hibás kérés kivizsgálásához, amikor nem tudod, melyik tároló (MySQL, cache vagy DynamoDB) a probléma forrása.</li>
<li>Új végpont fejlesztése után, hogy lásd az összes háttérműveletet egy helyen.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Nyisd meg a Kérés-naplót: a legutóbbi kérések listája jelenik meg, mindegyiknél a DynamoDB-műveletek száma is.</li>
<li>Kattints egy kérésre: a részletek a DB-lekérdezéseket, cache-műveleteket és (ha van) a DynamoDB-műveleteket mutatják.</li>
<li>A részletes elemzéshez vagy a külön tárolóra való szűréshez használhatod a DB-naplókat, a Cache-naplókat és a DynamoDB-naplót is.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Az "Összes törlése" gomb itt <strong>mindkét</strong> alatta lévő tárolót törli (a DB/cache napló fájljait és a DynamoDB-naplót is).</li>
<li>Csak megfigyelés, nem módosít üzleti adatot.</li>
<li>A lista alapja a DB/cache napló: egy kérés a listában csak akkor szerepel, ha ott mentésre került.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A fejlesztővel: az eredmények értelmezése szakmai tudást igényel.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>GET /admin/request-log</code> (<code>admin.request-log.index</code>), <code>GET /admin/request-log/{traceId}</code> (<code>.show</code>), <code>DELETE /admin/request-log</code> (<code>.clear</code>); kontroller: <code>AdminRequestLogController</code>; middleware: <code>auth</code> + <code>admin</code> (csak Superadmin).</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li>Lista: az <code>SqlCacheLogStorage::paginate()</code> (JSON fájlok a <code>storage/sql-cache-admin-log</code> alatt, oldalanként 15). A DynamoDB-műveletszámokhoz a <code>DynamoDbLogStorage::findByTraceIds()</code> <strong>egyetlen könyvtárlistázással</strong> oldja fel az oldal összes kérését.</li>
<li>Részletek: ugyanazzal a trace azonosítóval tölti be a DB/cache bejegyzést (404, ha nincs) és a DynamoDB bejegyzést (opcionális). A két napló közös azonosítója a <code>TrackDynamoDbRequestLifecycle</code> miatt áll fenn (az SQL/cache napló trace ID-ját használja).</li>
<li>Törlés: <code>SqlCacheLogStorage::clear()</code> + <code>DynamoDbLogStorage::clear()</code>.</li>
<li>A gyűjtés feltételei: lásd DB-naplók (<code>SQL_CACHE_ADMIN_LOG_ENABLED</code>, nem éles környezet) és DynamoDB-napló (<code>local</code>/<code>staging</code>).</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>Fájlrendszer: <code>storage/sql-cache-admin-log</code>, <code>storage/dynamodb-admin-log</code>.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Http/Controllers/Admin/AdminRequestLogController.php</code>, <code>resources/views/admin/request-log/*</code>, <code>app/Support/SqlCacheAdminLog/*</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>A naplók lekérdezés-paramétereket és DynamoDB-elemeket tartalmazhatnak, így <strong>személyes adatot</strong> is; éles környezetben a gyűjtés ki van kapcsolva, ne engedélyezd.</li>
<li>Az "Összes törlése" gomb itt kettő tárolót töröl, nem visszavonható.</li>
<li>Éles környezetben (<code>APP_ENV</code> "prod") az oldal üres - ez nem hiba. Ha csak a DB/cache oldalon van adat (pl. staging-en kívüli, nem éles környezetben), a DynamoDB-oszlop 0 lesz.</li>
<li>Kiszolgálónként helyi fájlok: több szerver esetén nem teljes a kép.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Bekapcsolt gyűjtés a fejlesztői/teszt környezetben (lásd DB-naplók, DynamoDB-napló), írható <code>storage</code> könyvtárak.</li>
<li>Jogosultság: Superadmin szerepkör (+ MFA).</li>
</ul>
