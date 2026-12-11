@include('admin.docs.partials.aws-ref', ['services' => ['deploy', 'databases', 'redis', 'dynamodb', 's3', 'secrets', 'monitoring', 'env']])
{{-- A development környezet leírása; a Terraform-plan útmutató (korábban önálló oldal) a 2-7. szakasz. --}}
<p>A <code>development</code> branch a pre-prod / teszt környezetet deployolja a <code class="doc-ref" title="booker-infra-dev">booker-infra-dev</code> infrára (<code>booker-development</code> ECS cluster). Az általános folyamat (CI, deploy-PR-ek, GitHub változók) a <a href="{{ route('admin.docs.deploy') }}">{{ __('admin-docs.pages.deploy.title', [], 'hu') }}</a> oldalon van; itt a development-specifikus rész szerepel.</p>
<h2>1. A development környezet</h2>
<ul>
<li><strong>Deploy:</strong> a <code>development</code> branchre érkező push indítja (a <code>main -&gt; development</code> deploy-PR merge-e is az), a <code class="doc-ref" title=".github/workflows/deploy-development.yml">deploy-development.yml</code> workflow: tesztek, majd build + deploy. AWS-hitelesítés OIDC-vel, a <code>booker-development-ci-deploy</code> IAM role-lal.</li>
<li><strong>GitHub változók:</strong> <code>AWS_ACCOUNT_ID</code>, <code>AWS_REGION</code>, <code>DEV_ECS_CLUSTER</code>, <code>DEV_APP_URL</code>; a deploy-PR automatikus nyitását a <code>DEPLOY_DEVELOPMENT_ENABLED</code> kapcsolja.</li>
<li><strong>Különbségek az éleshez képest:</strong> a <code>deploy.sh</code> a deploy során létrehozza a DynamoDB táblákat (<code>dynamodb:create-tables</code>, <code>DYNAMODB_CREATE_TABLES=true</code>, <code>development_</code> tábla-előtag); nincs külön stripe-webhook service (<code>DEPLOY_STRIPE_WEBHOOK=false</code>); az RDS-en szándékosan nincs mentés (teszt-környezet).</li>
<li><strong>Költség:</strong> kb. <strong>$95-105/hó</strong> (lásd <code class="doc-ref" title="booker-infra-dev/README.md">booker-infra-dev/README.md</code>).</li>
<li><strong>Jelenlegi állapot (2026-10-06):</strong> a branch létezik (2026-09-26 óta), de egyetlen deploy sem futott le sikeresen - a repóban még nincs beállítva egyetlen Actions változó sem, az első deploy az AWS hitelesítésnél elbukott. Hogy a booker-infra-dev erőforrásai fel vannak-e húzva AWS-en, azt a repók nem mutatják (kézi <code>terraform apply</code>, S3 backendes state).</li>
<li>Az infrát nem a CI deployolja, hanem kézi <code>terraform apply</code> (<code>booker-infra-dev</code>, <code>main</code> branch); az alábbi szakaszok ennek előkészítését (<code>terraform plan</code>) írják le.</li>
</ul>
<h2>2. Terraform plan a booker-infra-dev-ben</h2>
<p>Ez a leírás lépésről lépésre végigvezet azon, mi kell ahhoz, hogy a
<code class="doc-ref" title="booker-infra-dev">booker-infra-dev</code> repóban le tudjon futni a
<code>terraform plan</code>. Három dolog hiányzik jelenleg a gépről:</p>
<ol>
<li>AWS-hitelesítés,</li>
<li>a Terraform backend (a state tárolási helye) beállítása,</li>
<li>a <code>terraform.tfvars</code> fájl.</li>
</ol>
<p>A <code>terraform plan</code> <strong>biztonságos</strong>: csak olvas, AWS-erőforrást nem hoz létre
és nem módosít. Az egyetlen írás a state-zár (DynamoDB lock), ami a futás
végén magától feloldódik. Élesíteni csak a <code>terraform apply</code> élesít - azt ez
az útmutató NEM tartalmazza.</p>
<hr>
<h2>3. AWS-hitelesítés beállítása</h2>
<h3>3.1 AWS CLI telepítése (Ubuntu, x86_64)</h3>
<pre class="doc-code"><code class="language-bash">cd /tmp
curl "https://awscli.amazonaws.com/awscli-exe-linux-x86_64.zip" -o awscliv2.zip
unzip awscliv2.zip
sudo ./aws/install
aws --version
</code></pre>
<p>(Ha nincs <code>unzip</code>: <code>sudo apt install unzip</code>.)</p>
<h3>3.2 Bejelentkezés - válassz EGYET</h3>
<p>Olyan identitás kell, ami <strong>olvashatja</strong> a dev erőforrásokat (VPC, RDS, ECS,
ElastiCache, IAM, CloudWatch, Secrets Manager, S3), valamint a state bucketet
és a lock táblát. A legegyszerűbb a <code class="doc-ref" title="booker-infra/README.md">booker-infra README</code></p>
<ol>
<li>pontjában említett erős jogú ("bootstrap") identitás.</li>
</ol>
<p><strong>a) IAM Identity Center (SSO) - ajánlott, ha van beállítva:</strong></p>
<pre class="doc-code"><code class="language-bash">aws configure sso
# Kérdezi: SSO start URL, SSO régió, majd böngészőben jóváhagyod,
# utána kiválasztod az accountot és a role-t. Profilnévnek adj pl.: monitoring
aws sso login --profile monitoring
export AWS_PROFILE=monitoring
</code></pre>
<p><strong>b) IAM user access key-jel (ha nincs SSO):</strong></p>
<p>Az AWS konzolban: IAM → Users → (a user) → Security credentials → Create
access key → "Command Line Interface (CLI)". Utána:</p>
<pre class="doc-code"><code class="language-bash">aws configure --profile monitoring
# AWS Access Key ID:     &lt;a konzolban kapott kulcs&gt;
# AWS Secret Access Key: &lt;a konzolban kapott titok&gt;
# Default region name:   eu-central-1
# Default output format: json
export AWS_PROFILE=monitoring
</code></pre>
<p>A kulcsot soha ne írd be fájlba a repóban, és ne küldd el chatben sem.</p>
<h3>3.3 Ellenőrzés</h3>
<pre class="doc-code"><code class="language-bash">aws sts get-caller-identity
</code></pre>
<p>Ha kiírja az account ID-t és az ARN-t, a hitelesítés működik. Az
<code>export AWS_PROFILE=monitoring</code>-t minden új terminálban újra meg kell adni (vagy
tedd be a <code>~/.bashrc</code>-be).</p>
<hr>
<h2>4. Backend (state tárolás) beállítása</h2>
<p>A <code class="doc-ref" title="booker-infra-dev/versions.tf">booker-infra-dev/versions.tf</code> <code>backend "s3"</code>
blokkjában az értékek ki vannak kommentezve - ezeket az <code>init</code>-nek
kapcsolóként adjuk át, a fájlt nem kell módosítani.</p>
<h3>4.1 Létezik már a state bucket?</h3>
<pre class="doc-code"><code class="language-bash">aws s3api head-bucket --bucket booker-terraform-state --region eu-central-1 &amp;&amp; echo "LÉTEZIK"
</code></pre>
<ul>
<li>Ha kiírja, hogy <strong>LÉTEZIK</strong> → folytasd a <strong>4.2</strong> ponttal.</li>
<li>Ha hibát ad (<code>404</code>/<code>Not Found</code>) → a state bucket még nincs létrehozva.
Válassz a <strong>4.3</strong> (ajánlott) vagy a <strong>4.4</strong> pont közül.</li>
</ul>
<p>(Ha a hiba <code>403 Forbidden</code>, a bucket létezik, de a bejelentkezett
identitásnak nincs rá joga - a 3.2 pontban másik identitás kell.)</p>
<h3>4.2 Init a meglévő state-tel</h3>
<pre class="doc-code"><code class="language-bash">cd ~/Home/www/booker-infra-dev
terraform init -reconfigure \
  -backend-config="bucket=booker-terraform-state" \
  -backend-config="key=booker-infra-dev/development.tfstate" \
  -backend-config="region=eu-central-1" \
  -backend-config="dynamodb_table=booker-terraform-locks" \
  -backend-config="encrypt=true"
