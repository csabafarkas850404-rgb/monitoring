@include('admin.docs.partials.aws-ref', ['services' => ['cost', 'env']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>Az AWS költség oldal egy kiválasztott hónap <strong>AWS-számláját mutatja szolgáltatásonként</strong> (az AWS Cost Explorerből), <strong>ugyanazon hónap bruttó Stripe-bevétele mellett</strong>. Így egy helyen látszik, mennyibe kerül az infrastruktúra (Fargate, Aurora, DynamoDB stb.) ahhoz képest, amennyi bevétel befolyt, és hogy melyik szolgáltatás viszi el a költség nagy részét.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Havi zárásnál vagy költségvetés-áttekintésnél: az infrastruktúra költsége és a bevétel egymás mellett.</li>
<li>Ha váratlanul nagy AWS-számlát látsz, és tudni akarod, melyik szolgáltatás nőtt meg (a szolgáltatás-lista összeg szerint csökkenő).</li>
<li>Új funkció vagy terhelés bevezetése után, hogy lásd, mennyivel emelte a költséget.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Válaszd ki a hónapot (a folyó hónap és az előző 12 közül), majd nyomd meg a "Megjelenítés" gombot. <strong>Az oldal megnyitása és a hónapváltás nem hív AWS-t</strong>, nem jár költséggel.</li>
<li><strong>Jobb oldali kártya:</strong> a hónap sikeres fizetéseinek bruttó összege pénznemenként és a fizetések száma - ez azonnal látszik.</li>
<li><strong>Bal oldali kártya:</strong> amíg a hónapot nem kérdezted le, a "Költség lekérdezése (kb. 0,01 USD)" gomb látszik. Megnyomásakor egy megerősítő kérdés jelzi, hogy fizetős AWS-hívás indul; jóváhagyás után az AWS összes költsége USD-ben és szolgáltatásonként, az arányokkal megjelenik, és <strong>el is tárolódik</strong>, így később ingyen újra megnézhető. A folyó (vagy az AWS által még nem véglegesített) hónapnál <em>"Becsült"</em> jelvény látszik: a végösszeg még változhat.</li>
<li>Az adat mellett látszik, mikor kérdezted le. Ha frissebb érték kell, a "Frissítés (kb. 0,01 USD)" gomb (szintén megerősítéssel) új lekérdezést indít és felülírja a tároltat. Lezárt hónapnál ritkán érdemes újra lekérdezni.</li>
<li>Ha az oldal azt írja, hogy a lekérdezés nincs bekapcsolva, a lap alján a "Beállítás" kártya mutatja a szükséges környezeti változókat és az IAM jogot; a bevétel oldala ettől függetlenül működik.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Az oldal <strong>csak olvas</strong>, nem módosít semmit sem az AWS-ben, sem az adatbázisban. Az AWS-t kizárólag a lekérdezés/frissítés gomb hívja, soha nem automatikusan (nincs ütemezett vagy háttérben futó lekérdezés).</li>
<li>Az AWS-adat <strong>kb. 24 órát késik</strong>, és a Cost Explorer a kreditek, visszatérítések és adó tételeit is tartalmazza (alapértelmezett UnblendedCost) - ha az AWS-fiók kreditet használ, az összeg alacsonyabb lehet a valós infrastruktúra-költségnél.</li>
<li>A költség USD-ben, a bevétel a fizetés pénznemében (HUF/EUR/USD/AUD) látszik, <strong>átváltás nincs</strong> - az arányt fejben vagy külön kell megbecsülni.</li>
<li>A bevétel <strong>bruttó</strong>: a sikeres tranzakciók összege a Stripe-díj és a visszatérítések levonása előtt (2026-09-17-i döntés). Forrása a napi statisztika archívuma (<code>daily_stats</code>), amit a <code>stats:collect-daily</code> ütemezett parancs tölt, a mai napot élőben egészíti ki - ha az ütemezés egy napon nem futott, az a nap hiányzik az összegből.</li>
<li>A lokális Docker-környezet erőforrásai nem AWS-billingeltek: lokálban az oldal csak akkor mutat értelmes költséget, ha a lekérdezett AWS-fiók ténylegesen a pre-production/production infrastruktúrát futtatja.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A pénzügyi/könyvelési felelőssel a bruttó/nettó bevétel és a pénznemek kezeléséről.</li>
<li>Az AWS-fiók gazdájával a Cost Explorer bekapcsolásáról, a jogosultságról és - ha a fiókban más projekt is fut - a cost allocation tag használatáról.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>GET /admin/aws-cost</code> (<code>admin.aws-cost.index</code>, <code>?month=YYYY-MM</code>), <code>POST /admin/aws-cost/refresh</code> (<code>admin.aws-cost.refresh</code>, <code>throttle:10,1,aws-cost-refresh</code>); kontroller: <code>App\Http\Controllers\Admin\AdminAwsCostController</code>; nézet: <code>resources/views/admin/aws-cost/index.blade.php</code>.</li>
<li>Middleware: <code>auth</code> + <code>admin.permission:billing</code> - Superadmin és BillingAdmin.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><code>AwsCostService::refresh($month)</code>: a Cost Explorer <code>GetCostAndUsage</code> hívása havi granularitással, <code>UnblendedCost</code> metrikával, <code>SERVICE</code> szerinti bontással (<code>NextPageToken</code> szerint lapozva, legfeljebb 10 lap). A kezdő nap a hónap első napja, a (kizárólagos) végdátum a következő hónap első napja, a folyó hónapnál legfeljebb a holnap (UTC). Opcionális <code>Filter</code>: <code>AWS_COST_EXPLORER_TAG_KEY</code> + <code>_VALUE</code> esetén cost allocation tag szűrés.</li>
<li>Az eredmény: összeg (<code>total</code>), pénznem (<code>unit</code>), szolgáltatások csökkenő sorrendben (összeg, arány), <code>estimated</code> (az API <code>Estimated</code> jelzője, vagy a folyó hónap), a 0,005 alatti tételek száma (<code>hidden_services</code>, az összegben benne vannak).</li>
<li><strong>Tárolás:</strong> az <code>index</code> csak a tárolt eredményt olvassa (<code>AwsCostService::storedCost()</code>, soha nem hív AWS-t); a <code>refresh</code> (POST) az egyetlen AWS-hívási pont (<code>AwsCostService::refresh()</code>). A sikeres eredmény hónaponként és tag-szűrőnként a cache-ben marad (<code>aws_cost:month:YYYY-MM:&lt;hash&gt;</code>), <code>AWS_COST_EXPLORER_STORED_DAYS</code> napig (alapból 400, nem jár le magától a hónapok között). Hibát nem tárolunk, és egy hibás újralekérdezés nem írja felül a korábbi értéket. A Redis/cache kiürítése (pl. lokális reset) a tárolt költséget is törli: ilyenkor újra le kell kérdezni.</li>
<li>A hónap-választó: <code>selectableMonths()</code> (a folyó + <code>aws-cost.history_months</code> = 12 korábbi hónap), a <code>resolveMonth()</code> ismeretlen értéknél a folyó hónapot adja.</li>
<li><strong>Bevétel:</strong> <code>DailyStatsService::paymentsByCurrencyForDateRange($from, $to)</code>: a lezárt napok a <code>daily_stats</code> táblából (a tegnapnál nem későbbi és az időszak végénél nem későbbi napok), a mai nap a DynamoDB <code>payments</code> naplóból élőben; csak a fizetéseket számolja (bejelentkezést, matcheket nem). A megjelenítést a <code>LocalizedPriceService::formatAmount()</code> adja (legkisebb pénznemegységből).</li>
<li>A kliens (<code>Aws\CostExplorer\CostExplorerClient</code>) lustán jön létre (<code>AppServiceProvider</code>): kikapcsolt állapotban semmilyen AWS-hívás nem indul. Hitelesítés: <code>AWS_COST_EXPLORER_KEY</code>/<code>_SECRET</code>, vagy ha üres, az SDK alapértelmezett lánca (ECS task role). Régió: <code>us-east-1</code> (a Cost Explorer csak ott érhető el).</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>AWS Cost Explorer (<code>ce:GetCostAndUsage</code>, hívásonként kb. 0,01 USD), Redis/cache (a havi eredmények), MySQL <code>daily_stats</code>, DynamoDB <code>payments</code> (csak a mai nap élő része).</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Services/AwsCostService.php</code>, <code>config/aws-cost.php</code>, <code>app/Http/Controllers/Admin/AdminAwsCostController.php</code>, <code>resources/views/admin/aws-cost/index.blade.php</code>, <code>lang/{hu,en}/aws-cost.php</code>, <code>app/Services/DailyStatsService.php</code> (<code>paymentsByCurrencyForDateRange</code>).</li>
<li>Tesztek: <code>tests/Feature/AwsCostServiceTest.php</code>, <code>tests/Feature/Admin/AdminAwsCostControllerTest.php</code>, <code>tests/Feature/DailyStatsServiceTest.php</code>, <code>tests/Feature/AdminAuthorizationTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li><strong>Minden Cost Explorer hívás fizetős</strong> (kb. 0,01 USD, lapozásnál lapokként). Ezért fut csak gombnyomásra, megerősítés után, és ezért tároljuk az eredményt. Ne automatizáld (ütemezés, háttérfrissítés) a lekérdezést, és ne nyomd feleslegesen a "Frissítés" gombot.</li>
<li>Az AWS-adat késik és utólag módosulhat (késve érkező tételek, kreditek, adó), különösen az előző hónap első napjaiban; a "Becsült" jelvény ezt jelzi.</li>
<li>A <strong>költség és a bevétel nem azonos pénznemű</strong>: ne vond ki egymásból fejben átváltás nélkül. Az oldal szándékosan nem vált át (az alkalmazásban nincs árfolyam-forrás).</li>
<li>Ha az AWS-fiókban a Monitoring-en kívül más projekt is fut, az összeg a teljes fiókra vonatkozik - szűkítéshez aktivált cost allocation tag kell (<code>AWS_COST_EXPLORER_TAG_KEY</code>/<code>_VALUE</code>).</li>
<li>Az idő-határok eltérhetnek: a Cost Explorer UTC naptári napokkal számol, a bevétel az alkalmazás időzónájában (<code>APP_TIMEZONE</code>, alapból UTC) - nem UTC időzónánál a hónaphatáron néhány órányi eltérés lehet.</li>
<li>Development/production környezetben az ECS task role-nak kell a <code>ce:GetCostAndUsage</code> és <code>ce:GetDimensionValues</code> jog: a <code>booker-infra</code> és <code>booker-infra-dev</code> <code>iam.tf</code> app task policy-ja tartalmazza (<code>CostExplorerReadOnly</code>), de csak <code>terraform apply</code> után él. Az <code>AWS_COST_EXPLORER_ENABLED=true</code> env-et az <a href="{{ route('admin.docs.aws') }}#aws-env"><code>APP_EXTRA_ENV_JSON</code></a> (development: <code>DEV_APP_EXTRA_ENV_JSON</code>) GitHub repository variable adja át a taskoknak.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Az AWS Cost Explorer bekapcsolva a Billing konzolon (az adat kb. 24 óra múlva jelenik meg), <code>AWS_COST_EXPLORER_ENABLED=true</code> és hitelesítés (lokálisan dedikált IAM user kulcs, élesben task role) - lépésről lépésre: @if (auth()->user() === null || \App\Support\AdminNav::userCanAccessGate(auth()->user(), 'superadmin'))<a href="{{ route('admin.docs.aws-cost-explorer-setup') }}">{{ __('admin-docs.pages.aws-cost-explorer-setup.title', [], 'hu') }}</a>@else{{ __('admin-docs.pages.aws-cost-explorer-setup.title', [], 'hu') }} (admin dokumentáció, Superadmin)@endif.</li>
<li>Billing jogosultságú admin (Superadmin vagy BillingAdmin); a bevétel oldalához a <code>stats:collect-daily</code> ütemezett parancs fusson.</li>
</ul>
