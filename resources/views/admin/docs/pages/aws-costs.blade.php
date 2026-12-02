<p>Környezetenkénti becsült havi AWS-költség. A számok <strong>becslések</strong> (eu-central-1 / Frankfurt, 2026. szeptemberi árlista, USD, 730 óra/hónap) - a tényleges számlát az <a href="{{ route('admin.aws-cost.index') }}">AWS költség</a> admin oldal mutatja (Cost Explorer), a pontos ajánlathoz az <a href="https://calculator.aws/" target="_blank" rel="noopener">AWS Pricing Calculator</a> való. A részletes forrásfájlok az infra repókban vannak (<code class="doc-ref" title="booker-infra/PRICES.md">booker-infra/PRICES.md</code>, <code class="doc-ref" title="booker-infra-dev/README.md">booker-infra-dev/README.md</code>), ezek nem a webalkalmazás részei, ezért nem linkelhetők - a lényegük itt található.</p>

<blockquote class="doc-note">
<p><strong>Preprod nincs külön.</strong> Három környezet létezik: <code>local</code>, <code>development</code> (ez a <code>base-saas-dev</code> teszt-/pre-prod környezet) és <code>production</code>. Külön preprod stack jelenleg nincs, a <code>development</code> tölti be ezt a szerepet. Lásd: <a href="{{ route('admin.docs.aws') }}#aws-environments">{{ __('admin-docs.pages.aws.title', [], 'hu') }}</a>.</p>
</blockquote>

<h2 id="costs-summary">Összefoglaló</h2>
<div class="table-responsive"><table class="table">
<thead><tr><th>Környezet</th><th>Alapköltség (nulla forgalomnál is)</th><th>Mi adja</th></tr></thead>
<tbody>
<tr><td><code>local</code></td><td><strong>$0</strong></td><td>Docker Compose a saját gépen, AWS nem kell.</td></tr>
<tr><td><code>development</code></td><td>kb. <strong>$95-105/hó</strong></td><td>Minimál stack ~5 teszt-userre: sima RDS, 1 Redis node, 4 on-demand Fargate task, NAT Gateway és ALB nélkül.</td></tr>
<tr><td><code>production</code></td><td>méretprofil szerint: starter kb. <strong>$210-240/hó</strong>, growth kb. <strong>$375-425/hó</strong>, scale kb. <strong>$700-850/hó</strong> (minimál forgalommal $750-900/hó)</td><td>Ugyanaz a stack mindhárom profilban (ALB, Aurora Serverless v2 MySQL + PostgreSQL, ElastiCache, Fargate); a nagyobb profil NAT-ot, readert, RDS Proxyt, Redis replikát és splitet, több taskot ad hozzá. Lásd <a href="#costs-tiers">Méretprofilok</a>.</td></tr>
</tbody>
</table></div>

<h2 id="costs-development">Development ($95-105/hó)</h2>
<div class="table-responsive"><table class="table">
<thead><tr><th>Komponens</th><th>Méret</th><th>Havi ár</th></tr></thead>
<tbody>
<tr><td>RDS MySQL</td><td><code>db.t4g.micro</code>, single-AZ, 20 GB, Proxy nélkül</td><td>~$15</td></tr>
<tr><td>RDS PostgreSQL/PostGIS (<code>user_locations</code>)</td><td><code>db.t4g.micro</code></td><td>~$15</td></tr>
<tr><td>ElastiCache Redis</td><td>1 × <code>cache.t4g.micro</code>, failover nélkül</td><td>~$12</td></tr>
<tr><td>ECS Fargate (on-demand)</td><td>4 task (web, queue-worker, scheduler, node), 256 CPU / 512 MB. A cluster alapstratégiája Fargate Spot, de a service-ek <code>launch_type = "FARGATE"</code>-tel futnak, ami ezt felülírja; Spoton ~$12-13 lenne</td><td>~$40-42</td></tr>
<tr><td>Publikus IPv4</td><td>a 4 task publikus IP-je ($0,005/óra/IP)</td><td>~$15</td></tr>
<tr><td>Secrets Manager</td><td>2 titok</td><td>~$0.80</td></tr>
<tr><td>CloudWatch Logs, S3</td><td>7 napos megőrzés, gyakorlatilag üres bucketek</td><td>~$2-3</td></tr>
<tr><td>NAT Gateway, ALB, Aurora, RDS Proxy, többnodes Redis</td><td>nincs</td><td>$0</td></tr>
</tbody>
</table></div>