</code></pre>
<p>A <code>-reconfigure</code> azért kell, mert a könyvtár korábban backend nélkül
(<code>-backend=false</code>) volt inicializálva a <code>terraform validate</code>-hez.</p>
<h3>4.3 A state bucket létrehozása (egyszeri, ez MÁR létrehoz erőforrást)</h3>
<p>A <code class="doc-ref" title="booker-infra/bootstrap">booker-infra/bootstrap</code> modul hozza létre a
<code>booker-terraform-state</code> S3 bucketet és a <code>booker-terraform-locks</code> DynamoDB
táblát (havi költsége gyakorlatilag nulla). Ez <code>apply</code>, tehát valódi AWS
erőforrást hoz létre - csak akkor futtasd, ha ezt szeretnéd:</p>
<pre class="doc-code"><code class="language-bash">cd ~/Home/www/booker-infra/bootstrap
terraform init
terraform plan      # nézd át: 1 bucket (+ beállításai) és 1 DynamoDB tábla
terraform apply
</code></pre>
<p>Utána folytasd a <strong>4.2</strong> ponttal.</p>
<h3>4.4 Csak egy előnézet, state bucket nélkül</h3>
<p>Ha még semmit nem akarsz létrehozni az AWS-ben, a plan futtatható helyi,
üres state-re is. Ilyenkor azt mutatja meg, mit hozna létre a Terraform a
nulláról. Egy ideiglenes override fájl kell hozzá (a <code>.gitignore</code> kihagyja,
nem kerülhet véletlenül commitba):</p>
<pre class="doc-code"><code class="language-bash">cd ~/Home/www/booker-infra-dev
cat &gt; backend_override.tf &lt;&lt;'EOF'
terraform {
  backend "local" {}
}
EOF
terraform init -reconfigure
</code></pre>
<p>Ha végeztél, töröld: <code>rm backend_override.tf</code>, és a valódi backendhez majd
a 4.2 pont szerint inicializálj újra.</p>
<hr>
<h2>5. <code>terraform.tfvars</code> létrehozása</h2>
<pre class="doc-code"><code class="language-bash">cd ~/Home/www/booker-infra-dev
cp terraform.tfvars.example terraform.tfvars
</code></pre>
<p>A <code>terraform.tfvars</code> <code>.gitignore</code>-olt, sosem kerül verziókezelésbe. Nyisd meg,
és állítsd be:</p>
<pre class="doc-code"><code class="language-hcl">aws_region   = "eu-central-1"
environment  = "development"
project_name = "monitoring"

