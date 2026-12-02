<h2 id="aws-environments">AWS környezetek: melyik mit használ az infrából</h2>
<p>A base-saas három környezetben fut. <strong>Lokálisan nincs AWS infra</strong> (Docker Compose), a <strong>development</strong> egy szándékosan minimális, olcsó AWS környezet (<code class="doc-ref" title="booker-infra-dev">booker-infra-dev</code> Terraform repó), a <strong>production</strong> a teljes, hibatűrő infra (<code class="doc-ref" title="booker-infra">booker-infra</code> Terraform repó), amely három <strong>méretprofillal</strong> (starter, growth, scale) fut, és ezek között helyben, leállás nélkül vált - lásd lent, <a href="#aws-tiers">Méretprofilok</a>. A két AWS környezet <strong>ugyanabban az AWS fiókban és régióban</strong> él, de külön Terraform state-tel, külön VPC-vel (production <code>10.42.0.0/16</code>, development <code>10.43.0.0/16</code>) és külön ECS clusterrel (<code>booker-production</code>, <code>booker-development</code>).</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>AWS elem</th>
<th>Lokális</th>
<th>Development</th>
<th>Production</th>
</tr>
</thead>
<tbody>
<tr>
<td><strong>Futtatás</strong></td>
<td>Docker Compose a saját gépen (nginx, PHP, MySQL, Redis, DynamoDB Local, PostGIS, Selenium, Stripe CLI); a Vite a gazdagépen fut</td>
<td>ECS Fargate (on-demand; a cluster Spot alapstratégiáját a service-ek <code>launch_type = "FARGATE"</code>-je felülírja), 4 service 1-1 taskkal (web, queue-worker, scheduler, booker-node), mind 256 CPU / 512 MB</td>
<td>ECS Fargate, 512 CPU / 1024 MB (web), a task-szám a méretprofiltól függ: starter web 1-4, booker-node 1-3, queue-worker Spoton, nincs külön stripe-webhook; growth web 2-10, node 2-6, <strong>stripe-webhook</strong> (1); scale web 2-20, node 2-10</td>
</tr>
<tr>
<td><strong>Elérés</strong></td>
<td><code>https://</code> saját helyi tanúsítvánnyal (mkcert)</td>
<td>Nincs ALB, nincs domain, nincs HTTPS: a web és a booker-node task <strong>publikus IP-je</strong> (minden újra-deploynál változik), csak a <code>dev_allowed_cidr</code> címtartományból</td>
<td>Application Load Balancer (web, <code>/stripe/webhook</code> és a booker-node <code>/ws</code> útvonala ugyanazon az origin-en); HTTPS (ACM) és Route53, ha a <code>domain_name</code> meg van adva; opcionálisan Cloudflare (<code>enable_cloudflare</code>) és CloudFront az avatar bucket előtt</td>
</tr>
<tr>
<td><strong>Hálózat</strong></td>
<td>Docker hálózat</td>
<td>2 publikus subnet, <strong>NAT Gateway nélkül</strong>; védelem a security groupokkal</td>
<td>2 AZ: publikus subnet (ALB, NAT) és privát subnet (adatbázisok, Redis, ECS). NAT: starter 0 (az ECS taskok a publikus subnetben, publikus IP-vel, csak az ALB felől elérhetők), growth 1, scale AZ-nként 1</td>
</tr>
<tr>
<td><strong>MySQL</strong></td>
<td>MySQL konténer(ek)</td>
<td>Sima RDS MySQL <code>db.t4g.micro</code>, 1 példány, Proxy nélkül; <code>DB_HOST</code> és <code>DB_READ_HOST</code> ugyanaz; backup nincs</td>
<td>Aurora Serverless v2, 14 napos automatikus mentés. starter: 1 writer (0,5-4 ACU), Proxy nélkül; growth: + reader; scale: 1-8 ACU, + RDS Proxy</td>
</tr>
<tr>
<td><strong>PostGIS</strong> (<code>user_locations</code>)</td>
<td>PostGIS konténer</td>
<td>Sima RDS PostgreSQL <code>db.t4g.micro</code></td>
<td>Aurora Serverless v2 PostgreSQL (0,5 ACU-tól); scale profilban reader és RDS Proxy is</td>
</tr>
<tr>
<td><strong>Redis</strong> (cache, session, queue, pub/sub, presence)</td>
<td>Redis konténer</td>
<td>ElastiCache <code>cache.t4g.micro</code>, 1 node, failover nélkül</td>
<td>ElastiCache; starter: 1× <code>cache.t4g.micro</code>, failover nélkül; growth: 2× <code>cache.t4g.small</code>, automatikus failover; scale: 3 csoport (fő, cache, realtime) × 2 node. CloudWatch riasztás (memória, evictions, CPU)</td>
</tr>
<tr>
<td><strong>DynamoDB</strong> (chat, matchek, fizetési napló, audit, értesítések, jogi elfogadások, FCM tokenek, külső API napló)</td>
<td><strong>DynamoDB Local</strong> konténer (<code>DYNAMODB_CONNECTION=local</code>)</td>
<td>Valódi DynamoDB, az <strong><code>development_</code> előtagú</strong> táblákon (<code>DYNAMODB_TABLE_PREFIX</code>); az IAM csak ezekre ad jogot, így az éles táblákat nem éri el</td>
<td>Valódi DynamoDB, előtag nélküli táblák; törlésvédelem és Point-in-Time Recovery</td>
</tr>
<tr>
<td><strong>S3</strong></td>
<td>Alapból a helyi lemez (<code>FILESYSTEM_DISK=local</code>); <strong>valódi S3 bucket csak</strong> a bucket-hez kötött funkciók kipróbálásához kell</td>
<td>4 bucket: <code>booker-development-general</code>, <code>-audit-logs</code>, <code>-invoices</code>, <code>-avatars</code></td>
<td>Ugyanaz a 4 bucket <code>booker-production-…</code> néven; számla-bucket verziózással; audit lifecycle (<code>audit_s3_retention_days</code>)</td>
</tr>
<tr>
<td><strong>ECR</strong> (image-ek)</td>
<td>Nem kell (helyi build)</td>
<td><strong>Megosztott</strong>: a production két ECR repóját (<code>base-saas</code>, <code>booker-node</code>) használja, nincs saját</td>
<td>Saját <code>base-saas</code> és <code>booker-node</code> ECR repó</td>
</tr>
<tr>
<td><strong>Queue</strong></td>
<td>Redis</td>
<td>Redis (fixen)</td>
<td>Redis; SQS (<code>audit-logs</code> + DLQ, cross-region üzenetsor) csak ha <code>enable_sqs_queue = true</code></td>
</tr>
<tr>
<td><strong>E-mail</strong></td>
<td><code>log</code> mailer (a levelek a naplóba kerülnek)</td>
<td><code>log</code> mailer (fixen), nincs SES</td>
<td>SES domain identity + DKIM, ha a <code>ses_domain</code> meg van adva; valódi küldéshez SES <em>production access</em> kell</td>
</tr>
<tr>
<td><strong>Titkok</strong></td>
<td>Helyi <code>.env</code></td>
<td>Secrets Manager: <code>booker/development/env</code></td>
<td>Secrets Manager: <code>booker/production/env</code> (+ az Aurora master jelszó AWS-kezelt titka)</td>
</tr>
<tr>
<td><strong>Stripe webhook</strong></td>
<td>Stripe CLI konténer továbbít a helyi alkalmazásnak</td>
<td>A web task fogadja a <code>/stripe/webhook</code>-ot (nincs külön service, <code>DEPLOY_STRIPE_WEBHOOK=false</code>)</td>
<td>growth és scale profilban külön <code>stripe-webhook</code> ECS service az ALB <code>/stripe/webhook</code> útvonalán; starterben a web task fogadja (ugyanaz az URL)</td>
</tr>
<tr>
<td><strong>Naplók</strong></td>
<td>Helyi fájl és konténer-napló</td>
<td>CloudWatch Logs, 7 napos megőrzés, riasztás nélkül</td>
<td>CloudWatch Logs, 30 napos megőrzés, SNS e-mail riasztás a Redisre (<code>mail_error_addresses</code>)</td>
</tr>
<tr>
<td><strong>CI/CD hozzáférés</strong></td>
<td>-</td>
<td>GitHub OIDC → <code>booker-development-ci-deploy</code> IAM role (az OIDC providert a production hozza létre, a development csak hivatkozik rá)</td>
<td>GitHub OIDC → <code>booker-production-ci-deploy</code> IAM role (csak ECR push és a saját ECS service-ek frissítése)</td>
</tr>
<tr>
<td><strong>Terraform state</strong></td>
<td>-</td>
<td>A production S3 state bucketje és DynamoDB lock táblája, <strong>másik kulccsal</strong></td>
<td>Saját state bucket + lock tábla (<code>bootstrap/</code> modul)</td>
</tr>
<tr>
<td><strong>Becsült havi költség</strong></td>
<td>$0</td>
<td>kb. <strong>$95-105</strong> (lásd <a href="{{ route('admin.docs.aws-costs') }}">{{ __('admin-docs.pages.aws-costs.title', [], 'hu') }}</a>)</td>
<td>starter kb. <strong>$210-240</strong>, growth kb. <strong>$375-425</strong>, scale kb. <strong>$700-850</strong> (lásd <a href="{{ route('admin.docs.aws-costs') }}">{{ __('admin-docs.pages.aws-costs.title', [], 'hu') }}</a>)</td>
</tr>
</tbody>
</table></div>
<p>Az éles infrát <strong>használja a development is</strong>: az ECR repókat, a GitHub OIDC providert, a Terraform state backendet, ezért a development csak a production alapinfra (state backend és ECR) létrejötte után hozható létre. Az AWS monitorozás admin oldal (CloudWatch) csak az éles környezetben használható (a jogot a production <code>iam.tf</code> tartalmazza), és <strong>alapból ki van kapcsolva</strong>: az <code>AWS_MONITORING_*</code> env-eket az <a href="{{ route('admin.docs.aws') }}#aws-env"><code>APP_EXTRA_ENV_JSON</code></a> adja át a taskoknak. Lásd <a href="{{ route('admin.docs.admin-aws-monitoring') }}">{{ __('admin-docs.pages.admin-aws-monitoring.title', [], 'hu') }}</a>.</p>

