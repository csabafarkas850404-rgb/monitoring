@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb', 'redis']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Lokális reset egy <strong>fejlesztői eszköz</strong>: egyetlen gombnyomással tiszta lapra állítja a lokális környezetet, hogy egy tesztelési kör (regisztráció, belépés, fizetés stb.) elölről, üres adatbázisról megismételhető legyen. Egy gomb:</p>
<ul>
<li>kiüríti az összes MySQL táblát (a GYIK tartalma kivételével - ha az üres, a <code>FaqSeeder</code> tölti fel),</li>
<li>törli és üresen újraépíti a DynamoDB (Local) táblákat,</li>
<li>kiüríti a Redis-t (session, cache, queue) és a cache-t,</li>
<li>újra felveszi a kezdő Superadmint (<code>INITIAL_ADMIN_EMAIL</code>; alapértéke nincs, hiányában a reset a törlés ELŐTT hibával megtagadja a futást), és a jogi alapadatokat a választott módon kezeli (alapból megtartja: a törlés előtti tartalmuk visszakerül).</li>
</ul>
<p><strong>Kizárólag <code>APP_ENV=local</code> mellett érhető el</strong>; máshol (dev, staging, production, testing) a menüből is eltűnik, a route pedig 404-et ad.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Egy teljes folyamatot (pl. új felhasználó regisztrációja, jogi elfogadás, első belépés) újra kell játszani tiszta állapotból.</li>
<li>A korábbi tesztek maradék adata (felhasználók, párosítások, üzenetek) zavarja a vizsgálatot.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Nyisd meg a Teszt csoport "Lokális reset" oldalát.</li>
<li>Válaszd ki a jogi alapadatok (régiók, országok, ÁSZF/adatkezelés) kezelését: <strong>megtartás</strong> (a törlés előtti tartalom azonosítóstul visszatöltődik, így az S3-as hivatkozások és a felületen felvett szövegek megmaradnak), <strong>alap seed</strong> (<code>LegalComplianceSeeder</code>) vagy <strong>üresen hagyás</strong> (az admin felületen kell felvenni őket; az első éles indulás kipróbálásához).</li>
<li>Nyomd meg a gombot és erősítsd meg a felugró kérdést.</li>
<li>A rendszer kijelentkeztet: lépj be a kezdő admin fiókkal (a <code>.env</code> <code>INITIAL_ADMIN_PASSWORD</code> jelszavával, vagy Google/"Elfelejtett jelszó" útján).</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>A művelet <strong>visszavonhatatlan</strong>: minden felhasználó, párosítás, üzenet, fizetési napló, értesítés, audit-bejegyzés és hibajelentés elvész.</li>
<li><strong>Nem törlődik</strong>: a Postgres városlista (<code>locations</code>, drága újraépíteni), a feltöltött fájlok (avatarok), a <code>.env</code> és a kód.</li>
<li>A <code>legal_acceptances</code> (felhasználói elfogadások) mindig törlődik. Az S3-ban lévő jogi dokumentumokhoz a reset nem nyúl, ezért "megtartás" módban a sorok url-jei továbbra is érvényesek.</li>
<li>A függő queue-jobok és a session-ök is elvesznek; a futó queue worker/realtime szolgáltatás újraindítás nélkül folytatja az üres állapotról.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>Senkivel: kizárólag a saját gépeden futó környezetet érinti. Közös fejlesztői környezetben (ahol <code>APP_ENV</code> nem <code>local</code>) nem használható.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>GET /admin/test/local-reset</code> (<code>.index</code>), <code>POST /admin/test/local-reset</code> (<code>.reset</code>); kontroller: <code>AdminLocalResetController</code>. Middleware: <code>local-only</code> (<code>EnsureLocalEnvironment</code>, az <code>auth</code> előtt) + <code>auth</code> + <code>admin</code> (csak Superadmin). Korábban a konstruktorban volt <code>abort_unless()</code>, amitől productionben a <code>php artisan route:list</code> is elszállt.</li>
<li>A menüelem a <code>config/admin-nav.php</code>-ban <code>'only_env' => 'local'</code> jelzést kap, amit <code>AdminNav::groups()</code> értelmez.</li>
<li>Parancssorból: <code>php artisan local:reset [--legal=keep|seed|none] [--force]</code> (<code>LocalResetCommand</code>).</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><code>LocalEnvironmentResetService::reset()</code> sorrendben: (1) MySQL minden tábla <code>TRUNCATE</code>-ja (a <code>PRESERVED_TABLES</code>: <code>migrations</code>, <code>faq_categories</code>, <code>faq_items</code> kivételével, FK-ellenőrzés kikapcsolva); (2) a <code>DynamoDbTableProtection::tables()</code> minden táblája <code>deleteTable</code> + <code>waitUntil('TableNotExists')</code>, majd <code>dynamodb:create-tables</code>; (3) a kezdő admin felvétele ugyanazzal a migrációs fájllal, mint az első éles <code>migrate</code>-nél (<code>create_initial_admin_user</code>), a <code>LegalResetMode</code> szerint: <code>Keep</code> (a törlés előtt memóriába olvasott <code>legal_regions</code>, <code>legal_countries</code>, <code>legal_documents</code>, <code>legal_document_countries</code> sorok visszaszúrása eredeti azonosítókkal), <code>Seed</code> (<code>LegalComplianceSeeder</code>) vagy <code>None</code>; (4) <code>ensureFaqContent()</code>: ha nincs GYIK-kategória, <code>db:seed --class=FaqSeeder</code>; (5) a <code>default</code> és <code>cache</code> Redis-kapcsolat <code>FLUSHDB</code>-je és <code>Cache::flush()</code>.</li>
<li>A Redis-flush a legvégén fut, hogy a seedelés közben keletkezett cache is eltűnjön. A kontroller ezután kijelentkeztet és érvényteleníti a sessiont, mert a kérés végi session-mentés különben felélesztene egy törölt userhez tartozó belépést.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>MySQL (elsődleges; a replika a TRUNCATE-et replikációval követi), DynamoDB Local, Redis. A Postgres <code>locations</code> kapcsolat szándékosan kimarad.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Services/LocalEnvironmentResetService.php</code>, <code>app/Http/Controllers/Admin/AdminLocalResetController.php</code>, <code>app/Console/Commands/LocalResetCommand.php</code>, <code>resources/views/admin/test/local-reset.blade.php</code>; teszt: <code>tests/Feature/AdminLocalResetControllerTest.php</code> (a tényleges törlést nem futtatja, a service-t mockolja - a teszt-környezet adatait nem érinti).</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li><strong>Az <code>APP_ENV=local</code> az egyetlen kapcsoló.</strong> A service ezen felül megtagadja a futást, ha a DynamoDB nem DynamoDB Local (nincs endpoint), de a MySQL és a Redis esetén nincs ilyen külön ellenőrzés: soha ne állítsd az <code>APP_ENV</code>-et <code>local</code>-ra olyan környezetben, ami valódi adatbázishoz kapcsolódik.</li>
<li>A <code>local:reset</code> parancs <code>--force</code> nélkül rákérdez; a weben a böngésző megerősítő ablaka véd.</li>
<li>A Redis teljes <code>FLUSHDB</code>-je minden bejelentkezett munkamenetet megszüntet (a tiédet is).</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li><code>APP_ENV=local</code>, Superadmin szerepkör (+ MFA), futó MySQL/Redis/DynamoDB Local konténerek, beállított <code>INITIAL_ADMIN_EMAIL</code> a <code>.env</code>-ben (alapértéke nincs; a kezdő admin ebből jön létre).</li>
</ul>
