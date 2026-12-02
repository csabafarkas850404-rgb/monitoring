@include('admin.docs.partials.aws-ref', ['services' => ['monitoring', 'databases', 'redis', 'sqs', 'ses', 'env']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>Az AWS monitorozás oldal az éles infrastruktúra <strong>élő állapotát</strong> mutatja egy helyen: a webszerverek, a háttérfeladat-feldolgozó (queue worker), az ütemező (scheduler), a terheléselosztó, az adatbázisok (Aurora, helyadatbázis), a Redis gyorsítótár, a DynamoDB, az SQS üzenetsor és az e-mail-küldés (SES) legfontosabb mérőszámait az elmúlt három órából. Mindegyik komponens zöld (rendben), sárga (figyelmeztetés) vagy piros (kritikus) állapotot kap a beállított küszöbök alapján. Mellette üzemeltetési útmutató és egy <strong>AI tanácsadó</strong> segít értelmezni a számokat és eldönteni a teendőt.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Ha az oldal lassú vagy hibás, és gyorsan látni akarod, melyik komponens túlterhelt (CPU, memória, adatbázis-kapcsolatok, 5xx hibák).</li>
<li>Kampány, kiadás vagy hirtelen forgalomnövekedés után, hogy a rendszer bírja-e.</li>
<li>Kapacitás-tervezéshez (kell-e több szerver, nagyobb adatbázis), az AI tanácsadó segítségével.</li>
<li>Rendszeres (pl. heti) egészség-ellenőrzésként.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Nyisd meg az oldalt: komponensenként kártyán látod a metrikákat, az aktuális és a csúcsértéket, az állapotot, és az ECS-szolgáltatásoknál a futó/kívánt/induló taskok számát.</li>
<li>Az adatok rövid ideig (alapból 60 mp) gyorsítótárban vannak; a <strong>Frissítés</strong> gombbal azonnali, friss lekérdezést kérhetsz.</li>
<li>Piros/sárga komponensnél olvasd el az adott szervertípushoz tartozó üzemeltetési útmutatót (mit érdemes nézni és tenni).</li>
<li>Az AI tanácsadónak szabadon feltehetsz kérdést (pl. "miért magas a Redis memória?", "elbírja-e az Aurora a dupla forgalmat?"). A válasz az aktuális metrikákra támaszkodik, de becslés, nem garancia.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Az oldal <strong>csak olvas</strong> az AWS-ből, nem módosít infrastruktúrát. Az AI tanácsadó tanácsot ad, de nem hajt végre semmit.</li>
<li>Minden lekérdezés AWS CloudWatch API-hívás, ami <strong>költséggel jár</strong>; ezért van a gyorsítótár.</li>
<li>Az AI tanácsadó használata az AI token-keretet terheli (lásd <a href="{{ route('admin.docs.admin-ai-usage') }}">AI token használat</a>), és a kérdésed szövege, valamint az infrastruktúra aktuális állapota az AI-szolgáltatóhoz kerül.</li>
<li>Lokális/fejlesztői környezetben az oldal "nincs beállítva" állapotot mutat - ez normális.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>Az infrastruktúra-/üzemeltetési felelőssel minden kritikus (piros) állapotnál és méretezési döntés előtt.</li>
<li>A fejlesztővel, ha a hiba kódhoz köthető (5xx, lassú lekérdezés).</li>
<li>A pénzügyi felelőssel, ha az AI javaslata költségnövekedéssel jár (nagyobb példány, több task).</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>GET /admin/aws-monitoring</code> (<code>admin.aws-monitoring.index</code>), <code>POST /admin/aws-monitoring/refresh</code> (<code>.refresh</code>), <code>POST /admin/aws-monitoring/ask</code> (<code>.ask</code>, JSON, <code>throttle:20,1</code>); kontroller: <code>AdminAwsMonitoringController</code>; middleware: <code>auth</code> + <code>admin</code> (csak Superadmin). Kliens: <code>resources/js/admin-aws-advisor.js</code>.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><strong>Pillanatkép:</strong> <code>AwsMonitoringService::snapshot()</code>: ha nincs engedélyezve (<code>AWS_MONITORING_ENABLED</code> és régió), üres "nincs beállítva" állapotot ad. Egyébként <code>Cache::remember('aws_monitoring:snapshot', AWS_MONITORING_CACHE_SECONDS)</code> alatt egyetlen, darabolt CloudWatch <code>GetMetricData</code> hívással lekéri a <code>config/aws-monitoring.php</code> komponenseinek metrikáit (visszatekintés: 180 perc, 5 perces periódusok), és az ECS <code>DescribeServices</code> hívással a futó/kívánt/induló taskokat. Hiba esetén <code>warning</code> log, a hibaüzenet az oldalon, <strong>a hiba nem kerül a gyorsítótárba</strong>.</li>
<li><strong>Állapot:</strong> metrikánként <code>statusFor()</code>: nincs adat / info (nincs küszöb) / ok / warning / critical (alapból felfelé romló; a <code>direction: below</code> metrikáknál - szabad memória, szabad tárhely - lefelé romló). A komponens a legrosszabb metrikája állapotát kapja.</li>
<li>Komponensek és küszöbök: web, queue_worker, scheduler (ECS CPU/memória), load_balancer (kérésszám, p95 válaszidő, 5xx), aurora (ACU, CPU, kapcsolatok, replika-késés), locations_db, redis (CPU, memória, kapcsolatok, evictions), dynamodb (throttle, fogyasztott kapacitás), sqs (várakozó üzenetek, legrégebbi üzenet kora), ses (bounce/complaint arány).</li>
<li><strong>Frissítés:</strong> <code>forgetSnapshot()</code> törli a cache-kulcsot, majd átirányít. Keretes: <code>throttle:10,1,aws-monitoring-refresh</code> (percenként 10), mint az AWS-költség frissítése.</li>
<li><strong>AI tanácsadó:</strong> <code>AwsInfraAdvisorService::ask()</code>: a rendszerprompt az infrastruktúra leírását, a nyelvi fájlból (<code>lang/*/aws-monitoring.php</code>) származó üzemeltetési útmutatót és <code>summaryForPrompt()</code> metrikaösszefoglalóját tartalmazza; a beszélgetés előzménye szövegként a promptba kerül. Korlátok: kérdés max. 2000 karakter, legfeljebb 20 előzmény-üzenet, a válasz legfeljebb 1200 token és 6000 karakter. Hiba/nincs AI esetén <code>reply: null</code>, a kliens hibaüzenetet mutat. A token-használat <code>AiUsageFeature::InfraAdvisor</code> néven naplózódik.</li>
<li>Kliensek: <code>CloudWatchClient</code>/<code>EcsClient</code> (AWS SDK; 3 mp kapcsolódási és 10 mp teljes időkorlát); hitelesítés a <code>AWS_MONITORING_ACCESS_KEY_ID/SECRET</code>, ennek hiányában az alapértelmezett credential chain (éles: ECS task role).</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>AWS CloudWatch, AWS ECS (csak olvasás), Anthropic API (AI tanácsadó); Cache.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Services/AwsMonitoringService.php</code>, <code>app/Services/AwsInfraAdvisorService.php</code>, <code>config/aws-monitoring.php</code>, <code>lang/{hu,en}/aws-monitoring.php</code>; tesztek: <code>tests/Feature/Admin/AdminAwsMonitoringControllerTest.php</code>, <code>tests/Feature/AwsMonitoringServiceTest.php</code>. Beállítás: <a href="{{ route('admin.docs.aws') }}">AWS</a> útmutatók.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>Az oldal számai <strong>legfeljebb a gyorsítótár idejéig</strong> (alapból 60 mp), a CloudWatch metrikák pedig tipikusan percekkel késnek; ne használd másodperc-pontos riasztásra. A "nincs adat" nem jelent hibát: nemrég indult, vagy nem beállított komponens is ilyen.</li>
<li>A küszöbök a <code>config/aws-monitoring.php</code>-ban rögzített irányszámok. Ha a környezeted mérete eltér (más példányméret), a sárga/piros jelzés félrevezető lehet - egyeztess a fejlesztővel a hangolásról.</li>
<li>Gyakori kézi frissítés (Frissítés gomb) CloudWatch API-költséget okoz.</li>
<li><strong>Az AI tanácsadó javaslatait ne hajtsd végre vakon.</strong> Az AI tévedhet, a válasz becslés; leállással vagy adatvesztéssel járó lépés (példány-átméretezés, task-leállítás) előtt mindig egyeztess az üzemeltetővel.</li>
<li>Ne írj az AI-nak jelszót, kulcsot vagy személyes adatot: a kérdés a szolgáltatóhoz kerül.</li>
<li>Az AWS-kulcs csak olvasási jogot kapjon (CloudWatch, ECS describe); a monitoring hozzáférést ne használd más célra.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li><code>AWS_MONITORING_ENABLED=true</code>, régió, az ECS-cluster, a szolgáltatások, az ALB, az adatbázisok, a Redis és az SQS azonosítói (lásd <code>.env.example</code>), valamint IAM-jogosultság: <code>cloudwatch:GetMetricData</code>, <code>ecs:DescribeServices</code> (a production <code>iam.tf</code> tartalmazza). Deployolt környezetben az env-eket az <a href="{{ route('admin.docs.aws') }}#aws-env"><code>APP_EXTRA_ENV_JSON</code></a> GitHub variable adja át (kész példa az AWS oldalon).</li>
<li>Az AI tanácsadóhoz beállított <code>ANTHROPIC_API_KEY</code>.</li>
<li>Jogosultság: Superadmin szerepkör (+ MFA).</li>
</ul>
