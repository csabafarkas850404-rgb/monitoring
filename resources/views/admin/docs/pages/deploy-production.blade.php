@include('admin.docs.partials.aws-ref', ['services' => ['deploy', 'databases', 'redis', 'dynamodb', 's3', 'ses', 'sqs', 'cloudfront', 'secrets', 'monitoring', 'cost', 'env']])
<div class="doc-callout doc-callout-warning"><strong>A <code>production</code> branch szándékosan nem létezik</strong> (2026-10-06) - a létrehozása push-nak számít, ami azonnal elindítaná az éles deploy-t. Az általános deploy-folyamat és a GitHub változók: <a href="{{ route('admin.docs.deploy') }}">{{ __('admin-docs.pages.deploy.title', [], 'hu') }}</a>.</div>
<p>Ez a dokumentum egy helyre gyűjti, mi kell ahhoz, hogy a base-saas projekt
élesben (nem lokál Docker Compose-ban) fusson - beleértve a <code>docs/*.md</code>
modul-dokumentumok saját "Éles teendők" pontjait is. A részletes
indoklásokért mindenhol a linkelt dokumentumra mutatunk; itt a <strong>teendő
és a "miért"</strong> rövid összefoglalója van, checklist formában.</p>
<p>A lokál fejlesztői környezet felhúzásához lásd <a href="{{ route('admin.docs.deploy-local') }}">{{ __('admin-docs.pages.deploy-local.title', [], 'hu') }}</a> -
ez a dokumentum kifejezetten az éles (vagy éles-szerű staging) különbségeket
és plusz teendőket írja le ahhoz képest.</p>
<p>Az AWS-oldali infrastruktúra (IAM role-ok/userek, VPC, Aurora, ElastiCache,
DynamoDB, S3, SQS, SES, ECS task definitionök) lépésről lépésre leírása
külön dokumentumban: <code class="doc-ref" title="booker-infra/AWS.md">booker-infra/AWS.md</code>. Ez a dokumentum (<a href="{{ route('admin.docs.deploy-production') }}">{{ __('admin-docs.pages.deploy-production.title', [], 'hu') }}</a>)
elsősorban az alkalmazás-konfigurációs ("mit állíts be a <code>.env</code>-ben, mit
futtass le") oldalt fedi.</p>
<h2>0. Blokkoló tételek - ezek nélkül NE menjen élesbe forgalom</h2>
<ul>
<li><input checked disabled type="checkbox"> <strong><code>/admin/*</code> route-ok admin-jogosultsághoz kötése.</strong> Kész.
@include('admin.docs.partials.admin-permissions')</li>
<li><input disabled type="checkbox"> <strong>Egyszeri fizetés dummy placeholder.</strong> <code>PaymentController::checkoutOneTime()</code>
hardkódolt <code>2000</code> egység + "Dummy egyszeri fizetés" névvel megy - ezért
a <code>STRIPE_ONE_TIME_PAYMENT_ENABLED</code> kapcsoló (alapból ki) mögött van: a
/payment oldalon nem jelenik meg, a végpont 404-et ad. Csak valós
termékkel/árral együtt kapcsold be. Lásd <a href="{{ route('admin.docs.payment') }}#s3">{{ __('admin-docs.pages.payment.title', [], 'hu') }}</a> 3. pont.</li>
<li><input disabled type="checkbox"> <strong>Esemény-meghívó csomagok kikapcsolva.</strong> Az esemény/meghívás funkció még nincs
implementálva, a csomagok (<code>EventInvitePlan</code>, <code>/payment</code> és <code>/subscription</code> kártya, Stripe Checkout) ezért
az <code>EVENT_INVITES_ENABLED</code> kapcsoló mögött vannak (alapból ki) - élesben maradjon <code>false</code>, a
<code>STRIPE_PRICE_EVENT_INVITE_*</code> értékek pedig üresek, amíg a funkció nincs kész. Lásd
<a href="{{ route('admin.docs.payment') }}#s1-4d">{{ __('admin-docs.pages.payment.title', [], 'hu') }}</a> 1.4d pont.</li>
<li><input disabled type="checkbox"> <strong>Impresszum valós adatai.</strong> Az <code>/impresszum</code> oldal minden adata (cégnév, székhely,
cégjegyzékszám, adószám, képviselő, elérhetőség, tárhelyszolgáltató, hatóság) fiktív placeholder
(<code>lang/*/impressum.php</code>) - szolgáltatói azonosítási kötelezettség (Eker. tv., EU e-commerce irányelv), ezért
éles forgalom előtt a cég tényleges adataival ki kell cserélni, és a "fiktív adat" feliratokat/a lábjegyzetet törölni.</li>
<li><input disabled type="checkbox"> <strong><code>MAIL_MAILER</code> élesben.</strong> A belépési link, az admin MFA-kód és az
azonosító kód szinkron megy ki a web taskból - "log" mailerrel ezek a
CloudWatch-logba kerülnének. A booker-commands <code>deploy.sh</code> production-ön
ezért csak <code>ALLOW_LOG_MAILER=true</code> mellett engedi a "log" mailert
(GitHub repository variable-ök: <code>MAIL_MAILER</code>, <code>MAIL_FROM_ADDRESS</code>,
<code>MAIL_FROM_NAME</code>, <code>ALLOW_LOG_MAILER</code>). A <code>MAIL_*</code> a
queue-worker, a web, a stripe-webhook és az <strong>ütemező (scheduler)</strong> taskban is be van állítva
(Terraform: <code>local.mail_environment</code>; a deploy-ban minden task definition sablonban), így egy
ütemezett parancs szinkron küldése sem eshet vissza csendben a "log" mailerre. A <code>deploy.sh</code>
"log"/"array" elleni production-védelme egyetlen <code>MAIL_MAILER</code> értéket néz, amely minden taskra
érvényes, az ütemezőre is. Az ütemezett parancsok levelei (<code>ErrorAdminSummaryMail</code>,
<code>InvoiceSummary</code> stb.) mind <code>ShouldQueue</code>, a queue-worker küldi ki őket.</li>
<li><input disabled type="checkbox"> <strong><code>APP_NAME</code> (márkanév) és a Redis-/cache-előtag.</strong>
Az <code>APP_NAME</code> nélkül a Laravel "Laravel" alapértéke látszana az SMS-es belépési kód szövegében, az
emailek aláírásában/láblécében, az oldal <code>&lt;title&gt;</code>-jében és az <code>og:site_name</code>-ben.
Terraform: <code>app_name</code> (alapból "Base SaaS"; a <code>mail_from_name</code> üresen ezt követi), a deploy-ban
az <code>APP_NAME</code> GitHub repository variable (üresen "Base SaaS"). A Redis-kulcs előtagja
(<code>REDIS_PREFIX=bk:</code>), a cache-előtag (<code>CACHE_PREFIX=c:</code>) és a session-süti neve
(<code>SESSION_COOKIE=base_saas_session</code>) <strong>szándékosan nem az <code>APP_NAME</code>-ből</strong> származik:
minden taskban és régióban azonosnak kell lennie (<code>App\Support\CrossRegionCache</code> mindkét régióban
ugyanazt a cache-kulcsot használja), és későbbi módosításuk mindenkit kijelentkeztet és kiüríti a cache-t.
Terraform: <code>redis_key_prefix</code>, <code>cache_key_prefix</code>, <code>session_cookie_name</code>
(<code>local.app_identity_environment</code>); a <code>deploy.sh</code> ugyanezekre az alapértékekre esik vissza.</li>
<li><input disabled type="checkbox"> <strong><code>LOG_LEVEL</code> (napló szintje).</strong> A stderr (CloudWatch) csatorna minimális szintje
minden Laravelt futtató taskban (web, queue-worker, scheduler, stripe-webhook). Alapból <code>info</code>: a <code>debug</code>
minden kérésnél sok sort írna a CloudWatchba (költség, zaj). Terraform: <code>log_level</code> (booker-infra), a deploy-ban a
<code>LOG_LEVEL</code> GitHub repository variable (üresen <code>info</code>, a <code>deploy.sh</code> alapértéke). Hibakereséshez átmenetileg
<code>debug</code>-ra állítható. Az admin hibalistát (<code>db</code> csatorna) ez nem érinti: annak saját szintje a <code>LOG_DB_LEVEL</code> (alapból warning).</li>
<li><input disabled type="checkbox"> <strong>SMS-es belépés: <code>SMS_DRIVER=sns</code>.</strong> Ha az <code>LOGIN_SMS_ENABLED</code> be van kapcsolva,
élesben az <code>SMS_DRIVER</code>-nek <code>sns</code>-nek kell lennie. A <code>log</code> driver (az alapérték) élesben le van tiltva: nem megy ki SMS,
a kód nem kerül a naplóba, a user az "SMS átmenetileg nem elérhető" üzenetet kapja (API: 503 <code>sms_temporarily_unavailable</code>),
és a hibajelentő óránként egyszer riaszt.</li>
<li><input disabled type="checkbox"> <strong>AWS hozzáférési kulcs ellenőrzése.</strong>
@include('admin.docs.partials.aws-key-check')</li>
<li><input disabled type="checkbox"> <strong><code>AWS_PUBLIC_CDN_URL</code> (GitHub repository variable).</strong> A booker-infra
<code>public_cdn_url</code> outputja. Nélküle a jogi dokumentumok (ÁSZF, adatkezelési tájékoztató) publikálása a privát general
bucketen AccessDenied hibát ad, így regisztrálni sem lehet. Lásd lent, 5. pont, "Nyilvános fájlok CDN-je".</li>
</ul>
<h2>1. Alkalmazás alapkonfiguráció</h2>
<ul>
<li>
<p><input disabled type="checkbox"> <code>APP_ENV=production</code>, <code>APP_DEBUG=false</code> - debug módban a hibaoldalak
stack trace-t/env-értékeket szivárogtatnak.</p>
</li>
<li>
<p><input disabled type="checkbox"> <code>APP_KEY</code> - <code>php artisan key:generate --force</code> <strong>egyszer</strong>, majd a
generált értéket tartsd titokban (Secrets Manager / hasonló, ne raw
<code>.env</code> commit) - ez titkosítja a session/cookie-kat.</p>
</li>
<li>
<p><input disabled type="checkbox"> <code>APP_URL</code> az éles domainre.</p>
</li>
<li>
<p><input checked disabled type="checkbox"> Deploy pipeline lépések: a <code>docker/production/Dockerfile</code>
<code>composer install --no-dev --optimize-autoloader</code>-t és <code>npm run build</code>-et
futtat, a konténer indításkor (<code>docker/production/start.sh</code>) a
<code>php artisan optimize</code> építi a config-, route-, event- és view-cache-t a
task env-jével. A CI <code>production-image</code> jobja (tests.yml) minden pushnál
megépíti az image-et és lekér belőle egy valódi oldalt.</p>
</li>
<li>
<p><input disabled type="checkbox"> PHP/php-fpm: a <code>docker/production/php.ini</code> és <code>php-fpm.conf</code> adja az
éles értékeket (<code>PHP_MEMORY_LIMIT</code>, <code>PHP_UPLOAD_MAX_FILESIZE</code>,
<code>PHP_POST_MAX_SIZE</code>, <code>PHP_FPM_MAX_CHILDREN</code> env-ből; az utóbbit a
booker-commands deploy.sh a task memóriájából számolja). Az ALB health checkje
(<code>/up</code>) egy külön, egygyerekes php-fpm poolba megy (<code>[health]</code>,
<code>127.0.0.1:9001</code>): telített user-workereknél sem bukik el, így az ECS nem cseréli le
a taskot épp egy forgalmi csúcs közepén. A web service a CPU mellett a taskonkénti
ALB-kérésszámra is skálázódik (booker-infra <code>web_requests_per_target</code>), mert
I/O-ra váró workereknél a CPU alacsony marad.</p>
</li>
<li>
<p><input disabled type="checkbox"> <strong>OPcache</strong> - @include('admin.docs.partials.opcache-prod-defaults') Teljes leírás: <a href="{{ route('admin.docs.opcache') }}">{{ __('admin-docs.pages.opcache.title', [], 'hu') }}</a>.</p>
</li>
<li>
<p><input disabled type="checkbox"> <code>SESSION_SECURE_COOKIE=true</code> (HTTPS-en kötelező, hogy a cookie ne
menjen ki sima HTTP-n) - ECS-en ezt a booker-infra <code>ecs_web.tf</code> és a
booker-commands <code>deploy.sh</code> automatikusan beállítja, ha az <code>APP_URL</code>
https-es; kézi telepítésnél neked kell. <code>SESSION_DOMAIN</code> az éles domainre.</p>
</li>
<li>
<p><input disabled type="checkbox"> <code>MAIL_ERROR_ADDRESSES</code> - a <code>config('mail.error_addresses')</code> (lásd
<code class="doc-ref" title="config/mail.php">config/mail.php</code>) címzettjei kapják a
<code>InvoiceReconciliationAlert</code>-et (lásd 7. pont) és egyéb
hiba-riasztásokat - <strong>nincs alapértelmezett érték</strong>, üresen hagyva a
riasztások csendben csak logba írnak.</p>
</li>
<li>
<p><input disabled type="checkbox"> <strong><code>SQL_CACHE_ADMIN_LOG_ENABLED=false</code></strong> (ez az <code>.env.example</code> alapértéke is) -
ez egy request-szintű DB-query/cache-mutation profiler
(az SQL/cache admin napló, <code>config/sql-cache-admin-log.php</code>), fejlesztői/debug
eszköz, nem éles forgalomra való (per-request overhead). Csak akkor
kapcsold be átmenetileg, ha aktívan debug-olsz vele éles környezetben.</p>
</li>
<li>
<p><input disabled type="checkbox"> Storage/log jogosultságok: a <code>storage/</code> és <code>bootstrap/cache/</code> a
webszerver-usernek írhatónak kell lennie.</p>
</li>
<li>
<p><input disabled type="checkbox"> Hibakövetés: a hibabejelentő már be van kötve
(<code>ErrorReportingServiceProvider</code>; saját táblák: <code>reported_errors</code>,
<code>logged_events</code>). Az új és visszatérő (újranyílt) hibákról a (alapból 10 percenkénti, <code>ERROR_REPORTER_SUMMARY_INTERVAL_MINUTES</code>)
<code>error-reporter:send-summary</code> küld levelet a <code>MAIL_ERROR_ADDRESSES</code> címzetteknek - alapból
fut (az <code>ERROR_REPORTER_COMMANDS_ENABLED=false</code> kapcsolja ki), a címzettek nélkül nem küld semmit. Érdemes rákötni egy riasztási csatornát
(Slack/email), hogy egy tartósan hibázó integráció (DynamoDB-írás,
webhook) ne maradjon észrevétlen.</p>
</li>
<li>
<p><input disabled type="checkbox"> <strong>Claude auto-fix pipeline (opcionális).</strong> Az <code>errors:dispatch-to-github</code>
scheduler-parancs (lásd <code class="doc-ref" title="app/Services/ErrorDispatchService.php">App\Services\ErrorDispatchService</code>,
5 percenként fut) minden OPEN <code>reported_errors</code> sorhoz (legfeljebb 3-at körönként, naponta legfeljebb
<code>GITHUB_DISPATCH_DAILY_LIMIT</code>=10-et; a tartósan sikertelen, <code>GITHUB_DISPATCH_MAX_ATTEMPTS</code>=3 próbálkozás után kimarad;
az átmeneti Redis-, levélküldő-, DynamoDB-korlátozási és adatbázis-kapcsolati hibák kizárva) jelzést küld a
<code>booker-commands</code> repo Claude auto-fix workflow-jának, ami PR-t nyit
a <code>main</code>-re. Ehhez a <code>GITHUB_DISPATCH_TOKEN</code> Secrets Manager kulcsot
és a <code>booker-commands</code> repo saját GitHub Actions secretjeit
(<code>BOOKER_REPO_PAT</code>, <code>ANTHROPIC_API_KEY</code>) kell
beállítani - lásd <code class="doc-ref" title="booker-infra/README.md">booker-infra/README.md</code>
4. és 5.2 pontja. Üresen hagyva a parancs csendben no-op, semmi más
funkciót nem érint.</p>
</li>
<li>
<p><input disabled type="checkbox"> <strong>Két külön Anthropic kulcs.</strong> @include('admin.docs.partials.anthropic-separate-keys') Lásd <a href="{{ route('admin.docs.ai-integrations') }}">{{ __('admin-docs.pages.ai-integrations.title', [], 'hu') }}</a> A) pontja.</p>
</li>
<li>
<p><input disabled type="checkbox"> <strong>A kérés országa (X-Country-Code).</strong> A jogi régió, a pénznem és a
nagykorúsági szabály a fejlécből jön, de az app csak akkor fogadja el,
ha <code>TRUST_COUNTRY_HEADER=true</code> (config/legal-compliance.php) - ezt
élesben CSAK bekapcsolt Cloudflare mellett szabad (booker-infra
<code>enable_cloudflare</code>: ilyenkor az ALB is csak a Cloudflare IP-iről
érhető el, a kliens nem küldhet saját fejlécet). Cloudflare nélkül
mindenki a <code>LEGAL_DEFAULT_COUNTRY_CODE</code> (alapból HU) országba esik.</p>
</li>
<li>
<p><input checked disabled type="checkbox"> Biztonsági fejlécek (frame-ancestors, nosniff, Referrer-Policy,
Permissions-Policy, élesben HTTPS-en HSTS) - App\Http\Middleware\SetSecurityHeaders.</p>
</li>
</ul>
<h2>2. Adatbázis - MySQL / Aurora Serverless v2</h2>
<p>AWS-oldali lépésről lépésre: <code class="doc-ref" title="booker-infra/AWS.md">booker-infra/AWS.md</code> 3. pont.</p>
<p>Teljes részletek: <a href="{{ route('admin.docs.aurora') }}#s3">{{ __('admin-docs.pages.aurora.title', [], 'hu') }}</a> 3. pont. Röviden:</p>
<ul>
<li><input disabled type="checkbox"> <code>DB_HOST</code> = Aurora <strong>writer endpoint</strong>, <code>DB_READ_HOST</code> = <strong>reader
endpoint</strong> (ha nincs replica node, hagyd ugyanarra, amíg nincs).</li>
<li><input checked disabled type="checkbox"> <code>MYSQL_ATTR_SSL_CA=/etc/ssl/certs/aws-db-ca-bundle.pem</code> - a bundle-t
(rendszer CA-k + RDS CA) a Dockerfile építi be, az infra minden task
env-jében beállítja (az RDS Proxy <code>require_tls = true</code>, TLS nélkül
elutasítaná a kapcsolatot).</li>
<li><input disabled type="checkbox"> Jelszó helyett Secrets Manager (vagy ekvivalens), ne raw <code>.env</code>.</li>
<li><input disabled type="checkbox"> <strong>RDS Proxy</strong> erősen ajánlott (connection pooling + failover-tűrés).</li>
<li><input disabled type="checkbox"> ACU tartomány beállítása (min. 1-2 a folyamatos chat-forgalom miatt,
figyelj a "scale to zero" cold-starttal járó késésre).</li>
<li><input disabled type="checkbox"> Queue worker-eket <code>--max-time</code>/<code>--max-jobs</code>-szal rendszeresen
újraindítani (failover alatt ne ragadjanak be egy halott
kapcsolatra).</li>
<li><input disabled type="checkbox"> Migrációs deploy-lépés ténylegesen a writer endpointot érje el.</li>
<li><input disabled type="checkbox"> CloudWatch: <code>ACUUtilization</code>, <code>DatabaseConnections</code>, <code>ReplicaLag</code>,
<code>ServerlessDatabaseCapacity</code>.</li>
<li><input disabled type="checkbox"> Cross-process read-after-write: a <code>sticky</code> csak egy request/kapcsolat
élettartamán belül garantál - queue jobokban, ha egy MÁSIK folyamat
írását olvasnád vissza azonnal, explicit write-connection kényszer
kellhet (lásd <a href="{{ route('admin.docs.aurora') }}#s4">{{ __('admin-docs.pages.aurora.title', [], 'hu') }}</a> 4. pont).</li>
</ul>
<h2>3. Redis (cache/session/queue/pub-sub)</h2>
<p>AWS-oldali lépésről lépésre: <code class="doc-ref" title="booker-infra/AWS.md">booker-infra/AWS.md</code> 4. pont (ElastiCache), 7. pont (SQS), 10. pont (scheduler ECS task).</p>
<ul>
<li><input disabled type="checkbox"> Valós, managed Redis (pl. ElastiCache) - <code>REDIS_HOST</code>/<code>PORT</code>/<code>PASSWORD</code>.
Élesben három csoport (booker-infra <code>redis_split</code>): <code>REDIS_HOST</code> (session, számlálók,
zárak), <code>REDIS_CACHE_HOST</code> (cache, throttle), <code>REDIS_PUBSUB_HOST</code> (pub/sub,
presence, booker-node) - a booker-commands <code>deploy.sh</code> a csoportok neve alapján
oldja fel őket, lásd <a href="{{ route('admin.docs.databases') }}">{{ __('admin-docs.pages.databases.title', [], 'hu') }}</a> 5.1.
Tartós nagy terhelésnél nem burstable node-típus ajánlott (<code>redis_*_node_type</code>).</li>
<li><input checked disabled type="checkbox"> Redis-időkorlátok (<code>REDIS_TIMEOUT</code>, <code>REDIS_READ_TIMEOUT</code> 2 mp,
<code>REDIS_MAX_RETRIES</code> 1) - egy Redis-akadás nem fogja le percekre a php-fpm workereket.</li>
<li><input checked disabled type="checkbox"> <code>REDIS_PERSISTENT=true</code> (az infra beállítja) - a php-fpm worker a
kérések között megtartja a TLS-es kapcsolatot. A kapcsolatonkénti
<code>persistent_id</code> (config/database.php) választja szét a pool-okat.</li>
<li><input checked disabled type="checkbox"> <code>QUEUE_CONNECTION=sqs</code> - a booker-infra (<code>queue_connection</code>) és a
production workflow alapértéke; mind az öt sor külön SQS-sor, lásd
<a href="{{ route('admin.docs.queue') }}">{{ __('admin-docs.pages.queue.title', [], 'hu') }}</a>. Visszaállás Redisre: <code>queue_connection = "redis"</code> és a
<code>QUEUE_CONNECTION</code> repository variable.</li>
<li><input checked disabled type="checkbox"> <strong>Queue worker konténerek</strong>: @include('admin.docs.partials.queue-groups')</li>
<li><input checked disabled type="checkbox"> <strong>A <code>base-saas-queue-worker</code> service a sorok hosszára skálázódik</strong>
(SQS mellett): az összes sor látható üzenetei osztva a futó taskokkal
(<code>queue_backlog_per_task_target</code>, alapból 100; <code>queue_worker_max_count</code>, alapból 10).
Redis-queue mellett nincs ilyen metrika, ott a <code>queue_worker_desired_count</code> fix.</li>
<li><input disabled type="checkbox"> <strong>Laravel scheduler belépési pontja kötelező</strong>: ECS-en a scheduler
task <code>php artisan schedule:work</code>-öt futtat (percenként, falióra szerint
indít egy <code>schedule:run</code>-t; egy saját <code>while ...; sleep 60</code> ciklus
csúszna, és időnként kihagyna egy percet), máshol
<code>* * * * * php artisan schedule:run</code> - enélkül <strong>egyik alábbi ütemezett parancs sem fut le</strong> (a
mérvadó, aktuális lista a <code class="doc-ref" title="routes/console.php">routes/console.php</code>):
- <code>audit-logs:flush-s3</code> (5 percenként - enélkül az audit log SOSEM
kerül ki S3-ra, csak Redisben pufferelődik)
- <code>push:dispatch-pending</code> (5 másodpercenként, csak beállított
<code>APP_REGION</code> mellett - a másik régióból érkező push-kéréseket állítja sorba,
lásd <a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a> 3.5)
- <code>errors:dispatch-to-github</code>
(5 percenként - opcionális, lásd 1. pont "Claude auto-fix
pipeline", <code>GITHUB_DISPATCH_TOKEN</code> nélkül no-op)
- <code>sql-cache-admin-log:prune-logs</code>, <code>dynamodb-admin-log:prune-logs</code>,
<code>audit-logs:prune-s3</code> (365 napnál régebbi napi partíciók), <code>model:prune</code> (a <code>ReportedError</code>/<code>LoggedEvent</code> 90 napja lezárt hibasorait - <code>ERROR_REPORTER_PRUNE_AFTER_DAYS</code> -, a lejárt <code>RefreshToken</code>
családokat törli), <code>queue:prune-failed --hours=720</code> (30 napnál régebbi sikertelen jobok),
<code>locations:prune-stale</code> (30 napja nem frissült helyadat) (naponta)
- <code>auth:clear-resets</code> (óránként - a lejárt jelszó-visszaállító tokenek)
- <code>invoices:reconcile</code> (naponta - lásd 7. pont)
- <code>suspensions:cancel-subscriptions</code> (naponta - a hosszan felfüggesztett userek előfizetését mondja le visszatérítés nélkül, lásd Felhasználó bejelentések / Felfüggesztés és előfizetés)
- <code>users:delete-unverified</code> (naponta - a 3 napnál régebben regisztrált, soha nem aktivált fiókokat törli, lásd <a href="{{ route('admin.docs.auth') }}">{{ __('admin-docs.pages.auth.title', [], 'hu') }}</a> 2. pont)
- <code>expirations:check</code> (naponta 07:00 - admin Lejáratok oldal, 14/7
nappal lejárat előtt emlékeztet a <code>MAIL_ERROR_ADDRESSES</code>-re)
- <code>ops:daily-digest</code> (08:00), <code>ai-usage:check-budget</code> (08:05),
<code>stats:collect-daily</code> (08:15)
- <code>invoices:daily-summary</code> (08:30), <code>invoices:weekly-summary</code> (hétfő
08:45), <code>invoices:monthly-summary</code> (hónap 1., 09:00) - a
könyvelőnek, <code>ACCOUNTANT_ADDRESSES</code> nélkül nem mennek ki. Az időpontok és a lezárt időszak
(tegnap / előző ISO hét / előző hónap) <strong>budapesti idő</strong> szerint értendők
(<code>config/invoicing.php</code> <code>timezone</code>), a számlák <code>issued_at</code> (UTC) időbélyegére átszámítva</li>
<li><input disabled type="checkbox"> Ha több app-szerver fut a scheduler-rel, a fenti parancsok mindegyike
<code>withoutOverlapping()-&gt;onOneServer()</code> - ehhez a cache-nek (<code>CACHE_STORE</code>)
egy megosztott, minden szerver által elért store-nak kell lennie
(Redis erre jó, <code>database</code> is megteszi, csak ne <code>file</code>/<code>array</code>).</li>
</ul>
<h2>4. DynamoDB</h2>
<p>AWS-oldali lépésről lépésre (IAM policy, táblák): <code class="doc-ref" title="booker-infra/AWS.md">booker-infra/AWS.md</code> 5. pont.</p>
<p>Teljes IAM-jogosultsági lista: <a href="{{ route('admin.docs.chat') }}#s4">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a> 4. pont,
<a href="{{ route('admin.docs.payment') }}#s3">{{ __('admin-docs.pages.payment.title', [], 'hu') }}</a> 3. pont.</p>
<ul>
<li><input disabled type="checkbox"> <code>DYNAMODB_CONNECTION=aws</code> (a lokál <code>local</code> helyett).</li>
<li><input checked disabled type="checkbox"> <code>LEGAL_COMPLIANCE_ACCEPTANCE_DRIVER=dynamodb</code> - a user jogi
elfogadásai a DynamoDB <code>legal_acceptances</code> táblájába kerülnek (írás és
olvasás: előzmény-oldal, adatexport); az infra és a booker-commands
minden task env-jében be van állítva. Lásd <a href="{{ route('admin.docs.databases') }}#s7">{{ __('admin-docs.pages.databases.title', [], 'hu') }}</a> 7. pont.</li>
<li><input disabled type="checkbox"> Élesben is hozd létre a 8 táblát: <code>php artisan dynamodb:create-tables</code>
(mind a 9 létrehozó parancsot lefuttatja, idempotens; a
<code>DYNAMODB_TABLE_PREFIX</code> éles környezetben üres). Külön-külön is
futtathatók (idempotens, ha már létezik, csak jelez és kilép):
<code>dynamodb:create-messages-table</code>, <code>create-matches-table</code>,
<code>create-payments-table</code>, <code>create-audit-logs-table</code>,
<code>create-fcm-tokens-table</code>, <code>create-legal-acceptances-table</code>,
<code>create-notifications-table</code>, <code>create-likes-table</code>, <code>create-external-api-logs-table</code>
(a Stripe/Billingo admin napló, TTL-lel: <code>EXTERNAL_API_LOG_RETENTION_DAYS</code>,
alapból 7 nap; a booker-infra IAM policy-ban erre a táblára és a
<code>day_bucket-index</code> indexére is kell <code>PutItem</code>/<code>BatchWriteItem</code>/<code>Query</code>/<code>Scan</code>/
<code>DeleteItem</code>). Valódi AWS-en ezek az új táblákon
törlésvédelmet és Point-in-Time Recovery-t is bekapcsolnak; a már
meglévő táblákon ezt a <code>dynamodb:protect-tables</code> pótolja.</li>
<li><input disabled type="checkbox"> IAM jogosultságok: <code>CreateTable</code>, <code>UpdateTable</code>, <code>PutItem</code>, <code>GetItem</code>,
<code>Query</code>, <code>UpdateItem</code>, <code>DeleteItem</code>, <code>BatchGetItem</code>, <code>BatchWriteItem</code>,
<code>DescribeTable</code>, <code>UpdateTimeToLive</code>, <code>UpdateContinuousBackups</code> (az
utolsó négy, táblakezelő jog elég a táblákat létrehozó/védő
identitásnak, lásd <code>dynamodb:create-tables</code>, <code>dynamodb:protect-tables</code>);
ha a booker-node a Streamet is olvassa (<code>messages</code> tábla), plusz
<code>DescribeStream</code>/<code>GetRecords</code>/<code>GetShardIterator</code>.</li>
<li><input disabled type="checkbox"> Minden tábla <code>PAY_PER_REQUEST</code> billing módban van - nagyon magas,
kiszámítható forgalomnál érdemes lehet provisioned capacity +
auto-scaling-re váltani, de csak valós forgalmi adatok alapján.</li>
</ul>
<h2>5. S3 / fájltárolás</h2>
<p>AWS-oldali lépésről lépésre (bucketek, IAM): <code class="doc-ref" title="booker-infra/AWS.md">booker-infra/AWS.md</code> 6. pont.</p>
<ul>
<li><input disabled type="checkbox"> <code>AWS_BUCKET</code> (általános), <code>AWS_AUDIT_BUCKET</code> (audit log archívum, ha
üres az <code>AWS_BUCKET</code>-et használja), <code>AWS_INVOICES_BUCKET</code> (számla PDF
archívum, ugyanígy) - lásd <a href="{{ route('admin.docs.invoicing') }}#s11">{{ __('admin-docs.pages.invoicing.title', [], 'hu') }}</a> 11. pont.</li>
<li><input disabled type="checkbox"> <code>AWS_EXPORTS_BUCKET</code> (GDPR adatexport fájlok, <code>s3_exports</code> disk; üresen az <code>AWS_BUCKET</code>, <code>account-exports/</code> prefix alatt - ezen a bucketen a booker-infra S3 lifecycle szabálya a letöltési határidő +7 nap után lejáratja az objektumokat). Opcionális: <code>ACCOUNT_EXPORT_RETENTION_DAYS</code> (7; ha módosítod, a booker-infra <code>account_export_retention_days</code> értékét is), <code>ACCOUNT_EXPORT_JOB_TIMEOUT</code> (120, kisebb kell legyen a queue visibility timeoutnál), <code>ACCOUNT_EXPORT_JOB_TRIES</code>, <code>ACCOUNT_EXPORT_MESSAGE_PAGE_SIZE</code>, <code>ACCOUNT_EXPORT_STALE_AFTER_MINUTES</code> (lásd a Fióktörlés oldal 1.2 szakaszát).</li>
<li><input disabled type="checkbox"> <code>AUDIT_S3_RETENTION_DAYS</code> - üresen (vagy 0-n) hagyva 365 nap
(<code>config/audit.php</code>): az <code>audit-logs:prune-s3</code> az egy évnél régebbi napi partíciókat törli.
Ugyanígy működik a booker-infra <code>audit_s3_retention_days</code> mostani alapértékével (0); ott is érdemes
365-re átírni, hogy a változó értéke ne legyen félrevezető.</li>
<li><input disabled type="checkbox"> Mindkét archívum-disk (<code>s3_audits</code>, <code>s3_invoices</code>) <strong>privát</strong>, nem
publikus - ne kapcsold be véletlenül a <code>visibility =&gt; public</code>-ot,
mert személyes adatot (audit napló, számla PDF) tartalmaznak.</li>
<li><input disabled type="checkbox"> Lásd a 0. pont AWS-kulcs figyelmeztetését.</li>
</ul>
<h3>Statikus asset-ek (Vite build, public/images) - local vs S3</h3>
<p>Teljes leírás (mechanizmus, lokális kipróbálás, gyakori hibák):
<a href="{{ route('admin.docs.assets') }}">{{ __('admin-docs.pages.assets.title', [], 'hu') }}</a>. Röviden:</p>
<p>Alapértelmezetten (<code>ASSET_DRIVER=local</code>) a statikus asset-eket (fordított
JS/CSS a <code>public/build</code>-ből, képek a <code>public/images</code>-ből) a webszerver
szolgálja ki közvetlenül a <code>public/</code>-ból - ezen nem kell változtatni, ha nincs
rá ok (pl. nincs elég sávszélesség/cache az app-szerveren, vagy már van egy
S3+CloudFront a projektben és egyszerűbb azon kiszolgálni). Ha mégis S3-ra
(vagy elé rakott CDN-re) kerülnek:</p>
<ul>
<li><input disabled type="checkbox"> <code>ASSET_DRIVER=s3</code> - ez állítja át a <code>config('app.asset_url')</code>-t (lásd
<code class="doc-ref" title="config/app.php">config/app.php</code>), amit MINDEN <code>asset()</code> helper
hívás és <code>&#64;vite</code>/<code>Vite::asset()</code> direktíva URL-generáláshoz használ.</li>
<li><input disabled type="checkbox"> <code>ASSET_URL</code> az asset-ek elé rakott CDN domainre (pl. CloudFront) - ha
üresen hagyod, az <code>AWS_PUBLIC_CDN_URL</code>-re (a booker-infra <code>public</code> CloudFrontja, lásd lent), végül az <code>AWS_URL</code>-re esik vissza.</li>
<li><input disabled type="checkbox"> <code>AWS_ASSETS_BUCKET</code> (opcionális, külön bucket az assetekhez - ha üres,
az <code>AWS_BUCKET</code>-et használja, ugyanaz a minta, mint fent az audit/
számla archívumoknál).</li>
<li><input disabled type="checkbox"> Deploy pipeline-ban <code>npm run build</code> UTÁN, <code>php artisan config:cache</code>
ELŐTT futtasd le a <strong><code>php artisan assets:sync-s3</code></strong> parancsot
(<code class="doc-ref" title="app/Console/Commands/SyncAssetsToS3Command.php">App\Console\Commands\SyncAssetsToS3Command</code>)
- ez tölti fel ténylegesen a <code>public/build</code> és <code>public/images</code>
tartalmát az <code>s3_assets</code> diszkre (nem automatikus, a driver
átállítása önmagában nem másol semmit). Enélkül a generált URL-ek nem
létező objektumokra mutatnak.</li>
<li><input disabled type="checkbox"> Az <code>s3_assets</code> disk <strong>publikus</strong> (<code>visibility =&gt; public</code>) - ez
szándékos és helyes, ellentétben a fenti két archívum-diszkkel,
hiszen ezeket a böngészőnek kell tudnia betölteni. Kivétel: <code>AWS_PUBLIC_CDN_URL</code> mellett
ACL nélkül (<code>private</code>) tölt fel, és a CDN olvas (lásd lent).</li>
</ul>
<h3>Nyilvános fájlok CDN-je (jogi dokumentumok, asset-ek)</h3>
<p>A booker-infra general bucketje privát (Block Public Access mind a négy kapcsolóval). A publikált
jogi dokumentumokat (<code>legal-documents/</code>) és az S3-as asset-eket (<code>build/</code>, <code>images/</code>)
ezért a <code>public</code> CloudFront disztribúció szolgálja ki Origin Access Controllal
(<code class="doc-ref" title="booker-infra/cloudfront.tf">cloudfront.tf</code>, <code>enable_public_cdn</code>, alapból be).</p>
<ul>
<li><input disabled type="checkbox"> <code>AWS_PUBLIC_CDN_URL</code> = a booker-infra <code>public_cdn_url</code> outputja (GitHub repository variable, a deploy a web taskba teszi). <strong>Nélküle élesben a jogi dokumentumok publikálása AccessDenied hibával elszáll</strong>: a publikálás ekkor publikus objektum-ACL-lel töltene fel, amit a general bucket Block Public Access-e elutasít.</li>
<li><input disabled type="checkbox"> Vele a <code>LegalDocumentPublisher</code> ACL nélkül tölt fel, és a dokumentumok URL-je a CDN címe. Az URL a publikáláskor kerül az adatbázisba: a CDN bekapcsolása előtt publikált dokumentumok a régi (közvetlen S3) URL-en maradnak.</li>
<li><input disabled type="checkbox"> Cache: az AWS managed "CachingOptimized" policy (alapból 1 nap). A fájlnevek nem íródnak felül (típus, ország és verzió a névben; a CSS és a Vite build tartalom-hashes), ezért CDN-érvénytelenítés nem kell.</li>
<li><input disabled type="checkbox"> Másodlagos régióban (<code>create_s3_buckets = false</code>) nem jön létre CDN: a <code>shared_public_cdn_url</code>-be az elsődleges stack <code>public_cdn_url</code>-je kerül.</li>
</ul>
<h3>Profilkép-avatarok (<code>s3_avatars</code>)</h3>
<p>A <code>s3_assets</code>-hez hasonlóan ez a disk is <strong>publikus</strong> (<code>visibility =&gt; public</code>, lásd <code class="doc-ref" title="config/filesystems.php">config/filesystems.php</code>) - a
feltöltött profilfotókat (<code>App\Services\AvatarService</code>) a böngészőnek közvetlenül
kell tudnia betölteni, hitelesítés nélkül.</p>
<ul>
<li><input disabled type="checkbox"> <code>AWS_AVATARS_BUCKET</code> (opcionális, üresen az
<code>AWS_BUCKET</code>-et használják, ugyanaz a minta, mint fent).</li>
<li><input disabled type="checkbox"> <strong>KRITIKUS, könnyen elnézhető beállítás</strong>: @include('admin.docs.partials.s3-public-acl') Ezt a <code>booker-infra</code>-ban provisioned bucket(ek)nél kell ellenőrizni/beállítani.</li>
<li><input disabled type="checkbox"> Miután a fentiek be vannak állítva, ellenőrizd <strong>minden</strong> S3-diszket
(nem csak ezt a kettőt) a beépített diagnosztikai paranccsal:
<code>php artisan storage:test-uploads</code> (<code class="doc-ref" title="app/Console/Commands/TestFileUploadsCommand.php">App\Console\Commands\TestFileUploadsCommand</code>)
- ez a publikus diszkeknél HTTP-n keresztül is leellenőrzi a tényleges
elérhetőséget, nem csak azt, hogy az API-hívás lefutott.</li>
</ul>
<h2>6. Fizetés (Stripe + Laravel Cashier)</h2>
<p>Teljes lista: <a href="{{ route('admin.docs.payment') }}#s3">{{ __('admin-docs.pages.payment.title', [], 'hu') }}</a> 3. pont. Röviden:</p>
<ul>
<li><input disabled type="checkbox"> Valós Stripe <strong>live mode</strong> kulcsok (<code>STRIPE_KEY</code>/<code>STRIPE_SECRET</code>).</li>
<li><input disabled type="checkbox"> Webhook endpoint regisztrálása (<code>https://&lt;domain&gt;/stripe/webhook</code>,
<code>php artisan cashier:webhook</code> vagy Dashboardon kézzel) →
<code>STRIPE_WEBHOOK_SECRET</code>.</li>
<li><input disabled type="checkbox"> Valós, élő módú recurring Price ID-k a 3 csomaghoz
(<code>STRIPE_PRICE_STANDARD</code>/<code>PREMIUM</code>/<code>PLATINUM</code>). Egy későbbi árcserénél a régi price ID a
<code>STRIPE_PRICE_*_LEGACY</code> listára kerüljön (lásd <a href="{{ route('admin.docs.payment') }}">{{ __('admin-docs.pages.payment.title', [], 'hu') }}</a>).</li>
<li><input disabled type="checkbox"> <code>CASHIER_CURRENCY</code>/<code>CASHIER_CURRENCY_LOCALE</code> ellenőrzése (jelenleg
<code>huf</code>/<code>hu</code>).</li>
<li><input disabled type="checkbox"> <strong>Stripe Customer Portal bekapcsolása</strong>: @include('admin.docs.partials.stripe-customer-portal')</li>
</ul>
<h2>7. Számlázás (Billingo) + egyeztetés</h2>
<p>Teljes lista: <a href="{{ route('admin.docs.invoicing') }}#s10">{{ __('admin-docs.pages.invoicing.title', [], 'hu') }}</a> 10. pont. Röviden:</p>
<ul>
<li><input disabled type="checkbox"> Valós <code>BILLINGO_API_KEY</code>/<code>BILLINGO_BLOCK_ID</code>/<code>BILLINGO_BANK_ACCOUNT_ID</code>.</li>
<li><input disabled type="checkbox"> <code>CreateInvoiceJob</code>/<code>CancelInvoiceJob</code> végigfuttatása valós
<code>queue:work</code> worker-rel (nem csak szinkron <code>-&gt;handle()</code>-lel, ahogy a
tesztek teszik).</li>
<li><input disabled type="checkbox"> Egyszer végigfuttatni a teljes láncot (kiállítás → PDF-archiválás →
kiküldés → sztornó) valódi vagy Billingo teszt API kulccsal, mielőtt
élesben minden fizetés valódi számlát generál.</li>
<li><input disabled type="checkbox"> NAV Online Számla adatszolgáltatás - a Billingo automatikusan intézi,
de érdemes megerősíteni a Billingo fiók beállításaiban.</li>
<li><input disabled type="checkbox"> Az <code>invoices:reconcile</code> napi ütemezett parancs (lásd 3. pont) csak
akkor riaszt hasznosan, ha <code>MAIL_ERROR_ADDRESSES</code> be van állítva
(lásd 1. pont) - enélkül a talált eltérések csak logba/konzolra
írodnak, senki nem kap emailt. Az élő nézete a <code>/admin/reconciliation</code>
- lásd a 0. pont admin-jogosultsági blokkolóját, mielőtt ezt bárkinek
elérhetővé teszed.</li>
<li><input disabled type="checkbox"> Kézi admin visszatérítés (<code>/admin/refunds</code>) - ugyanaz az
admin-jogosultsági blokkoló vonatkozik rá, lásd 0. pont.</li>
</ul>
<h2>8. Chat / real-time réteg (booker-node)</h2>
<p>Teljes lista: <a href="{{ route('admin.docs.chat') }}#s4">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a> 4. pont. Röviden:</p>
<ul>
<li><input disabled type="checkbox"> A <code>booker-node</code> (testvér-repó, real-time websocket + presence
szolgáltatás) <strong>külön deploy</strong> - a Laravel oldal csak a hook
pontokat (Redis pub/sub, DynamoDB Streams, belső HTTP végpont)
biztosítja, magát a websocket szervert nem.</li>
<li><input disabled type="checkbox"> A <code>redis.pubsub</code> kapcsolat (<code>REDIS_PUBSUB_HOST</code>) ugyanarra a Redisre
mutasson, amit a booker-node is használ (élesben a realtime csoport - mindkét
deploy-script így oldja fel).</li>
<li><input disabled type="checkbox"> <code>CHAT_REALTIME_TOKEN_SECRET</code> (Laravel) == <code>WS_AUTH_SECRET</code>
(booker-node) - enélkül a <code>/chat/realtime-token</code> 503-at ad, nincs
online-státusz/real-time chat.</li>
<li><input disabled type="checkbox"> <code>CHAT_INTERNAL_SECRET</code> (Laravel) == <code>LARAVEL_INTERNAL_SECRET</code>
(booker-node) - enélkül a booker-node hibajelentése (<code>/api/internal/errors/report</code>)
elutasított. A <code>/api/internal/*</code> végpontot hálózati szinten is csak a
booker-node-ból érhetővé tedd (ne legyen internetről hívható).</li>
<li><input disabled type="checkbox"> Deploy-sorrend a push-döntés átállásánál: <strong>előbb a base-saas</strong>, utána a
booker-node. Az új Laravel a régi (pattern-feliratkozásos) node mellett nem küld
push-t (a PUBLISH-t a régi node mindig megkapja), azt a régi node a meglévő belső
végponttal intézi; az új node után a Laravel dönt. A két átmeneti
<code>/api/internal/*/push-fallback</code> végpont ezután törölhető.</li>
<li><input disabled type="checkbox"> booker-node méretezés: <code>NODE_CPU</code>/<code>NODE_MEMORY</code>/<code>NODE_WS_MAX_CONNECTIONS</code>
repository variable (booker-node repó), autoscaling CPU-ra és a nyitott websocketek
taskonkénti átlagára (booker-infra <code>booker_node_max_count</code>,
<code>booker_node_connections_per_task_target</code>).</li>
<li><input disabled type="checkbox"> Éles domainen a booker-node websocketjét (<code>/ws</code>) a Laravel-lel
<strong>azonos origin alá</strong> reverse-proxyold (nginx <code>location /ws {...}</code>
+ <code>wss://</code>) - elkerüli a mixed-content problémát HTTPS oldalon.</li>
<li><input disabled type="checkbox"> Push (Firebase/FCM): hozz létre Firebase projektet,
<code>FIREBASE_CREDENTIALS</code> (service-account JSON, <strong>ne kerüljön
verziókezelésbe</strong>) + böngésző oldali <code>VITE_FIREBASE_*</code> +
<code>VITE_FIREBASE_VAPID_KEY</code>. A titkot a web, a stripe-webhook <strong>és a
queue-worker</strong> is megkapja (a push-jobok az <code>external</code> queue-n futnak).</li>
</ul>
<h2>9. Social login (Google / Facebook)</h2>
<ul>
<li><input disabled type="checkbox"> <code>GOOGLE_CLIENT_ID</code>/<code>GOOGLE_CLIENT_SECRET</code>, <code>FACEBOOK_CLIENT_ID</code>/
<code>FACEBOOK_CLIENT_SECRET</code> valós, éles OAuth app hitelesítő adatokra.</li>
<li><input disabled type="checkbox"> A <code>GOOGLE_REDIRECT_URI</code>/<code>FACEBOOK_REDIRECT_URI</code> (<code>/login/{provider}/callback</code>)
pontos éles URL-jét <strong>regisztrálni kell</strong> a Google Cloud Console /
Meta for Developers OAuth app beállításaiban - staging és production
külön domaint használ, mindkettőt külön fel kell venni.</li>
<li><input disabled type="checkbox"> Ha egy provider <code>client_id</code>-ja üres marad, a hozzá tartozó
gomb/végpont csendben ki van kapcsolva (nem hiba) - szándékos, hogy
csak a ténylegesen beállított providerek jelenjenek meg.</li>
</ul>
<h2>10. Multi-region (csak ha az app tényleg több adatközpontban fut)</h2>
<p>Ha egyetlen adatközpontban élesítesz, ez a szakasz <strong>teljesen kihagyható</strong>
(<code>APP_REGION</code> üresen marad, minden region-guard logika no-op). Ha viszont
tényleg több (pl. EU + US) adatközpont van (a teljes lista, a még hiányzó kódrészekkel együtt: <a href="{{ route('admin.docs.expansion-region') }}">{{ __('admin-docs.pages.expansion-region.title', [], 'hu') }}</a>):</p>
<ul>
<li><input disabled type="checkbox"> Minden deploymentnek a SAJÁT <code>APP_REGION</code>-je (<code>EU</code> vagy <code>US</code>,
<code class="doc-ref" title="config/region-guard.php">config/region-guard.php</code>).</li>
<li><input disabled type="checkbox"> <code>REGION_SWITCH_COOLDOWN_MINUTES</code> (alapértelmezett 180) - ennyi ideig
van a user "kizárva" az új régióból egy régióváltás után
(<code>EnsureRegionSwitchCooldown</code> middleware, "impossible travel" védelem).</li>
<li><input disabled type="checkbox"> Mindkét deploymentnek ismernie kell a MÁSIK régió Redis-elérését is
(<code>REDIS_EU_*</code> a US deploymentnek, <code>REDIS_US_*</code> az EU deploymentnek) -
lásd <a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a> 1.4 pont, ez nélkül a cross-region
chat-badge/pub-sub esemény nem jut el a másik adatközpont real-time
rétegéhez.</li>
<li><input disabled type="checkbox"> Ugyanígy mindkét deploymentnek ismernie kell a MÁSIK régió DynamoDB
<code>messages</code> táblájának elérését is (<code>DYNAMODB_EU_KEY</code>/<code>_SECRET</code>/<code>_REGION</code>
a US deploymentnek, <code>DYNAMODB_US_KEY</code>/<code>_SECRET</code>/<code>_REGION</code> az EU
deploymentnek) - lásd <a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a> 1.5 pont. Ez a
hitelesítő adat egy, a MÁSIK régió saját <code>messages</code> táblájára
korlátozott jogú IAM userhez tartozik (nem a futó ECS task role-ja) -
a tényleges csere a két stack között (ahogy a fenti Redis
hitelesítő adatoké is) <strong>manuális, egyszeri lépés</strong>.</li>
<li><input disabled type="checkbox"> <code>queue:work</code> a <code>queue-worker</code> szolgáltatáson figyelje a
<code>cross-region-messages</code> queue-t is (az éles worker-task <code>default,cross-region-messages</code> konténere, lásd 3. pont) -
enélkül a cross-region üzenetek MÁSODIK (címzett-oldali) írása sosem
fut le, lásd <code>App\Jobs\WriteCrossRegionMessageJob</code>.</li>
<li><input disabled type="checkbox"> <code>APP_PRIMARY_REGION</code> (pl. <code>EU</code>) minden deploymentben: az ütemezett feladatok, amik a közös MySQL-t érintenek vagy e-mailt/GitHub-issue-t küldenek, csak az elsődleges régióban futnak (<code class="doc-ref" title="routes/console.php">routes/console.php</code>). Üresen minden régió mindent futtat.</li>
<li><input disabled type="checkbox"> <code>CACHE_INVALIDATION_REPLICATE_TO</code>: a TÖBBI régió cache-Redis kapcsolata (<code>region_us_cache</code> az EU deploymentben, <code>region_eu_cache</code> a US-ben), hogy egy felfüggesztés, jogi dokumentum- vagy GYIK-módosítás a másik régió cache-éből is törlődjön (<code>App\Support\CrossRegionCache</code>). A host a <code>REDIS_EU_HOST</code>/<code>REDIS_US_HOST</code> (külön cache-hoston <code>REDIS_*_CACHE_HOST</code>), a jelszó a meglévő <code>REDIS_*_PASSWORD</code>. A konténerenkénti helyi cache (~30 mp) nem üríthető távolról.</li>
<li><input disabled type="checkbox"> S3 és e-mail: <code>AWS_S3_REGION</code> és <code>AWS_SES_REGION</code> a másodlagos régióban az ELSŐDLEGES régióra állítva (a fájl-útvonalak a közös MySQL-ben vannak, ezért minden régió az elsődleges bucketjeit használja; a SES-identitás is ott van). Üresen az <code>AWS_DEFAULT_REGION</code>.</li>
<li><input disabled type="checkbox"> A másodlagos régió deployánál <code>RUN_MIGRATIONS=false</code> (booker-commands <code>deploy.sh</code>): az Aurora Global Database másodlagos clustere csak olvasható. Az elsődleges régió deployja fusson előbb.</li>
<li><input disabled type="checkbox"> Infra (booker-infra): a másodlagos stack <code>name_suffix</code>-et kap (IAM/S3 névütközés), <code>create_s3_buckets = false</code> + <code>shared_s3_buckets</code> + <code>s3_region</code> + <code>shared_avatars_cdn_url</code>/<code>shared_public_cdn_url</code>, <code>ses_region</code> + <code>create_ses_identity = false</code>, <code>manage_dns_records = false</code>, <code>app_region</code>/<code>primary_app_region</code> - lásd a booker-infra README "Második régió" szakaszát.</li>
<li><input disabled type="checkbox"> Egy jogi régió saját adatközpont nélkül: <code>config('region-guard.data_center_by_legal_region')</code> kap egy sort (pl. <code>'UK' =&gt; 'EU'</code>); a térképben nem szereplő jogi régió az elsődleges adatközpontra esik vissza.</li>
<li><input disabled type="checkbox"> MySQL: <strong>egyetlen, közös Aurora cluster</strong> (Aurora Global Database
secondary a második régióban), NEM régiónként külön cluster - a
projekt szándékosan nem shardol régiónként (lásd
<a href="{{ route('admin.docs.invoicing') }}">{{ __('admin-docs.pages.invoicing.title', [], 'hu') }}</a> 1.5 pont és
<a href="{{ route('admin.docs.databases') }}">{{ __('admin-docs.pages.databases.title', [], 'hu') }}</a> 7.1 pont). Ha ez a döntés változik,
azt itt, az <a href="{{ route('admin.docs.invoicing') }}">{{ __('admin-docs.pages.invoicing.title', [], 'hu') }}</a>-ben és a <a href="{{ route('admin.docs.databases') }}">{{ __('admin-docs.pages.databases.title', [], 'hu') }}</a>-ben is aktualizálni kell.</li>
</ul>
<h2>11. Ellenőrizendő, kevésbé dokumentált funkciók</h2>
<p>Ezekhez jelenleg nincs (vagy csak vázlatos) <code>docs/*.md</code> - élesítés előtt
érdemes külön átnézni a kódot/route-listát:</p>
<ul>
<li><strong>Moderáció</strong>: <code>UserReport</code>/<code>UserBlock</code>/<code>UserReportAppeal</code> modellek,
<code>/admin/reports</code> felület - lásd a 0. pont admin-jogosultsági blokkolóját.</li>
<li><strong>Jogi megfelelőség</strong>: <code>legal_documents</code>/<code>legal_regions</code>/<code>legal_countries</code>/
<code>legal_acceptances</code> táblák, <code>LegalComplianceServiceProvider</code> - régiónkénti
jogi dokumentum-verziózás, seedelése <code>LegalComplianceSeeder</code>-rel történik.</li>
<li><strong>QR-kód alapú meghívás</strong> (<code>QrController</code>, <code>qr.invite</code>/<code>qr.accept</code> route-ok).</li>
</ul>
<h2>12. Gyors deploy-ellenőrzőlista (sorrend)</h2>
<ol>
<li><code>.env</code> élesre állítva (0-10. pont minden checkboxa).</li>
<li><code>composer install --no-dev --optimize-autoloader &amp;&amp; npm run build</code>.
<code>ASSET_DRIVER=s3</code> esetén ezután <code>php artisan assets:sync-s3</code> is (lásd
5. pont).</li>
<li><code>php artisan migrate --force</code> - a CI deploy (booker-commands
<code>deploy/deploy.sh</code>) ezt automatikusan lefuttatja a service-ek frissítése
előtt, kézzel csak CI nélküli deploynál kell. <strong>FONTOS:</strong> ha a
migráció egy users-oszlopot módosít/cserél (pl. amikor az <code>is_admin</code>-t
<code>role</code> váltotta fel) - ez nyers <code>ALTER TABLE</code>, NEM
megy át a <code>User</code> modell Eloquent <code>saved()</code> hookján, tehát a
user-cache (<code>auth_user:{id}</code>) korábbi (a migráció ELŐTT bejelentkezett
userekhez tartozó) bejegyzései a RÉGI oszlop-attribútumokkal
maradnak érvényben - ilyenkor <code>php artisan cache:clear</code> is kell a
migráció után, különben a már bejelentkezett userek a következő
kéréskor egy hiányzó/null attribútummal hidratálódnak (lásd
<code>App\Models\User::findCached()</code> docblockja).</li>
<li><code>php artisan storage:link</code>.</li>
<li><code>php artisan config:cache &amp;&amp; php artisan route:cache &amp;&amp; php artisan view:cache</code>.</li>
<li>Minden DynamoDB tábla létrehozva élő AWS-en (<code>php artisan dynamodb:create-tables</code>, 4. pont).
Egy MÁR FUTÓ környezet újra-deployolásánál ez idempotens (a meglévő
táblát nem érinti); a már meglévő táblák törlésvédelmét/PITR-jét a
<code>php artisan dynamodb:protect-tables</code> pótolja.</li>
<li>Queue worker(ek) elindítva/felügyelve (3. pont).</li>
<li>Scheduler cron belépési pont fut (3. pont) - ellenőrizd, hogy az
<code>invoices:reconcile</code> és <code>audit-logs:flush-s3</code> ténylegesen lefut(ott).</li>
<li>Stripe webhook + Customer Portal + booker-node secretek szinkronban
(6., 8. pont).</li>
<li><code>MAIL_MAILER</code> beállítva (0. pont), a dummy egyszeri fizetés kikapcsolva.</li>
<li>Egy óvatos, korlátozott éles teszt-tranzakció (fizetés → számla →
audit log → chat üzenet) végigfuttatva, mielőtt teljes forgalmat
engedsz rá.</li>
</ol>
<h2>13. AWS költség vs. Stripe-bevétel riport (opcionális)</h2>
<p>Nem blokkoló admin-nézet (<a href="{{ route('admin.docs.admin-aws-cost') }}">{{ __('admin-docs.pages.admin-aws-cost.title', [], 'hu') }}</a>, <code>/admin/aws-cost</code>): havonta szembeállítja a teljes AWS
infra-költséget (Fargate, Aurora, DynamoDB stb.) a Stripe-on befolyt
(bruttó) bevétellel. Teljes lépéssor: <a href="{{ route('admin.docs.aws-cost-explorer-setup') }}">{{ __('admin-docs.pages.aws-cost-explorer-setup.title', [], 'hu') }}</a>.</p>
<ul>
<li><input disabled type="checkbox"> AWS Cost Explorer bekapcsolva a Billing konzolon (24 óra, mire
visszamenőleg is van adat).</li>
<li><input disabled type="checkbox"> Dedikált, csak-olvasás (<code>ce:GetCostAndUsage</code>/<code>ce:GetDimensionValues</code>)
jogosultság - lokálhoz egy külön IAM user statikus kulccsal,
élesben a meglévő <code>booker-app-task-role</code>-ra rátéve (NE ugyanaz a
kulcs, mint a DynamoDB/S3-hoz).</li>
<li><input disabled type="checkbox"> (Csak ha az AWS fiók a Base SaaS-en kívül más projektet is futtat) Cost
allocation tag aktiválva.</li>
<li><input disabled type="checkbox"> Az ECS task role (<code>booker-infra</code> <code>iam.tf</code>, <code>CostExplorerReadOnly</code>) tartalmazza a <code>ce:GetCostAndUsage</code>/<code>ce:GetDimensionValues</code> jogot, és a <code>terraform apply</code> lefutott; az éles task definitionben <code>AWS_COST_EXPLORER_ENABLED=true</code> (a kulcs üres). A kód (<code>AwsCostService</code> + <code>/admin/aws-cost</code>) megvan; a lekérdezés csak gombnyomásra fut.</li>
<li><input disabled type="checkbox"> <strong>Fontos</strong>: ez a riport lokálban nem mérvadó (a lokál Docker
Compose-os erőforrások nem AWS-billingeltek) - csak a
pre-production/production AWS fiók ellen lekérdezve van tartalma.</li>
</ul>