# Szűkítsd a saját IP-dre (lekérdezés: curl -s https://checkip.amazonaws.com):
dev_allowed_cidr = "0.0.0.0/0"

# EZ KELL ahhoz, hogy a CI deploy role (és vele a deploy.sh-hoz szükséges
# ecs:RunTask / rds / elasticache jogok) egyáltalán bekerüljön a planbe -
# üres listánál a role létre sem jön:
github_repositories = [
  "csabafarkas850404-rgb/booker",
  "csabafarkas850404-rgb/booker-node",
]

log_retention_days = 7
</code></pre>
<p><strong>GitHub OIDC provider</strong> (accountonként csak egy lehet ugyanarra az URL-re):</p>
<pre class="doc-code"><code class="language-bash">aws iam list-open-id-connect-providers
</code></pre>
<ul>
<li>Ha a listában van <code>token.actions.githubusercontent.com</code> → hagyd
<code>create_github_oidc_provider = false</code>, és a <code>github_oidc_provider_arn</code>-be
másold be a kiírt ARN-t.</li>
<li>Ha üres a lista (még a production booker-infra sincs felhúzva) →
<code>create_github_oidc_provider = true</code>, a <code>github_oidc_provider_arn</code> maradhat
<code>""</code>.</li>
</ul>
<hr>
<h2>6. A plan futtatása</h2>
<pre class="doc-code"><code class="language-bash">cd ~/Home/www/booker-infra-dev
terraform plan -out=dev.tfplan
</code></pre>
<p>A végén egy összesítő sor jelenik meg, pl.
<code>Plan: 42 to add, 0 to change, 0 to destroy.</code></p>
<ul>
<li><strong>Üres (4.4-es) state-nél</strong> minden <code>to add</code> lesz - ez várható.</li>
<li><strong>Meglévő infránál</strong> a változásokat érdemes átnézni. A 2026-09-28-i
módosításokból ezek jelennek meg:
<ul>
<li><code>aws_iam_role_policy.ci_deploy</code> - új jogok: <code>ecs:RunTask</code>,
<code>ecs:DescribeTasks</code>, <code>logs:GetLogEvents</code>, <code>rds:Describe*</code>,
<code>elasticache:DescribeReplicationGroups</code>;</li>
<li><code>aws_iam_role_policy.app_task</code> (az app DynamoDB-jogai): a <code>notifications</code> tábla;</li>
<li><code>aws_ecs_task_definition.web</code>: <code>SESSION_DRIVER=redis</code>.</li>
</ul>
</li>
<li><strong>Figyelj a <code>destroy</code> / <code>must be replaced</code> sorokra</strong>: ezek adatvesztéssel
járhatnak (pl. egy RDS instance cseréje). Ha ilyet látsz, NE futtass
<code>apply</code>-t, előbb nézzük át együtt.</li>
</ul>
<p>A <code>dev.tfplan</code> fájl bináris és érzékeny adatot tartalmazhat - a <code>.gitignore</code>
kihagyja (<code>*.tfplan</code>, <code>*-plan.txt</code>), de ha nem kell, töröld
(<code>rm dev.tfplan</code>). Szöveges mentés az átnézéshez:</p>
<pre class="doc-code"><code class="language-bash">terraform show -no-color dev.tfplan &gt; dev-plan.txt
</code></pre>
<hr>
<h2>7. Gyakori hibák</h2>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Hibaüzenet</th>
<th>Ok / teendő</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>No valid credential sources found</code></td>
<td>Nincs AWS-hitelesítés - 3. pont, és <code>export AWS_PROFILE=monitoring</code>.</td>
</tr>
<tr>
<td><code>Backend initialization required</code></td>
<td>Az <code>init</code> nem futott le a backenddel - 4.2 vagy 4.4 pont.</td>
</tr>
<tr>
<td><code>Error loading state: ... NoSuchBucket</code></td>
<td>Nincs state bucket - 4.3 vagy 4.4 pont.</td>
</tr>
<tr>
<td><code>Error acquiring the state lock</code></td>
<td>Egy korábbi futás zárva hagyta: ha biztosan nem fut más plan/apply, <code>terraform force-unlock &lt;LOCK_ID&gt;</code>.</td>
</tr>
<tr>
<td><code>ExpiredToken</code> (SSO)</td>
<td>Lejárt a bejelentkezés: <code>aws sso login --profile monitoring</code>.</td>
</tr>
</tbody>
</table></div>