<h2 id="costs-tiers">Production méretprofilok</h2>
<p>A production a <code>starter</code> profillal indul, és a forgalom növekedésével helyben, leállás nélkül vált <code>growth</code>, majd <code>scale</code> profilra (lásd <a href="{{ route('admin.docs.aws') }}#aws-tiers">{{ __('admin-docs.pages.aws.title', [], 'hu') }}</a>). A publikus IPv4-díj ($0,005/óra/IP) is benne van: starterben a publikus subnetben futó taskok is kapnak IP-t.</p>
<div class="table-responsive"><table class="table">
<thead><tr><th>Tétel</th><th>starter</th><th>growth</th><th>scale</th></tr></thead>
<tbody>
<tr><td>ALB</td><td>~$25</td><td>~$25</td><td>~$25-30</td></tr>
<tr><td>Publikus IPv4</td><td>~$22 (ALB 2 + 4 task)</td><td>~$11</td><td>~$15</td></tr>
<tr><td>NAT Gateway</td><td>$0</td><td>~$38 (1 db)</td><td>~$76 (2 db)</td></tr>
<tr><td>Aurora MySQL</td><td>~$44-58 (1 writer, 0,5 ACU)</td><td>~$88-117 (writer + reader)</td><td>~$175-230</td></tr>
<tr><td>Aurora PostgreSQL</td><td>~$44-58</td><td>~$44-58</td><td>~$90-115</td></tr>
<tr><td>RDS Proxy</td><td>$0</td><td>$0</td><td>~$175-190</td></tr>
<tr><td>ElastiCache Redis</td><td>~$12-13 (1× <code>t4g.micro</code>)</td><td>~$51-58 (2× <code>t4g.small</code>)</td><td>~$155-175</td></tr>
<tr><td>ECS Fargate</td><td>~$58 (queue-worker Spoton)</td><td>~$111</td><td>~$110-130</td></tr>
<tr><td>Egyéb (titkok, riasztások, metrika)</td><td>~$5</td><td>~$6</td><td>~$3</td></tr>
<tr><td><strong>Összesen</strong></td><td><strong>~$210-240</strong></td><td><strong>~$375-425</strong></td><td><strong>~$700-850</strong></td></tr>
</tbody>
</table></div>

<h2 id="costs-production">Production, scale profil ($700-850/hó alapból)</h2>
<div class="table-responsive"><table class="table">
<thead><tr><th>Komponens</th><th>Havi ár</th><th>Hogyan csökkenthető</th></tr></thead>
<tbody>
<tr><td>Aurora Serverless v2 MySQL (writer + reader, min. 1 ACU)</td><td>~$175-230</td><td><code>aurora_reader_count=0</code> felezi</td></tr>
<tr><td>RDS Proxy (MySQL + <code>locations</code> PostgreSQL, proxynként min. 8 ACU)</td><td>~$175-190</td><td><code>location_db_proxy=false</code>, <code>db_proxy=false</code> (proxynként -~$88; a starter és a growth profil proxy nélkül fut)</td></tr>
<tr><td>ElastiCache Redis (3 csoport × 2 <code>cache.t4g.small</code>)</td><td>~$155-175</td><td><code>redis_split=false</code> (-~$100-115)</td></tr>
<tr><td>Aurora Serverless v2 PostgreSQL (<code>locations</code>, writer + reader, min. 0,5 ACU)</td><td>~$90-115</td><td><code>aurora_postgres_reader_count=0</code></td></tr>
<tr><td>ECS Fargate (6 task)</td><td>~$110-130</td><td>kevesebb task dev/staging-en; queue-worker/scheduler Fargate Spoton</td></tr>
<tr><td>NAT Gateway (2 db)</td><td>~$76</td><td><code>nat_gateway_count=1</code> felezi, <code>0</code> (starter) megszünteti</td></tr>
<tr><td>ALB</td><td>~$25-30</td><td>nem csökkenthető (a web és a booker-node megosztva használja)</td></tr>
<tr><td>CloudWatch riasztások és metrika, Secrets Manager, ECR</td><td>~$4-6</td><td>elhanyagolható</td></tr>
<tr><td><strong>Összesen</strong></td><td><strong>~$700-850</strong></td><td>a fenti lépéseket a starter és a growth profil csomagolja össze (a rendelkezésre állás rovására)</td></tr>
</tbody>
</table></div>

<h3>Csak használattal növekvő tételek (production)</h3>
<p>Nulla forgalomnál közel nulla, a forgalommal lineárisan nőnek: DynamoDB (<code>PAY_PER_REQUEST</code>), S3, SES (~$0,10 / 1000 email), SNS SMS (országonként eltérő), SQS, CloudWatch Logs, a NAT Gateway adatforgalma (~$0,052/GB), az ALB LCU-díja, valamint az autoscaling által a <code>desired_count</code> fölé indított Fargate task-ok. Minimál éles forgalomnál ez további kb. <strong>$20-60/hó</strong>. A Cost Explorer API hívásonként ~$0,01, csak az admin gombnyomására fut.</p>

<h2 id="costs-where">Hol találom a tényleges számokat?</h2>
<ul>
<li><strong>Tényleges költség:</strong> <a href="{{ route('admin.aws-cost.index') }}">AWS költség</a> admin oldal - havi AWS-számla a Stripe-bevétellel szembeállítva (a bekapcsolás: <a href="{{ route('admin.docs.aws-cost-explorer-setup') }}">{{ __('admin-docs.pages.aws-cost-explorer-setup.title', [], 'hu') }}</a>). Az AWS-fiók egyetlen számlát ad, a környezetek költségét a <code>Project</code>/<code>Environment</code> címkékkel lehet szétbontani a Cost Explorerben.</li>
<li><strong>Becsült költség:</strong> ez az oldal.</li>
<li><strong>Források:</strong> <a href="https://aws.amazon.com/fargate/pricing/" target="_blank" rel="noopener">Fargate</a>, <a href="https://aws.amazon.com/rds/aurora/pricing/" target="_blank" rel="noopener">Aurora</a>, <a href="https://aws.amazon.com/vpc/pricing/" target="_blank" rel="noopener">VPC / NAT Gateway</a>, <a href="https://aws.amazon.com/elasticache/pricing/" target="_blank" rel="noopener">ElastiCache</a>, <a href="https://aws.amazon.com/elasticloadbalancing/pricing/" target="_blank" rel="noopener">ELB</a>.</li>
</ul>
