@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb', 'redis', 'databases', 's3']])
<p>Ez a dokumentum összefoglalja, melyik adatbázis-kapcsolat tartozik egyetlen
régióhoz, melyik fedi le az összes régiót, és melyik modell melyiket
használja.</p>
<p><strong>Régió</strong> itt az infra-régiót (adatközpontot) jelenti: <code>APP_REGION</code> = <code>EU</code>
vagy <code>US</code>, lásd <code class="doc-ref" title="config/region-guard.php">config/region-guard.php</code>. Ma
élesben egyetlen régió fut (<code>APP_REGION</code> üres), ilyenkor minden régiós
logika no-op. Az alábbi felosztás a multi-region deployra vonatkozik (lásd
<a href="{{ route('admin.docs.deploy-production') }}#s10">{{ __('admin-docs.pages.deploy-production.title', [], 'hu') }}</a> 10. pont).</p>
<p>A felosztás alapelve: minden régió-deployment a <strong>saját <code>.env</code>-jében</strong> állítja
a saját régiós hostjait. Ugyanaz a Laravel connection-név (pl. <code>locations</code>,
Redis <code>default</code>) tehát régiónként más-más fizikai adatbázisra mutat. Külön
connection-név (<code>region_eu</code>/<code>region_us</code>) csak ott van, ahol a kód
tudatosan a <strong>másik</strong> régióba ír vagy onnan olvas.</p>
<h2>1. Áttekintés</h2>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Kapcsolat</th>
<th>Típus</th>
<th>Hatókör</th>
<th>Mire</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>mysql</code></td>
<td>Aurora MySQL (Serverless v2 + RDS Proxy)</td>
<td><strong>Több régiós</strong>: egyetlen, közös cluster</td>
<td>Minden Eloquent modell (kivéve <code>UserLocation</code>)</td>
</tr>
<tr>
<td><code>locations</code></td>
<td>Aurora PostgreSQL + PostGIS</td>
<td><strong>Egy régiós</strong>: régiónként külön cluster</td>
<td>User GPS-koordináták</td>
</tr>
<tr>
<td>DynamoDB <code>aws</code> / <code>aws_iam_role</code></td>
<td>DynamoDB</td>
<td><strong>Egy régiós</strong>: a deployment saját régiója</td>
<td>Minden <code>Dynamo*</code> modell</td>
</tr>
<tr>
<td>DynamoDB <code>region_eu</code> / <code>region_us</code></td>
<td>DynamoDB</td>
<td><strong>Cross-region</strong>: a MÁSIK régió <code>messages</code> táblája</td>
<td>Csak <code>DynamoMessage</code></td>
</tr>
<tr>
<td>Redis <code>default</code> / <code>cache</code> / <code>pubsub</code></td>
<td>ElastiCache Redis</td>
<td><strong>Egy régiós</strong></td>
<td>Cache, session, queue, badge-számlálók, pub/sub, presence</td>
</tr>
<tr>
<td>Redis <code>region_eu(_pubsub)</code> / <code>region_us(_pubsub)</code></td>
<td>ElastiCache Redis</td>
<td><strong>Cross-region</strong>: a MÁSIK régió Redis-e</td>
<td><code>ChatService</code> és <code>UserNotificationService</code> a címzett felé (<code>App\Support\RegionalRedis</code>)</td>
</tr>
</tbody>
</table></div>
<p>Nem használt (Laravel-boilerplate) kapcsolatok: <code>mariadb</code>, <code>pgsql</code>, <code>sqlsrv</code>.
A <code>sqlite</code> (<code>:memory:</code>) csak a PHPUnit tesztekhez kell (lásd <code>phpunit.xml</code>).</p>
<h2>2. Több régiós: <code>mysql</code> (Aurora MySQL)</h2>
<p>Egyetlen, az összes régiót kiszolgáló cluster. Szándékosan nincs régiónkénti
sharding, lásd <a href="{{ route('admin.docs.invoicing') }}">{{ __('admin-docs.pages.invoicing.title', [], 'hu') }}</a> 1.5 pont (egy korábbi
<code>RegionalConnectionResolver</code> kísérletet visszavontunk). Olvasás/írás
szétválasztva (<code>DB_READ_HOST</code>, <code>sticky</code>), lásd <a href="{{ route('admin.docs.aurora') }}">{{ __('admin-docs.pages.aurora.title', [], 'hu') }}</a>.</p>
<p>Ez az alapértelmezett connection (<code>DB_CONNECTION=mysql</code>), minden olyan
Eloquent modell ezt használja, aminek nincs saját <code>$connection</code>-je:</p>
<ul>
<li><strong>Felhasználó, fiók:</strong> <code>User</code>, <code>Profile</code>, <code>SocialAccount</code>, <code>RefreshToken</code>
(API refresh tokenek, közösnek kell lennie, mert a refresh bármelyik
régióba érkezhet), <code>UserRegion</code>
(a régióváltás "impossible travel" védelméhez - azért kell közösnek
lennie, hogy mindkét régió lássa, hol járt utoljára a user), <code>UserBlock</code></li>
<li><strong>Adatexport:</strong> <code>AccountExport</code> (<code>account_exports</code>: userenként egy sor, <code>user_id</code> az elsődleges kulcs és
cascade-es idegen kulcs; <code>status</code> (<code>pending</code>, <code>processing</code>, <code>ready</code>, <code>failed</code>), <code>region_code</code>
(az <code>APP_REGION</code>, amelyik a fájlt írta), <code>path</code>, <code>size_bytes</code>, <code>requested_at</code>, <code>completed_at</code>, <code>expires_at</code>).
Az újrakérés a sort újrahasznosítja, a régi fájlt az új megírása után törli. A fájl a <code>s3_exports</code> diszken él
(<code>account-exports/{user_id}/{uuid}.json</code>, a kérést kiszolgáló régióban), a napi <code>account-exports:prune</code> a lejárt (alapból 7 nap) fájlokat és
sorokat törli, régiónként csak a saját <code>region_code</code>-jú sorokat; az S3 lifecycle (+7 nap) csak védőháló. A fióktörlés a sort és a fájlt is törli.</li>
<li><strong>Moderáció, support:</strong> <code>UserReport</code>, <code>UserReportAppeal</code>, <code>SupportTicket</code>,
<code>SupportTicketReply</code></li>
<li><strong>Számlázás, fizetés:</strong> <code>BillingAccount</code>, <code>Invoice</code>, <code>InvoiceItem</code>,
<code>Refund</code>, <code>Expiration</code>, valamint a Cashier <code>Subscription</code> és
<code>SubscriptionItem</code> modelljei</li>
<li><strong>Jogi megfelelőség:</strong> <code>LegalRegion</code>, <code>LegalCountry</code>, <code>LegalDocument</code>,
<code>LegalDocumentCountry</code>, <code>LegalAcceptance</code> (ez utóbbi csak akkor, ha
<code>LEGAL_COMPLIANCE_ACCEPTANCE_DRIVER=eloquent</code>, lásd 4. pont)</li>
<li><strong>Tartalom:</strong> <code>FaqCategory</code>, <code>FaqItem</code></li>
<li><strong>Üzemeltetés, statisztika:</strong> <code>DailyStat</code>, <code>AiTokenUsageLog</code>, valamint a
hibabejelentő <code>ReportedError</code>, <code>ErrorSubscription</code> és
<code>LoggedEvent</code> modelljei</li>
<li><strong>Laravel infrastruktúra:</strong> <code>database</code> driveres cache/session/queue esetén
a <code>cache</code>, <code>sessions</code>, <code>jobs</code> táblák (élesben a cache és a queue nem ezt használja,
lásd 5. pont). A <code>failed_jobs</code> viszont élesben is használt: a <code>QUEUE_FAILED_DRIVER</code>
alapértéke <code>database-uuids</code>, így a sikertelen jobok a queue driverétől függetlenül ide kerülnek;
a napi <code>queue:prune-failed --hours=720</code> 30 nap után törli őket. A <code>password_reset_tokens</code>
lejárt sorait az óránkénti <code>auth:clear-resets</code> takarítja, fióktörléskor pedig a függő token
sora is törlődik (a valódi e-mail-címet tárolja). A támogatási jegyeknek nincs megőrzési ideje
(2026-11-12-i döntés): csak fióktörléskor törlődnek.</li>
</ul>
<h2>3. Egy régiós: <code>locations</code> (Aurora PostgreSQL + PostGIS)</h2>
<p>Régiónként külön cluster, de <strong>nincs</strong> külön régiónkénti connection-név:
minden deployment a saját <code>LOCATION_DB_HOST</code>-jára mutat. Ez elég, mert a
koordináta-írás mindig a kérést épp kiszolgáló, saját userre történik (lásd
<code class="doc-ref" title="config/database.php">config/database.php</code> <code>locations</code> docblock,
<code>App\Services\UserLocationService</code>). A <code>users</code> tábla nincs itt, nincs
cross-database FK.</p>
<ul>
<li><code>UserLocation</code> (<code>user_locations</code> tábla, <code>protected $connection = 'locations'</code>)
<ul>
<li>Megőrzés: a 30 napja nem frissült sort (= 30 napja inaktív user; az aktív user sorát a heartbeat
naponta frissíti, a kézi helyzetét is) a napi <code>locations:prune-stale</code> törli
(<code>LOCATION_RETENTION_DAYS</code>, lásd <code>App\Console\Commands\PruneStaleLocationsCommand</code>).
A user a következő belépéskor az első heartbeattel újra beírja a helyzetét.</li>
<li>Userenként egyetlen pozíció. <code>is_manual</code> + <code>manual_city_id</code> (2026-10-09):
a Platinum csomag kézi helyzete - egy listás város (<code>database/data/cities.php</code>,
GeoNames, <code>php artisan locations:build-city-list</code>) koordinátája, amit a
GPS-heartbeat nem ír felül, amíg a csomag engedi (lásd
<code>UserLocationService::setManualLocation()</code>/<code>recordLocation()</code>). Mivel ez az
egyetlen tárolt pont, a Discover, a match-távolság (<code>DiscoverService::isCandidate()</code>)
és a jelentés-jogosultság (<code>UserSafetyService::mayReport()</code>) is ebből számol,
és a többiek is itt látják a usert.</li>
</ul>
</li>
<li><strong>Olvasás/írás szétválasztva</strong> (2026-10-13): a <code>SELECT</code>-ek (Felfedezés
KNN-lekérdezése, körzet-ellenőrzés) a <code>LOCATION_DB_READ_HOST</code>-ra (Aurora
reader / RDS Proxy READ_ONLY végpont) mennek, az írások a writerre; <code>sticky</code>,
mint a <code>mysql</code>-nél. Élesben a scale méretprofilban 1 reader és RDS Proxy (booker-infra
<code>aurora_postgres_reader_count</code>, <code>location_db_proxy</code>); a starter és a growth profilban
egyik sincs, ekkor a <code>LOCATION_DB_READ_HOST</code> a cluster reader endpointja, ami a writerre mutat. Proxy mögött a
kapcsolódáskori <code>SET time zone</code>/<code>SET search_path</code> és a szerveroldali prepare
ki van kapcsolva (<code>LOCATION_DB_SESSION_SETTINGS=false</code>,
<code>LOCATION_DB_EMULATE_PREPARES=true</code>), mert ezekre az RDS Proxy a kapcsolatot a
klienshez kötné („pinning”); a két értéket a <code>locations:create-table</code> a
szerepkör alapértelmezéseként állítja be (<code>ALTER ROLE ... SET</code>). A pinning
élesben a CloudWatch <code>DatabaseConnectionsCurrentlySessionPinned</code> metrikáján
ellenőrizhető.</li>
<li><strong>Lájk Postgres nélkül:</strong> a Felfedezés-lista kiadott jelöltjeit a
<code>DiscoverService</code> 15 percig cache-eli (<code>discover_shown_candidates:{id}</code>), és a
lájk ezekre nem kérdezi le újra a távolságot - lájkonként egy Postgres-kapcsolat
elmarad.</li>
</ul>
<h2>4. DynamoDB</h2>
<h3>4.1 Egy régiós: <code>aws</code> / <code>aws_iam_role</code></h3>
<p><code>DYNAMODB_CONNECTION</code> (élesben <code>aws_iam_role</code>, lokálban <code>local</code>, tesztben
<code>test</code>). A deployment saját AWS régiójában lévő táblákat éri el. Ezeknél a
modelleknél nincs cross-region routing: mindig a kérést kiszolgáló
deployment régiójának táblájába írnak.</p>
<p><strong>Tábla-előtag:</strong> a <code>DYNAMODB_TABLE_PREFIX</code> (<code>config/dynamodb.php</code>
<code>table_prefix</code>) minden tábla neve elé kerül (előtag + név, tesztben + <code>_test</code>),
pl. <code>development_messages</code>. Akkor kell, ha két környezet ugyanabban az AWS
accountban fut: a development stack ezzel nem keveredik az éles táblákkal.
Élesben és lokálban üres. Az előtag csak a <code>Dynamo*</code> modelleken él (a
<code>locations</code> PostgreSQL tábla és a MySQL külön adatbázis), és egy környezeten
belül utólag nem módosítható: az új előtag új, üres táblákat jelent. Az
összes tábla egy paranccsal létrehozható: <code>php artisan dynamodb:create-tables</code>
(idempotens; a development stack deploy-ja ezt automatikusan lefuttatja,
éles AWS-en a bootstrap-identitás futtatja kézzel).</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Modell</th>
<th>Tábla</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>DynamoUserMatch</code></td>
<td><code>matches</code></td>
</tr>
<tr>
<td><code>DynamoUserLike</code></td>
<td><code>likes</code> (a Felfedezésben leadott, még nem viszonzott lájkok: hash key a lájkoló <code>user_id</code>, range key a <code>liked_user_id</code>; TTL = <code>LIKES_TTL_DAYS</code>, alapból 90 nap; GSI nincs, a viszonzottság egy kulcsos <code>GetItem</code>)</td>
</tr>
<tr>
<td><code>DynamoUserNotification</code></td>
<td><code>notifications</code></td>
</tr>
<tr>
<td><code>DynamoPaymentRecord</code></td>
<td><code>payments</code></td>
</tr>
<tr>
<td><code>DynamoAuditLog</code></td>
<td><code>audit_logs</code> (napi GSI shardolt kulccsal, lásd 8.2 pont)</td>
</tr>
<tr>
<td><code>DynamoExternalApiLog</code></td>
<td><code>external_api_logs</code> (Stripe/Billingo admin napló: kérésenként egy partíció, egy összefoglaló és hívásonként egy elem; TTL = <code>EXTERNAL_API_LOG_RETENTION_DAYS</code>, alapból 7 nap; ritka <code>day_bucket-index</code> a listához)</td>
</tr>
<tr>
<td><code>DynamoFcmToken</code></td>
<td><code>fcm_tokens</code></td>
</tr>
<tr>
<td><code>DynamoLegalAcceptance</code></td>
<td><code>legal_acceptances</code> (<code>LEGAL_COMPLIANCE_ACCEPTANCE_DRIVER=dynamodb</code> esetén; saját connection a <code>LEGAL_COMPLIANCE_DYNAMODB_CONNECTION</code>-nel adható, üresen az alapértelmezett). Kulcs: hash <code>user_id</code>, range <code>id</code> (ULID), <strong>GSI nincs</strong>: a <code>getAcceptanceForUser()</code> a user sorait kérdezi le a táblakulcson (legújabb elöl, <code>type</code> és <code>region_code</code> szűrővel, az összes lapot végigolvasva, mert a DynamoDB a <code>Limit</code>-et a szűrés előtt alkalmazza). A korábbi <code>type_region_index</code> GSI (<code>user_type_region</code>) minden elfogadás-írást és a tárolást megduplázta, a <code>getAcceptanceForUser()</code> pedig csak a régió beállításakor fut (<code>POST /compliance/region</code>, <code>POST /api/v1/legal/region</code>, <code>default</code> mód, egy regionális dokumentumtípusra), kéréskor nem. A már létező (pl. DynamoDB Local) táblákon a GSI megmarad, de senki nem olvassa és az új sorok már nem írják az attribútumát; éles táblán elhagyható (<code>aws dynamodb update-table</code> <code>Delete</code> GSI-művelettel, helyben, a tábla nem cserélődik).</td>
</tr>
</tbody>
</table></div>
<h3>4.2 Régiónként külön, cross-region eléréssel: <code>messages</code></h3>
<p>A <code>messages</code> tábla régiónként (EU/US) külön példány, és a <code>DynamoMessage</code>
az egyetlen modell, ami a MÁSIK régió táblájába is ír/olvas
(<code>DynamoMessage::onRegion()</code> / <code>connectionForRegion()</code>):</p>
<ul>
<li>A match létrejöttekor lefagyasztott <code>home_region_code</code>/<code>peer_region_code</code>
(<code>DynamoUserMatch</code>, a userek <code>users.default_region_code</code>-ja alapján) dönti
el a régiót.</li>
<li>Saját régió vagy üres kód esetén a helyi <code>aws</code>/<code>aws_iam_role</code> connection
jön, egyébként a <code>config('region-guard.dynamodb_connections')</code> szerinti
<code>region_eu</code>/<code>region_us</code> (explicit kulcs/secret, <code>DYNAMODB_EU_*</code>/
<code>DYNAMODB_US_*</code>).</li>
<li>Cross-region matchnél a címzett-oldali másolatot a
<code>WriteCrossRegionMessageJob</code> írja (<code>cross-region-messages</code> queue).</li>
</ul>
<p>Részletek: <a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a> 1.5 pont.</p>
<h2>5. Redis</h2>
<h3>5.1 Egy régiós: <code>default</code>, <code>cache</code>, <code>pubsub</code></h3>
<p>Régiónként külön ElastiCache. Élesben a scale méretprofilban (booker-infra <code>redis_split = true</code>,
2026-10-13; a starter és a growth profilban egy csoport, mindhárom kapcsolat arra mutat) a három kapcsolat <strong>három külön replikációs csoportra</strong> mutat:
<code>REDIS_HOST</code> (fő), <code>REDIS_CACHE_HOST</code> (cache, <code>allkeys-lru</code>) és
<code>REDIS_PUBSUB_HOST</code> (realtime; a booker-node is ide csatlakozik). Egy Redis
egyetlen szálon dolgozik, és az app a replikáról nem olvas (az csak
failoverre van), így ez háromszor annyi parancsot bír, és a cache memóriahiánya
nem dobja el a session-öket. Üresen a két utóbbi a <code>REDIS_HOST</code>-ra esik vissza
(lokálban egy Redis van).</p>
<p>Minden kapcsolat 2 mp-es kapcsolódási és olvasási időkorlátot kap
(<code>REDIS_TIMEOUT</code>, <code>REDIS_READ_TIMEOUT</code>) és egy újrapróbálkozást
(<code>REDIS_MAX_RETRIES</code>) - korábban a PHP 60 mp-es <code>default_socket_timeout</code>-ja
érvényesült, egy Redis-akadás minden php-fpm workert egy percre lefogott.</p>
<ul>
<li><code>default</code>: queue (<code>QUEUE_CONNECTION=redis</code>), session
(<code>SESSION_DRIVER=redis</code>), a chat badge-számlálói (<code>ChatService</code>), a
kijelentkezett API access tokenek listája (<code>AccessTokenBlacklist</code>; több
régiónál a <code>JWT_BLACKLIST_REPLICATE_TO</code> szerinti kapcsolatokra is kiírja)</li>
<li><code>cache</code>: a Laravel cache (<code>CACHE_STORE=redis</code>), többek közt a
<code>UserRegion</code> és a jogi dokumentumok cache-e, valamint a throttle-számlálók.
A minden kérésen olvasott két globális jogi kulcs (<code>regions_for_countries</code>,
<code>published_legal_document_versions</code>) elé egy konténerenkénti helyi réteg
került (<code>App\Support\NodeLocalCache</code>, <code>LOCAL_CACHE_TTL_SECONDS</code>, alapból 30 mp):
kérésenként két Redis-olvasás elmarad</li>
<li><code>pubsub</code>: prefix nélküli pub/sub a <code>booker-node</code> real-time rétegnek
(<code>UserNotificationService</code>, <code>ChatService</code>), valamint a presence
(<code>PresenceService</code>, <code>config('presence.redis_connection')</code>)</li>
</ul>
<p><strong>Új cache-kulcsok (2026-11-28, a mobil API visszaélés elleni védelme).</strong>
<code>sms_global_hourly:{sms-global}:{ÓÓ}</code> és <code>sms_global_daily:{sms-global}:{nap}</code> (UTC, <code>YmdH</code> / <code>Ymd</code>): a globális SMS-megszakító
számlálói (<code>PhoneCodeService</code>, <code>AtomicCounter::incrementMany()</code>: egy Lua-script növeli mindkettőt egy körben, az 1-et kapó állít <code>EXPIREAT</code>-et
az ablak vége + 1 perc időpontra). A közös <code>{sms-global}</code> hash-tag azonos hash-slotot ad, ha a Redis cluster módban futna.
<code>sms_global_limit_reported:{hourly|daily}</code> (1 óra) és <code>app_check_reported:{mód}:{ok}</code> (1 óra): az óránkénti riasztás/jelentés zárjai
(<code>Cache::add</code>). A Firebase App Check Google-kulcsai (JWKS) nem Redisben, hanem fájlban élnek:
<code>storage/framework/cache/firebase-app-check</code> (<code>config('mobile.app_check.key_cache_path')</code>), így Redis-kiesés esetén is elérhetők.</p>
<p><strong>Kulcs-előtagok.</strong> A phpredis globális előtagja a <code>REDIS_PREFIX</code> (alapból <code>bk:</code>),
a cache-kulcsok ezen belül még a <code>CACHE_PREFIX</code>-et (alapból <code>c:</code>) viselik, tehát egy cache-kulcs
előtagja <code>bk:c:</code>. Korábban mindkettő az <code>APP_NAME</code>-ből képződött
(<code>laravel-database-laravel-cache-</code>, 31 bájt minden kulcson: egy 1 bájtos értékű throttle-számláló kulcsa 94 bájt,
a kulcs+érték 152 bájt volt), és az <code>APP_NAME</code> javítása csendben átírta volna az összes kulcsot. Ezért az értékek
rövidek és explicitek, és <strong>minden taskban és régióban azonosnak kell lenniük</strong> (a <code>region_*</code>
kapcsolatok az <code>options.prefix</code>-et öröklik, a <code>pubsub</code> és a <code>region_*_pubsub</code> prefix nélküli;
a <code>booker-node</code> csak az utóbbit használja). Módosításuk mindenkit kijelentkeztet (a session a Redisben él),
eldobja a throttle-számlálókat és a Redis-queue tartalmát, és kiüríti a cache-t. A session-süti neve
(<code>SESSION_COOKIE</code>, alapból <code>base_saas_session</code>) szintén explicit. Beállítás: Terraform
<code>redis_key_prefix</code>, <code>cache_key_prefix</code>, <code>session_cookie_name</code>, a <code>deploy.sh</code>-ban
<code>REDIS_PREFIX</code>, <code>CACHE_PREFIX</code>, <code>SESSION_COOKIE</code>.</p>
<h3>5.3 Redis-kulcs katalógus (2026-11-28)</h3>
<p>Az alkalmazás minden Redis/cache-kulcsa. <strong>Elnevezési szabály:</strong> <code>snake_case</code> szavak, szegmensek között <code>:</code> (pl. <code>phone_challenge:{hash}</code>, <code>auth_user:{id}</code>); kötőjel és NAGYBETŰ nincs. A cache-kulcsok a <code>bk:c:</code>, a közvetlen <code>default</code>-kulcsok a <code>bk:</code> előtagot viselik (lásd fent); a <code>pubsub</code> kulcsai prefix nélküliek. A <strong>booker-node-dal közös</strong> kulcsokat (<code>presence:*</code>, a <code>chat:user:</code> és <code>notify:user:</code> csatornák) átnevezni tilos, a node ugyanezt a formátumot olvassa/írja; a node semmilyen más Laravel-kulcsot nem használ. Az átnevezés (2026-11-28) a tranziens kulcsokat eldobta (a deploynál minden ilyen kulcs újraépül): az <strong>átnevezett keretszámlálók</strong> (<code>matches_count:</code>, <code>qr_invitations_count:</code>, <code>event_invites:</code>, régi nevükön <code>MATCHES_COUNT:</code>, <code>QR_INVITATIONS_COUNT:</code>, <code>EVENT_INVITES:</code>) a deploy pillanatában nullázódnak, vagyis a hónap közbeni deploy egyszer ad új keretet; az <code>auth_user:</code> átnevezése mindenkit újratölt a cache-ből (nem jelentkeztet ki, a session külön kulcs). A méretek becsültek (érték + a kulcs kb. 40-90 B).</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Kulcs-minta</th>
<th>Tulajdonos</th>
<th>Kapcsolat / store</th>
<th>TTL</th>
<th>Méret (kb.)</th>
<th>booker-node osztja?</th>
</tr>
</thead>
<tbody>
<tr><th colspan="6">Felhasználói és jogi cache-ek (cache kapcsolat)</th></tr>
<tr>
<td><code>auth_user:{id}</code></td>
<td>PrefetchingUserProvider, CacheUserOnLogin, User::findCached</td>
<td>cache (<code>cache-auth-user.store</code>)</td>
<td>24 óra (<code>cache-auth-user.ttl</code>)</td>
<td>kb. 1-2 KB (a user attribútumai)</td>
<td>nem</td>
</tr>
<tr>
<td><code>profile:{id}, user_region:{id}</code></td>
<td>Profile, UserRegion (<code>CachedByUserId</code>)</td>
<td>cache</td>
<td>24 óra (<code>PROFILE_CACHE_TTL</code>, <code>region-guard.cache_ttl</code>), írásnál/törlésnél törlődik</td>
<td>kb. 0,5-1 KB</td>
<td>nem</td>
</tr>
<tr>
<td><code>user_name_cache:{id}, user_suspended_cache:{id}</code></td>
<td>User</td>
<td>cache</td>
<td>24 óra / 1 óra</td>
<td>kb. 30-60 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>user_blocks:{id}, liked_user_ids:{id}, matched_user_ids:{id}</code></td>
<td>UserSafetyService, DynamoUserLike, DynamoUserMatch</td>
<td>cache</td>
<td>10 perc</td>
<td>kb. 0,1-10 KB (azonosítólista)</td>
<td>nem</td>
</tr>
<tr>
<td><code>discover_shown_candidates:{id}</code></td>
<td>DiscoverService</td>
<td>cache</td>
<td>15 perc (<code>location.discover_shown_candidates_ttl_minutes</code>)</td>
<td>kb. 0,1-1 KB</td>
<td>nem</td>
</tr>
<tr>
<td><code>user_location:last:{id}</code></td>
<td>UserLocationService</td>
<td>cache</td>
<td><code>location.freshness_touch_hours</code> óra</td>
<td>kb. 0,1 KB</td>
<td>nem</td>
</tr>
<tr>
<td><code>subscription_plan:{típus}:{id}</code></td>
<td>TieredPlan</td>
<td>cache</td>
<td>24 óra</td>
<td>kb. 30 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>subscription_renewal:{stripe_id}</code></td>
<td>SubscriptionOverviewService</td>
<td>cache</td>
<td>1 óra (hibánál 1 perc)</td>
<td>kb. 20 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>user_acceptance:{id}</code></td>
<td>Eloquent/DynamoLegalAcceptanceRepository (<code>legal-compliance.cache_keys</code>)</td>
<td>cache</td>
<td>1 óra</td>
<td>kb. 0,2-1 KB</td>
<td>nem</td>
</tr>
<tr>
<td><code>published_legal_documents:{típus}, published_legal_document_versions[:{ORSZÁG}], regions_for_countries</code></td>
<td>LegalDocument, LegalCountry (+ konténer-lokális réteg: NodeLocalCache)</td>
<td>cache</td>
<td>1 óra (helyi réteg: 30 mp)</td>
<td>kb. 1-20 KB</td>
<td>nem</td>
</tr>
<tr>
<td><code>published_faq_content</code></td>
<td>FaqContentService (<code>support.faq.cache_key</code>)</td>
<td>cache</td>
<td>1 óra (<code>support.faq.cache_ttl</code>), admin mentésnél törlődik (régiók közt is)</td>
<td>kb. 20-100 KB</td>
<td>nem</td>
</tr>
<tr>
<td><code>stripe_price_localized:{price}:{pénznem}</code></td>
<td>LocalizedPriceService</td>
<td>cache</td>
<td>lásd <code>LocalizedPriceService</code></td>
<td>kb. 0,1 KB</td>
<td>nem</td>
</tr>
<tr><th colspan="6">Belépés, kódok, kihívások (cache kapcsolat)</th></tr>
<tr>
<td><code>login_link:{sha256}, login_link_user:{id}, login_link_sent_at:{hmac}</code></td>
<td>LoginLinkService</td>
<td>cache</td>
<td><code>login.email_link.ttl_minutes</code></td>
<td>kb. 30-70 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>phone_code:{hash}:{kérő}, phone_code_attempts:…, phone_code_resend_reservation:…, phone_code_sent_at:…</code></td>
<td>PhoneCodeService</td>
<td>cache</td>
<td><code>login.sms.ttl_minutes</code> (10 perc), újraküldés 60 mp</td>
<td>kb. 60-100 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>phone_code_daily:{hash}, phone_code_daily_ip:{hash}:{sha1(ip)}</code></td>
<td>PhoneCodeService (RateLimiter)</td>
<td>cache</td>
<td>24 óra</td>
<td>kb. 8 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>sms_global_hourly:{sms-global}:{ÓÓ}, sms_global_daily:{sms-global}:{nap}</code></td>
<td>PhoneCodeService + AtomicCounter</td>
<td>cache</td>
<td>ablak vége + 1 perc (EXPIREAT)</td>
<td>kb. 8 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>sms_global_limit_reported:{ablak}, app_check_reported:{mód}:{ok}, turnstile_not_configured_reported, audit_s3_buffer_reported</code></td>
<td>PhoneCodeService, RequireAppCheck, Turnstile, FlushAuditLogsToS3Command (óránkénti riasztási zárak)</td>
<td>cache</td>
<td>1 óra</td>
<td>kb. 1 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>phone_challenge:{sha256}, phone_registration:{sha256}, phone_login_step_up:{sha256}</code></td>
<td>PhoneChallengeStore, PendingPhoneRegistrationStore, PhoneLoginStepUpService</td>
<td>cache</td>
<td>10-15 perc</td>
<td>kb. 0,2-0,5 KB</td>
<td>nem</td>
</tr>
<tr>
<td><code>social_registration:{sha256}, social_link_pending:{sha256}, apple_identity_nonce:{sha256}</code></td>
<td>PendingSocialRegistrationStore, PendingSocialLinkService, AppleAuthService</td>
<td>cache</td>
<td>15 perc / a token lejáratáig</td>
<td>kb. 0,2-0,5 KB</td>
<td>nem</td>
</tr>
<tr>
<td><code>social_jwks:{sha1(url)}</code></td>
<td>OidcIdTokenVerifier</td>
<td>cache</td>
<td><code>login.social.jwks_ttl_minutes</code> (6 óra)</td>
<td>kb. 3-5 KB</td>
<td>nem</td>
</tr>
<tr>
<td><code>api_confirmation:{sha256}, email_activation_binding:{id}</code></td>
<td>ApiConfirmationService, EmailActivationBindingStore</td>
<td>cache</td>
<td>10-15 perc</td>
<td>kb. 0,1 KB</td>
<td>nem</td>
</tr>
<tr>
<td><code>identity_confirmation:{code|sent_at|attempts}:{id}, mfa:{email_code|email_sent_at|attempts}:{id}</code></td>
<td>IdentityConfirmationCodeService, MfaService</td>
<td>cache</td>
<td>10-15 perc</td>
<td>kb. 60 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>api_login:{e-mail|ip}, api_login_email:{e-mail}, api_verify_password:{id}</code></td>
<td>ApiLoginRequest, Api\EmailVerificationController (RateLimiter)</td>
<td>cache</td>
<td>a zárolás ideje (15 perc)</td>
<td>kb. 8 B + a kulcs (kb. 60 B)</td>
<td>nem</td>
</tr>
<tr>
<td><code>email_change_request:{id}:{sha1}</code></td>
<td>AccountEmailChangeService</td>
<td>cache</td>
<td>60 mp</td>
<td>kb. 1 B</td>
<td>nem</td>
</tr>
<tr><th colspan="6">Throttle és korlátok (cache kapcsolat)</th></tr>
<tr>
<td><code>throttle:{előtag}:u{id} | throttle:{előtag}:ip{ip}</code></td>
<td>LightThrottle (FixedWindowCounter)</td>
<td>cache (<code>cache.limiter</code>)</td>
<td>az ablak hossza (általában 1-10 perc, ritkán 1 óra)</td>
<td>kb. 8 B + kulcs (kb. 40 B)</td>
<td>nem</td>
</tr>
<tr>
<td><code>throttle:email:{előtag}:{sha1(e-mail)}</code></td>
<td>ThrottleByEmail (FixedWindowCounter)</td>
<td>cache</td>
<td>az ablak hossza (óra)</td>
<td>kb. 8 B + kulcs (kb. 70 B)</td>
<td>nem</td>
</tr>
<tr>
<td><code>{named limiter}: api-login, api-refresh, api-social (IP), error_subscribe_minute:{ip}, error_subscribe_hour:{ip}</code></td>
<td>AppServiceProvider (RateLimiter::for)</td>
<td>cache</td>
<td>1 perc / 1 óra</td>
<td>kb. 8 B + kulcs</td>
<td>nem</td>
</tr>
<tr><th colspan="6">Keretszámlálók és zárak (cache kapcsolat)</th></tr>
<tr>
<td><code>matches_count:{id}:{ÉÉÉÉ-HH}</code></td>
<td>LikeQuotaService (a név történeti: a lájk-keret)</td>
<td>cache</td>
<td>hónap vége</td>
<td>kb. 8 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>qr_invitations_count:{id}:{nap|hónap}</code></td>
<td>QrService</td>
<td>cache</td>
<td>nap vége / hónap vége</td>
<td>kb. 8 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>event_invites:{irány}:{daily|monthly}:{id}:{nap|hónap}</code></td>
<td>EventInviteQuotaService</td>
<td>cache</td>
<td>nap vége / hónap vége</td>
<td>kb. 8 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>qr:{token}</code></td>
<td>QrService</td>
<td>cache</td>
<td>60 perc</td>
<td>kb. 10 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>qr_accept:{kód}, invoice_issue:{id}, invoice_cancel:{id}, invoice_partial_credit_issue:{id}, account_deletion:{id}, voluntary_refund:{id}, checkout_plan:{id}:{típus}</code></td>
<td>QrService, InvoiceService, AccountDeletionService, VoluntaryRefundService, PaymentController (<code>Cache::lock</code>)</td>
<td>cache</td>
<td>10 mp - 10 perc (a zár ideje)</td>
<td>kb. 40 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>open_checkout_session:{id}:{típus}</code></td>
<td>OpenCheckoutSession</td>
<td>cache</td>
<td>a Stripe checkout-session élettartama</td>
<td>kb. 0,3 KB</td>
<td>nem</td>
</tr>
<tr>
<td><code>chat_push:{címzett}:{match}:{kliens}</code></td>
<td>PushNotificationService</td>
<td>cache</td>
<td><code>chat.push_coalesce_seconds</code> (60 mp)</td>
<td>kb. 1 B</td>
<td>nem</td>
</tr>
<tr><th colspan="6">Üzemeltetés és riasztás (cache kapcsolat)</th></tr>
<tr>
<td><code>error_reporter:{fajta}:{window|skipped}:{aláírás}</code></td>
<td>SignatureWriteThrottle</td>
<td>cache</td>
<td>ablak / 1 óra</td>
<td>kb. 1-8 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>claude_client:hard_failure, ai_usage_alert_sent:{ÉÉÉÉ-HH}, admin_broadcast:{sha1}</code></td>
<td>ClaudeClient, CheckAiTokenUsageBudgetCommand, AdminNotificationController</td>
<td>cache</td>
<td>konfigurált lehűlés / hónap vége / rövid zár</td>
<td>kb. 1 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>aws_cost:month:{hónap}:{md5}, aws_monitoring:snapshot, invoice_reconciliation:stripe_ledger, admin_dashboard_gender_counts, admin_dashboard_reconciliation_summary</code></td>
<td>AwsCostService, AwsMonitoringService, StripeLedgerReconciliationService, AdminDashboardSummaryService</td>
<td>cache</td>
<td>400 nap / rövid / 3 nap / 10 perc</td>
<td>kb. 0,1-20 KB</td>
<td>nem</td>
</tr>
<tr>
<td><code>sms_log_driver_last:{hash}</code></td>
<td>LogSmsSender (csak a <code>log</code> driver)</td>
<td>cache</td>
<td>10 perc</td>
<td>kb. 0,2 KB</td>
<td>nem</td>
</tr>
<tr><th colspan="6">Közvetlen Redis-kulcsok (<code>default</code> / <code>pubsub</code> kapcsolat)</th></tr>
<tr>
<td><code>chat:unread_count:{id}, notifications:unread_count:{id}</code></td>
<td>ChatService, UserNotificationService</td>
<td>default (a címzett régiójának Redise)</td>
<td>chat: a legkorábban lejáró üzenetig (legfeljebb <code>chat.message_ttl_seconds</code>), értesítés: 10 perc</td>
<td>kb. 8 B</td>
<td>nem</td>
</tr>
<tr>
<td><code>push:pending</code></td>
<td>OfflinePushDispatcher (lista)</td>
<td>default</td>
<td>nincs (a scheduler 5 mp-enként üríti)</td>
<td>kb. 0,3 KB elemenként</td>
<td>nem</td>
</tr>
<tr>
<td><code>audit_logs:s3_buffer</code></td>
<td>RecordHybridAuditLogJob / FlushAuditLogsToS3Command (lista)</td>
<td>default (régiónként helyi)</td>
<td>nincs: a flush üríti; küszöb: <code>audit.s3_buffer_alert_length</code></td>
<td>kb. 0,5-1 KB elemenként</td>
<td>nem</td>
</tr>
<tr>
<td><code>jwt:blacklist:{jti}</code></td>
<td>AccessTokenBlacklist</td>
<td>default (+ <code>JWT_BLACKLIST_REPLICATE_TO</code>)</td>
<td>a token hátralévő élettartama (max. 5 perc)</td>
<td>kb. 1 B + kulcs</td>
<td>nem</td>
</tr>
<tr>
<td><code>presence:live:{id}, presence:watchable:{id}</code></td>
<td>PresenceService (+ a node írja a live-ot)</td>
<td>pubsub (prefix nélkül)</td>
<td>180 mp / 24 óra</td>
<td>kb. 50-500 B</td>
<td><strong>igen</strong> (a kulcs formátuma közös: <code>PRESENCE_KEY_PREFIX</code>)</td>
</tr>
<tr>
<td><code>chat:user:{id}[:app], notify:user:{id}[:app] (pub/sub csatornák)</code></td>
<td>ChatService, UserNotificationService</td>
<td>pubsub (prefix nélkül)</td>
<td>nincs (nem tárolt)</td>
<td>-</td>
<td><strong>igen</strong> (<code>CHAT_NOTIFY_CHANNEL_PREFIX</code>, <code>NOTIFICATIONS_NOTIFY_CHANNEL_PREFIX</code>)</td>
</tr>
</tbody>
</table></div>
<p>Más tárolók (session, queue, <code>failed_jobs</code>) a Laravel saját kulcsait használják; a session a <code>default</code> kapcsolaton él, a queue SQS (a Redis-queue csak helyben).</p>
<h3>5.2 Cross-region: <code>region_eu(_pubsub)</code>, <code>region_us(_pubsub)</code></h3>
<p>Csak a MÁSIK régióból nézve használatos: ha a <code>ChatService</code> vagy a
<code>UserNotificationService</code> egy másik usernek (a címzettnek) ír
badge-számlálót vagy publikál eseményt, és a címzett <code>UserRegion</code>-je eltér
a saját régiótól, az <code>App\Support\RegionalRedis::connectionFor()</code> a
<code>config('region-guard.redis_connections')</code> szerinti kapcsolatot adja
(<code>REDIS_EU_*</code>/<code>REDIS_US_*</code>). Konfigurálatlanul sosem nyílik meg. Részletek:
<a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a> 1.4 pont.</p>
<h2>6. Kétféle régió-fogalom</h2>
<p>A fenti routing kétféle régiót használ, ezeket nem szabad összekeverni:</p>
@include('admin.docs.partials.region-concepts')
<h2>7. Célállapot multi-region deployhoz (döntés, 2026-09-28)</h2>
<p>A fenti 1-6. pont a <strong>mai</strong> állapotot írja le. Ez a rész azt rögzíti, merre
visszük, ha tényleg lesz második régió. Az ok: ma minden adattípust más
szabály oszt régiókra (a kiszolgáló deployment, a <code>UserRegion</code> vagy a
<code>default_region_code</code>), és ezek ellentmondanak egymásnak. Például a
<code>createMatch()</code> mindkét match-sort a helyi táblába írja, a match üzeneteit
viszont <code>home_region_code</code> szerint routolja.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Adat</th>
<th>Célállapot</th>
<th>Miért</th>
</tr>
</thead>
<tbody>
<tr>
<td>MySQL (<code>mysql</code>)</td>
<td><strong>Aurora Global Database</strong>: egy író régió (EU), a többi régióban helyi olvasó replika + write forwarding</td>
<td>Lásd lent</td>
</tr>
<tr>
<td><code>fcm_tokens</code>, <code>legal_acceptances</code>, <code>payments</code>, <code>matches</code>, <code>likes</code>, <code>notifications</code></td>
<td><strong>DynamoDB Global Tables</strong> (minden régióban replika)</td>
<td>Bármelyik régióból olvasandók, kis forgalmúak; régióváltáskor sem vesznek el. A <code>likes</code> viszonzottság-ellenőrzése (erősen konzisztens <code>GetItem</code>) csak a saját régióban garantált: két, különböző régióban kiszolgált user pontosan egyidejű lájkját a régiók közti replikáció késése miatt egyik oldal sem látja, ilyenkor a match nem jön létre (ismert, ritka korlát).</td>
</tr>
<tr>
<td><code>messages</code></td>
<td><strong>Régiónként külön</strong>, a mai dual-write-tal (lásd 4.2 pont)</td>
<td>Nagy forgalmú; a <code>home_region_code</code> szerinti tárolás marad</td>
</tr>
<tr>
<td><code>external_api_logs</code></td>
<td><strong>Régiónként külön</strong></td>
<td>Csak 7 napos (konfigurálható) hibakeresési napló; az admin felületen csak a kiszolgáló régió hívásai látszanak.</td>
</tr>
<tr>
<td><code>audit_logs</code></td>
<td><strong>Régiónként külön</strong></td>
<td>Csak hozzáfűzés; a teljes kép az S3/Athena archívumból jön. Az admin felületen egy user előzménye csak a kiszolgáló régióból látszik.</td>
</tr>
<tr>
<td><code>locations</code></td>
<td>Régiónként külön (marad)</td>
<td>Régióváltáskor a régi régióban maradt koordinátát takarítani kell</td>
</tr>
<tr>
<td>Redis live-események (chat, értesítés)</td>
<td><strong><code>UserRegion</code> szerint routolva</strong> a címzett régiójába</td>
<td>A websocket-kapcsolat ott van, ahol a user épp tartózkodik</td>
</tr>
</tbody>
</table></div>
<h3>7.1 Miért nem bontjuk szét a MySQL-t régiónként</h3>
<p>Megvizsgáltuk, és elvetettük. Régiónkénti külön MySQL cluster = sharding
(egy korábbi <code>RegionalConnectionResolver</code> kísérletet emiatt vontunk vissza,
lásd <a href="{{ route('admin.docs.invoicing') }}">{{ __('admin-docs.pages.invoicing.title', [], 'hu') }}</a> 1.5 pont):</p>
<ul>
<li>a belépéshez globális email → régió jegyzék kell, az email-egyediséget két
adatbázis között kell biztosítani;</li>
<li>cross-region matchnél a másik fél profilja, avatarja és blokkolásai a másik
régióban vannak, tehát ugyanúgy cross-region olvasás kellene;</li>
<li>jogi dokumentumok, FAQ, Stripe-árak mindkét régióban kellenek, szinkronban;</li>
<li>admin, riportok, napi statisztika kétfelé bomlanak; a számlaszám-
folytonosság a számlázó jogi egységhez kötött, nem régióhoz.</li>
</ul>
<p>A MySQL nem szűk keresztmetszet: a nagy forgalmú adatok (üzenetek, matchek,
értesítések) DynamoDB-ben vannak, a MySQL-t főleg (cache-elt) olvasás
terheli. Aurora Global Database-nél a második régió helyi replikáról olvas,
az írás (ritka) az író régióba megy kb. +100 ms-mal, de nem blokkol. Az író
régió kiesésekor kezelt failover van (kb. 1 perc, legfeljebb kb. 1 mp
adatvesztés). Szétbontás csak akkor indokolt, ha jogi követelmény írja elő,
hogy az adat nem hagyhatja el a régiót - de akkor az egész rendszer
home-régiós modellre áll át, nem csak a MySQL.</p>
<h3>7.2 Global Tables korlátok, amiket kezelni kell</h3>
<p>A régiók közti replikáció kb. 1 mp, ütközésnél az utolsó írás nyer, és
nincs régiók közti feltételes írás / tranzakció.</p>
<ul>
<li><strong><code>matches</code></strong>: két régióban egyidejűleg létrehozott ugyanazon match két
különböző <code>match_id</code>-t kaphatna, és a <code>messages</code> kettéválna. <strong>Megoldva:</strong>
a <code>match_id</code> a párból számolt UUIDv5 (<code>DynamoUserMatch::matchIdFor()</code>),
így mindkét régió ugyanazt írja. Mivel egy újra-match így ugyanazt a
<code>match_id</code>-t kapja, az unmatch és a letiltás
(<code>DynamoUserMatch::dissolveBetween()</code>) a beszélgetés üzeneteit is törli,
mindkét régióból (<code>DynamoMessage::deleteConversation()</code>) - különben a
régi beszélgetés visszajönne. (A bevezetés előtti matchek véletlen
<code>match_id</code>-je marad, ez nem okoz gondot.)</li>
<li><strong><code>payments</code></strong>: a Stripe webhook elég egy régióba (egy endpoint); ha mégis két régióba érkezik, a közös MySQL <code>stripe_webhook_events</code> táblája miatt egyszer dolgozódik fel.</li>
</ul>
<h3>7.3 Teendők</h3>
<p>Az adatbázisokon túli multi-region teendők megoldott részei (régiók közti cache-ürítés, ütemezett feladatok, migráció, S3, SES, jogi régió és adatközpont összekötése, a Stripe webhook MySQL-es dedupe-ja): <a href="{{ route('admin.docs.expansion-region') }}#s5-1">{{ __('admin-docs.pages.expansion-region.title', [], 'hu') }} 5.1</a>, a még nyitott hiányok és a teljes indítási lista: <a href="{{ route('admin.docs.expansion-region') }}#s5-2">{{ __('admin-docs.pages.expansion-region.title', [], 'hu') }} 5.2</a>.</p>
<p>Kód:</p>
<ul>
<li><input checked disabled type="checkbox"> Értesítések (<code>UserNotificationService</code>) élő kézbesítése és
olvasatlan-számláló törlése a címzett <code>UserRegion</code>-je szerinti
Redisbe (a <code>ChatService</code> mintájára, közös <code>App\Support\RegionalRedis</code>).</li>
<li><input checked disabled type="checkbox"> <code>matches</code> ütközés kezelése: determinisztikus <code>match_id</code>, unmatch/letiltás törli a beszélgetést (7.2 pont).</li>
</ul>
<p>Infra (booker-infra):</p>
<ul>
<li><input disabled type="checkbox"> A második régió stackje ne hozzon létre saját Aurora MySQL clustert,
hanem Aurora Global Database secondary-t (a mai <code>aurora.tf</code> régiónként
független clustert építene).</li>
<li><input disabled type="checkbox"> DynamoDB Global Tables replikák a 7. pont táblázata szerint.</li>
<li><input disabled type="checkbox"> Stripe webhook endpoint egyetlen régióban.</li>
<li><input disabled type="checkbox"> <code>JWT_BLACKLIST_REPLICATE_TO</code> a másik régió Redis-kapcsolatára
(<code>region_us</code> az EU-ban és fordítva), különben egy kijelentkezett
access token a másik régióban a lejáratáig (5 perc) még használható.</li>
<li><input checked disabled type="checkbox"> A <a href="{{ route('admin.docs.deploy-production') }}#s10">{{ __('admin-docs.pages.deploy-production.title', [], 'hu') }}</a> 10. pontjának Aurora-sora ennek a
célállapotnak megfelelően frissítve.</li>
</ul>
<h2>8. Index-átvizsgálás (2026-09-28)</h2>
<p>A kulcsok alapvetően jól vannak megválasztva: a DynamoDB-táblák user,
match vagy entitás szerint oszlanak el. Az alábbiakat javítottuk.</p>
<h3>8.1 Discover (Postgres)</h3>
<p><code>UserLocationService::nearbyUserIds()</code> korábban a 100 km-en belüli ÖSSZES
user ID-t visszaadta, a korlát csak a MySQL-ben jött - egy nagyvárosban ez
több tízezer elemű <code>WHERE id IN (...)</code> lett volna minden oldalbetöltésnél.
Most a legközelebbi <code>location.discover_nearby_limit</code> (2000) usert adja
vissza (KNN, <code>ORDER BY geo &lt;-&gt; pont</code>, GiST index), és kihagyja a
<code>location.discover_max_location_age_days</code>-nél (30) régebbi koordinátákat.
Hogy egy aktív, de egy helyben lévő user ne avuljon el, a
<code>recordLocation()</code> naponta (<code>location.freshness_touch_hours</code>) frissíti az
<code>updated_at</code>-et.</p>
<h3>8.2 <code>audit_logs</code> napi GSI: hot partition</h3>
<p>A <code>day_bucket-index</code> hash kulcsa a napi dátum volt: a nap összes
audit-írása egyetlen GSI-kulcsra ment (kulcsonként max. ~1000 WCU/s,
<code>ALL</code> projekcióval elemenként több WCU; az időrendi range key miatt a
DynamoDB "split for heat" sem segít), a túlterhelt GSI pedig az
alaptábla írásait is visszafogja. Most:</p>
<ul>
<li><code>day_shard-index</code>: hash = <code>Y-m-d#N</code> (N = 0..9, az <code>audit_id</code>-ból), lásd
<code>DynamoAuditLog::dayShard()</code>;</li>
<li><code>INCLUDE</code> projekció (<code>event</code>, <code>user_id</code>, <code>created_at</code>), elemenként 1 WCU;</li>
<li><code>DailyDigestService::countLogins()</code> naponta 10 Query-t futtat, az
időablakot a <code>sort_key</code> range kulcson KEY condition-ként szűri.</li>
</ul>
<p>A <code>payments</code> napi GSI-je kis forgalmú, azon maradt a sima
<code>day_bucket-index</code>; a <code>matches</code> tábláé csak-<code>matched_at</code> projekciót kapott,
lásd 8.6 pont.</p>
<h3>8.3 GSI-k, amik valójában Scan-ként futottak</h3>
<p>A baopham csomag csak akkor Query-zik egy GSI-n, ha a <code>$dynamoDbIndexKeys</code>-
ben deklarált hash ÉS range kulcsra is van feltétel - különben az egész
GSI-t végigolvasó Scan-t futtat. Emiatt az olvasatlan üzenetek
(<code>ChatService::getUnreadMessages()</code>) és a push-tokenek
(<code>PushNotificationService</code>, minden push-nál) lekérdezése az összes user
adatát olvasta. Javítás: a <code>DynamoMessage</code> és a <code>DynamoFcmToken</code> indexe
csak a hash kulcsot deklarálja (range-feltétellel ezeket nem kérdezzük). A
<code>DynamoLegalAcceptance</code> ugyanezt egy "mindenre illeszkedő" range-
feltétellel oldja meg (<code>MIN_ULID</code>). <strong>Új GSI-nél erre figyelni kell.</strong></p>
<p>Mellékhatás: a <code>markConversationAsRead()</code> most a GSI-n csak a user
olvasatlan üzeneteit olvassa, nem a teljes beszélgetést.</p>
<h3>8.4 Kisebb pontok</h3>
<ul>
<li><strong>Chat TTL:</strong> a DynamoDB a lejárt elemeket csak késve (napokon belül)
törli - a <code>ChatService</code> olvasáskor kiszűri a lejárt üzeneteket
(<code>expires_at</code>), különben az 1 órás üzenetek tovább látszódtak volna és az
olvasatlan-számlálóba is beleszámítottak volna. A fiók-export és a
moderációs bizonyíték szándékosan a még fizikailag meglévő üzeneteket is
látja.</li>
<li><strong><code>InvoiceReconciliationService::orphanedPayments()</code>:</strong> teljes <code>payments</code>
Scan helyett naponkénti Query a <code>day_bucket-index</code>-en.</li>
<li><strong>MySQL indexek:</strong> <code>invoices(type, status, created_at)</code> és <code>invoices(type, issued_at)</code> a reconciliation és
az összesítők lekérdezéseihez; a <code>user_reports.reported_user_id</code> önálló
index törölve (a <code>(reported_user_id, status)</code> lefedi).</li>
<li><strong>Session:</strong> a web és a stripe-webhook task <code>SESSION_DRIVER=redis</code>-t kap
(a booker-commands task definition JSON-okban - ezeket regisztrálja a
deploy - és a booker-infra/-dev Terraformban is) - enélkül élesben a
<code>database</code> driver minden kéréssel az Aurora író példányára írt volna.</li>
<li><strong><code>notifications</code> tábla jogai:</strong> a booker-infra/-dev <code>dynamodb_table_names</code>
listájából kimaradt, így az app role-ja nem érte volna el - pótolva.</li>
</ul>
<h3>8.5 Lejárt üzenet az oldalsáv előnézetében (megoldva, 2026-09-29)</h3>
<p>A <code>DynamoUserMatch</code> sorokon denormalizált "utolsó üzenet" előnézetnek
(<code>last_message_*</code>) nincs TTL-je, ezért a lejárt üzenet szövege is látszott
a chat oldalsávban. Döntés: a beszélgetés az oldalsávban marad, csak a
szöveg tűnik el. <code>MatchesService::getMatchesForUserWithDetails()</code> lejárt
üzenetnél <code>body: null</code>, <code>expired: true</code> értéket ad (a szöveg le sem jut a
böngészőbe), a <code>chat.js</code> helyette "Az üzenetek lejártak" feliratot mutat,
és olvasatlanként sem jelöli.</p>
<h3>8.6 Lekérdezés-átvizsgálás (2026-10-01)</h3>
<ul>
<li><strong><code>matches</code> napi GSI: írás-sokszorozás.</strong> A <code>day_bucket-index</code> <code>ALL</code>
projekciója miatt minden chat-üzenet előnézet-frissítése (mindkét
match-soron) a GSI-t is írta, mind a match létrehozásának napi kulcsára.
Most a <code>day_bucket-index</code> (<code>DynamoUserMatch::DAY_BUCKET_INDEX</code>) csak a
<code>matched_at</code>-et vetíti (a <code>countMatchesCreatedBetween()</code> erre szűr), így az
előnézet-frissítés nem írja.</li>
<li><strong>Előnézet-írás beolvasás nélkül.</strong> A <code>ChatService</code> az előnézetet és az
"olvasott" jelzést feltételes UpdateItem-mel írja
(<code>DynamoUserMatch::conditionalUpdate()</code>) a korábbi <code>find()</code> + teljes
PutItem helyett: üzenetenként és olvasásonként egy erős konzisztenciájú
GetItem-mel kevesebb, és egy párhuzamos írás nem írhatja vissza a régi
elemet. A sorrendet az új <code>last_message_id</code> (az üzenet <code>sort_key</code>-je)
adja: régebbi üzenet nem írhatja felül az újabb előnézetet, és az olvasás
csak a ténylegesen olvasott üzenet előnézetét jelöli olvasottnak. Az
előnézet szövege 200 karakterre vágva (kisebb elem, kevesebb WCU/RCU).</li>
<li><strong>Chat kliens:</strong> egy real-time <code>new_message</code> esemény után a <code>chat.js</code>
korábban a teljes <code>/chat/overview</code>-t és a beszélgetés teljes lapját
újratöltötte - most csak az utolsó ismert üzenet utáni üzeneteket kéri
(<code>GET /chat/{id}/messages?after=&lt;id&gt;</code>, lásd <a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a>).</li>
<li><strong>Audit S3-puffer:</strong> az <code>audit-logs:flush-s3</code> futtatásonként csak 5000
bejegyzést írt ki (5 percenként, kb. 16 esemény/mp) - e fölött a Redis-
lista (nincs TTL-je, nem dobható el) korlátlanul nőtt volna. Most egy
futtatás a teljes (indításkor mért) puffert kiírja, 5000-es adagokban.</li>
<li><strong>Presence kulcsok:</strong> a <code>presence:live:{user_id}</code> kulcsoknak nem volt
lejárata, egy soha vissza nem térő user kulcsa örökre megmaradt. Most
minden írás kitolja a lejáratot (csak hosszabbít, a Laravel 180 mp-es
tagját a booker-node 30 mp-es írása nem vágja le); a Laravel heartbeat
egyetlen Lua-hívás. A booker-node <code>isOnline()</code>/<code>getOnlineMap()</code> csak
olvasó <code>ZCOUNT</code>-ot futtat (korábban minden hívás írt is) - lásd
booker-node <code>docs/PRESENCE.md</code>.</li>
</ul>
<h3>8.7 Lekérdezés-átvizsgálás, második kör (2026-10-01)</h3>
<ul>
<li><strong>Push-fallback job:</strong> a <code>DirectChatPushFallbackJob</code> korábban minden
chat-üzenetnél a queue-ba került, élő booker-node mellett is (ilyenkor
semmit nem csinált). Most csak akkor, ha a booker-node nem ismerten él
(<code>RealtimeGatewayHealthService::isKnownUp()</code>, a cache-elt health-check
alapján) - élő node mellett legfeljebb
<code>chat.realtime_health_cache_seconds</code>-onként egy job fut. <em>2026-10-13 óta
megszűnt: a push-ról a Laravel a <code>PUBLISH</code> eredményéből dönt, lásd 8.11.</em></li>
<li><strong>Csoportos DynamoDB-törlés:</strong> az elemenkénti <code>DeleteItem</code> helyett
BatchWriteItem (25 elem/hívás, <code>App\Support\DynamoBatchDelete</code>): "mind
olvasott", a "Matches" oldal <code>markSeen</code>-je, a beszélgetés törlése (unmatch,
letiltás, fiók-törlés), a user FCM-tokenjei és az érvénytelen push-tokenek.
Az egyedi <code>markAsRead</code> és az érvénytelen tokenek törlése előzetes
beolvasás nélkül, kulcs szerint fut.</li>
<li><strong>Értesítés-számláló:</strong> a <code>markSeen</code> a már beolvasott lapból cache-eli a
maradék olvasatlanok számát (a rögtön utána kért számláló nem olvassa újra
a partíciót); a cache-idő 60 mp helyett 10 perc (minden változás úgyis
eldobja); a lejárt (TTL-ű, de még nem törölt) értesítések nem jelennek
meg és nem számítanak bele.</li>
<li><strong><code>audit_logs</code> <code>day_shard-index</code>:</strong> ritka (sparse) GSI lett - csak a
bejelentkezések kapnak <code>day_shard</code>-ot (<code>DynamoAuditLog::LOGIN_EVENT</code>), a
GSI-t csak a login-számlálás olvassa; a többi audit-írás így nem fizet
extra GSI-írást.</li>
<li><strong>Erős konzisztenciájú olvasás:</strong> a baopham <code>find()</code> mindig
<code>ConsistentRead=true</code> (dupla RCU). A chat csak olvasó útjai
(<code>getConversation()</code>, <code>markConversationAsRead()</code>) eventually consistent
GetItem-mel olvassák a match-sort (<code>DynamoUserMatch::findEventuallyConsistent()</code>);
az üzenetküldés marad erős konzisztenciájú. Az FCM-token regisztráció
egyetlen PutItem (korábban <code>find()</code> + PutItem).</li>
<li><strong>Discover:</strong> a matchelt/letiltott userek kizárása PHP-ban, a közeli
userek listájából (egyetlen <code>whereIn</code>, két <code>NOT IN</code> helyett, üres
maradéknál SQL nélkül), csak a szükséges <code>users</code>/<code>profiles</code> oszlopokkal; a
saját profil a cache-ből, a matchelt id-k projekcióval
(<code>MatchesService::getMatchedUserIds()</code>). Közben javítva: a chat/match
lista avatar-lekérdezése nem kérte le az <code>illustrated_avatar_key</code>-t, így
az illusztrált avatarú matchek avatar nélkül jelentek meg.</li>
</ul>
<h3>8.8 Lekérdezés-átvizsgálás, harmadik kör (2026-10-01)</h3>
<ul>
<li><strong>MySQL-indexek:</strong> <code>user_report_appeals(status, created_at)</code> (admin
fellebbezés-lista, dashboard és ops-digest függő-számlálója) és
<code>user_reports(created_at)</code> (dashboard bejelentés-grafikon). A
hibabejelentő táblái: <code>reported_errors(status)</code> (nyitott hibák száma, auto-fix lekérdezés) és
<code>reported_errors(last_seen_at)</code> (admin lista rendezése), <code>error_subscriptions(reported_error_id, email)</code> egyedi
(egy cím egyszer iratkozhat fel egy hibára), <code>error_subscriptions(user_id, email)</code> (fióktörlés). A
<code>reported_errors</code> tábla hibatípusonként egy sort tart (signature szerint egyedi), a
<code>occurrences</code> és <code>last_seen_at</code> ismétlődésnél egyetlen atomi UPDATE-tel nő, aláírásonként
fékezve (<code>SignatureWriteThrottle</code>, ugyanaz az ablak, mint a <code>logged_events</code>-nél). A <code>reported_errors.message</code>, a <code>logged_events.message</code> és a <code>logged_events.context</code> írás előtt maszkolt (SQL-literál, e-mail, telefonszám, token nélkül; <code>SensitiveDataMasker</code>), a nyers szöveg csak a stderr/CloudWatch naplósorban él.</li>
<li><strong>Admin dashboard:</strong> a nemek szerinti bontás (profiles GROUP BY + users
COUNT) 10 percre cache-elve.</li>
<li><strong>Halott kód törölve:</strong> <code>ChatService::getLastMessage()</code> /
<code>getLastMessageForMatch()</code> (csak tesztből hívódott; a <code>limit(1)</code> +
lejárati szűrő lejárt üzenetenként egy kérést futtatott volna).</li>
<li><strong>Letiltás-ellenőrzés:</strong> a <code>UserSafetyService::blockedUserIds()</code> cache-elt
(a <code>block()</code>/<code>unblock()</code> mindkét fél kulcsát eldobja), és az
<code>isBlocked()</code> ebből dönt - az üzenetküldés üzenetenkénti MySQL-
lekérdezése így egy cache-olvasás. A 10 perces TTL a régiónkénti cache
miatt kell (multi-regionnél a másik régió cache-ét a letiltás nem dobja
el).</li>
<li><strong>Negatív cache:</strong> a <code>UserRegion::cached()</code> és a
<code>Profile::cachedByUserId()</code> a "nincs sor" eredményt is megjegyzi (a sor
létrejöttekor a <code>saved()</code> hook dobja el) - régió/profil nélküli usernél
ez eddig minden kérésnél SQL volt. A chat beszélgetéslista a matchelt
userek régióit egy csoportos cache-olvasással kéri
(<code>UserRegion::cachedMany()</code>, csak multi-regionnél).</li>
<li><strong>Helyadat:</strong> a <code>recordLocation()</code> írása egyetlen
<code>INSERT ... ON CONFLICT DO UPDATE</code> (korábban a sort még egyszer
beolvasta). A <code>location.update</code> végpont szándékosan továbbra is átmegy a
jogi middleware-en: ez garantálja, hogy elfogadott adatkezelési
tájékoztató nélkül ne tároljunk helyadatot.</li>
<li><strong>Redis eviction:</strong> a cache, a session, a queue, a havi limit-számlálók
és a presence ugyanazon az ElastiCache példányon vannak. Az
alapértelmezett <code>volatile-lru</code> policy memóriahiánykor a lejárattal
rendelkező kulcsokat dobja ki - a cache mellett a session-öket
(kiléptetés) és a limit-számlálókat is (a havi keret "újraindul"); a
lejárat nélküli kulcsokra (queue, audit S3-puffer) íráshiba jön. Ezért a
booker-infra <code>redis.tf</code> CloudWatch-riasztást küld (SNS email a
<code>mail_error_addresses</code> címekre), ha a memória 80% fölé megy, vagy ha
eviction történik. Ha a riasztás rendszeresen jön: nagyobb
<code>redis_node_type</code>, vagy a cache külön példányra.</li>
</ul>
<h3>8.9 Lekérdezés-átvizsgálás, negyedik kör (2026-10-03)</h3>
<ul>
<li><strong><code>refresh_tokens</code>: bejelentkezésenként egy sor.</strong> Korábban minden
(5 percenkénti) frissítés új sort szúrt be és a régit visszavonta, a
visszavontak 7 napig maradtak a lopás-észleléshez, a napi <code>model:prune</code>
pedig soronként törölt. Most a rotáció ugyanazt a sort írja felül
(UPDATE). A token <code>{family_id}.{titok}.{aláírás}</code> alakú: egy általunk
aláírt, de már elforgatott token a megőrzési idő nélkül is lopásnak
számít, egy kitalált nem. A grace perioden belüli újrapróbálás
ugyanazt az utódot kapja vissza (az előző tokennel titkosítva tároljuk).
A kijelentkezés/lopás a sort törli, a lejártakat a <code>MassPrunable</code>
<code>DELETE ... LIMIT</code> adagokban takarítja.</li>
<li><strong>Layout:</strong> a navbar-avatar a <code>Profile::cachedByUserId()</code>-ből jön - az
<code>Auth::user()-&gt;profile</code> minden oldalbetöltésen egy SQL volt.</li>
<li><strong>Atomi Redis-műveletek:</strong> az SMS-kód próbálkozásait atomi számláló
(RateLimiter) számolja az ellenőrzés előtt (párhuzamos kérésekkel sem
lehet több tippet leadni), és a hibás próbálkozás nem hosszabbítja meg a
kódot. A belépési linket csak az a kérés használja fel, amelyiknek a
törlése ténylegesen törölt (a <code>Cache::pull()</code> GET + DEL volt). A chat
olvasatlan-számlálója egyetlen Lua-hívással nő (EXISTS + INCR + EXPIRE
helyett).</li>
<li><strong>Csoportos cache-olvasás:</strong> a /payment oldal árai és meghívó-
számlálói egy-egy <code>Cache::many()</code>-vel (10 GET helyett 2), a chat
beszélgetéslista avatarjai <code>Profile::cachedMany()</code>-vel (oldalbetöltésenkénti
<code>profiles</code> SQL helyett).</li>
<li><strong>Match-korlátozás:</strong> a két <code>restricted_at</code> lekérdezés egy lett. Szándékosan
friss SQL, nem a cache-elt user (jogosultsági döntés, lásd
<code>User::findCached()</code>).</li>
<li><strong>Broadcast értesítés:</strong> egy lap userei BatchWriteItem-mel
(<code>App\Support\DynamoBatchWrite</code>) kerülnek kiírásra, a számlálók
kapcsolatonként egy DEL-lel, az élő események kapcsolatonként egy
pipeline-ban. Az élő esemény az offline usernek is megy: a booker-node
ebből indítja a push-fallbacket. <em>2026-10-13 óta a push-ról a Laravel dönt
(lásd 8.11).</em></li>
<li><strong>MySQL-indexek:</strong> <code>invoices.cancellation_failed_at</code> és
<code>invoices.send_failed_at</code> (a napi egyeztetés <code>IS NOT NULL</code> lekérdezései).</li>
<li><strong>Profiler:</strong> a PHPUnit futás <code>SQL_CACHE_ADMIN_LOG_ENABLED=false</code>-szal fut, nem
ír a dev <code>storage/sql-cache-admin-log</code> könyvtárba.</li>
</ul>
<h3>8.10 Audit napló: mezők és események (2026-10-03)</h3>
<p>Minden <code>audit_logs</code> bejegyzés (DynamoDB és az S3-archívum JSON-sora is)
a korábbi mezők (<code>user_id</code>, <code>ip_address</code>, <code>old_values</code>, <code>new_values</code>)
mellett ezeket kapja (<code>App\Support\AuditContext</code>):</p>
<ul>
<li><code>source</code>: hol futott a változás - <code>web:{route}</code>, <code>api:{route}</code>,
<code>console:{parancs}</code> vagy <code>queue:{job osztály}</code> (a Stripe webhook:
<code>web:cashier.webhook</code>);</li>
<li><code>trace_id</code>: kérésenként/parancsonként egy UUID a Laravel Context-ben -
a kérés által indított jobokba és a logsorokba is átmegy;</li>
<li><code>user_agent</code>, <code>impersonator_id</code> (admin átjelentkezése alatt az admin ID-ja).</li>
</ul>
<p>Egy queue jobban történt változásnál a <code>user_id</code>, <code>ip_address</code>,
<code>user_agent</code> és <code>impersonator_id</code> a jobot indító kérésé (rejtett
Context-mezőként utazik a job payloadjában) - korábban <code>null</code>, illetve a
konzol <code>127.0.0.1</code>-e volt. A <code>created_at</code> és a <code>sort_key</code> ezredmásodperces.
A végleg elhasalt audit job (<code>failed()</code>) legalább az S3-pufferbe beírja az
eseményt.</p>
<p>Új események: a belépés módja (<code>login</code> → <code>new_values.method</code>: password,
registration (a social és a telefonos regisztrációnál + provider: google/facebook/sms), password_reset, email_link, sms, social + provider,
remember_cookie), <code>impersonation_started</code> / <code>impersonation_stopped</code> (az
átjelentkezés nem <code>login</code>), <code>mfa_email_code_sent</code> / <code>mfa_failed</code> /
<code>mfa_lockout</code> / <code>mfa_verified</code>, <code>phone_code_sent</code> / <code>phone_code_failed</code> /
<code>phone_code_attempts_exhausted</code> / <code>phone_code_global_limit</code> (<code>new_values.limit</code>: <code>hourly</code> vagy <code>daily</code>, a globális SMS-megszakító) / <code>phone_code_daily_limit</code> (<code>new_values.limit</code>: <code>phone_and_ip</code>
vagy <code>phone</code>, melyik napi limit fogott),
<code>login_link_sent</code> / <code>login_link_invalid</code>, <code>password_reset_link_sent</code>
(adminnál az admin az aktor), <code>social_login_failed</code> (a webes OAuth-hibánál és az API-n elutasított provider-tokennél is; a forrás mutatja, melyik), <code>account_export_requested</code> (az adatexport kérése, a kérő IP-jével) / <code>account_exported</code> (a kész fájl letöltése, a letöltő IP-jével; a job maga nem auditál, mert nincs kérés-kontextusa),
<code>unverified_account_claimed</code> (aktiválatlan fiók átvétele belépő linkkel, jelszó-visszaállítással vagy a címet igazoló Google/Facebook-belépéssel:
<code>new_values.via</code>, <code>new_values.removed_sign_in_methods</code>).
Admin-műveletek modell-írás nélkül (<code>App\Support\AdminActionAudit</code>, az admin az aktor): <code>admin_notification_sent</code> (egy usernek; cím, szöveg, link), <code>admin_broadcast_sent</code> (mindenkinek, <code>AdminBroadcast</code> típussal; az értesítés olvasáskor/lejáratkor törlődik, tartós nyom csak itt marad), <code>admin_log_cleared</code> (a kérés-, DB-, cache-, DynamoDB- és külső API-napló ürítése, <code>AdminLog</code> típus, az azonosító a napló neve, <code>new_values.deleted</code>: tárolónként a törölt bejegyzések száma).
Új auditált modellek: <code>Subscription</code> (a Cashier modelljét bővíti) és
<code>LegalDocumentCountry</code> (a szövegnek csak a hash-e kerül a naplóba).</p>
<p>GDPR-törléskor a <code>pending_email</code>, <code>attempted_email</code>, <code>phone_masked</code> mezők is
kitakarásra kerülnek, az email címmel / telefonszám-hash-sel kulcsolt
<code>AuthEvent</code> bejegyzések pedig törlődnek. Az S3-archívumot a redakció nem
érinti, ott az <code>AUDIT_S3_RETENTION_DAYS</code> megőrzési idő érvényes (egy
retry ugyanazzal az <code>audit_id</code>-vel duplikált sort írhat - az olvasó
<code>audit_id</code> szerint szűrjön).</p>
<h3>8.11 Kapacitás nagy forgalomra (2026-10-13)</h3>
<p>Egy „mi adja fel először nagy forgalomnál” átvizsgálás után, abból kiindulva,
hogy minden példányszám és méret a kvótáig növelhető. Ami ezen sem segített, és
amit javítottunk:</p>
<ul>
<li><strong>Redis:</strong> három csoport, időkorlátok, helyi réteg a globális kulcsoknak
(lásd 5.1). A queue SQS-re került (booker-infra <code>queue_connection = "sqs"</code>), így a
sorok nem foglalják a Redis memóriáját.</li>
<li><strong>booker-node fan-out:</strong> a node csak a nála csatlakozott userek csatornájára
iratkozik fel, a push-ról a Laravel dönt a <code>PUBLISH</code> eredményéből
(<a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a> 3.5) - korábban üzenetenként minden
példány lekérdezte a presence-t, és a példányok számával nőtt a Redis-terhelés.</li>
<li><strong>Postgres (<code>locations</code>):</strong> olvasás a readerre, RDS Proxy, lájk Postgres
nélkül (lásd 3.).</li>
<li><strong>Hibanapló:</strong> a <code>logged_events</code> sorát egy incidens alatt minden azonos
hiba UPDATE-elte a MySQL writeren (<code>occurrences+1</code>, sorzár). Most
hibaaláírásonként 10 mp-enként egy írás megy, a többit Redisben számoljuk, és a
következő írás atomi <code>increment</code>-tel adja hozzá
(<code>App\Support\ErrorReporting\SignatureWriteThrottle</code>, <code>LOG_DB_THROTTLE_SECONDS</code>).</li>
<li><strong>Időkorlátok:</strong> MySQL/Postgres kapcsolódás 5 mp (<code>DB_CONNECT_TIMEOUT</code>),
lekérdezés 60 mp (booker-infra <code>db_statement_timeout_ms</code>: MySQL
<code>max_execution_time</code>, Postgres <code>statement_timeout</code>), RDS Proxy borrow 10 mp
(alapból 120 volt), Socialite/Turnstile/SES HTTP-időkorlát.</li>
</ul>
<h3>8.12 Index-térkép: melyik index melyik lekérdezést szolgálja (2026-11-29)</h3>
<p>A MySQL (<code>mysql</code> connection) minden alkalmazás-táblájának indexei, és hogy melyik
<code>Osztály::metódus</code> lekérdezése használja őket. A keretrendszer saját táblái
(<code>migrations</code>, <code>cache</code>, <code>cache_locks</code>, <code>jobs</code>,
<code>job_batches</code>, <code>failed_jobs</code>) kimaradnak. A lista a kód átnézésével készült (nem a
lekérdezés-naplóból): új index előtt ide kell írni, melyik lekérdezés kéri, és hogy az index az
<code>EXPLAIN</code> szerint tényleg használódik. A "Csak az idegen kulcs támasztéka" sorok a MySQL által
az idegen kulcshoz megkövetelt indexek.</p>
<p><strong>2026-11-29 változásai.</strong></p>
<ul>
<li><strong>Új indexek:</strong> <code>users (restricted_at, suspended_at)</code> és <code>users (suspended_at)</code>,
<code>refunds (status, created_at)</code>, <code>error_subscriptions (email)</code>. Minden új indexhez van lekérdezés
(lásd lent). A <code>refunds.status</code> önmagában nem kapott indexet: a két státusz-szűrő (<code>failed</code>, és a
<code>processed</code> + <code>created_at</code> határ) mindig a <code>created_at</code>-tel együtt kér, ezért összetett.</li>
<li><strong>Hibabejelentő feliratkozások e-mailje:</strong> az <code>ErrorSubscription</code> a címet minden írási úton
kisbetűsre alakítja (modell-mutator), az adatexport és a fióktörlés ezért sima <code>email = ?</code>-t kérdez a
<code>LOWER(email) = ?</code> helyett, amely nem tudott indexet használni. A <code>user_id = ? OR email = ?</code> terv
MySQL-en <code>index_merge</code> (<code>sort_union</code>), külön lekérdezésre bontani nem kellett.</li>
<li><strong>1:1 táblák kulcsa:</strong> a <code>profiles</code> és a <code>user_regions</code> elsődleges kulcsa a
<code>user_id</code> (nincs külön <code>id</code> és <code>unique</code> index), a <code>user_blocks</code>-é az összetett
<code>(blocker_id, blocked_id)</code>. A <code>Profile</code>/<code>UserRegion</code> audit-azonosítója így a <code>user_id</code>,
a <code>UserBlock</code>-é a <code>blocker_id:blocked_id</code> szöveg. A letiltottak listája (<code>blockedUsersQuery()</code>)
<code>created_at</code>, <code>blocked_id</code> szerint rendez (korábban <code>id</code>). A <code>billing_accounts</code>
az egyetlen tábla, amely még <code>user_id</code> unique + saját <code>id</code> (a számlák az <code>id</code>-re mutatnak).</li>
<li><strong>Nem használt indexek</strong> (nem töröltük őket, csak jelezzük): <code>refunds (stripe_subscription_id)</code> és
<code>ai_token_usage_logs (feature, created_at)</code> mögött nincs lekérdezés; az <code>expirations (expires_on)</code>-t a
<code>whereDate()</code> miatt nem tudja használni a lekérdezés (a tábla pár soros); a <code>sessions</code> két indexe csak
<code>SESSION_DRIVER=database</code> mellett kell (élesben Redis). A számlázási <code>invoices (provider_invoice_id)</code>
csak egyediség-védelem.</li>
</ul>
<h4><code>users</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td><code>User::find()</code>, <code>User::findCached()</code>, minden idegen kulcs hivatkozása.</td>
</tr>
<tr>
<td><code>users_email_unique</code></td>
<td><code>email</code></td>
<td>Belépés és regisztráció e-mail szerint (<code>LoginLinkService</code>, <code>AccountEmailChangeService</code>), egyediség.</td>
</tr>
<tr>
<td><code>users_phone_hash_unique</code></td>
<td><code>phone_hash</code></td>
<td><code>User::findByPhoneNumber()</code> (telefonos belépés), egyediség.</td>
</tr>
<tr>
<td><code>users_stripe_id_index</code></td>
<td><code>stripe_id</code></td>
<td>Cashier, <code>StripeWebhookController</code> (ügyfél szerinti keresés), <code>StripeLedgerReconciliationService</code>.</td>
</tr>
<tr>
<td><code>users_created_at_index</code></td>
<td><code>created_at</code></td>
<td><code>DailyStatsService</code>, <code>DailyDigestService</code> (új regisztrációk), admin dashboard grafikon.</td>
</tr>
<tr>
<td><code>users_deleted_at_index</code></td>
<td><code>deleted_at</code></td>
<td><code>User::onlyTrashed()-&gt;whereBetween('deleted_at')</code> (<code>DailyStatsService</code>, <code>DailyDigestService</code>).</td>
</tr>
<tr>
<td><code>users_restricted_at_suspended_at_index</code></td>
<td><code>restricted_at, suspended_at</code></td>
<td><strong>Új (2026-11-29).</strong> <code>AbuseSignalService::usersAwaitingSignalReview()</code> (<code>restricted_at</code> nem null, <code>suspended_at</code> null, <code>restricted_at</code> szerint rendezve): a "Jel-egyezések" fül.</td>
</tr>
<tr>
<td><code>users_suspended_at_index</code></td>
<td><code>suspended_at</code></td>
<td><strong>Új (2026-11-29).</strong> <code>SuspensionBillingService::cancelLongSuspended()</code> (napi parancs), <code>BackfillSuspendedAbuseSignalsCommand</code>.</td>
</tr>
<tr>
<td><code>users_suspended_by_report_id_foreign</code></td>
<td><code>suspended_by_report_id</code></td>
<td>Csak az idegen kulcs támasztéka (kaszkád és hivatkozás-ellenőrzés), saját lekérdezés nincs.</td>
</tr>
</tbody>
</table></div>
<h4><code>profiles</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>user_id</code></td>
<td>1:1 a userrel (2026-11-29 óta ez a kulcs, nincs külön <code>id</code>): <code>Profile::cachedMany()</code> (<code>whereIn('user_id')</code>), <code>User::profile()</code>, a Felfedezés join (<code>profiles.user_id = users.id</code>).</td>
</tr>
</tbody>
</table></div>
<h4><code>user_regions</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>user_id</code></td>
<td>1:1 a userrel (2026-11-29 óta ez a kulcs): <code>UserRegion::cachedMany()</code>, <code>recordRegion()</code>, <code>RegionGuardController</code>.</td>
</tr>
</tbody>
</table></div>
<h4><code>user_blocks</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>blocker_id, blocked_id</code></td>
<td>Összetett kulcs (2026-11-29 óta, nincs <code>id</code>): <code>UserSafetyService::block()</code>/<code>unblock()</code>, <code>blockedUsersQuery()</code>, <code>blockedUserIds()</code> (a <code>blocker_id</code> előtag), <code>AccountController</code> darabszám.</td>
</tr>
<tr>
<td><code>user_blocks_blocked_id_index</code></td>
<td><code>blocked_id</code></td>
<td>Az "engem ki tiltott le" irány: <code>UserSafetyService::blockedUserIds()</code>, <code>removeBlocksOf()</code>, <code>UserAuditTrailService</code>.</td>
</tr>
</tbody>
</table></div>
<h4><code>billing_accounts</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td><code>invoices.billing_account_id</code> hivatkozása.</td>
</tr>
<tr>
<td><code>billing_accounts_user_id_unique</code></td>
<td><code>user_id</code></td>
<td><code>User::billingAccount()</code> (1:1 a userrel). Az egyetlen 1:1 tábla, amelynek a <code>user_id</code> mellett saját <code>id</code>-je is van: a számlák erre az <code>id</code>-re mutatnak, ezért nem alakítottuk át.</td>
</tr>
</tbody>
</table></div>
<h4><code>invoices</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>invoices_billing_account_id_status_index</code></td>
<td><code>billing_account_id, status</code></td>
<td><code>BillingAccount::invoices()</code>, <code>UserAuditTrailService</code>, <code>AccountResidualDataService</code> (a <code>billing_account_id</code> előtag).</td>
</tr>
<tr>
<td><code>invoices_idempotency_key_unique</code></td>
<td><code>idempotency_key</code></td>
<td><code>InvoiceService</code> (duplikáció-védelem, <code>where('idempotency_key')</code>).</td>
</tr>
<tr>
<td><code>invoices_provider_invoice_id_unique</code></td>
<td><code>provider_invoice_id</code></td>
<td>Csak egyediség (integritás): szűrő lekérdezést nem találtunk rá.</td>
</tr>
<tr>
<td><code>invoices_related_invoice_id_foreign</code></td>
<td><code>related_invoice_id</code></td>
<td>Sztornó-számlák: <code>StripeLedgerReconciliationService</code>, <code>InvoiceService</code>.</td>
</tr>
<tr>
<td><code>invoices_stripe_payment_intent_id_index</code></td>
<td><code>stripe_payment_intent_id</code></td>
<td><code>VoluntaryRefundService</code>, <code>InvoiceReconciliationService</code>, <code>StripeLedgerReconciliationService</code>, <code>PayoutReconciliationService</code>.</td>
</tr>
<tr>
<td><code>invoices_stripe_subscription_id_index</code></td>
<td><code>stripe_subscription_id</code></td>
<td><code>WithdrawalRefundService</code>, <code>CreatePendingInvoiceJob</code>.</td>
</tr>
<tr>
<td><code>invoices_type_issued_at_index</code></td>
<td><code>type, issued_at</code></td>
<td><code>InvoiceSummaryService</code> (napi/heti/havi összesítő), <code>InvoiceReconciliationService::unsentInvoices()</code>.</td>
</tr>
<tr>
<td><code>invoices_type_status_created_at_index</code></td>
<td><code>type, status, created_at</code></td>
<td><code>InvoiceReconciliationService::failedInvoices()</code>, <code>stuckPendingInvoices()</code>.</td>
</tr>
<tr>
<td><code>invoices_cancellation_failed_at_index</code></td>
<td><code>cancellation_failed_at</code></td>
<td><code>InvoiceReconciliationService</code> (sikertelen sztornók listája).</td>
</tr>
<tr>
<td><code>invoices_send_failed_at_index</code></td>
<td><code>send_failed_at</code></td>
<td><code>InvoiceReconciliationService</code> (sikertelen kiküldések listája).</td>
</tr>
</tbody>
</table></div>
<h4><code>invoice_items</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>invoice_items_invoice_id_foreign</code></td>
<td><code>invoice_id</code></td>
<td><code>Invoice::items()</code>, <code>UserAuditTrailService</code>.</td>
</tr>
</tbody>
</table></div>
<h4><code>refunds</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>refunds_invoice_id_foreign</code></td>
<td><code>invoice_id</code></td>
<td><code>InvoiceService</code> (halasztott jóváírások: <code>invoice_id</code> null + <code>stripe_payment_intent_id</code>), FK.</td>
</tr>
<tr>
<td><code>refunds_provider_refund_id_unique</code></td>
<td><code>provider_refund_id</code></td>
<td><code>StripeWebhookController</code> (<code>refund.failed</code>), <code>DocumentExternalRefundsJob</code>, dupla beküldés elleni egyediség.</td>
</tr>
<tr>
<td><code>refunds_status_created_at_index</code></td>
<td><code>status, created_at</code></td>
<td><strong>Új (2026-11-29).</strong> <code>InvoiceReconciliationService::failedRefunds()</code> (<code>status = failed</code>, <code>created_at</code> szerint) és <code>undocumentedRefunds()</code> (<code>status = processed</code>, <code>created_at</code> határ és rendezés).</td>
</tr>
<tr>
<td><code>refunds_stripe_payment_intent_id_index</code></td>
<td><code>stripe_payment_intent_id</code></td>
<td><code>StripeLedgerReconciliationService</code>, <code>InvoiceService</code>, <code>VoluntaryRefundService</code>.</td>
</tr>
<tr>
<td><code>refunds_stripe_subscription_id_index</code></td>
<td><code>stripe_subscription_id</code></td>
<td><em>Nem találtunk rá lekérdezést (a kód egyik <code>where</code>/<code>orderBy</code> ága sem használja).</em></td>
</tr>
<tr>
<td><code>refunds_user_id_rule_code_index</code></td>
<td><code>user_id, rule_code</code></td>
<td><code>AdminRefundController</code> (a user visszatérítései, a <code>user_id</code> előtag), <code>UserAuditTrailService</code>, FK.</td>
</tr>
</tbody>
</table></div>
<h4><code>subscriptions</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>subscriptions_stripe_id_unique</code></td>
<td><code>stripe_id</code></td>
<td>Cashier (<code>stripe_id</code> szerinti keresés a webhookokban).</td>
</tr>
<tr>
<td><code>subscriptions_user_id_stripe_status_index</code></td>
<td><code>user_id, stripe_status</code></td>
<td>Cashier (<code>User::subscriptions()</code>, <code>subscribed()</code>), <code>UserAuditTrailService</code>.</td>
</tr>
</tbody>
</table></div>
<h4><code>subscription_items</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>subscription_items_stripe_id_unique</code></td>
<td><code>stripe_id</code></td>
<td>Cashier.</td>
</tr>
<tr>
<td><code>subscription_items_subscription_id_stripe_price_index</code></td>
<td><code>subscription_id, stripe_price</code></td>
<td>Cashier (<code>Subscription::items()</code>, <code>hasPrice()</code>).</td>
</tr>
</tbody>
</table></div>
<h4><code>withdrawal_requests</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>withdrawal_requests_user_id_stripe_subscription_id_unique</code></td>
<td><code>user_id, stripe_subscription_id</code></td>
<td><code>WithdrawalRequestService</code> (a user kérései, <code>user_id</code> előtag), <code>SubscriptionController</code>, <code>AdminRefundController</code>, egyediség.</td>
</tr>
<tr>
<td><code>withdrawal_requests_status_requested_at_index</code></td>
<td><code>status, requested_at</code></td>
<td><code>SendOpsDigestCommand</code> (függő elállások, legrégebbi), <code>AdminRefundController</code>.</td>
</tr>
<tr>
<td><code>withdrawal_requests_handled_by_foreign</code></td>
<td><code>handled_by</code></td>
<td>Csak az idegen kulcs támasztéka (kaszkád és hivatkozás-ellenőrzés), saját lekérdezés nincs.</td>
</tr>
</tbody>
</table></div>
<h4><code>stripe_webhook_events</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>stripe_webhook_events_event_id_unique</code></td>
<td><code>event_id</code></td>
<td><code>StripeWebhookEvent::claim()</code>/<code>markProcessed()</code>/<code>release()</code> (esemény-jelölés és zár).</td>
</tr>
<tr>
<td><code>stripe_webhook_events_created_at_index</code></td>
<td><code>created_at</code></td>
<td><code>model:prune</code> (régi sorok törlése).</td>
</tr>
</tbody>
</table></div>
<h4><code>legal_regions</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>legal_regions_code_unique</code></td>
<td><code>code</code></td>
<td>Régiókód szerinti keresés, egyediség.</td>
</tr>
</tbody>
</table></div>
<h4><code>legal_countries</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>legal_countries_code_unique</code></td>
<td><code>code</code></td>
<td>Országkód szerinti keresés (<code>LegalCountry::getRegionsForCountries()</code>), egyediség.</td>
</tr>
<tr>
<td><code>legal_countries_legal_region_id_foreign</code></td>
<td><code>legal_region_id</code></td>
<td><code>AdminComplianceController</code> (a régió országai), <code>LegalDocumentPublisher</code>, FK.</td>
</tr>
</tbody>
</table></div>
<h4><code>legal_documents</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>doc_type_region_version_unique</code></td>
<td><code>type, legal_region_id, version</code></td>
<td><code>LegalComplianceService</code> (típus + régió + verzió), <code>AdminComplianceController</code>, <code>LegalDocument::latestPublished()</code>.</td>
</tr>
<tr>
<td><code>legal_documents_legal_region_id_foreign</code></td>
<td><code>legal_region_id</code></td>
<td>Csak az idegen kulcs támasztéka (kaszkád és hivatkozás-ellenőrzés), saját lekérdezés nincs.</td>
</tr>
</tbody>
</table></div>
<h4><code>legal_document_countries</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>legal_document_countries_id_unique</code></td>
<td><code>legal_document_id, legal_country_id</code></td>
<td>A dokumentum országonkénti szövege (<code>LegalDocument::countries()</code>), egyediség.</td>
</tr>
<tr>
<td><code>legal_document_countries_legal_country_id_foreign</code></td>
<td><code>legal_country_id</code></td>
<td><code>LegalCountry::documentCountries()</code> (<code>withCount</code>), FK.</td>
</tr>
</tbody>
</table></div>
<h4><code>legal_acceptances</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>legal_acceptances_user_id_type_region_code_index</code></td>
<td><code>user_id, type, region_code</code></td>
<td><code>EloquentLegalAcceptanceRepository::getAcceptanceForUser()</code> és <code>getHistoryForUser()</code> (<code>user_id</code> előtag). A DynamoDB driver ugyanezt a tábla kulcsából oldja meg, lásd 4.1.</td>
</tr>
<tr>
<td><code>legal_acceptances_legal_document_id_foreign</code></td>
<td><code>legal_document_id</code></td>
<td>Csak az idegen kulcs támasztéka (kaszkád és hivatkozás-ellenőrzés), saját lekérdezés nincs.</td>
</tr>
</tbody>
</table></div>
<h4><code>social_accounts</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>social_accounts_provider_provider_user_id_unique</code></td>
<td><code>provider, provider_user_id</code></td>
<td><code>MobileSocialLoginService</code>, <code>SocialAccountLinkService</code> (belépés a közösségi azonosítóval), egyediség.</td>
</tr>
<tr>
<td><code>social_accounts_user_id_foreign</code></td>
<td><code>user_id</code></td>
<td><code>User::socialAccounts()</code>, <code>SocialAccountLinkService</code>.</td>
</tr>
</tbody>
</table></div>
<h4><code>refresh_tokens</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>refresh_tokens_family_id_unique</code></td>
<td><code>family_id</code></td>
<td><code>RefreshTokenService</code> (a token <code>family_id</code>-je szerinti keresés rotációkor).</td>
</tr>
<tr>
<td><code>refresh_tokens_user_id_foreign</code></td>
<td><code>user_id</code></td>
<td><code>RefreshTokenService</code> (a user összes tokenjének törlése), <code>AccountDeletionService</code>.</td>
</tr>
<tr>
<td><code>refresh_tokens_expires_at_index</code></td>
<td><code>expires_at</code></td>
<td><code>model:prune</code> (<code>RefreshToken::prunable()</code>).</td>
</tr>
</tbody>
</table></div>
<h4><code>sessions</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Session-olvasás.</td>
</tr>
<tr>
<td><code>sessions_user_id_index</code></td>
<td><code>user_id</code></td>
<td>Csak <code>SESSION_DRIVER=database</code> mellett érdekes (keretrendszer). Élesben a session Redisben van, ezért ott nem fut rá lekérdezés.</td>
</tr>
<tr>
<td><code>sessions_last_activity_index</code></td>
<td><code>last_activity</code></td>
<td>Csak <code>SESSION_DRIVER=database</code> mellett: a keretrendszer szemétgyűjtése. Élesben Redis.</td>
</tr>
</tbody>
</table></div>
<h4><code>password_reset_tokens</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>email</code></td>
<td>Jelszó-visszaállítás tokenjének keresése.</td>
</tr>
</tbody>
</table></div>
<h4><code>abuse_blocklist_entries</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>abuse_blocklist_entries_kind_value_hash_unique</code></td>
<td><code>kind, value_hash</code></td>
<td><code>AbuseBlocklistService</code> (<code>hasActiveHash()</code>, <code>blockBannedHash()</code>, <code>unblockBannedHash()</code>), a <code>usersAwaitingSignalReview()</code> korrelált <code>EXISTS</code> ága.</td>
</tr>
<tr>
<td><code>abuse_blocklist_entries_expires_at_index</code></td>
<td><code>expires_at</code></td>
<td><code>AbuseBlocklistEntry::prunable()</code> és az <code>active()</code> scope.</td>
</tr>
</tbody>
</table></div>
<h4><code>user_abuse_signals</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>user_abuse_signals_user_id_kind_value_hash_unique</code></td>
<td><code>user_id, kind, value_hash</code></td>
<td><code>AbuseSignalService</code> (<code>firstOrCreate</code>, a user jelei: <code>user_id</code> előtag), <code>User::abuseSignals()</code>.</td>
</tr>
<tr>
<td><code>user_abuse_signals_kind_value_hash_index</code></td>
<td><code>kind, value_hash</code></td>
<td><code>AbuseSignalService::unblockOnUnsuspension()</code> (más fiókkal közös jel).</td>
</tr>
</tbody>
</table></div>
<h4><code>user_reports</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>user_reports_created_at_index</code></td>
<td><code>created_at</code></td>
<td>Admin dashboard (a bejelentések napi grafikonja).</td>
</tr>
<tr>
<td><code>user_reports_reported_user_id_status_index</code></td>
<td><code>reported_user_id, status</code></td>
<td><code>UserSafetyService</code> (küszöb, függő bejelentések), <code>AdminReportController</code>, <code>TriageUserReportJob</code>.</td>
</tr>
<tr>
<td><code>user_reports_status_index</code></td>
<td><code>status</code></td>
<td>Admin lista és dashboard (<code>status</code> szerinti szűrés és darabszám).</td>
</tr>
<tr>
<td><code>user_reports_reporter_id_foreign</code></td>
<td><code>reporter_id</code></td>
<td><code>UserAuditTrailService</code> (<code>reporter_id</code> VAGY <code>reported_user_id</code>), FK.</td>
</tr>
<tr>
<td><code>user_reports_reviewed_by_foreign</code></td>
<td><code>reviewed_by</code></td>
<td>Csak az idegen kulcs támasztéka (kaszkád és hivatkozás-ellenőrzés), saját lekérdezés nincs.</td>
</tr>
</tbody>
</table></div>
<h4><code>user_report_appeals</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>user_report_appeals_status_created_at_index</code></td>
<td><code>status, created_at</code></td>
<td>Admin fellebbezés-lista (<code>AdminReportController</code>), dashboard, <code>SendOpsDigestCommand</code>.</td>
</tr>
<tr>
<td><code>user_report_appeals_user_id_status_index</code></td>
<td><code>user_id, status</code></td>
<td><code>AppealController</code>, <code>User::appeals()</code>.</td>
</tr>
<tr>
<td><code>user_report_appeals_user_report_id_foreign</code></td>
<td><code>user_report_id</code></td>
<td>Csak az idegen kulcs támasztéka (kaszkád és hivatkozás-ellenőrzés), saját lekérdezés nincs.</td>
</tr>
<tr>
<td><code>user_report_appeals_reviewed_by_foreign</code></td>
<td><code>reviewed_by</code></td>
<td>Csak az idegen kulcs támasztéka (kaszkád és hivatkozás-ellenőrzés), saját lekérdezés nincs.</td>
</tr>
</tbody>
</table></div>
<h4><code>support_tickets</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>support_tickets_user_id_index</code></td>
<td><code>user_id</code></td>
<td><code>User::visibleSupportTickets()</code>, <code>AccountDeletionService</code>, <code>UserAuditTrailService</code>.</td>
</tr>
<tr>
<td><code>support_tickets_guest_email_index</code></td>
<td><code>guest_email</code></td>
<td><code>User::visibleSupportTickets()</code> (vendégként beadott jegyek, kisbetűs cím).</td>
</tr>
<tr>
<td><code>support_tickets_status_created_at_index</code></td>
<td><code>status, created_at</code></td>
<td><code>AdminSupportTicketController</code> (lista), dashboard (nyitott jegyek).</td>
</tr>
<tr>
<td><code>support_tickets_faq_category_id_foreign</code></td>
<td><code>faq_category_id</code></td>
<td>Csak az idegen kulcs támasztéka (kaszkád és hivatkozás-ellenőrzés), saját lekérdezés nincs.</td>
</tr>
</tbody>
</table></div>
<h4><code>support_ticket_replies</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>support_ticket_replies_support_ticket_id_index</code></td>
<td><code>support_ticket_id</code></td>
<td><code>SupportTicket::replies()</code>, <code>AccountDeletionService</code>, <code>UserAuditTrailService</code>.</td>
</tr>
<tr>
<td><code>support_ticket_replies_author_id_foreign</code></td>
<td><code>author_id</code></td>
<td>Csak az idegen kulcs támasztéka (kaszkád és hivatkozás-ellenőrzés), saját lekérdezés nincs.</td>
</tr>
</tbody>
</table></div>
<h4><code>faq_categories</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>faq_categories_key_unique</code></td>
<td><code>key</code></td>
<td><code>SupportTicketService</code>, <code>SupportChatController</code> (kategóriakulcs szerinti keresés).</td>
</tr>
<tr>
<td><code>faq_categories_is_active_sort_order_index</code></td>
<td><code>is_active, sort_order</code></td>
<td><code>FaqContentService::fetchFromDatabase()</code> (<code>active()</code> és rendezés).</td>
</tr>
</tbody>
</table></div>
<h4><code>faq_items</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>faq_items_faq_category_id_is_active_sort_order_index</code></td>
<td><code>faq_category_id, is_active, sort_order</code></td>
<td><code>FaqCategory::items()</code> (eager load, <code>active()</code>, rendezés).</td>
</tr>
</tbody>
</table></div>
<h4><code>expirations</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>expirations_auto_key_unique</code></td>
<td><code>auto_key</code></td>
<td><code>ExpirationService</code> (az automatikus tételek <code>firstOrNew</code> keresése).</td>
</tr>
<tr>
<td><code>expirations_expires_on_index</code></td>
<td><code>expires_on</code></td>
<td><code>ExpirationService::dueReminders()</code>: a <code>whereDate('expires_on')</code> a mezőt <code>DATE()</code>-be csomagolja, ezért az index nem használható (a tábla pár soros, ezért nem számít).</td>
</tr>
</tbody>
</table></div>
<h4><code>error_subscriptions</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td><code>EloquentSubscriptionRepository::saveResolutionMessage()</code>, <code>findUserSubscription()</code>.</td>
</tr>
<tr>
<td><code>error_subscriptions_reported_error_id_email_unique</code></td>
<td><code>reported_error_id, email</code></td>
<td><code>EloquentSubscriptionRepository::create()</code>, <code>hasUserSubscribed()</code>, <code>getSubscribersByErrorId()</code> (a <code>reported_error_id</code> előtag), egyediség (a cím kisbetűsen tárolva).</td>
</tr>
<tr>
<td><code>error_subscriptions_user_id_email_index</code></td>
<td><code>user_id, email</code></td>
<td><code>getSubscriptionsForUser()</code>, <code>findUserSubscription()</code>, adatexport és fióktörlés (<code>user_id = ?</code> ág).</td>
</tr>
<tr>
<td><code>error_subscriptions_email_index</code></td>
<td><code>email</code></td>
<td><strong>Új (2026-11-29).</strong> Az <code>AccountExportService::errorSubscriptionsOf()</code> és az <code>AccountDeletionService::deleteErrorSubscriptions()</code> <code>user_id = ? OR email = ?</code> lekérdezésének <code>email</code> ága. MySQL-en <code>EXPLAIN</code>: <code>index_merge</code> (<code>sort_union</code>) a két indexen, 100 ezer soron is.</td>
</tr>
</tbody>
</table></div>
<h4><code>reported_errors</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>reported_errors_signature_unique</code></td>
<td><code>signature</code></td>
<td><code>EloquentErrorRepository::findOrCreate()</code> (aláírás szerinti keresés).</td>
</tr>
<tr>
<td><code>reported_errors_status_index</code></td>
<td><code>status</code></td>
<td><code>status = OPEN</code>: <code>getOpenUndispatched()</code>, dashboard, <code>SendOpsDigestCommand</code>.</td>
</tr>
<tr>
<td><code>reported_errors_last_seen_at_index</code></td>
<td><code>last_seen_at</code></td>
<td>Az admin hibalista rendezése (<code>last_seen_at</code> csökkenő).</td>
</tr>
</tbody>
</table></div>
<h4><code>logged_events</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>logged_events_signature_unique</code></td>
<td><code>signature</code></td>
<td><code>EloquentLogRepository</code> (aláírás szerinti keresés és upsert).</td>
</tr>
<tr>
<td><code>logged_events_level_status_index</code></td>
<td><code>level, status</code></td>
<td><code>EloquentLogRepository::getOpenUndispatched()</code> (<code>level IN</code> és <code>status = OPEN</code>), <code>LoggedEvent::openJobErrors()</code>.</td>
</tr>
</tbody>
</table></div>
<h4><code>ai_token_usage_logs</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>ai_token_usage_logs_created_at_index</code></td>
<td><code>created_at</code></td>
<td><code>AiTokenUsageService::totalTokensForMonth()</code>, <code>byFeatureForMonth()</code> (havi tartomány).</td>
</tr>
<tr>
<td><code>ai_token_usage_logs_feature_created_at_index</code></td>
<td><code>feature, created_at</code></td>
<td><em>Nem találtunk rá lekérdezést (a kód egyik <code>where</code>/<code>orderBy</code> ága sem használja).</em></td>
</tr>
</tbody>
</table></div>
<h4><code>daily_stats</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>id</code></td>
<td>Elsődleges kulcs.</td>
</tr>
<tr>
<td><code>daily_stats_date_unique</code></td>
<td><code>date</code></td>
<td><code>DailyStatsService</code> (<code>updateOrCreate</code>, <code>whereBetween('date')</code>), <code>AdminDailyStatsController</code> (rendezés).</td>
</tr>
</tbody>
</table></div>
<h4><code>scheduler_watermarks</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>name</code></td>
<td><code>SummaryWindow</code> (<code>find()</code> és <code>upsert()</code> név szerint).</td>
</tr>
</tbody>
</table></div>
<h4><code>account_exports</code></h4>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Index</th>
<th>Oszlopok</th>
<th>Melyik lekérdezés használja</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>PRIMARY</code></td>
<td><code>user_id</code></td>
<td>1:1 a userrel: <code>AccountExportRequestService</code>, <code>AccountDeletionService</code>.</td>
</tr>
<tr>
<td><code>account_exports_expires_at_index</code></td>
<td><code>expires_at</code></td>
<td><code>PruneAccountExportsCommand</code> (lejárt exportok).</td>
</tr>
</tbody>
</table></div>

