@include('admin.docs.partials.aws-ref', ['services' => ['cost']])
<p>Cél: lekérdezhetővé tenni az AWS-fiók havi költségét (Fargate, Aurora/RDS,
DynamoDB stb.), hogy egy admin nézeten szembe lehessen állítani az adott
hónap Stripe-bevételével. <strong>Döntés (2026-09-17): a bevétel-oldalon a
BRUTTÓ szám (sikeres tranzakciók összege, Stripe-díj/visszatérítés levonása
előtt) megy szembe az AWS-költséggel</strong> - ez már most is számolható a
meglévő <code>App\Services\DailyStatsService</code>-ből (a <code>daily_stats</code> archívumból), nem igényel új integrációt. Az AWS-oldali
<code>App\Services\AwsCostService</code> és az admin nézet (<a href="{{ route('admin.docs.admin-aws-cost') }}">{{ __('admin-docs.pages.admin-aws-cost.title', [], 'hu') }}</a>,
<code>/admin/aws-cost</code>) <strong>megvan</strong> - ennek a dokumentumnak a lépéseit kell AWS-oldalon elintézni ahhoz, hogy
az oldal adatot mutasson.</p>
<blockquote class="doc-note">
<p>⚠️ <strong>Lokális teszteléskor ez nem mérvadó.</strong> A lokál Docker Compose-os
környezet (DynamoDB Local, lokál MySQL konténer) semmilyen valós AWS
költséget nem generál - a Cost Explorer API mindig a TELJES AWS FIÓK
(bármi, ami ott tényleg fut) költségét adja vissza, a lokál konténerekről
nem is tud. A hívás maga read-only (nem hoz létre/módosít semmit AWS-en,
csak $0.01/kérés díjjal jár - lásd 4. pont), tehát lokálból kipróbálni
nem veszélyes, de a visszakapott szám csak akkor lesz ÉRDEMI (azaz
tényleg ahhoz a forgalomhoz kapcsolódik, amit a Stripe-bevétel mér), ha
a lekérdezett AWS fiók a pre-production vagy production infrastruktúrát
futtatja.</p>
</blockquote>
<hr>
<h2>1. Cost Explorer bekapcsolása (egyszeri lépés, ~24 óra alatt éles)</h2>
<ol>
<li>AWS Console → <strong>Billing and Cost Management</strong> → <strong>Cost Explorer</strong>.</li>
<li>Ha még nincs bekapcsolva: <strong>"Enable Cost Explorer"</strong>.</li>
<li>Az adat kb. 24 óra alatt jelenik meg (visszamenőleg is, jellemzően az
elmúlt pár hónapra) - ha most kapcsolod be, ne várd, hogy azonnal
lekérdezhető legyen.</li>
</ol>
<h2>2. Dedikált, csak-olvasás IAM jogosultság</h2>
<p><strong>Alapelv (lásd <code class="doc-ref" title="booker-infra/AWS.md">booker-infra/AWS.md</code> 0. pont):
minden komponens a lehető legkevesebb jogot kapja.</strong> A billing-adat
lekérdezéséhez szükséges <code>ce:GetCostAndUsage</code>/<code>ce:GetDimensionValues</code> jogot
<strong>NE</strong> add hozzá a meglévő, DynamoDB/S3-hoz használt kulcshoz/role-hoz -
legyen önálló, csak ezt tudó jogosultság:</p>
<pre class="doc-code"><code class="language-json">{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Effect": "Allow",
      "Action": [
        "ce:GetCostAndUsage",
        "ce:GetDimensionValues"
      ],
      "Resource": "*"
    }
  ]
}
</code></pre>
<p>(A Cost Explorer API nem támogat resource-szintű ARN-megkötést - a
<code>"Resource": "*"</code> itt elkerülhetetlen, az <code>Action</code> lista maga a szűk kör.)</p>
<h3>2.1 Lokál teszteléshez - dedikált IAM user, statikus kulccsal</h3>
<ol>
<li>AWS Console → IAM → Users → Create user, pl. <code>booker-dev-cost-explorer</code>.</li>
<li>Csak programmatic access (console login nem kell).</li>
<li>A fenti policy csatolása.</li>
<li>Access key + secret generálása, ÚJ env-változók alá (NE az
<code>AWS_ACCESS_KEY_ID</code>/<code>AWS_SECRET_ACCESS_KEY</code> alá, mert azt már a
DynamoDB/S3 kliensek használják):
<pre class="doc-code"><code>AWS_COST_EXPLORER_ENABLED=true
AWS_COST_EXPLORER_KEY=
AWS_COST_EXPLORER_SECRET=
AWS_COST_EXPLORER_REGION=us-east-1
</code></pre>
(A Cost Explorer API csak <code>us-east-1</code>-ben érhető el, függetlenül attól,
melyik régióban futnak a többi erőforrás.)</li>
</ol>
<h3>2.2 Production/pre-production - a meglévő ECS task role-on</h3>
<p>Élesben a monitoring már task role-lal fut, statikus kulcs nélkül (lásd
<code class="doc-ref" title="booker-infra/AWS.md">booker-infra/AWS.md</code> 1.1 pont,
<code>booker-app-task-role</code>) - itt <strong>nem</strong> kell új IAM user, csak a fenti két
action hozzáadása a meglévő <code>booker-app-task-policy</code>-hoz (a booker-infra
Terraform configjában egy sor módosítás - a Terraform state-et nézd át,
mielőtt kézzel a konzolon módosítanád).</p>
<h2>3. (Opcionális) Cost allocation tag, ha az AWS fiók TÖBB projektet is futtat</h2>
<p>Ha az AWS fiókban a Monitoring-en kívül más projekt/alkalmazás is fut, a
szolgáltatás-szintű bontás (pl. "Amazon DynamoDB") NEM különíti el, hogy
abból mennyi a monitoring saját költsége - ehhez minden erőforrást (ECS
service/task definition, Aurora cluster, DynamoDB táblák) egy közös taggel
(pl. <code>Project=monitoring</code>) kell megjelölni, ÉS a Billing konzolban
(Billing → Cost Allocation Tags) ezt a taget aktiválni - ez is kb. 24 órát
vesz igénybe, mire a Cost Explorerben <code>GroupBy: TAG</code> dimenzióként
megjelenik.</p>
<p>Ha a fiókban csak a monitoring fut, ez a lépés kihagyható - elég a
szolgáltatás-szintű (<code>SERVICE</code>) bontás.</p>
<h2>4. Mit ad vissza az API, milyen granularitásban</h2>
<ul>
<li><code>GetCostAndUsage</code>: <code>Granularity</code> = <code>DAILY</code> vagy <code>MONTHLY</code> (a <code>HOURLY</code>
csak az elmúlt 14 napra, külön aktiválás + felár - ehhez a riporthoz nem
kell).</li>
<li><code>GroupBy: [{"Type": "DIMENSION", "Key": "SERVICE"}]</code> - szolgáltatásonkénti
bontás (Fargate/ECS, Aurora/RDS, DynamoDB stb. külön sorban).</li>
<li>Historikus adat API-n át jellemzően ~12 hónapra visszamenőleg kérdezhető
le, kb. 24 órás csúszással (nem valós idejű).</li>
<li>Minden <code>GetCostAndUsage</code>/<code>GetDimensionValues</code> hívás $0.01 - ezért az app
NEM hívja oldalbetöltésenként és nem is ütemezve: csak az admin gombnyomására
(megerősítéssel) kérdezi le a hónapot, és az eredményt eltárolja (lásd az 5. pontot).</li>
</ul>
<h2>5. Kódoldali megvalósítás</h2>
<p>A kód megvan, a fenti AWS-lépések után azonnal használható:</p>
<ul>
<li><code>App\Services\AwsCostService</code> - a <code>Aws\CostExplorer\CostExplorerClient</code>-et
hívja (a <code>aws/aws-sdk-php</code> csomag már a projekt függősége, ugyanaz, amit
a DynamoDB-kliensek is használnak), <code>GetCostAndUsage</code> hónap-
granularitással, <code>SERVICE</code> szerinti bontással. A hívások fizetősek, ezért az AWS-t <strong>csak az admin gombnyomása</strong> hívja (megerősítéssel), az eredmény hónaponként eltárolódik, az oldal megnyitása nem hív AWS-t.
Konfiguráció: <code class="doc-ref" title="config/aws-cost.php">config/aws-cost.php</code>.</li>
<li>Admin nézet: <code>/admin/aws-cost</code> (Pénzügy menücsoport, BillingAdmin és Superadmin) - egy kiválasztott hónapra
az AWS összes költsége szolgáltatásonként VS. a <code>DailyStatsService</code>-ből jövő bruttó Stripe-bevétel
(sikeres tranzakciók összege pénznemenként). Leírás: <a href="{{ route('admin.docs.admin-aws-cost') }}">{{ __('admin-docs.pages.admin-aws-cost.title', [], 'hu') }}</a>.</li>
<li>Környezeti változók (<code>.env.example</code>): <code>AWS_COST_EXPLORER_ENABLED</code>, <code>AWS_COST_EXPLORER_KEY</code>/<code>_SECRET</code>/<code>_REGION</code>,
opcionálisan a 3. pont szerinti <code>AWS_COST_EXPLORER_TAG_KEY</code>/<code>_VALUE</code> és <code>AWS_COST_EXPLORER_STORED_DAYS</code> (az eltárolt eredmény élettartama).</li>
<li><strong>Development/production:</strong> az ECS task role-ra kerül a 2.2 pont szerinti két jog - a <code>booker-infra</code> és a
<code>booker-infra-dev</code> <code>iam.tf</code>-je tartalmazza (<code>CostExplorerReadOnly</code> statement), <code>terraform apply</code> után él -,
<code>AWS_COST_EXPLORER_ENABLED=true</code> mellett a kulcs maradjon üres.</li>
</ul>
