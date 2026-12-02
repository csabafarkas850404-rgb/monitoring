@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Napi statisztika oldal a termék egészségét mutatja számokban: hány új regisztráció, fiók-törlés, bejelentkezés (és hány egyedi felhasználó), hány új match és mennyi sikeres fizetés (darabszám, egyedi fizető, forgalom <strong>pénznemenként</strong>) volt egy időszakban. Az alsó táblázat a napi pillanatképek (trend) listája.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Heti/havi áttekintéshez: nő vagy csökken a regisztráció, a bejelentkezés, a bevétel?</li>
<li>Kampány, kiadás vagy árváltoztatás hatásának ellenőrzéséhez (összehasonlítás előtte/utána).</li>
<li>Egy konkrét nap részletes elemzéséhez (fizetések státusz szerint, új előfizetések, visszatérítések).</li>
</ul>

<h3>Hogyan kell használni</h3>
<p>Három mód van:</p>
<ol>
<li><strong>Elmúlt X (egység)</strong>: pl. az elmúlt 24 óra vagy 7 nap. Percek/órák esetén az ablak pontos (nem napra kerekített): a kezdő töredéknapot és a mai napot élőben számolja, a köztük lévő teljes napokat a tárolt pillanatképekből olvassa; napoknál és hosszabb időszaknál a lezárt napokat a tárolt pillanatképekből olvassa, a mai részt élőben számolja. Így pl. a "168 óra" és a "7 nap" ugyanazokból a napi számokból áll.</li>
<li><strong>Dátumtól-dátumig</strong>: két naptári nap között (mindkettő teljes nap).</li>
<li><strong>Adott nap</strong>: egy nap részletes élő összefoglalója - alapból a <em>tegnap</em> (a mai nap még nincs vége). Ez adja a fizetések státusz szerinti bontását, az új előfizetéseket és a visszatérítéseket (szabály szerinti bontásban).</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Csak olvasás - az oldal nem módosít adatot. A napi pillanatképeket az ütemezett <code>stats:collect-daily</code> parancs készíti (08:15, az előző napra).</li>
<li>A <strong>bejelentkezés</strong>-számok az audit napló bejelentkezés-eseményeiből jönnek, amelynek gyors másolata 30 napig él. A mentett napi pillanatképek ezt megőrzik; a 30 napnál régebbi napot az "Adott nap" nézet élőben már nem tudja kiszámolni (0-t mutat, és erre figyelmeztet).</li>
<li>A forgalom <strong>pénznemenként</strong> jelenik meg, a legkisebb pénznemegységből formázva; a pénznemek nincsenek átváltva és összeadva.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A termékfelelőssel / vezetéssel a számok értelmezéséről; a pénzügyi felelőssel a bevételi adatok egyeztetéséről a számlázással (itt a Stripe-fizetés naplója a forrás, nem a számla).</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route: <code>GET /admin/daily-stats</code> (<code>admin.daily-stats.index</code>); kontroller: <code>AdminDailyStatsController</code>; query paraméterek: <code>mode</code> (<code>relative</code> / <code>range</code> / <code>day</code>), <code>amount</code>, <code>unit</code>, <code>from</code>, <code>to</code>, <code>date</code>. Middleware: <code>auth</code> + <code>admin</code> (csak Superadmin).</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><strong>Pillanatkép:</strong> <code>stats:collect-daily [date]</code> (<code>CollectDailyStatsCommand</code>, naponta 08:15, <code>withoutOverlapping</code>, <code>onOneServer</code>) → <code>DailyStatsService::collectForDate()</code> → <code>daily_stats</code> sor (<code>updateOrCreate</code> a <code>date</code> egyedi kulcson, tehát idempotens; újrafuttatható hibajavítás után).</li>
<li><strong>Mérőszámok</strong> (<code>computeMetrics</code>): regisztrációk (<code>users.created_at</code>), törlések (<code>onlyTrashed</code>, <code>deleted_at</code>), bejelentkezések és egyedi bejelentkezők (<code>DailyDigestService::countLogins</code>: az audit-napló <code>day_shard</code> GSI-ját kérdezi napokra/shardokra), matchek (<code>MatchesService::countMatchesCreatedBetween</code>), sikeres fizetések pénznemenként (<code>TransactionAnalyticsService::scanAll</code>, <code>status = succeeded</code>).</li>
<li><strong>Dátum-paraméterek:</strong> a <code>from</code>, <code>to</code> és <code>date</code> query-paraméter <code>Y-m-d</code> (a form date mezői); érvénytelen értéknél (kézzel átírt URL) az alapértelmezett időszak látszik egy sárga figyelmeztetéssel - GET-szűrő oldalon nem irányítunk vissza validációs hibával. Korábban a <code>Carbon::parse()</code> kivétele 500-at adott.</li>
<li><strong>Összesítés</strong> (<code>summarizeRelative|summarizeDateRange</code>): a mai napnál korábbi teljes napokat a <code>daily_stats</code> táblából összegzi (nincs DynamoDB-olvasás), a mai részt élőben számolja. Perc/óra egységnél (<code>summarizeExactWindow()</code>) az ablak eleji töredéknap és a mai nap élő, a köztes teljes napok szintén a <code>daily_stats</code>-ból jönnek - korábban az egész ablak élő volt, ami hosszú ablaknál napi és shardonkénti DynamoDB Query-ket indított, és a 30 napos TTL-en túli bejelentkezéseket nem találta. A relatív ablak legfeljebb <code>MAX_RELATIVE_WINDOW_DAYS</code> (3660) nap (<code>TransactionAnalyticsService::windowStart()</code>, a képtelen URL-paraméterek ellen). Az <code>unique_login_users</code> és a pénznemenkénti <code>unique_users</code> a napi egyedi számok <strong>összege</strong>, nem az időszak egészére vett egyedi szám.</li>
<li><strong>"Adott nap"</strong>: <code>DailyDigestService::forDate()</code> - mindig élő, + státusz-bontás, új előfizetések (<code>subscriptions.created_at</code>), visszatérítések (<code>refunds.requested_at</code>, szabálykód szerint és pénznemenként).</li>
<li>Az alsó trend-lista: <code>DailyStat</code>, dátum szerint csökkenően, 30/oldal. A napi üzemeltetési összefoglaló e-mailt (<code>ops:daily-digest</code>, 08:00) ugyanez a szolgáltatás táplálja.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>MySQL <code>daily_stats</code>, <code>users</code>, <code>subscriptions</code>, <code>refunds</code>; DynamoDB <code>payments</code>, <code>audit_logs</code>, matches tábla.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Services/DailyStatsService.php</code>, <code>app/Services/DailyDigestService.php</code>, <code>app/Console/Commands/CollectDailyStatsCommand.php</code>, <code>app/Models/DailyStat.php</code>, <code>resources/views/admin/daily-stats/index.blade.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>Ha a <code>stats:collect-daily</code> egy napon nem futott le (pl. leállt a scheduler), arra a napra <strong>nincs tárolt sor</strong>, és az időszak-összesítés ezt 0-ként veszi figyelembe. Pótlás: a fejlesztővel futtattasd a <code>php artisan stats:collect-daily YYYY-MM-DD</code> parancsot, amíg a bejelentkezési adat (30 nap) még megvan.</li>
<li>Az "egyedi" számok időszakra összegezve <strong>túlszámolnak</strong>: aki több napon is belépett, többször számít. Ne használd "egyedi aktív felhasználók" mutatóként.</li>
<li>A mai nap adatai még nem véglegesek (a nap folyamatban van), és a hosszabb időszak mai része élő, drága DynamoDB-olvasással jár; nagyon rövid vagy tipikusan nem lezárt ablakot ne elemezz trendként.</li>
<li>A fizetési számok a belső fizetési naplóból jönnek (lásd Tranzakciók) - nem helyettesítik a Stripe-ot vagy a számlázót.</li>
<li>A 30 napnál régebbi napra az "Adott nap" nézet bejelentkezéseket már nem mutat (a figyelmeztetést ne olvasd üzleti visszaesésnek).</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Futó scheduler (<code>stats:collect-daily</code>), elérhető DynamoDB (<code>payments</code>, <code>audit_logs</code> a GSI-kkal) és MySQL.</li>
<li>Jogosultság: Superadmin szerepkör (+ MFA).</li>
</ul>