<h2 id="aws-tiers">Méretprofilok (production): induljon kicsiben, váltson leállás nélkül</h2>
<p>A production <strong>egyetlen stack</strong>, nem költözik át egy másikra: a VPC, az ALB (domain, HTTPS), az Aurora clusterek, a fő Redis-csoport, az SQS-sorok, az S3 és a DynamoDB minden profilban ugyanaz. A profil (<code class="doc-ref" title="booker-infra/tiers/">tiers/starter.tfvars</code>, <code>growth.tfvars</code>, <code>scale.tfvars</code>) csak méretet, darabszámot és opcionális elemeket ad hozzá, helyben - ezért nincs adatmigráció és nincs DNS-átállás. A development (<code class="doc-ref" title="booker-infra-dev">booker-infra-dev</code>) ettől független, külön teszt-környezet marad.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead><tr><th></th><th>starter</th><th>growth</th><th>scale</th></tr></thead>
<tbody>
<tr><td><strong>Mire</strong></td><td>Indulás, alacsony forgalom</td><td>Növekvő forgalom, magas rendelkezésre állás (2 AZ)</td><td>Nagy forgalom</td></tr>
<tr><td><strong>Ami hozzájön</strong></td><td>-</td><td>1 NAT (taskok a privát subnetbe), Aurora reader, Redis replika failoverrel, 2-2 web/node task, külön stripe-webhook</td><td>2. NAT, MySQL és PostgreSQL RDS Proxy, PostgreSQL reader, Redis split (cache és realtime csoport)</td></tr>
<tr><td><strong>Alapköltség</strong></td><td>~$210-240/hó</td><td>~$375-425/hó</td><td>~$700-850/hó</td></tr>
</tbody>
</table></div>
<ul>
<li><strong>Minden apply:</strong> <code>terraform plan -var-file=tiers/&lt;profil&gt;.tfvars -out=plan.tfplan</code>, <code>scripts/plan-guard.sh plan.tfplan</code> (hibával leáll, ha egy állapottartó erőforrás - adatbázis, Redis, ALB, subnet, ECS service - törlődne vagy cserélődne), majd <code>terraform apply plan.tfplan</code>.</li>
<li><strong>Miért nincs leállás:</strong> az ECS service-ek rolling deploy-jal frissülnek (előbb az új task lesz healthy, circuit breaker visszaállással), a publikus → privát subnet és a FARGATE ↔ Spot váltás is így megy; az Aurora ACU-határa azonnal változik, a reader és a proxy új erőforrás; a Redis replika online jön létre; a booker-commands <code>deploy.sh</code> minden deploynál az AWS-ből oldja fel a végpontokat (<code>DB_ENDPOINT_MODE=auto</code>: proxy, ha van, különben a cluster; a cache/realtime Redis-csoport, ha van, különben a fő), így egy új végpont a következő deploy-jal magától életbe lép.</li>
<li><strong>starter → growth:</strong> két apply - előbb <code>-var stripe_webhook_dedicated_routing=false</code>-szal (elindul a stripe-webhook task, a taskok a privát subnetbe költöznek), a service-ek stabilizálódása után még egy a profil szerint (a <code>/stripe/webhook</code> átkerül a külön service-re). Deploy nem kell.</li>
<li><strong>growth → scale:</strong> apply, utána azonnal egy deploy a base-saas, majd a booker-node repóban (ekkor állnak át a proxykra és az új Redis-csoportokra). A két deploy között néhány percig élő chat-események és presence-frissítések maradhatnak ki, a cache üresen indul.</li>
<li><strong>Task-méret</strong> (vCPU/memória) nem a profil része: a base-saas repó <code>WEB_CPU</code>/<code>WEB_MEMORY</code>/... repository variable-jei állítják, a változás egy deploy.</li>
<li><strong>A starter kompromisszumai:</strong> egy példányban fut a web, a booker-node, az Aurora writer és a Redis node: egy váratlan task-csere rövid kiesést, az Aurora writer hibája ~5-10 perc kiesést okozhat, a Redis node cseréjekor a session-ök elvesznek. Deploy alatt ettől függetlenül nincs leállás.</li>
<li><strong>Mikor válts:</strong> az Aurora ACU tartósan a maximum közelében, a web vagy a booker-node autoscaling tartósan a maximumon, Redis CPU &gt; 60% vagy memória &gt; 75% (a meglévő riasztások), vagy ha az egy-példányos kiesések már nem elfogadhatók. Részletek és a visszalépés: <code class="doc-ref" title="booker-infra/README.md">booker-infra README</code>, "Méretprofilok és leállásmentes átállás".</li>
</ul>