<h2>9. Adatvédelem: migrációk, mentések, törlés elleni védelem</h2>
<ul>
<li><strong>Migrációk:</strong> a CI deploy (booker-commands <code>deploy/deploy.sh</code>) a
service-ek frissítése előtt futtatja a <code>php artisan migrate --force --isolated</code>-et egy egyszeri ECS task-ban; ez csak a még le nem futott
migrációkat futtatja. A CI tesztek csak eldobható konténerekben
(MySQL service-konténer, DynamoDB Local, PostGIS) futnak. Adatot csak egy olyan
migráció veszíthet, aminek az <code>up()</code>-ja maga töröl - ezért egy
migráció ne töröljön/nevezzen át olyan oszlopot, amit az előző
(még futó) verzió használ.</li>
<li><strong>Destruktív parancsok élesben tiltva:</strong> <code>DB::prohibitDestructiveCommands()</code>
(<code>AppServiceProvider</code>, <code>APP_ENV=production</code>) - <code>db:wipe</code>,
<code>migrate:fresh/refresh/reset/rollback</code> hibával leáll. Egy hibás
migrációt élesben új, javító migrációval kell visszafordítani.</li>
<li><strong>DynamoDB:</strong> valódi AWS-en minden tábla törlésvédelmet és
Point-in-Time Recovery-t kap (35 napra visszamenőleg visszaállítható) -
új táblán a <code>dynamodb:create-*-table</code>, meglévőn a
<code>dynamodb:protect-tables</code> (<code>App\Support\DynamoDbTableProtection</code>).</li>
<li><strong>Aurora (MySQL + <code>user_locations</code>):</strong> automatikus mentés 14 napig
(booker-infra <code>db_backup_retention_days</code>, 1-35), élesben törlésvédelem
és záró snapshot. A booker-infra-dev RDS-én szándékosan nincs mentés
(teszt-környezet, lásd annak README-jét).</li>
</ul>

