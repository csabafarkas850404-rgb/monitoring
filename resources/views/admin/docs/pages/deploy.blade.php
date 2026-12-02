@include('admin.docs.partials.aws-ref', ['services' => ['deploy', 'sqs', 'dynamodb']])
<p>Ugyanez a felállás érvényes a <strong>base-saas</strong> és a <strong>booker-node</strong> repóra is -
mindkettő saját workflow-kkal, de azonos branch-nevekkel, kapcsolókkal és
szabályokkal. Az alábbi fájlnevek a base-saas repóra vonatkoznak
(<code>.github/workflows/</code>), a booker-node-ban ugyanezek a nevek.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Branch</th>
<th>Mire való</th>
<th>Hová deployol</th>
<th>Becsült AWS költség</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>main</code></td>
<td>A napi fejlesztés ide megy.</td>
<td><strong>Sehová</strong> - csak tesztel</td>
<td>-</td>
</tr>
<tr>
<td><code>development</code></td>
<td>Pre-prod / teszt környezet: élesszerű infrán végigtesztelni.</td>
<td><code class="doc-ref" title="booker-infra-dev">booker-infra-dev</code> (<code>booker-development</code> ECS cluster)</td>
<td>kb. <strong>$95-105/hó</strong> (lásd <a href="{{ route('admin.docs.aws-costs') }}">{{ __('admin-docs.pages.aws-costs.title', [], 'hu') }}</a>)</td>
</tr>
<tr>
<td><code>production</code></td>
<td>Éles rendszer.</td>
<td><code class="doc-ref" title="booker-infra">booker-infra</code> (<code>booker-production</code> ECS cluster)</td>
<td>méretprofil szerint: starter kb. <strong>$210-240/hó</strong>, growth kb. <strong>$375-425/hó</strong>, scale kb. <strong>$700-850/hó</strong> (lásd <a href="{{ route('admin.docs.aws-costs') }}">{{ __('admin-docs.pages.aws-costs.title', [], 'hu') }}</a>)</td>
</tr>
</tbody>
</table></div>
<h2>Mi indul el, ha...</h2>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Esemény</th>
<th>Workflow</th>
<th>Mit csinál</th>
</tr>
</thead>
<tbody>
<tr>
<td>push a <code>main</code>-re</td>
<td><code class="doc-ref" title=".github/workflows/tests.yml">tests.yml</code></td>
<td>Teljes tesztcsomag, öt job: Security audit (külön sor lent), PHPUnit (MySQL, Redis, DynamoDB Local, PostGIS service-konténerekkel; előtte Pint kódstílus-ellenőrzés és Larastan statikus elemzés (<code>vendor/bin/phpstan analyse</code>, új hibára bukik), utána pcov-lefedettség 84%-os minimummal, lásd <code>.github/scripts/coverage-threshold.php</code>; a fájlonkénti <code>clover.xml</code> a futás oldaláról a <code>coverage-clover</code> artifactként letölthető, bukó futásnál is; a környezet-előkészítés a <code>_test</code> DynamoDB-táblákat és a <code>user_locations_test</code> PostGIS-táblát is létrehozza), Production image (a <code>docker/production/Dockerfile</code> build-je + smoke test: <code>/up</code>, <code>/login</code>, a Vite assetek tömörítése/cache-fejléce), Vitest, Dusk. Semmit nem deployol.</td>
</tr>
<tr>
<td>push a <code>main</code>-re</td>
<td><code class="doc-ref" title=".github/workflows/open-development-pr.yml">open-development-pr.yml</code></td>
<td>Megnyitja (vagy nyitva hagyja) a <code>main -&gt; development</code> PR-t - <strong>csak ha a <code>DEPLOY_DEVELOPMENT_ENABLED</code> kapcsoló be van kapcsolva</strong> (lásd lent).</td>
</tr>
<tr>
<td>push a <code>main</code>-re</td>
<td><code class="doc-ref" title=".github/workflows/open-production-pr.yml">open-production-pr.yml</code></td>
<td>Ugyanez <code>main -&gt; production</code> irányba, a <code>DEPLOY_PRODUCTION_ENABLED</code> kapcsolóval.</td>
</tr>
<tr>
<td>naponta 05:17 UTC, kézi indítás</td>
<td><code class="doc-ref" title=".github/workflows/security-audit.yml">security-audit.yml</code></td>
<td>Függőségek és PHP-verzió ellenőrzése: <code>composer audit --locked --abandoned=fail</code>, <code>npm audit --audit-level=low</code>, és a futó PHP legalább a <code>composer.json</code> <code>extra.base-saas.minimum-php-version</code> értéke (<code>.github/scripts/check-php-version.php</code>). A tests.yml is hívja (<code>workflow_call</code>), ezért sérülékeny függőséggel vagy elavult PHP-val sem teszt-, sem deploy-futás nem megy át; az ütemezett futás azt az esetet fogja meg, amikor új advisory jelenik meg kódváltozás nélkül.</td>
</tr>
<tr>
<td>PR nyitása/frissítése (a cél <code>development</code>/<code>production</code> KIVÉTELÉVEL)</td>
<td>tests.yml</td>
<td>Ugyanaz a tesztcsomag a PR fejére.</td>
</tr>
<tr>
<td>a <code>main -&gt; development</code> / <code>main -&gt; production</code> PR frissül</td>
<td>-</td>
<td><strong>Nem fut teszt</strong> (<code>branches-ignore</code>): a PR feje maga a <code>main</code>, amit a push-futás ugyanazon a commiton már letesztelt.</td>
</tr>
<tr>
<td>PR megnyitása kézzel, lezárása, merge-e</td>
<td><code class="doc-ref" title=".github/workflows/telegram-pr-notify.yml">telegram-pr-notify.yml</code></td>
<td>Telegram értesítés (<code>TELEGRAM_BOT_TOKEN</code>/<code>TELEGRAM_CHAT_ID</code> secret nélkül csendben kihagyja).</td>
</tr>
<tr>
<td>push a <code>development</code>-re (a PR merge-e is az)</td>
<td><code class="doc-ref" title=".github/workflows/deploy-development.yml">deploy-development.yml</code></td>
<td>Tesztek, majd build + deploy a dev infrára (lásd lent).</td>
</tr>
<tr>
<td>push a <code>production</code>-re (a PR merge-e is az)</td>
<td><code class="doc-ref" title=".github/workflows/deploy-production.yml">deploy-production.yml</code></td>
<td>Tesztek, majd build + deploy az éles infrára.</td>
</tr>
</tbody>
</table></div>
<h2>Hogyan keletkeznek a PR-ok</h2>
<p>A deploy-PR-eket nem ember nyitja, hanem az <code>open-development-pr.yml</code> és az
<code>open-production-pr.yml</code> workflow, minden <code>main</code>-re érkező push után:</p>
<ol>
<li><code>gh pr list</code>-tel megnézi, van-e már nyitott <code>main -&gt; development</code>
(ill. <code>-&gt; production</code>) PR.</li>
<li>Ha van, nem csinál semmit: a PR feje maga a <code>main</code> branch, tehát a
nyitott PR <strong>automatikusan tartalmazza</strong> a <code>main</code> minden új commitját.
Mindig egyetlen, folyamatosan frissülő deploy-PR van célbranchenként.</li>
<li>Ha nincs (pl. az előzőt épp mergelted), <code>gh pr create</code>-tel nyit egy
újat "Deploy: main -&gt; development" címmel, és Telegram értesítést küld.</li>
</ol>
<p>A PR-t a workflow a beépített <code>GITHUB_TOKEN</code>-nel nyitja. Ehhez a repó
beállításaiban engedélyezni kell: Settings &gt; Actions &gt; General &gt; "Allow
GitHub Actions to create and approve pull requests". A GitHub szabálya
szerint a <code>GITHUB_TOKEN</code>-nel nyitott PR maga nem indít újabb workflow-t -
ezért küldi a Telegram üzenetet maga a PR-nyitó workflow, nem a
telegram-pr-notify.yml.</p>
<h3>Kapcsolók</h3>
<p>A PR-nyitás repó-szintű Actions változókkal kapcsolható (Settings &gt; Secrets
and variables &gt; Actions &gt; <strong>Variables</strong>):</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Változó</th>
<th>Hatás</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>DEPLOY_DEVELOPMENT_ENABLED</code> = <code>true</code></td>
<td>megnyílik a <code>main -&gt; development</code> PR</td>
</tr>
<tr>
<td><code>DEPLOY_PRODUCTION_ENABLED</code> = <code>true</code></td>
<td>megnyílik a <code>main -&gt; production</code> PR</td>
</tr>
</tbody>
</table></div>
<p>Ha a változó nincs beállítva (vagy nem <code>true</code>), a PR-nyitó job "skipped"
állapotú, Actions-percet nem fogyaszt. Akkor kapcsold be, amikor az adott
AWS környezet fel van húzva és a deploy-hoz szükséges változók/secretek
(lásd lent) be vannak állítva - addig egy merge csak egy biztosan elbukó
deploy-t indítana.</p>
<h2>Hogyan kerül ki a kód a development / production környezetbe</h2>
<p>A deploy mindig egy tudatos lépés: a deploy-PR <strong>merge-e</strong> (pl. a GitHub
mobil appból) push-t generál a célbranchre, és az indítja a deploy
workflow-t. Kézzel is ki lehet váltani: <code>git push origin main:development</code>
(ill. <code>main:production</code>).</p>
<p>A deploy workflow két jobból áll:</p>
<ol>
<li><strong>Test</strong> - ugyanaz a tests.yml (<code>workflow_call</code>), a célbranch commitján.</li>
<li><strong>Build &amp; deploy</strong> (<code>needs: test</code> - piros tesztnél semmi nem
deployolódik, a régi konténerek futnak tovább):
<ol>
<li>AWS hitelesítés OIDC-vel (nincs tárolt AWS kulcs): a
<code>booker-development-ci-deploy</code>, ill. <code>booker-production-ci-deploy</code>
IAM role-t veszi fel (lásd booker-infra-dev / booker-infra <code>iam.tf</code>).</li>
<li>Docker image build a <code>docker/production/Dockerfile</code>-ból, push az ECR
<code>base-saas</code> repóba a commit SHA-jával tagelve.</li>
<li>Checkout a <strong>booker-commands</strong> repóból (ECS task definitionök +
<code>deploy/deploy.sh</code>), majd a <code>deploy.sh</code>:
<ul>
<li>regisztrálja az új task definitionöket (placeholder behelyettesítés);</li>
<li>egy egyszeri ECS taskban lefuttatja a migrációkat
(<code>php artisan migrate --force --isolated</code>) az új image-dzsel - ha ez
elbukik, a service-ek nem frissülnek;</li>
<li>developmenten ugyanott a <code>dynamodb:create-tables</code>-t is
(<code>DYNAMODB_CREATE_TABLES=true</code>, <code>development_</code> tábla-előtag);</li>
<li>frissíti az ECS service-eket: web, queue-worker, scheduler, élesben a
stripe-webhook is (developmenten <code>DEPLOY_STRIPE_WEBHOOK=false</code>).</li>
</ul>
</li>
</ol>
</li>
</ol>
<p>A booker-node deploy-ja ugyanígy épül fel, csak a saját repójában lévő
<code>deploy/deploy.sh</code> egyetlen ECS service-t frissít.</p>
<h3>Mi kell a deploy-hoz a GitHub repó beállításaiban</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Hol</th>
<th>Név</th>
<th>Kell hozzá</th>
</tr>
</thead>
<tbody>
<tr>
<td>Variables</td>
<td><code>AWS_ACCOUNT_ID</code>, <code>AWS_REGION</code></td>
<td>mindkét környezet</td>
</tr>
<tr>
<td>Variables</td>
<td><code>DEV_ECS_CLUSTER</code>, <code>DEV_APP_URL</code>, <code>DEV_APP_EXTRA_ENV_JSON</code> (opcionális)</td>
<td>development</td>
</tr>
<tr>
<td>Variables</td>
<td><code>ECS_CLUSTER</code>, <code>APP_URL</code>, <code>QUEUE_CONNECTION</code>, <code>SQS_QUEUE</code>, <code>MAIL_MAILER</code>, <code>MAIL_FROM_ADDRESS</code>, <code>MAIL_FROM_NAME</code>, <code>APP_NAME</code>, <code>LOG_LEVEL</code>, <code>ALLOW_LOG_MAILER</code>, <code>MAIL_ERROR_ADDRESSES</code>, <code>ACCOUNTANT_ADDRESSES</code>, <code>TRUST_COUNTRY_HEADER</code>, <code>AWS_AVATARS_URL</code>, <code>AWS_PUBLIC_CDN_URL</code>, <code>APP_EXTRA_ENV_JSON</code></td>
<td>production (az első három után szereplők közül a queue/mail/CDN változók üresen a <code>deploy.sh</code> alapértékét kapják; az <code>APP_EXTRA_ENV_JSON</code> opcionális extra env-ek JSON objektuma, lásd <a href="{{ route('admin.docs.aws') }}#aws-env">AWS oldal</a>)</td>
</tr>
<tr>
<td>Secrets</td>
<td><code>BOOKER_COMMANDS_PAT</code></td>
<td>mindkét deploy (a booker-commands checkout)</td>
</tr>
<tr>
<td>Secrets</td>
<td><code>TESTING_BASIC_AUTH_USER</code>, <code>TESTING_BASIC_AUTH_PASSWORD</code></td>
<td>production (tesztelési fázis jelszava)</td>
</tr>
<tr>
<td>Secrets</td>
<td><code>TELEGRAM_BOT_TOKEN</code>, <code>TELEGRAM_CHAT_ID</code></td>
<td>opcionális értesítések</td>
</tr>
</tbody>
</table></div>
<h2>GitHub költség</h2>
<p>Maga a PR (nyitás, frissítés, merge) ingyenes - költséget csak a GitHub
Actions futási ideje jelent. A repó privát, ezért a futások a fiók havi
ingyenes Actions-keretéből fogynak (Free csomagban 2000 perc/hó Linux
runneren). A GitHub jobonként, felfelé kerekített percekben számol. Ha a
keret elfogy, alapértelmezett ($0-s) költéskorlát mellett a futások
leállnak, nem keletkezik számla.</p>
<p>Mért fogyasztás (2026-10-01 - 10-06, base-saas repó): 230 perc 14 push alatt,
ebből 104 perc a nyitott <code>main -&gt; development</code> PR miatti második
Tests-futás volt - ezt szünteti meg a deploy-PR-ek <code>branches-ignore</code>-ja.
Egy <code>main</code> push ezután kb. 7-8 perc volt (PHPUnit ~3, Dusk ~3, Vitest ~1, a
kikapcsolt PR-nyitók 0) - a Production image job azóta jött hozzá, ennek
idejét még nem mértük.</p>
<p>Minden jobnak van <code>timeout-minutes</code> korlátja (PHPUnit 15, Production image
20, Vitest 10, Dusk 15, deploy 45, PR-nyitó és Telegram-értesítő 5 perc), mert
a GitHub alapértéke 6 óra: egy beragadt futás (2026-10-06, egy booker-node
teszt) addig fogyasztaná a havi Actions-keretet.</p>
<h2>Jelenlegi állapot (2026-10-06)</h2>
<ul>
<li>A <code>development</code> és a <code>production</code> branch állapotát a környezetek oldalai írják le (<a href="{{ route('admin.docs.deploy-development') }}">{{ __('admin-docs.pages.deploy-development.title', [], 'hu') }}</a>, <a href="{{ route('admin.docs.deploy-production') }}">{{ __('admin-docs.pages.deploy-production.title', [], 'hu') }}</a>).</li>
<li>A PR-nyitó kapcsolók (<code>DEPLOY_DEVELOPMENT_ENABLED</code>, <code>DEPLOY_PRODUCTION_ENABLED</code>) nincsenek beállítva, tehát nem nyílik új deploy-PR.</li>
</ul>
<h2>Kapcsolódó repók</h2>
<ul>
<li><strong>booker-commands</strong>: a Laravel ECS task definitionök + <code>deploy.sh</code>, ezt
mindkét base-saas deploy workflow checkoutolja.</li>
<li><strong>booker-infra</strong> (<code>master</code> branch) / <strong>booker-infra-dev</strong> (ugyanaz a
GitHub repó, <code>main</code> branch): Terraform - ezeket nem CI deployolja, hanem
kézi <code>terraform apply</code>.</li>
</ul>

@include('admin.docs.partials.aws-environments')