<h2>Az AWS infra felállítása környezetenként</h2>
<p>A lépések sorrendje számít. A Terraform <strong>nem</strong> hoz létre DynamoDB táblát production alatt, nem tölt fel titkot a Secrets Managerbe, és nem futtat migrációt - ezeket a lenti lépések adják. A <code>terraform apply</code> azonnal költséget indít, ezért mindig előbb nézd át a <code>terraform plan</code> kimenetét, és soha ne használj automatikus jóváhagyást.</p>

<h3>Lokális környezet</h3>
<p>Nem kell AWS infra. A teljes lépéssor: <a href="{{ route('admin.docs.deploy-local') }}">{{ __('admin-docs.pages.deploy-local.title', [], 'hu') }}</a>. AWS-hez kötött részek csak akkor:</p>
<ol>
<li>A DynamoDB-t a DynamoDB Local konténer adja (<code>DYNAMODB_CONNECTION=local</code>, <code>DYNAMODB_LOCAL_ENDPOINT=http://127.0.0.1:8100</code>); a táblákat a <code>php artisan dynamodb:create-tables</code> hozza létre.</li>
<li>Ha a bucket-hez kötött funkciókat is ki akarod próbálni (jogi dokumentumok és GYIK publikálása, profilkép, számla-PDF és audit archívum), hozz létre egy <strong>külön fejlesztői S3 bucketet és szűk jogú IAM usert</strong>, és töltsd ki az <code>AWS_*</code> változókat a helyi <code>.env</code>-ben: <a href="{{ route('admin.docs.aws-s3-setup') }}">{{ __('admin-docs.pages.aws-s3-setup.title', [], 'hu') }}</a>. A fejlesztői kulcs soha ne legyen az éles kulcs.</li>
<li>Az AWS monitorozás (<code>AWS_MONITORING_ENABLED</code>) lokálisan maradjon kikapcsolva.</li>
</ol>

<h3>Development környezet</h3>
<p>Repó: <code class="doc-ref" title="booker-infra-dev">booker-infra-dev</code>. Cél: a PR-alapú deploy-lánc és a Claude auto-fix pipeline kipróbálása legfeljebb ~5 teszt-felhasználóval. <strong>Valódi forgalomra nem alkalmas</strong> (nincs HTTPS, nincs HA, nincs mentés).</p>
<ol>
<li><strong>Előfeltétel:</strong> a production <code>booker-infra</code> már fut (state backend, ECR repók, OIDC provider). Innen kell a <code>terraform output</code>-ból a GitHub OIDC provider ARN-je (<code>github_oidc_provider_arn</code>).</li>
<li><strong>AWS-hitelesítés</strong> és a state backend beállítása a saját gépen: <a href="{{ route('admin.docs.deploy-development') }}">{{ __('admin-docs.pages.deploy-development.title', [], 'hu') }}</a> 3-4. szakasz (SSO vagy IAM user, majd <code>terraform init</code> a meglévő state bucketre).</li>
<li><strong>Változók:</strong> <code>cp terraform.tfvars.example terraform.tfvars</code>, majd töltsd ki: <code>github_repositories</code> (ugyanaz a két repó, mint prodban), <code>github_oidc_provider_arn</code>, és a <code>dev_allowed_cidr</code> - ezt <strong>szűkítsd a saját IP-dre</strong> (<code>x.x.x.x/32</code>), az alapérték (<code>0.0.0.0/0</code>) az egész internetnek megnyitja a taskokat.</li>
<li><strong>Felállítás:</strong> <code>terraform init</code>, <code>terraform plan</code>, majd <code>terraform apply</code>. Létrejön: VPC, RDS MySQL és PostgreSQL, Redis, ECS cluster és a 4 service (placeholder image-dzsel), IAM role-ok, a <code>booker/development/env</code> üres titok-konténer és a 4 S3 bucket.</li>
<li><strong>Titkok feltöltése:</strong> a <code>booker/development/env</code> titokba (ugyanazok a kulcsok, mint prodban, lásd lent) a <code>DB_PASSWORD</code>-öt a <code>terraform output -raw db_master_user_secret_arn</code> titok <code>password</code> mezőjéből másold; töltsd ki a <code>LOCATION_DB_PASSWORD</code>-öt és a <code>GITHUB_DISPATCH_TOKEN</code>-t (ez utóbbi nélkül az auto-fix nem indul).</li>
<li><strong>user_locations tábla:</strong> <code>LOCATION_DB_HOST</code> = <code>terraform output locations_db_instance_endpoint</code>, majd <code>php artisan locations:create-table</code>.</li>
<li><strong>GitHub:</strong> hozd létre a <code>development</code> branch-et mindkét repóban (<code>git push origin main:development</code>); engedélyezd az Actionsnek a PR nyitást; mindkét repóban vedd fel a <code>DEV_ECS_CLUSTER</code> (<code>booker-development</code>) és <code>DEV_APP_URL</code> (üres lehet) változókat, valamint az <code>AWS_ACCOUNT_ID</code> és <code>AWS_REGION</code> értékét; a <code>BOOKER_COMMANDS_PAT</code> titok csak a base-saas repóban kell (a booker-node repóban nincs titok); a deploy-PR nyitásához állítsd be a <code>DEPLOY_DEVELOPMENT_ENABLED=true</code> változót.</li>
<li><strong>Első deploy:</strong> a <code>development</code> push felépíti és a megosztott ECR-be tölti az image-et, lefuttatja a migrációt, <strong>automatikusan létrehozza az <code>development_</code> előtagú DynamoDB táblákat</strong> (<code>DYNAMODB_CREATE_TABLES=true</code>), majd frissíti a service-eket.</li>
<li><strong>Ellenőrzés:</strong> <code>aws ecs describe-services --cluster booker-development …</code>, a task publikus IP-je pedig <code>terraform output -raw web_task_public_ip_command | bash</code>. Az IP minden újra-deploynál változik.</li>
</ol>

<h3>Production környezet</h3>
<p>Repó: <code class="doc-ref" title="booker-infra">booker-infra</code> (részletesen: <code class="doc-ref" title="booker-infra/README.md">README.md</code> és <code class="doc-ref" title="booker-infra/AWS.md">AWS.md</code>). Ez az alkalmazás saját infrája; az alkalmazás-oldali éles teendők a <a href="{{ route('admin.docs.deploy-production') }}">{{ __('admin-docs.pages.deploy-production.title', [], 'hu') }}</a> oldalon vannak.</p>
<ol>
<li><strong>Előfeltétel:</strong> AWS fiók és egy erős jogú ("bootstrap") identitás az induláshoz, Terraform 1.9 vagy újabb, AWS CLI, egyetlen GitHub fine-grained PAT, ami a <code>base-saas</code>, <code>booker-node</code>, <code>booker-commands</code> repót eléri (privát composer-csomag jelenleg nincs).</li>
<li><strong>State backend (egyszer):</strong> <code>cd bootstrap && terraform init && terraform apply</code> - létrehozza a Terraform state S3 bucketjét és a lock DynamoDB táblát; ezután töltsd ki a <code>versions.tf</code> backend blokkját ugyanezekkel a nevekkel.</li>
<li><strong>Változók:</strong> <code>cp terraform.tfvars.example terraform.tfvars</code>; legalább: <code>domain_name</code> és <code>route53_zone_id</code> (HTTPS-hez), <code>github_repositories</code> (mindkét repó), <code>ses_domain</code>, <code>aws_region</code>. Opcionális kapcsolók: <code>enable_sqs_queue</code>, <code>enable_cloudflare</code>, <code>enable_avatars_cdn</code>.</li>
<li><strong>Felállítás:</strong> <code>terraform init</code>, majd a starter méretprofillal <code>terraform plan -var-file=tiers/starter.tfvars -out=plan.tfplan</code>, <code>scripts/plan-guard.sh plan.tfplan</code>, <code>terraform apply plan.tfplan</code> (lásd <a href="#aws-tiers">Méretprofilok</a>). Létrejön (a felsorolás a teljes, scale profilra vonatkozik; a starter a NAT-ot, a readereket, az RDS Proxyt, a Redis replikát és a külön stripe-webhook taskot kihagyja): VPC (NAT-tal), Aurora MySQL + RDS Proxy, Aurora PostgreSQL, Redis, 4 S3 bucket, 2 ECR repó, ECS cluster és az 5 service (placeholder image-dzsel), ALB, IAM role-ok (task, execution, CI deploy), SES identity (ha van <code>ses_domain</code>), CloudWatch riasztások, üres titok-konténer.</li>
<li><strong>Titkok feltöltése:</strong> összeállítod a <code>production.env.json</code>-t (Stripe live kulcsok és Price ID-k, Billingo, Firebase, <code>CHAT_REALTIME_TOKEN_SECRET</code> és <code>CHAT_INTERNAL_SECRET</code> - ezeket te generálod, pl. <code>openssl rand -hex 32</code> -, <code>APP_KEY</code>, <code>DB_PASSWORD</code> az Aurora titokból, <code>LOCATION_DB_PASSWORD</code>), majd <code>aws secretsmanager put-secret-value --secret-id "$(terraform output -raw app_env_secret_arn)" --secret-string file://production.env.json</code>. A pontos kulcslistát a <code class="doc-ref" title="booker-infra/data.tf">data.tf</code> <code>*_secret_keys</code> listái adják.</li>
<li><strong>DNS és SES:</strong> ha nincs Route53 zóna megadva, vedd fel kézzel a DKIM és az ACM-validációs rekordokat. Kérj SES <strong>production access</strong>-t - ez napokig tarthat, ezért kezdd el időben.</li>
<li><strong>DynamoDB táblák</strong> (<strong>a bootstrap identitásoddal</strong>, nem a CI role-lal, mert a futó app task role-ja szándékosan nem tud táblát létrehozni): <code>DYNAMODB_CONNECTION=aws php artisan dynamodb:create-tables</code>. A parancs bekapcsolja a törlésvédelmet és a Point-in-Time Recovery-t; meglévő táblákra <code>dynamodb:protect-tables</code>. Ezt az app első indítása előtt tedd meg.</li>
<li><strong>user_locations tábla:</strong> a DB privát subnetben van, VPN vagy bastion kell; <code>LOCATION_DB_HOST</code> = <code>terraform output locations_cluster_endpoint</code>, majd <code>php artisan locations:create-table</code>.</li>
<li><strong>GitHub:</strong> mindkét repóban: változók <code>AWS_REGION</code>, <code>AWS_ACCOUNT_ID</code>, <code>ECS_CLUSTER</code> (<code>booker-production</code>), <code>APP_URL</code>; a base-saas repóban még <code>MAIL_ERROR_ADDRESSES</code>, <code>ACCOUNTANT_ADDRESSES</code> (opcionális) és a <code>BOOKER_COMMANDS_PAT</code> titok. AWS-titok nem kell (OIDC). Hozd létre a <code>production</code> branch-et mindkét repóban, és állítsd be a <code>DEPLOY_PRODUCTION_ENABLED=true</code> változót.</li>
<li><strong>Első deploy:</strong> a <code>production</code> push után a CI felépíti az image-et, a <code>deploy.sh</code> lefuttatja a migrációt (hibánál a deploy leáll), majd frissíti az 5 ECS service-t.</li>
<li><strong>Opcionális bővítések:</strong> Cloudflare ország-fejléc és az origin lezárása (<a href="{{ route('admin.guides.countries') }}">Országok megnyitása útmutató</a>); SES/SQS átállás (<code class="doc-ref" title="booker-infra/SES_SQS.md">SES_SQS.md</code>); élesítés előtti zárt tesztelés Basic Auth-tal (<code>testing_basic_auth_user</code>, <code>testing_basic_auth_password</code>).</li>
<li><strong>Ellenőrzés:</strong> <code>aws ecs describe-services --cluster booker-production …</code> (web, stripe-webhook, queue-worker, scheduler, node), az ALB címe <code>terraform output alb_dns_name</code>. Utána az alkalmazás-oldali éles teendők: <a href="{{ route('admin.docs.deploy-production') }}">{{ __('admin-docs.pages.deploy-production.title', [], 'hu') }}</a>.</li>
</ol>
<div class="doc-callout doc-callout-warning">
<strong>Vigyázat</strong>
<ul>
<li>A titkokat a Terraform <strong>soha nem írja</strong>: a konténer üresen jön létre, az értékeket kézzel kell feltölteni. Üres titokkal a taskok nem indulnak el.</li>
<li>Az éles DynamoDB táblákat <strong>nem a Terraform</strong> hozza létre, a development táblákat viszont a deploy automatikusan. Ne keverd az előtagot: a development előtag utólagos megváltoztatása új, üres táblákat jelent.</li>
<li>A development nem véd az éles adatoktól fiók szinten (ugyanaz az AWS fiók): az IAM csak az előtagos táblákra ad jogot, de az ECR és az OIDC provider közös. Ne töröld vagy módosítsd őket a development felől.</li>
<li>A development taskjai publikus IP-n, HTTP-n érhetők el: ne tölts rá valódi felhasználói adatot, és tartsd szűkre a <code>dev_allowed_cidr</code>-t.</li>
<li>A production alapköltsége a starter profilban is havi ~$210-240 (ALB, Aurora, Redis, Fargate), a scale profilban ~$700-850; a development kb. $95-105. Használaton kívüli környezetet töröld vagy állítsd le (<code>terraform destroy</code> csak szándékosan, törlésvédett adatbázisnál előbb a védelmet kell kikapcsolni).</li>
<li>Az infra felállítása még <strong>nem jelenti, hogy éles forgalmat engedhetsz rá</strong>: előbb a <a href="{{ route('admin.docs.deploy-production') }}">{{ __('admin-docs.pages.deploy-production.title', [], 'hu') }}</a> ellenőrzőlistáját kell végigvinni.</li>
</ul>
</div>
