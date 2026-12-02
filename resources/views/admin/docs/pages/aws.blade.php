<p>Az AWS-sel kapcsolatos <strong>minden</strong> beállítás egy helyen: lent az alkalmazás által használt AWS-szolgáltatások egyenként (mire kell, milyen env/IAM jog kell, mennyibe kerül, hol a részletes útmutató), utána az, hogy a <strong>lokális, development és production</strong> környezet az AWS infra melyik elemét használja, és hogy a development és a production infrát milyen sorrendben kell felállítani.</p>
<p>Részletes lépésenkénti útmutatók (al-oldalak): <a href="{{ route('admin.docs.aws-s3-setup') }}">{{ __('admin-docs.pages.aws-s3-setup.title', [], 'hu') }}</a>, <a href="{{ route('admin.docs.aws-sms-setup') }}">{{ __('admin-docs.pages.aws-sms-setup.title', [], 'hu') }}</a>, <a href="{{ route('admin.docs.aws-cost-explorer-setup') }}">{{ __('admin-docs.pages.aws-cost-explorer-setup.title', [], 'hu') }}</a>, <a href="{{ route('admin.docs.aws-costs') }}">{{ __('admin-docs.pages.aws-costs.title', [], 'hu') }}</a>.</p>
<p>Az éles és a development AWS-infrastruktúra (ECS, Aurora, Terraform) leírása a <a href="{{ route('admin.docs.deploy') }}">{{ __('admin-docs.pages.deploy.title', [], 'hu') }}</a> oldalakon van (<a href="{{ route('admin.docs.deploy-development') }}">{{ __('admin-docs.pages.deploy-development.title', [], 'hu') }}</a>, <a href="{{ route('admin.docs.deploy-production') }}">{{ __('admin-docs.pages.deploy-production.title', [], 'hu') }}</a>).</p>

<h2>Az alkalmazás AWS-szolgáltatásai és beállításuk</h2>
<p>Lokálisan alapból <strong>egyik sem kell</strong> (Docker-konténerek, helyi lemez, log-driverek). Az alábbi táblázat azt mutatja, mihez kell valódi AWS-hozzáférés, ha lokálisan is ki akarod próbálni.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr><th>Szolgáltatás</th><th>Mire használja az app</th><th>Lokálisan</th><th>Kell hozzá (IAM)</th><th>Útmutató</th></tr>
</thead>
<tbody>
<tr><td><strong>S3</strong></td><td>fájlok: profilkép, jogi dokumentumok, GYIK, számla-PDF, audit archívum, asset-ek</td><td>opcionális (alapból helyi lemez)</td><td><code>s3:PutObject</code>, <code>GetObject</code>, <code>DeleteObject</code>, <code>ListBucket</code> (+<code>PutObjectAcl</code> az avatar bucketre)</td><td><a href="#aws-s3">lent</a>, <a href="{{ route('admin.docs.aws-s3-setup') }}">S3 útmutató</a></td></tr>
<tr><td><strong>DynamoDB</strong></td><td>chat, matchek, fizetési napló, audit, értesítések, jogi elfogadások, FCM tokenek, külső API napló</td><td>DynamoDB Local konténer (nem AWS)</td><td><code>dynamodb:PutItem/GetItem/UpdateItem/DeleteItem/Query/Scan/BatchWriteItem/BatchGetItem/DescribeTable</code></td><td><a href="#aws-dynamodb">lent</a></td></tr>
<tr><td><strong>SNS (SMS)</strong></td><td>belépési kód SMS-ben (telefonos belépés/regisztráció)</td><td>opcionális (alapból log driver)</td><td><code>sns:Publish</code></td><td><a href="#aws-sns">lent</a>, <a href="{{ route('admin.docs.aws-sms-setup') }}">SMS útmutató</a></td></tr>
<tr><td><strong>SES</strong></td><td>e-mailek (regisztráció-megerősítés, jelszó-visszaállítás, értesítések)</td><td>nem (log mailer)</td><td><code>ses:SendEmail</code>, <code>ses:SendRawEmail</code></td><td><a href="#aws-ses">lent</a></td></tr>
<tr><td><strong>SQS</strong></td><td>a queue backendje élesben (mind az öt sor; lokálban Redis)</td><td>nem</td><td><code>sqs:SendMessage/ReceiveMessage/DeleteMessage/ChangeMessageVisibility/GetQueueAttributes/GetQueueUrl</code></td><td><a href="#aws-sqs">lent</a></td></tr>
<tr><td><strong>CloudWatch + ECS</strong> (olvasás)</td><td>admin AWS monitorozás oldal</td><td>nem (kikapcsolva)</td><td><code>cloudwatch:GetMetricData</code>, <code>ecs:DescribeServices</code></td><td><a href="#aws-monitoring">lent</a></td></tr>
<tr><td><strong>Cost Explorer</strong></td><td>havi AWS-költség vs. Stripe-bevétel (admin: <a href="{{ route('admin.docs.admin-aws-cost') }}">AWS költség</a>)</td><td>opcionális</td><td><code>ce:GetCostAndUsage</code>, <code>ce:GetDimensionValues</code></td><td><a href="#aws-cost">lent</a>, <a href="{{ route('admin.docs.aws-cost-explorer-setup') }}">Cost Explorer útmutató</a></td></tr>
<tr><td><strong>ElastiCache, Aurora/RDS</strong></td><td>Redis (session, cache, pub/sub - élesben három csoport), MySQL, PostGIS</td><td>Docker-konténerek (nem AWS)</td><td>infra-szinten (Terraform)</td><td><a href="#aws-redis">lent</a></td></tr>
<tr><td><strong>Secrets Manager, ECS/ECR, CloudFront</strong></td><td>titkok, futtatás és deploy, CDN</td><td>nem</td><td>infra-szinten (Terraform, task role)</td><td><a href="#aws-secrets">lent</a></td></tr>
</tbody>
</table></div>

