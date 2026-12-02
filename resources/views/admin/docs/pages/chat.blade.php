@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb', 'redis']])
<p>Ez a dokumentum a chat modul működését, a DynamoDB kulcsstruktúra mögötti
döntéseket, a helyi tesztelést, és a Node.js real-time réteggel való
integrációs szerződést (contract) foglalja össze.</p>
<p>Csoportos chat <strong>nincs</strong> - egy beszélgetés mindig pontosan egy <code class="doc-ref" title="app/Services/MatchesService.php">match</code>-hez tartozik.</p>
<h2>1. Hogyan működik</h2>
<h3>1.1 Fájltérkép</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Fájl</th>
<th>Szerep</th>
</tr>
</thead>
<tbody>
<tr>
<td><code class="doc-ref" title="app/Models/DynamoMessage.php">app/Models/DynamoMessage.php</code></td>
<td>DynamoDB modell (<code>messages</code> tábla)</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Services/ChatService.php">app/Services/ChatService.php</code></td>
<td>Üzenetküldés, lekérdezés, olvasottá jelölés, Redis cache + pub/sub</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Http/Controllers/ChatController.php">app/Http/Controllers/ChatController.php</code></td>
<td>JSON API végpontok</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Exceptions/NotMatchedException.php">app/Exceptions/NotMatchedException.php</code></td>
<td>Jogosultsági hiba - csak matchelt userek üzenhetnek egymásnak</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Console/Commands/DynamoDbCreateMessagesTable.php">app/Console/Commands/DynamoDbCreateMessagesTable.php</code></td>
<td><code>messages</code> tábla létrehozása (TTL + GSI + Streams)</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Jobs/WriteCrossRegionMessageJob.php">app/Jobs/WriteCrossRegionMessageJob.php</code></td>
<td>Cross-region match esetén a címzett régiójabeli másolat írása (lásd 1.5)</td>
</tr>
<tr>
<td><code class="doc-ref" title="config/chat.php">config/chat.php</code></td>
<td>TTL, cache, pub/sub csatorna konfiguráció</td>
</tr>
<tr>
<td><code class="doc-ref" title="config/database.php">config/database.php</code></td>
<td><code>redis.pubsub</code> - prefix nélküli Redis kapcsolat (lásd 3.1)</td>
</tr>
<tr>
<td><code class="doc-ref" title="config/region-guard.php">config/region-guard.php</code></td>
<td><code>dynamodb_connections</code> - régiónkénti <code>messages</code> tábla kapcsolat-térkép (lásd 1.5)</td>
</tr>
</tbody>
</table></div>
<h3>1.2 DynamoDB kulcsstruktúra és a döntések indoklása</h3>
<p><strong><code>messages</code> tábla:</strong></p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Attribútum</th>
<th>Típus</th>
<th>Szerep</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>match_id</code></td>
<td>S</td>
<td><strong>Hash key</strong> - a beszélgetés (= match) azonosítója</td>
</tr>
<tr>
<td><code>sort_key</code></td>
<td>S</td>
<td><strong>Range key</strong> - <code>{13 jegyű epoch millisec}#{uuid}</code></td>
</tr>
<tr>
<td><code>sender_id</code> / <code>recipient_id</code></td>
<td>N</td>
<td></td>
</tr>
<tr>
<td><code>body</code></td>
<td>S</td>
<td>Üzenet szövege</td>
</tr>
<tr>
<td><code>created_at</code></td>
<td>S (ISO8601)</td>
<td></td>
</tr>
<tr>
<td><code>expires_at</code></td>
<td>N (epoch sec)</td>
<td><strong>TTL attribútum</strong></td>
</tr>
<tr>
<td><code>unread_recipient_id</code></td>
<td>N</td>
<td>Csak addig van jelen, amíg olvasatlan (lásd lent)</td>
</tr>
</tbody>
</table></div>
<p><strong>GSI:</strong> <code>unread_recipient_id-index</code> - hash: <code>unread_recipient_id</code>, range: <code>sort_key</code>, projekció: csak a kulcsok + <code>expires_at</code> (<code>INCLUDE</code>). A GSI-olvasók (olvasatlan-számláló, olvasottra jelölés) a szöveget nem használják; a <code>GET /chat/unread</code> a teljes üzeneteket a kulcsok alapján <code>BatchGetItem</code>-mel olvassa a táblából (lásd <code>ChatService::getUnreadMessages()</code>).</p>
<p>Miért ez a felépítés (ezt csinálják a nagy, sokfelhasználós chat rendszerek is):</p>
<ol>
<li><strong>Partícionálás beszélgetésenként (<code>match_id</code> hash key).</strong> Egy "kérd le a
beszélgetés üzeneteit" mindig <strong>egyetlen, olcsó <code>Query</code></strong> egy partícióra -
sosem <code>Scan</code>. Mivel minden match külön partíció, a terhelés a matchek
számával arányosan szóródik szét - nincs egyetlen "forró" partíció, még
nagyon sok felhasználó esetén sem.</li>
<li><strong>Időrendi sort key.</strong> A <code>sort_key</code> (<code>epoch_millis#uuid</code>) miatt a <code>Query</code>
eredménye már eleve időrendben érkezik, nincs szükség külön rendezésre
vagy másodlagos indexre a "legutóbbi üzenetek" lekérdezéséhez. Az uuid
suffix garantálja az egyediséget akkor is, ha két üzenet ugyanabban a
millisecben érkezik.</li>
<li><strong>Rövid TTL (<code>expires_at</code>, alapból 1 óra: <code>chat.message_ttl_seconds</code> / <code>CHAT_MESSAGE_TTL_SECONDS</code>).</strong> Natív DynamoDB TTL - a lejárt üzeneteket a
DynamoDB <strong>ingyenesen, automatikusan, háttérben törli</strong>, nincs szükség
takarító cron jobra. Ennek fontos mellékhatása: <strong>soha nem nőhet
korlátlanra egyetlen beszélgetés partíciója sem</strong> (max. egy TTL-nyi, alapból 1 óra
üzenetei férnek bele) - ez klasszikusan az a probléma, ami a "partícionálj
beszélgetésenként" mintát nagy léptékben veszélyessé tudja tenni, itt a
TTL miatt eleve nem fordulhat elő.</li>
<li><strong>Sparse GSI az olvasatlan üzenetekhez.</strong> Az <code>unread_recipient_id</code>
attribútum <strong>csak addig létezik az itemen, amíg olvasatlan</strong> - amint
olvasottá jelöljük, az attribútumot eltávolítjuk (<code>REMOVE</code>), ami a DynamoDB
sparse index viselkedése miatt <strong>automatikusan kikerül a GSI-ból is</strong>.
Emiatt:
<ul>
<li>"Az összes olvasatlan üzenetem, az összes beszélgetésemből" egyetlen,
olcsó <code>Query</code> a GSI-n - nem kell minden matchet egyenként végigkérdezni,
és nem kell <code>Scan</code> + <code>FilterExpression</code> sem.</li>
<li>A GSI mérete mindig kicsi marad (csak a ténylegesen olvasatlan üzenetek
vannak benne, azok is csak max. 1 óráig a TTL miatt).</li>
<li>Ez a "sparse index szűréshez" minta az AWS saját DynamoDB best practice
ajánlása pont az ilyen "add meg az X állapotú elemeket" lekérdezésekhez.</li>
</ul>
</li>
<li><strong>Redis számláló a badge-hez.</strong> Az olvasatlan-szám (<code>getUnreadCount()</code>)
egy Redisben tartott számláló, amit küldéskor a címzett régiójának Redisében
egy Lua-szkript (<code>INCREMENT_IF_EXISTS_SCRIPT</code>) növel, ha a kulcs még
létezik (a lejáratát nem hosszabbítja); ha nem (első üzenet, vagy lejárt), a GSI alapján újraszámolja.
A számláló a <strong>legrégebbi olvasatlan üzenet lejártáig</strong> él (olvasatlan nélkül
<code>chat.message_ttl_seconds</code>-ig, alapból 1 óra, lásd <code>recountUnreadCount()</code>): addig
a szám csak az új üzenetekkel nőhet, a lejárt üzenet pedig a kulccsal együtt esik ki. Korábban fix
60 mp volt, így a pollozó user számlálója percenként, és szinte minden üzenetküldés újraszámolt (GSI Query).
Ez a leggyakoribb, "minden oldalbetöltéskor lekérdezett" hot path, ezért
ezt még a GSI Query-nél is olcsóbbá tettük. Olvasottá jelöléskor a
számlálót egyszerűen <strong>eldobjuk</strong> (nem pontosan csökkentjük), a következő
lekérdezés a GSI alapján újraszámolja és visszacache-eli - ez elkerüli a
versenyhelyzetből eredő pontatlan/negatív számlálókat. Ugyanígy eldobjuk a beszélgetés
törlésekor (unmatch, letiltás, fióktörlés; <code>DynamoMessage::deleteConversation()</code>), ha volt
benne olvasatlan üzenet, és a partner felfüggesztésekor/feloldásakor.</li>
</ol>
<h3>1.3 Route-ok / JSON API</h3>
<p>Minden <code>/chat/*</code> route <code>auth</code> middleware mögött van; a <code>GET /chat</code> kivételével
JSON-t adnak vissza.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Metódus</th>
<th>URI</th>
<th>Név</th>
<th>Leírás</th>
</tr>
</thead>
<tbody>
<tr>
<td>GET</td>
<td><code>/chat</code></td>
<td><code>chat.index</code></td>
<td>A chat oldal (Blade UI, lásd 3.4)</td>
</tr>
<tr>
<td>GET</td>
<td><code>/chat/overview</code></td>
<td><code>chat.overview</code></td>
<td>A user matchei a legutóbbi üzenet előnézetével (lásd 3.4)</td>
</tr>
<tr>
<td>GET</td>
<td><code>/chat/realtime-token</code></td>
<td><code>chat.realtime-token</code></td>
<td>Rövid életű token a booker-node websockethez (<code>throttle.light</code>: 30/perc)</td>
</tr>
<tr>
<td>GET</td>
<td><code>/chat/unread</code></td>
<td><code>chat.unread</code></td>
<td>Az összes olvasatlan üzenet, minden beszélgetésből</td>
</tr>
<tr>
<td>GET</td>
<td><code>/unread-counts</code></td>
<td><code>unread-counts</code></td>
<td>Az olvasatlan üzenetek és értesítések száma egy kérésben (a navbar két jelvényéhez; a két Redis-számláló egy <code>MGET</code>-tel jön, csak a hiányzót számolja újra). Lásd <code>UnreadCountsController</code>, <code>resources/js/unread-badges.js</code></td>
</tr>
<tr>
<td>GET</td>
<td><code>/chat/{otherUserId}/messages</code></td>
<td><code>chat.messages</code></td>
<td>Egy beszélgetés legutóbbi lapja, időrendben; <code>before=&lt;id&gt;</code>: az annál korábbi lap, <code>after=&lt;id&gt;</code>: csak az annál újabb üzenetek (a kettő egymást kizárja)</td>
</tr>
<tr>
<td>POST</td>
<td><code>/chat/{otherUserId}/messages</code></td>
<td><code>chat.send</code></td>
<td>Üzenet küldése (<code>body</code>, max 2000 karakter; <code>throttle.light</code>: 60/perc)</td>
</tr>
<tr>
<td>POST</td>
<td><code>/chat/{otherUserId}/read</code></td>
<td><code>chat.read</code></td>
<td>A beszélgetés olvasatlan üzeneteinek megjelölése olvasottként</td>
</tr>
</tbody>
</table></div>
<p>A végpontokat a Blade UI (<code>resources/js/chat.js</code>, lásd 3.4) hívja, de a JSON
API-t bármilyen más kliens is használhatja.</p>
<p><strong>Jogosultság:</strong> a beszélgetés-végpontok (<code>messages</code>, <code>send</code>, <code>read</code>) a <code>match_id</code>-t a <code>matches</code> táblából oldják fel
a <code>(userId, otherUserId)</code> pár alapján (<code>DynamoUserMatch::find()</code>, O(1) GetItem) - ha
a két user nincs matchelve, <code>NotMatchedException</code> → <strong>403</strong>. Ez egyben azt is
jelenti, hogy csak ténylegesen matchelt userek láthatják/küldhetik egymás
üzeneteit. <code>ChatService::sendMessage()</code> emellett a <code>UserSafetyService</code>-en
keresztül a blokk-állapotot is ellenőrzi - blokkolt userek között
<code>UserBlockedException</code> dobódik (<code>ChatController::send()</code> ezt is elkapja).</p>
<p><strong>Felfüggesztett partner:</strong> a felfüggesztett user a többiek számára láthatatlan
(<code>User::suspendedAmong()</code>, userenként cache-elt jelző, mentéskor törlődik). A match megmarad, de a
partner nem szerepel a matchek és a chat listájában (<code>MatchesService::getMatchesForUserWithDetails()</code>), a
beszélgetés nem olvasható, nem küldhető és nem jelölhető olvasottra (<code>resolveMatch()</code> →
<code>NotMatchedException</code>, ugyanazzal az üzenettel, mint a nem matchelt párnál - a felfüggesztés ténye nem derül ki).
Az olvasatlan-végpontok (<code>/chat/unread</code>, <code>/unread-counts</code>) nem match-feloldással dolgoznak, ezért
ott a <code>ChatService::withoutSuspendedPartners()</code> szűri ki a felfüggesztett partnerek beszélgetéseit (a
<code>match_id</code> a két user-id-ból számolható, extra adatbázis-olvasás nélkül). Felfüggesztéskor és feloldáskor a
partnerek cache-elt olvasatlan-számlálója törlődik (<code>ChatService::forgetUnreadCountCacheOfPartners()</code>), így a
badge azonnal a helyes számot mutatja. A fellebbezés jóváhagyása után minden visszaáll.</p>
<h3>1.4 Régió-tudatos routing (multi-region deploy esetén)</h3>
<p>Ha az app több adatközpontban fut (lásd <code class="doc-ref" title="config/region-guard.php">config/region-guard.php</code>
és a lenti "Éles teendők" pont), egy match két fele <strong>különböző régióban</strong>
lehet (<code>user_regions</code> tábla, <code>App\Models\UserRegion</code> - lásd
<code>2026_09_04_150000_create_user_regions_table</code> migráció). Ez két helyen
számít a chat modulnál:</p>
<ul>
<li><strong>Redis írás a CÍMZETT régiójába, nem a saját (kiszolgáló) régióba.</strong>
<code>App\Support\RegionalRedis::connectionFor()</code> (a <code>ChatService</code>-ből hívva) a küldés célpontja (a <code>recipient</code>)
aktuális régiója alapján választja ki, melyik Redis connection-re menjen
az olvasatlan-számláló növelése (<code>incrementUnreadCount()</code>) és az
"új üzenet" pub/sub esemény publikálása (<code>publishNewMessageEvent()</code>) - a
saját (<code>region_eu</code>/<code>region_eu_pubsub</code> vagy <code>region_us</code>/<code>region_us_pubsub</code>,
lásd <code class="doc-ref" title="config/database.php">config/database.php</code>) connection helyett a
<strong>másik</strong> régióét, ha a címzett ott van. Enélkül egy EU-ban kiszolgált
kérésből induló üzenet sosem jutna el a US-ban futó real-time réteghez (és
fordítva), mert az EU deployment saját Redisében írna, amit a US-beli
websocket szerver nem figyel. Ehhez kell, hogy mindkét deployment ismerje
a MÁSIK régió Redis-elérését is (<code>REDIS_EU_*</code>/<code>REDIS_US_*</code> env - lásd
<code>.env.example</code>).</li>
<li><strong>Online-státusz elrejtése cross-region matcheknél.</strong> <code>GET /chat/overview</code>
válaszában (<code>MatchesService::isSameRegion()</code>) minden matchelt userhez egy
<code>same_region</code> flag is jön - ha a két fél különböző régióban van, a kliens
ezt látva <strong>nem is próbál meg feliratkozni</strong> a másik fél online-státuszára
(<code>subscribe_presence</code>, lásd 3.3 pont), mert a presence maga is
régiónkénti (külön Redis/pub-sub adatközpontonként) - egy cross-region
feliratkozásra sosem jönne válasz, ami hamis "offline" jelzést adna. A
pontos indoklást lásd a <code>MatchesService::isSameRegion()</code> docblockjában
(hivatkozik a <code>booker-node</code> repó <code>docs/PRESENCE.md</code>-jére).</li>
</ul>
<p>Egyetlen adatközpontos (single-region) deploymentnél, vagy lokál
fejlesztéskor <code>APP_REGION</code> üresen marad - ez esetben a fenti logika no-op,
minden user "ugyanabban a régióban" van, a chat modul pontosan úgy
viselkedik, mintha ez a fejezet nem is létezne.</p>
<h3>1.5 Régiónkénti <code>messages</code> tábla</h3>
<p><strong>Ez EGY MÁSIK régió-fogalomra épül, mint az 1.4 pont.</strong> A kétféle régió:</p>
@include('admin.docs.partials.region-concepts')
<p>A <code>messages</code> tábla régiónkénti szétválasztása tehát a <code>users.default_region_code</code> mezőt használja, a Redis-routing (1.4 pont) pedig a <code>UserRegion</code>-t.</p>
<p>A <code>messages</code> tábla NEM egy globális tábla, hanem régiónként (EU/US) külön
DynamoDB tábla-példány. Egy match létrejöttekor (<code>MatchesService::createMatch()</code>) mindkét <code>DynamoUserMatch</code> sorra lefagyasztjuk a userek
akkori <code>default_region_code</code>-ját: <code>home_region_code</code> (a sor tulajdonosa)
és <code>peer_region_code</code> (a másik fél) - lásd a <code>DynamoUserMatch</code> model
docblockját. Ez dönti el, <code>App\Models\DynamoMessage::connectionForRegion()</code>
melyik <code>config('dynamodb.connections')</code> kapcsolatot választja:</p>
<ul>
<li>Ha a régiókód üres, vagy megegyezik a JELENLEG FUTÓ deployment saját
régiójával (<code>config('region-guard.region')</code>), a helyi <code>aws</code>/
<code>aws_iam_role</code> kapcsolat jön (a mai, egyetlen globális connection - ez a
fallback a bevezetés előtti, <code>null</code> mezőjű matcheken is, lásd lent).</li>
<li>Egyébként a <code>config('region-guard.dynamodb_connections')</code> térkép szerinti,
a MÁSIK régió elérésére szolgáló kapcsolat (<code>region_eu</code>/<code>region_us</code> -
explicit kulcs/secret párral, NEM IAM role assumption-nel, mert nincs
kiépítve cross-account/cross-region IAM trust a két deployment között -
ugyanaz a minta, mint a 1.4 pontbeli Redis <code>region_eu</code>/<code>region_us</code>
kapcsolatoké).</li>
</ul>
<p><strong>Write-logika</strong> (<code>ChatService::sendMessage()</code>):</p>
<ul>
<li><strong>Azonos régiójú match</strong> (<code>home_region_code === peer_region_code</code>):
egyetlen szinkron write a közös régióba - ez a mai, változatlan
viselkedés.</li>
<li><strong>Cross-region match</strong>: a küldő szinkron ír a SAJÁT
(<code>home_region_code</code>) régiójába (ebből épül fel a válasz), a címzett
SAJÁT régiójabeli másolatát pedig egy queue-ra tett <code>App\Jobs\ WriteCrossRegionMessageJob</code> írja meg (<code>cross-region-messages</code> queue,
idempotens - a <code>sort_key</code> a küldő-oldali write-tal azonos, retry nem
duplikál). A címzett real-time értesítését (badge-számláló + pub/sub,
<code>ChatService::notifyRecipientOfNewMessage()</code>) is ez a Job végzi, a write
UTÁN - enélkül a badge/push megelőzhetné a tényleges adat elérhetőségét
a címzett saját régiós tábláján.</li>
</ul>
<p><strong>Olvasás</strong>: minden <code>ChatService</code> metódus a HÍVÓ saját match-sorának
(vagy - a <code>getUnreadMessages()</code>/<code>getUnreadCount()</code> esetén, ami az összes
beszélgetést egyszerre nézi - közvetlenül a user <code>default_region_code</code>-
jának) <code>home_region_code</code>-ját használja a connectionhoz. Emiatt SOSEM kell
fan-out olvasás: a dual-write biztosítja, hogy mindenki saját minden
üzenetéről (küldött és kapott is) van másolat a saját home régiójában.</p>
<p><strong>Fiók-törlés/export/moderáció</strong>: <code>App\Jobs\DeleteUserDynamoDataJob</code>
cross-region matchnél MINDKÉT regionális másolatot törli (GDPR 17. cikk);
<code>App\Services\AccountExportService::writeMatchesWithMessages()</code> és
<code>App\Services\ModerationEvidenceService::snapshotConversation()</code> (a
jelentés pillanatában elmentett bizonyíték, lásd <code>UserSafetyService::report()</code>) csak a hívó (exportáló/jelentő) SAJÁT home régiójából olvasnak -
nincs fan-out, lásd fent. A <code>ModerationEvidenceService</code>-nél ez különösen
fontos: a jelentést kiszolgáló deployment nem feltétlenül egyezik meg a
reporter home régiójával (pl. utazás miatt máshonnan van kiszolgálva - lásd
1.4 pont <code>UserRegion</code>), a <code>onRegion($match-&gt;home_region_code)</code> hiánya ekkor
csendben üres bizonyítékot adna.</p>
<h2>2. Tesztelés helyi környezetben</h2>
<h3>2.1 A <code>messages</code> tábla létrehozása</h3>
<pre class="doc-code"><code class="language-bash">docker compose exec base-saas-php php artisan dynamodb:create-messages-table
</code></pre>
<p>Ellenőrzés a DynamoDB admin GUI-n (<a href="http://localhost:8001" target="_blank" rel="noopener noreferrer">http://localhost:8001</a>), vagy:</p>
<pre class="doc-code"><code class="language-bash">docker compose exec base-saas-php php artisan tinker --execute="
\$client = \BaoPham\DynamoDb\Facades\DynamoDb::client();
print_r(\$client-&gt;describeTimeToLive(['TableName' =&gt; 'messages'])['TimeToLiveDescription']);
"
</code></pre>
<blockquote class="doc-note">
<p><strong>Fontos:</strong> a <strong>DynamoDB Local nem hajtja végre ténylegesen a TTL alapú
törlést</strong> (ez a managed AWS DynamoDB szolgáltatás egy háttérfolyamata,
local/teszt módban csak az <code>UpdateTimeToLive</code> hívás sikerét lehet
ellenőrizni, magát a lejárt elemek automatikus törlését csak éles AWS
DynamoDB-n lehet). Streams támogatása szintén korlátozott lokálban.</p>
</blockquote>
<h3>2.2 Végigvitt teszt (tinker)</h3>
<p>Kell hozzá két, egymással matchelt user:</p>
<pre class="doc-code"><code class="language-bash">docker compose exec base-saas-php php artisan tinker --execute="
\$a = \App\Models\User::factory()-&gt;create(['email' =&gt; 'a&#64;example.com']);
\$b = \App\Models\User::factory()-&gt;create(['email' =&gt; 'b&#64;example.com']);
app(\App\Services\MatchesService::class)-&gt;createMatch(\$a-&gt;id, \$b-&gt;id);

\$chat = app(\App\Services\ChatService::class);
\$chat-&gt;sendMessage(\$a-&gt;id, \$b-&gt;id, 'Szia!');
\$chat-&gt;sendMessage(\$a-&gt;id, \$b-&gt;id, 'Hogy vagy?');

echo 'Beszélgetés: ' . \$chat-&gt;getConversation(\$a-&gt;id, \$b-&gt;id)-&gt;count() . ' üzenet' . PHP_EOL;
echo 'B olvasatlan száma: ' . \$chat-&gt;getUnreadCount(\$b-&gt;id) . PHP_EOL;

\$chat-&gt;markConversationAsRead(\$b-&gt;id, \$a-&gt;id);
echo 'B olvasatlan száma megjelölés után: ' . \$chat-&gt;getUnreadCount(\$b-&gt;id) . PHP_EOL;
"
</code></pre>
<h3>2.3 JSON API böngészőből/curl-lal</h3>
<p>Bejelentkezett session-nel (CSRF tokennel) hívható, pl.:</p>
<pre class="doc-code"><code class="language-bash">curl -b cookies.txt -X POST http://localhost/chat/&lt;masik_user_id&gt;/messages \
  -H "Accept: application/json" \
  --data-urlencode "_token=&lt;csrf&gt;" \
  --data-urlencode "body=Szia!"

curl -b cookies.txt http://localhost/chat/&lt;masik_user_id&gt;/messages -H "Accept: application/json"
curl -b cookies.txt http://localhost/unread-counts -H "Accept: application/json"
</code></pre>
<h3>2.4 Redis pub/sub ellenőrzése</h3>
<pre class="doc-code"><code class="language-bash">docker compose exec base-saas-redis redis-cli subscribe "chat:user:&lt;recipient_id&gt;"
</code></pre>
<p>Egy másik terminálban küldj egy üzenetet (2.2 vagy 2.3 pont) - a fenti
subscribe azonnal meg kell, hogy kapja a JSON eseményt.</p>
<h2>3. Integráció a Node.js real-time réteggel</h2>
<p>Az online-státusz és az "új üzenet" webes értesítés a Node.js oldalon
(<code>booker-node</code>) valósul meg. A Laravel oldal ehhez <strong>két konkrét hook pontot</strong>
biztosít; magát a websocket szervert <strong>nem</strong> ez a modul valósítja meg.</p>
<h3>3.1 Redis pub/sub - azonnali "új üzenet" esemény (ajánlott, elsődleges)</h3>
<p>Minden sikeres <code>ChatService::sendMessage()</code> hívás után egy eseményt
publikálunk a <code>chat:user:{recipient_id}</code> csatornára (a prefix a
<code class="doc-ref" title="config/chat.php">config/chat.php</code> <code>notify_channel_prefix</code> értékéből jön):</p>
<pre class="doc-code"><code class="language-json">{
  "type": "new_message",
  "match_id": "…uuid…",
  "message_id": "1786729137658#…uuid…",
  "sender_id": 6,
  "recipient_id": 7,
  "created_at": "2026-08-14T17:38:57.000000Z"
}
</code></pre>
<p>A booker-node ugyanahhoz a Redis instance-hoz kapcsolódva (élesben a
realtime Redis-csoport, lásd <code>REDIS_PUBSUB_HOST</code>) <strong>csak a nála
csatlakozott userek</strong> <code>chat:user:{userId}</code> csatornájára iratkozik fel
(első kapcsolatnál feliratkozás, utolsó bontásnál leiratkozás,
<code class="doc-ref" title="booker-node/src/ws/userChannels.js">booker-node/src/ws/userChannels.js</code>),
és a beérkező eseményt azonnal relay-eli websocketen. A <code>PUBLISH</code>
visszatérési értéke így azt mondja meg, hány node-folyamat kapta meg az
eseményt: 0 = a címzettnek nincs élő websocketje, ekkor a Laravel küld push-t
(3.5 pont). Az üzenet <strong>teljes tartalmát</strong>
szándékosan nem küldjük a payloadban (csak azonosítókat) - a kliens a
<code>GET /chat/{otherUserId}/messages</code> végponttal (vagy a Node.js réteg saját,
DynamoDB-t közvetlenül olvasó logikájával) kérje le a tartalmat.</p>
<p><strong>Fontos:</strong> ez a csatorna <strong>prefix nélküli, dedikált</strong> Redis kapcsolaton megy
(<code>redis.pubsub</code> a <code class="doc-ref" title="config/database.php">config/database.php</code>-ban), nem az
alap (<code>default</code>) kapcsolaton - az alap kapcsolat automatikusan <code>bk:</code>
prefixet tesz minden kulcs/csatornanév elé (<code>REDIS_PREFIX</code> env), ami a
pub/sub csatornaneveket is érintené, és ezt egy külső Node.js szolgáltatásnak
felesleges lenne ismernie. A csatornanév-konvenció (<code>chat:user:{id}</code>) egy
stabil, szolgáltatások közti szerződés.</p>
<h3>3.2 DynamoDB Streams - másodlagos, garantált feldolgozási útvonal</h3>
<p>A <code>messages</code> táblán <code>StreamViewType: NEW_AND_OLD_IMAGES</code> van bekapcsolva
(lásd <code class="doc-ref" title="app/Console/Commands/DynamoDbCreateMessagesTable.php">DynamoDbCreateMessagesTable.php</code>).
Ez minden <code>INSERT</code>-et, <code>UPDATE</code>-et (pl. olvasottá jelölés) <strong>és a TTL általi
törlést is</strong> megjeleníti a streamen. Node.js oldalról ez Lambda triggerrel
(ha AWS Lambda-t használtok), vagy a
<a href="https://www.npmjs.com/package/&#64;aws-sdk/client-dynamodb-streams" target="_blank" rel="noopener noreferrer"><code>&#64;aws-sdk/client-dynamodb-streams</code></a></p>
<ul>
<li>egy Kinesis-adapter csomaggal fogyasztható. Ezt érdemes olyan esetekre
tartogatni, ahol <strong>garantált</strong> feldolgozás kell (pl. audit log, vagy ha a
Redis pub/sub esemény elveszne egy újraindítás közben) - a mindennapi
"push a usernek" logikához a 3.1 pontban leírt Redis pub/sub az egyszerűbb
és alacsonyabb-latency-jű út.</li>
</ul>
<h3>3.3 Online/offline státusz - <strong>megvalósítva</strong> (booker-node)</h3>
<p>Az online-státusz tárolása nem DynamoDB-be és nem is ebbe a Laravel
modulba való - ez a websocket-kapcsolatot ténylegesen tartó Node.js
szolgáltatás (<code>booker-node</code>, testvér-repó) felelőssége, mert csak ott
ismert, hogy egy user kapcsolódva van-e éppen. Az ott megvalósított minta
egy Redis SORTED SET-en alapuló, <strong>több (efemer) Node instance-t is
figyelembe vevő</strong> referenciaszámlálás (nem egyszerű <code>SET</code>/<code>DEL</code>) - ez
lehetővé teszi, hogy a booker-node akár több, egyszerre futó ECS on
Fargate task mögött is helyesen működjön (sticky session nélkül), anélkül,
hogy egy user hamisan offline-nak látszana, amikor csak az egyik
kapcsolata szűnik meg. A pontos mechanizmust és a Fargate-specifikus
deploy megjegyzéseket lásd a <code>booker-node</code> repó README-je "Több instance /
ECS on Fargate" pontjában. A váltásokat egy <code>presence:events</code> Redis
pub/sub csatornán is jelzi, hogy minden csatlakozott kliens (és minden
instance) azonnal értesüljön róla.</p>
<p>A kliens (böngésző) az online-státuszt közvetlenül a booker-node
websocketjén keresztül kérdezi le/figyeli (<code>subscribe_presence</code> üzenet, lásd
3.4). A Laravel
<code class="doc-ref" title="app/Services/PresenceService.php">App\Services\PresenceService</code>-e
ugyanebbe a sorted setbe ír egy heartbeat-tagot (a websocket nélküli,
HTTP-pollozó kliens is online-nak számít), és ebből olvas a push-döntésnél
(<code>isOnline()</code>/<code>onlineUserIds()</code>, lásd 3.5).</p>
<h3>3.4 Chat UI és authentikáció - <strong>megvalósítva</strong></h3>
<ul>
<li><strong>Chat aloldal:</strong> <code>GET /chat</code> (<code>chat.index</code> route,
<code class="doc-ref" title="resources/views/chat/index.blade.php">resources/views/chat/index.blade.php</code>,
kliens logika:
<code class="doc-ref" title="resources/js/chat.js">resources/js/chat.js</code>) - Messenger-szerű
felület: felül a még beszélgetés nélküli matchek (online-ak zöld
kerettel elöl), bal oldalt az aktív beszélgetések (legutóbbi üzenet
szerint rendezve), középen az előzmény + emoji-t is támogató
üzenetküldés.</li>
<li><strong>Beszélgetés-lista adatforrás:</strong> <code>GET /chat/overview</code> (<code>chat.overview</code>)
<ul>
<li>a userhez tartozó matcheket adja vissza a matchelt user alapadataival
és (ha van) a beszélgetés utolsó üzenetének a match-soron denormalizált
előnézetével (<code>last_message</code>, benne az üzenet <code>id</code>-ja). A partnerek
felfüggesztés-, név- és profil-cache-e egyetlen Redis-körben (<code>MGET</code>) jön a memóba
(<code>MatchesService::prefetchMatchedUserCaches()</code>), csak a hiányzókat tölti adatbázisból - a
lista booker-node nélkül 20 mp-enként töltődik újra. Egy real-time
<code>new_message</code> esemény után a kliens nem tölti újra a teljes overview-t
és a beszélgetés teljes lapját: csak az utolsó ismert üzenet utáni
üzeneteket kéri le (<code>GET .../messages?after=&lt;id&gt;</code>, jellemzően egyetlen
elem), és helyben frissíti az oldalsávot (lásd <code>chat.js</code>
<code>onIncomingMessage()</code>).</li>
</ul>
</li>
<li><strong>booker-node authentikáció:</strong> <code>GET /chat/realtime-token</code>
(<code>chat.realtime-token</code>, <code>App\Services\RealtimeAuthService</code>) egy rövid
élettartamú, HMAC-SHA256-tal aláírt tokent állít ki, amivel a böngésző
a booker-node websocketjéhez kapcsolódik - a <code>user_id</code>-t a booker-node
kizárólag ebből a tokenből olvassa ki (nem a kliens által küldött
paraméterből), így az nem hamisítható meg. A megosztott titkot a
Laravel <code>CHAT_REALTIME_TOKEN_SECRET</code> és a booker-node <code>WS_AUTH_SECRET</code>
env értékének kell tartalmaznia (ugyanannak az értéknek). A token kiadása és a
presence-lista frissítése az <code>App\Services\RealtimeSessionService</code>-ben van;
ezt hívja a natív appok <code>GET /api/v1/realtime/token</code> végpontja is
(<code>Api\RealtimeTokenController</code>, JWT-vel hitelesítve).</li>
</ul>
<h3>3.5 Push (FCM), ha az eseményt élőben senki nem kapta meg - <strong>megvalósítva</strong></h3>
<p>A push-ról a Laravel dönt, a <code>PUBLISH</code> eredményéből
(<code class="doc-ref" title="app/Services/OfflinePushDispatcher.php">App\Services\OfflinePushDispatcher</code>),
<strong>kliens-osztályonként</strong>. A real-time réteg két osztályt ismer
(<code class="doc-ref" title="app/Support/RealtimeClient.php">App\Support\RealtimeClient</code>): a webes böngészőt (<code>web</code>) és
a natív mobil appot (<code>app</code>). A kapcsolat osztályát a realtime-token aláírt
<code>client</code> claimje adja (a webes <code>GET /chat/realtime-token</code> <code>web</code>-et, az
<code>GET /api/v1/realtime/token</code> <code>app</code>-ot állít ki; a hiányzó claim <code>web</code>, így a régi tokenek
változatlanul működnek), a kliens nem hamisíthatja.</p>
<p>A booker-node a két osztályt külön csatornákra iratkoztatja: a webes kapcsolat a
<code>chat:user:{id}</code> / <code>notify:user:{id}</code>, az app kapcsolata a
<code>chat:user:{id}:app</code> / <code>notify:user:{id}:app</code> csatornákra, az app-osztályt <strong>csak
amíg az app előtérben van</strong>. Az app a websocketen <code>{"type":"app_state","state":"foreground"|"background"}</code>
üzenettel jelzi az állapotváltást (kapcsolódáskor alapból előtérben): háttérbe váltáskor a node
leiratkozik az app-csatornákról (a socket nyitva maradhat), előtérbe váltáskor visszairatkozik és
<code>{"type":"app_state_ack"}</code>-ot küld; az app ezután szinkronizáljon a REST API-ról a
kimaradt eseményekért. A feliratkozás tehát azt jelenti: &bdquo;ennek az osztálynak van élő, kézbesítésre
alkalmas kapcsolata&rdquo;. Ha az app jelzés nélkül tűnik el (felfüggesztés, lelövés), a ping/pong
zombi-észlelés (30 mp-es ping) zárja le a kapcsolatot, és a feliratkozás vele együtt megszűnik.</p>
<p>A <code>ChatService::publishNewMessageEvent()</code> (értesítésnél a <code>UserNotificationService</code>)
mindkét csatornára publikál egyetlen pipeline-ban (<code>RealtimeClient::publishToUsers()</code>, egy Redis-kör),
és a két <code>PUBLISH</code> fogadószáma osztályonként mondja meg, hány booker-node folyamat kapta meg az eseményt.
Egy osztály tokenjeire (web: <code>web</code>; app: <code>ios</code>, <code>android</code>) akkor megy push, ha a
fogadók száma 0 <em>és</em> a websocket nélküli (HTTP-pollozó) kliense sem él: a webes pollozó a
<code>laravel-heartbeat</code>, az app pollozója a <code>laravel-heartbeat-app</code> taggal van a
<code>presence:live:{id}</code> sorted setben (<code>PresenceService::heartbeatActiveUserIds()</code>, a push-döntés
a booker-node saját tagjait szándékosan nem nézi: azt a <code>PUBLISH</code> már osztályonként lefedi). A
<code>SendChatPushJob</code> / <code>SendNotificationPushJob</code> az <code>external</code> queue-ra kerül a
platformlistával (üres lista = minden platform, a régi sorban álló jobok miatt); eseményenként legfeljebb egy job
van. Ha minden osztálynak van élő kapcsolata, se queue-job, se heartbeat-lekérdezés nincs.</p>
<p><strong>Következmény:</strong> egy nyitva felejtett (idle) böngészőlap nem nyomja el a telefon pushát, és a
háttérbe tett, de még nyitott socketű app sem a sajátját. Az osztály szemcsézettségű a döntés, nem eszközönkénti: ha a
usernek két telefonja van, és az egyik előtérben, a másik háttérben, egyik sem kap pusht (egy usernek tipikusan egy
telefonja van; eszközönkénti döntéshez eszköz-azonosító kellene a tokenbe és eszközönkénti csatorna).
A <code>CHAT_PUSH_COALESCE_SECONDS</code> összevonás is osztályonként külön ablakot tart (a webre küldött push ne nyelje
el az appra küldöttet). Az <code>PUSH_MOBILE_WHEN_WEB_ACTIVE=false</code> (<code>config('chat.push_mobile_when_web_active')</code>,
alapérték: igaz) kikapcsolja a mobil pusht, ha a usernek épp aktív webes klienseje van; alapból a telefon a nyitott
böngészőlap mellett is csörög.</p>
<p><strong>Miért nem a booker-node dönt?</strong> Korábban minden node-példány minden
eseményt megkapott (<code>PSUBSCRIBE chat:user:*</code>), és a címzettet nem tartó
példányok mind lefuttattak egy presence-lekérdezést (ZCOUNT), offline
címzettnél egy zárat (SET NX), végül HTTP-n visszahívták a Laravelt
(<code>/api/internal/chat/push-fallback</code>): N példánynál üzenetenként ~N-2N
Redis-művelet és egy belső kérés a web-rétegen. Egy admin-broadcast ezt a
userszámmal szorozta. A Laravel-oldali döntéssel a node-példányok
hozzáadása már nem növeli az üzenetenkénti Redis-terhelést. A korábban
„ismerten élő” node-ot figyelő health-check lánc
(<code>DirectChatPushFallbackJob</code>, <code>RealtimeGatewayHealthService</code>) ezzel
megszűnt: leállt booker-node mellett a <code>PUBLISH</code> 0-t ad, és ugyanez az út
küld push-t.</p>
<p><strong>Több régió:</strong> másik régióban élő címzettnél a presence és a
<code>PUBLISH</code> a címzett régiójának Redis-ébe megy (1.4 pont), a push-kérés pedig
(a már eldöntött platformlistával) az ottani Redis <code>push:pending</code> listájára kerül, mert az FCM-tokenjei abban a
régióban vannak; az ottani scheduler <code>push:dispatch-pending</code> parancsa 5
másodpercenként sorba állítja (csak beállított <code>APP_REGION</code> mellett fut).</p>
<p><strong>Átmeneti végpontok:</strong> a <code>POST /api/internal/chat/push-fallback</code> és a
<code>POST /api/internal/notifications/push-fallback</code> csak egy deploy-ciklusig
marad: a régi (pattern-feliratkozásos) booker-node-példányok egy gördülő deploy
alatt még hívják. Az új booker-node kiélesítése után a két controllerrel, a
route-okkal és a tesztjeikkel együtt törölhető (lásd a Nyitott teendők oldalt).</p>
<p>A device/FCM-tokeneket és a Firebase service-account titkot <strong>a Laravel
oldal birtokolja és kezeli</strong> (nem a Node réteg), hogy:</p>
<ul>
<li>a Firebase secretet ne kelljen két különböző nyelvű szolgáltatásban is
tárolni/kezelni,</li>
<li>a booker-node-nak ne kelljen közvetlen MySQL hozzáférést adni a users
táblához.</li>
</ul>
<p><strong>Redis Cluster-re váltásnál</strong> sharded pub/sub (<code>SPUBLISH</code>/<code>SSUBSCRIBE</code>)
kell: a cluster sima <code>PUBLISH</code>-e csak a helyi node feliratkozóit számolja, így
a 0-s eredmény nem jelentené megbízhatóan, hogy senki nem kapta meg.</p>
<p><strong>Éles bevezetés:</strong> előbb a booker-node (az új csatornák és az <code>app_state</code>), utána a base-saas. Új
base-saas régi node mellett az app-csatornát senki nem hallgatja, ezért az appra minden eseményről megy push (az appok
még nincsenek kint, így ez nem okoz kárt). Mérete: üzenetenként +1 <code>PUBLISH</code> (ugyanabban a pipeline-ban,
nincs plusz Redis-kör), user-oldalon legfeljebb 4 feliratkozott csatorna (csak a két osztállyal csatlakozóknál), az
<code>app_state</code>-váltás 1-1 SUBSCRIBE/UNSUBSCRIBE.</p>
<p><strong>Komponensek:</strong></p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Fájl</th>
<th>Szerep</th>
</tr>
</thead>
<tbody>
<tr>
<td><code class="doc-ref" title="app/Http/Middleware/VerifyInternalServiceSecret.php">app/Http/Middleware/VerifyInternalServiceSecret.php</code></td>
<td>Megosztott titkos kulcs ellenőrzése (<code>CHAT_INTERNAL_SECRET</code> / booker-node <code>LARAVEL_INTERNAL_SECRET</code>) a <code>/api/internal/*</code> végpontokon</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Services/OfflinePushDispatcher.php">app/Services/OfflinePushDispatcher.php</code></td>
<td>A push-döntés: 0 feliratkozó + nem online → <code>SendChatPushJob</code>/<code>SendNotificationPushJob</code>, másik régióban a <code>push:pending</code> lista</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Http/Controllers/Internal/ChatPushController.php">app/Http/Controllers/Internal/ChatPushController.php</code></td>
<td>Átmeneti belső végpont a régi booker-node-példányoknak (lásd fent)</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Services/PushNotificationService.php">app/Services/PushNotificationService.php</code></td>
<td>Tényleges FCM küldés (<code>kreait/firebase-php</code>), elavult tokenek automatikus törlése</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Models/DynamoFcmToken.php">app/Models/DynamoFcmToken.php</code></td>
<td><code>fcm_tokens</code> DynamoDB tábla (hash: <code>token</code>, GSI: <code>user_id-index</code>) - lásd <code>php artisan dynamodb:create-fcm-tokens-table</code>. A SQL-es cascade delete helyett a <code>User::booted()</code> <code>static::deleted()</code> hookja takarítja a user tokenjeit.</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Http/Controllers/PushSubscriptionController.php">app/Http/Controllers/PushSubscriptionController.php</code></td>
<td><code>POST /push/subscribe</code> / <code>POST /push/unsubscribe</code> - a böngésző itt regisztrálja a saját FCM tokenjét</td>
</tr>
<tr>
<td><code class="doc-ref" title="resources/js/push.js">resources/js/push.js</code></td>
<td>Firebase JS SDK: engedélykérés, token lekérés, regisztráció</td>
</tr>
<tr>
<td><code class="doc-ref" title="public/firebase-messaging-sw.js">public/firebase-messaging-sw.js</code></td>
<td>Háttér (background) push service worker</td>
</tr>
</tbody>
</table></div>
<p><strong>Aktiválás:</strong> amíg a <code>FIREBASE_CREDENTIALS</code> (szerver oldal) vagy a
<code>VITE_FIREBASE_*</code> (böngésző oldal, publikus web-konfiguráció) env
változók üresek, a funkció csendben ki van kapcsolva - nincs hiba, csak
nem küld/kér push-t. Lásd <code>.env.example</code> a pontos változólistáért és a
Firebase konzolból beszerzendő értékekért.</p>
<p><strong>Natív appok:</strong> a push a token platformja (<code>web</code>, <code>ios</code>,
<code>android</code>) szerint külön csomagolt üzenetben megy (Android: <code>AndroidConfig</code>,
iOS: <code>ApnsConfig</code> thread-id-vel, collapse-id-vel és badge-dzsel; a <code>data</code>
app-semleges, <code>url</code> csak a webes tokennek). A natív tokenek regisztrálása a
<code>POST/DELETE /api/v1/devices/push-token</code>, a kijelentkezés is törli őket - a részleteket
lásd az <a href="{{ route('admin.docs.api') }}">{{ __('admin-docs.pages.api.title', [], 'hu') }}</a> oldalon.</p>
<p>Egy beszélgetésről ugyanannak a címzettnek legfeljebb
<code>chat.push_coalesce_seconds</code> (<code>CHAT_PUSH_COALESCE_SECONDS</code>, alapból 60 mp)
anként megy "új üzenet" push (<code>PushNotificationService::sendNewMessageNotification()</code>); 0 = minden üzenetre.</p>
<h2>4. Éles (production) teendők</h2>
<ul>
<li><input disabled type="checkbox"> <code>php artisan dynamodb:create-messages-table</code> futtatása éles AWS
DynamoDB-n (<code>DYNAMODB_CONNECTION=aws</code>) - ellenőrizd, hogy a használt
IAM jogosultság tartalmazza a <code>CreateTable</code>, <code>UpdateTimeToLive</code>,
<code>PutItem</code>, <code>Query</code>, <code>UpdateItem</code>, <code>DeleteItem</code>, <code>BatchGetItem</code> (a <code>GET /chat/unread</code>
miatt), <code>DescribeTable</code> jogokat, illetve ha a Node.js réteg a Streamet is olvassa,
<code>DescribeStream</code>/<code>GetRecords</code>/<code>GetShardIterator</code> jogot is.</li>
<li><input disabled type="checkbox"> Ellenőrizd, hogy a <code>REDIS_PREFIX</code> / <code>redis.pubsub</code> kapcsolat ugyanarra
a Redis instance-ra mutat, amit a Node.js real-time szolgáltatás is
használ éles környezetben (jelenleg mindkettő a projekt saját Redisét
használja - ha a Node.js szolgáltatás külön Redis-t kapna, a csatorna
konvenciót ott is szinkronban kell tartani).</li>
<li><input disabled type="checkbox"> Terhelés/költség: a <code>messages</code> tábla <code>PAY_PER_REQUEST</code> billing módban
van - nagyon magas, kiszámítható forgalom esetén érdemes lehet
provisioned capacity + auto-scaling-re váltani, de ehhez előbb valós
forgalmi adatok kellenek.</li>
<li><input disabled type="checkbox"> Üzenet-tartalom validáció jelenleg csak hossz-korlát (max 2000 karakter)
- ha kell tartalom-moderáció (pl. profanity filter, spam-védelem),
azt a <code>ChatController::send()</code>-be vagy egy külön middleware-be érdemes
betenni.</li>
<li><input disabled type="checkbox"> Ha hosszabb megőrzési idő kell bizonyos üzeneteknek (pl. jogi
megőrzési kötelezettség), az jelenlegi tervben <strong>nincs</strong> megoldva - az
alapból 1 órás TTL szándékosan végleges törlés, nincs "archiválás"
másik táblába.</li>
<li><input disabled type="checkbox"> Állítsd be a <code>CHAT_REALTIME_TOKEN_SECRET</code>-et éles környezetben (és a
booker-node oldali <code>WS_AUTH_SECRET</code>-et ugyanarra az értékre) -
enélkül a <code>GET /chat/realtime-token</code> 503-at ad, és nincs
online-státusz/push a chat UI-n.</li>
<li><input disabled type="checkbox"> Éles domainen érdemes a booker-node websocketjét (<code>/ws</code>) a base-saas
Laravel-lel <strong>azonos origin alá</strong> reverse-proxyolni (pl. nginx
<code>location /ws { proxy_pass ...; }</code> + <code>wss://</code>) - ez elkerüli a
vegyes-tartalom (mixed content) problémát HTTPS oldalon, és
egyszerűbbé teszi a hálózati/tűzfal-szabályokat, mint egy külön
portra/subdomainre mutató <code>CHAT_REALTIME_WS_URL</code>.</li>
<li><input disabled type="checkbox"> Ha az app több régióban (adatközpontban) fut: állítsd be minden
deploymentnek a saját <code>APP_REGION</code>-jét (<code>EU</code>/<code>US</code>), és mindkét
deploymentnek a MÁSIK régió <code>REDIS_EU_*</code>/<code>REDIS_US_*</code> elérését is
(lásd 1.4 pont) - enélkül a cross-region chat-üzenetek badge-e/pub-sub
eseménye sosem jut el a másik adatközpont real-time rétegéhez.
Egy-adatközpontos élesítésnél ezt hagyd üresen (no-op).</li>
<li><input disabled type="checkbox"> Push fallbackhoz (3.5): hozz létre egy Firebase projektet, tölts fel
egy service-account kulcsot (<code>FIREBASE_CREDENTIALS</code>, pl.
<code>storage/app/firebase/service-account.json</code> - <strong>ne kerüljön
verziókezelésbe</strong>), és töltsd ki a böngésző oldali <code>VITE_FIREBASE_*</code> +
<code>VITE_FIREBASE_VAPID_KEY</code> értékeket a Firebase konzolból. Állítsd be a
<code>CHAT_INTERNAL_SECRET</code>-et (és a booker-node oldali
<code>LARAVEL_INTERNAL_SECRET</code>-et ugyanarra) - enélkül a <code>/api/internal/*</code>
végpont minden hívást elutasít. A <code>/api/internal/*</code> végpontot érdemes
hálózati szinten is csak a booker-node-ból elérhetővé tenni (ne legyen
az internetről közvetlenül hívható).</li>
</ul>