<blockquote class="doc-note">
<p><strong>Lokális fejlesztői IAM user:</strong> a lokális <code>.env</code>-ben lévő <code>AWS_ACCESS_KEY_ID</code>/<code>AWS_SECRET_ACCESS_KEY</code> egy <strong>külön, fejlesztői</strong> IAM useré legyen, soha ne az éles kulcs. Egy userre több policy is csatolható (S3, SNS, Cost Explorer), de csak azok, amiket ténylegesen ki akarsz próbálni. <strong>Development/production környezetben nem kulcsot használunk</strong>, hanem az ECS task role-t (<code>app_task</code>, lásd <code class="doc-ref" title="booker-infra/iam.tf">booker-infra/iam.tf</code>): az <code>AWS_ACCESS_KEY_ID</code>/<code>SECRET</code> ott üres marad.</p>
</blockquote>

<h3 id="aws-env">Hogyan kerülnek az env-ek a development/production taskokra</h3>
<p>Lokálisan a <code>.env</code> adja a beállításokat. A deployolt (ECS) környezetekben a CI minden deploynál <strong>újrarendereli a task definitiont</strong> a <code>booker-commands/ecs/*-task-definition.json</code> sablonokból, ezért egy kézzel hozzáadott env a következő deploynál elveszne. Az olyan kapcsolóknak, amiknek nincs saját sablon-placeholderük (admin AWS monitorozás, SMS-küldés, AWS költség), a tartós út az <strong><code>APP_EXTRA_ENV_JSON</code></strong>:</p>
<ul>
<li>egy <strong>GitHub repository variable</strong> a base-saas repóban (production: <code>APP_EXTRA_ENV_JSON</code>, development: <code>DEV_APP_EXTRA_ENV_JSON</code>) - egy JSON objektum, a <code>booker-commands</code> <code>deploy.sh</code> minden app-task (web, queue-worker, scheduler, stripe-webhook, migrate) minden konténerének <code>environment</code>-jéhez hozzáadja;</li>
<li>a Terraform bootstrap task definitionhöz ugyanez a <code>booker-infra</code>/<code>booker-infra-dev</code> <code>app_extra_environment</code> változója (<code>terraform.tfvars</code>) - csak az első létrehozásnál számít, tartsd szinkronban a GitHub variable-lel;</li>
<li>csak <strong>nem titkos</strong> érték mehet ide (a titkok a Secrets Manager titokba és a sablonok <code>secrets</code> blokkjába valók); a kulcs nem ütközhet a sablon meglévő env-jeivel (a deploy hibával leáll);</li>
<li>üresen (alapállapot) nincs viselkedésváltozás, és semmi nem kapcsol be: sem SMS-küldés, sem fizetős AWS-hívás.</li>
</ul>
<p>Példák (production; <strong>mindegyik opcionális, külön-külön bekapcsolható</strong>, az IAM jogokat az <code>iam.tf</code> már tartalmazza - <code>terraform apply</code> után él):</p>
<pre class="doc-code"><code class="language-json">// Admin AWS monitorozás (booker-infra névkonvenció; az ALB azonosító: terraform output -raw alb_arn_suffix;
// a Redis node-azonosítót ellenőrizd: aws elasticache describe-replication-groups)
{
  "AWS_MONITORING_ENABLED": "true",
  "AWS_MONITORING_REGION": "eu-central-1",
  "AWS_MONITORING_ECS_CLUSTER": "booker-production",
  "AWS_MONITORING_ECS_WEB_SERVICE": "booker-production-web",
  "AWS_MONITORING_ECS_QUEUE_SERVICE": "booker-production-queue-worker",
  "AWS_MONITORING_ECS_SCHEDULER_SERVICE": "booker-production-scheduler",
  "AWS_MONITORING_ALB": "app/booker-production-alb/&lt;id&gt;",
  "AWS_MONITORING_AURORA_CLUSTER": "booker-production-aurora",
  "AWS_MONITORING_LOCATIONS_DB_INSTANCE": "booker-production-locations-writer",
  "AWS_MONITORING_REDIS_CLUSTER": "booker-production-redis-001",
  "AWS_MONITORING_DYNAMODB_TABLES": "messages,matches,notifications,audit_logs,payments",
  "AWS_MONITORING_SES": "true"
}

// SMS-küldés (FIZETŐS, lásd az SNS szekciót; az SNS sandbox/költségkeret előbb legyen beállítva)
{ "SMS_DRIVER": "sns", "AWS_SNS_REGION": "eu-central-1", "LOGIN_SMS_ENABLED": "true", "LOGIN_SMS_ALLOWED_COUNTRIES": "HU" }

// AWS költség oldal (az AWS-t csak az admin gombnyomására hívja)
{ "AWS_COST_EXPLORER_ENABLED": "true" }</code></pre>
<p>A három blokk egyetlen JSON objektummá fűzhető össze (a kommentek nélkül). Részletek és a szabályok: a <code>booker-commands</code> README-je, a <code>booker-infra/AWS.md</code> 1.5 pontja.</p>

<h3 id="aws-s3">S3 (fájltárolás)</h3>
<ul>
<li><strong>Mire kell:</strong> az <code>s3</code>, <code>s3_avatars</code> (publikus), <code>s3_audits</code>, <code>s3_invoices</code>, <code>s3_exports</code>, <code>s3_assets</code> diszkek. Az env-változó nélküli diszkek az <code>AWS_BUCKET</code>-re esnek vissza, így lokálisan egy bucket elég.</li>
<li><strong>Lokálisan:</strong> bucket + szűk jogú IAM user + <code>AWS_*</code> a <code>.env</code>-ben: <a href="{{ route('admin.docs.aws-s3-setup') }}">{{ __('admin-docs.pages.aws-s3-setup.title', [], 'hu') }}</a>. A statikus asset-ek (CSS/JS) S3-ra/CloudFrontra tétele: <a href="{{ route('admin.docs.assets') }}">{{ __('admin-docs.pages.assets.title', [], 'hu') }}</a>.</li>
<li><strong>Dev/prod:</strong> a Terraform hozza létre a 4 bucketet (general, audit-logs, invoices, avatars); a task role kapja a jogot. A bucket-nevek a titokba kerülnek. A general bucket privát (Block Public Access): a publikált jogi dokumentumokat a <code>public</code> CloudFront szolgálja ki, ezért élesben az <code>AWS_PUBLIC_CDN_URL</code> kötelező, nélküle a jogi dokumentumok publikálása AccessDenied hibát ad.</li>
<li><strong>Költség:</strong> tárolás (GB/hó) + kérések; fejlesztésnél elhanyagolható.</li>
</ul>

<h3 id="aws-dynamodb">DynamoDB</h3>
<ul>
<li><strong>Lokálisan:</strong> nem AWS, hanem a DynamoDB Local konténer (<code>DYNAMODB_CONNECTION=local</code>, <code>DYNAMODB_LOCAL_ENDPOINT</code>); a táblákat a <code>php artisan dynamodb:create-tables</code> hozza létre (a lokális reset oldal újraépíti őket: <a href="{{ route('admin.docs.admin-test-local-reset') }}">{{ __('admin-docs.pages.admin-test-local-reset.title', [], 'hu') }}</a>). A tesztekhez a <code>_test</code> táblák: <code>dynamodb:create-test-tables --env=testing</code>.</li>
<li><strong>Development:</strong> valódi DynamoDB <code>development_</code> előtagú táblákon (<code>DYNAMODB_TABLE_PREFIX</code>), a deploy automatikusan létrehozza őket; az IAM csak ezekre ad jogot.</li>
<li><strong>Production:</strong> előtag nélküli táblák, <strong>a Terraform nem hozza létre</strong> - a bootstrap identitással kell: <code>DYNAMODB_CONNECTION=aws php artisan dynamodb:create-tables</code> (bekapcsolja a törlésvédelmet és a Point-in-Time Recovery-t); az app task role-ja szándékosan nem tud táblát létrehozni.</li>
<li><strong>Költség:</strong> igény szerinti (on-demand, <code>PAY_PER_REQUEST</code>) számlázás - olvasás/írás-egységenként és tárolásra; PITR külön díj. Részletek az adatbázis-dokumentációban: <a href="{{ route('admin.docs.databases') }}">{{ __('admin-docs.pages.databases.title', [], 'hu') }}</a>.</li>
</ul>

<h3 id="aws-sns">SNS (SMS-küldés)</h3>
<ul>
<li><strong>Mire kell:</strong> a telefonos belépés/regisztráció SMS-kódja (<code>SMS_DRIVER=sns</code>); alapból <code>log</code> driver, ami nem küld semmit; élesben a <code>log</code> driver le van tiltva (nem megy SMS, a kód nem kerül a naplóba, a user az "SMS átmenetileg nem elérhető" üzenetet kapja, és a hibajelentő óránként egyszer riaszt), ezért bekapcsolt SMS-es belépéshez élesben <code>SMS_DRIVER=sns</code> kell.</li>
<li><strong>Teendők:</strong> <code>sns:Publish</code> IAM jog, havi költségkeret, az SNS <em>SMS sandbox</em> miatt a saját számod felvétele (verified), majd <code>SMS_DRIVER=sns</code> + <code>AWS_SNS_REGION</code>. Teljes leírás és költségek: <a href="{{ route('admin.docs.aws-sms-setup') }}">{{ __('admin-docs.pages.aws-sms-setup.title', [], 'hu') }}</a>. Kipróbálás: <a href="{{ route('admin.docs.admin-test-sms') }}">{{ __('admin-docs.pages.admin-test-sms.title', [], 'hu') }}</a>.</li>
<li><strong>Dev/prod:</strong> a task role-nak kell az <code>sns:Publish</code> jog - a <code>booker-infra</code>/<code>booker-infra-dev</code> <code>iam.tf</code> tartalmazza (<code>SnsSms</code> statement), <code>terraform apply</code> után él. Az <code>SMS_DRIVER=sns</code> és társai az <a href="#aws-env"><code>APP_EXTRA_ENV_JSON</code></a>-ban kapcsolhatók be (alapból ki: a <code>log</code> driver nem küld semmit).</li>
<li><strong>Költség:</strong> üzenetenként (szegmensenként), országonként eltérő; Magyarországra jellemzően néhány cent / SMS (az aktuális árlista a mérvadó).</li>
</ul>

<h3 id="aws-ses">SES (e-mail)</h3>
<ul>
<li><strong>Lokálisan:</strong> nem kell: <code>MAIL_MAILER=log</code>, a levelek a naplóba kerülnek.</li>
<li><strong>Production:</strong> a Terraform <code>ses_domain</code> változója létrehozza a domain identity-t és a DKIM-et; kell <code>MAIL_MAILER=ses</code>, <code>mail_from_address</code>, a DKIM/validációs DNS-rekordok, és <strong>SES production access</strong> kérése (napokig tarthat, ezért időben kezdd el; a sandboxban csak ellenőrzött címekre lehet küldeni). A task role-nak <code>ses:SendEmail</code>/<code>ses:SendRawEmail</code> joga megvan. Az e-mailek mind a queue-worker taskban mennek ki. Lépések: <code class="doc-ref" title="booker-infra/SES_SQS.md">SES_SQS.md</code>.</li>
<li><strong>Költség:</strong> e-mailenként (kb. 0,10 USD / 1000 e-mail, az aktuális árlista a mérvadó); a levelek volumene kicsi.</li>
</ul>

<h3 id="aws-sqs">SQS (queue)</h3>
<ul>
<li><strong>Élesben ez a queue backend</strong> (2026-10-13 óta; booker-infra <code>enable_sqs_queue = true</code>, <code>queue_connection = "sqs"</code>): mind az öt Laravel-sor (<code>default</code>, <code>mail</code>, <code>audit-logs</code>, <code>external</code>, <code>cross-region-messages</code>) külön SQS-sor <code>&lt;sor&gt;-&lt;környezet&gt;</code> néven, saját DLQ-val; env: <code>SQS_PREFIX</code>, <code>SQS_QUEUE</code> (<code>default</code>), <code>SQS_SUFFIX</code>. A queue-worker service a sorok hosszára skálázódik. Lokálban és developmentben Redis.</li>
<li><strong>IAM:</strong> <code>sqs:SendMessage/ReceiveMessage/DeleteMessage/ChangeMessageVisibility/GetQueueAttributes/GetQueueUrl</code> mind az öt sorra (a task role megkapja, ha az SQS be van kapcsolva; a <code>ChangeMessageVisibility</code> a jobok újrapróbálásához kell). Lépések: <code class="doc-ref" title="booker-infra/SES_SQS.md">SES_SQS.md</code>, a queue-ról: <a href="{{ route('admin.docs.queue') }}">{{ __('admin-docs.pages.queue.title', [], 'hu') }}</a>.</li>
<li><strong>Költség:</strong> kérésenként, az első 1 millió kérés/hó ingyenes; long pollinggal az üresjárat is kevés kérés.</li>
</ul>

<h3 id="aws-monitoring">CloudWatch és ECS (monitorozás)</h3>
<ul>
<li><strong>Mire kell:</strong> az admin <em>AWS monitorozás</em> oldal élő metrikái. Lokálisan kikapcsolva marad (<code>AWS_MONITORING_ENABLED=false</code>); development környezetben sincs bekapcsolva.</li>
<li><strong>Bekapcsolás (production):</strong> <code>AWS_MONITORING_ENABLED=true</code>, <code>AWS_MONITORING_REGION</code>, az ECS-cluster, szolgáltatások, ALB, adatbázisok, Redis és SQS azonosítói (<code>.env.example</code>) az <a href="#aws-env"><code>APP_EXTRA_ENV_JSON</code></a>-ban (kész példa fent), és <code>cloudwatch:GetMetricData</code> + <code>ecs:DescribeServices</code> jog - az utóbbi kettőt a <code>booker-infra</code> <code>iam.tf</code> tartalmazza (<code>CloudWatchMetricsRead</code>, <code>EcsDescribeServices</code>), <code>terraform apply</code> után él. Alapból <strong>nincs bekapcsolva</strong>. Részletek: <a href="{{ route('admin.docs.admin-aws-monitoring') }}">{{ __('admin-docs.pages.admin-aws-monitoring.title', [], 'hu') }}</a>.</li>
<li><strong>Költség:</strong> a <code>GetMetricData</code> hívások díjazottak (a lekérések 60 másodpercre cache-eltek, <code>AWS_MONITORING_CACHE_SECONDS</code>); a CloudWatch Logs tárolása külön (development 7, production 30 napos megőrzés).</li>
</ul>

<h3 id="aws-cost">Cost Explorer</h3>
<ul>
<li><strong>Mire kell:</strong> az admin <em>AWS költség</em> oldal (<code>/admin/aws-cost</code>, <a href="{{ route('admin.docs.admin-aws-cost') }}">{{ __('admin-docs.pages.admin-aws-cost.title', [], 'hu') }}</a>, <code>AwsCostService</code>) egy hónap AWS-költségét szembeállítja a Stripe-bevétellel; bekapcsolás: <code>AWS_COST_EXPLORER_ENABLED=true</code>. Lokálisan egy dedikált, csak olvasó IAM user kell <code>ce:GetCostAndUsage</code> + <code>ce:GetDimensionValues</code> joggal; a Cost Explorer-t a fiókban egyszer be kell kapcsolni. Lépésenként: <a href="{{ route('admin.docs.aws-cost-explorer-setup') }}">{{ __('admin-docs.pages.aws-cost-explorer-setup.title', [], 'hu') }}</a>.</li>
<li><strong>Költség:</strong> a Cost Explorer API <strong>hívásonként díjazott</strong> (kb. 0,01 USD / kérés, az aktuális árlista a mérvadó), ezért az app <strong>csak gombnyomásra, megerősítés után</strong> hívja (az oldal megnyitása nem hív AWS-t), és az eredményt hónaponként eltárolja. Development/production: az ECS task role-nak kell a <code>ce:*</code> jog - a <code>booker-infra</code>/<code>booker-infra-dev</code> <code>iam.tf</code> (<code>CostExplorerReadOnly</code>) tartalmazza, <code>terraform apply</code> után él.</li>
</ul>

<h3 id="aws-redis">ElastiCache (Redis) és az adatbázisok</h3>
<ul>
<li><strong>Lokálisan:</strong> Docker-konténerek (MySQL, Redis, PostGIS), AWS nem kell. <strong>Development:</strong> sima RDS MySQL/PostgreSQL és 1 node ElastiCache. <strong>Production:</strong> Aurora Serverless v2 (MySQL + PostgreSQL, a PostgreSQL-nek is reader és RDS Proxy), RDS Proxy, ElastiCache három csoport (fő, cache, realtime), csoportonként 2 node failoverrel.</li>
<li><strong>Beállítás:</strong> Terraform (<code class="doc-ref" title="booker-infra">booker-infra</code>), az alkalmazás csak a kapcsolati env-eket kapja (<code>DB_HOST</code>, <code>DB_READ_HOST</code>, <code>REDIS_HOST</code>, <code>REDIS_CACHE_HOST</code>, <code>REDIS_PUBSUB_HOST</code>, <code>LOCATION_DB_HOST</code>, <code>LOCATION_DB_READ_HOST</code>). Részletek: <a href="{{ route('admin.docs.aurora') }}">{{ __('admin-docs.pages.aurora.title', [], 'hu') }}</a>, <a href="{{ route('admin.docs.databases') }}">{{ __('admin-docs.pages.databases.title', [], 'hu') }}</a>.</li>
<li><strong>Költség:</strong> ez a production alapköltség nagy része (Aurora, ElastiCache, NAT Gateway) - részletesen: <a href="{{ route('admin.docs.aws-costs') }}">{{ __('admin-docs.pages.aws-costs.title', [], 'hu') }}</a>.</li>
</ul>

<h3 id="aws-secrets">Secrets Manager, ECS/ECR és CloudFront</h3>
<ul>
<li><strong>Secrets Manager:</strong> a <code>base-saas/&lt;környezet&gt;/env</code> titok tartalmazza az alkalmazás env-jét; a Terraform csak üres konténert hoz létre, az értékeket kézzel kell feltölteni (üres titokkal a taskok nem indulnak el). A task role-nak <code>secretsmanager:GetSecretValue</code> joga van.</li>
<li><strong>ECS/ECR:</strong> a futtatás és az image-ek; a deploy GitHub OIDC-n át, külön CI IAM role-lal megy (nincs AWS-kulcs a GitHubban): <a href="{{ route('admin.docs.deploy') }}">{{ __('admin-docs.pages.deploy.title', [], 'hu') }}</a>.</li>
<li><strong>CloudFront / Route53 / ACM / ALB (production):</strong> HTTPS, domain és két CDN: az avatar bucket előtt (<code>enable_avatars_cdn</code>), és a general bucket nyilvános mappái (<code>legal-documents/</code>, <code>build/</code>, <code>images/</code>) előtt (<code>enable_public_cdn</code>, Origin Access Controllal, a bucket privát marad; az app <code>AWS_PUBLIC_CDN_URL</code>-ként kapja). A felhasználó mindkettőből a hozzá közeli edge-ről tölt, ezért több régiónál sem kell a bucketeket replikálni. Terraform-változók (<code>domain_name</code>, <code>enable_avatars_cdn</code>, <code>enable_public_cdn</code>, <code>enable_cloudflare</code>): <a href="{{ route('admin.docs.deploy-production') }}">{{ __('admin-docs.pages.deploy-production.title', [], 'hu') }}</a>, <a href="{{ route('admin.docs.assets') }}">{{ __('admin-docs.pages.assets.title', [], 'hu') }}</a>.</li>
</ul>

@include('admin.docs.partials.aws-environments')
