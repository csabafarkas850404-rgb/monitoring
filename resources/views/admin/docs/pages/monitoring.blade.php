<p>A <strong>monitoring</strong> termék (weboldal-/API-figyelés, audit, státuszoldal, riasztás) a monitoring fölé épült: a termékkód a szokásos
<code>app/</code> mappákban él (modellek <code>app/Models</code>, ellenőrzések <code>app/Services/Checks</code>, audit <code>app/Services/Audit</code>, kézbesítés <code>app/Services/Delivery</code>, parancsok <code>app/Console/Commands</code> stb.), a route-ok a <code>routes/monitoring.php</code>-ban (a <code>routes/web.php</code> végén töltődik be), a termék új projekt-alapként való kivételéhez lásd a <code>docs/NEW-PRODUCT.md</code>-t. A terv és az állapotnapló a projekt gyökerének <code>ROADMAP.md</code>-jében van.</p>

<h2 id="architektura">Architektúra röviden</h2>
<ul>
<li><strong>Ellenőrzések:</strong> HTTP, kulcsszó, TCP-port, SSL-lejárat, DNS, domain-lejárat (RDAP), biztonsági fejlécek. Minden kimenő kérés a <code>SafeHttpClient</code>-en megy át (SSRF-védelem: a cím feloldott IP-jét rögzíti, az átirányításokat kézzel követi, méret- és időkorlát), a tiltott (belső, loopback, metadata) címeket a <code>PublicTargetGuard</code> szűri.</li>
<li><strong>Állapot:</strong> egy monitor 2 egymás utáni hibás eredmény után számít leállónak (<code>MonitorStateUpdater</code>), ekkor incidens nyílik, riasztás megy; a helyreálláskor az incidens lezárul.</li>
<li><strong>Audit:</strong> SEO, akadálymentesség, vegyes tartalom, robots/sitemap, törött linkek (<code>MonitorAuditRunner</code>), a health score súlyai 30/20/15/20/15 (<code>HealthScoreCalculator</code>). Premium/Platinum csomagnál a sitemap oldalait is auditálja.</li>
<li><strong>Riasztási csatornák:</strong> e-mail (megerősítő linkkel), Telegram, Slack, Discord, webhook (HMAC-SHA256 aláírással, <code>X-Monitoring-Signature</code>). Az SMS még nincs megvalósítva.</li>
<li><strong>Csomagkorlátok:</strong> a <code>App\Enums\SubscriptionPlan</code> metódusai az egyetlen forrás (monitorok száma, gyakoriság, audit-gyakoriság, státuszoldalak, csatornatípusok, megőrzés); a kikényszerítés a <code>MonitorPlanLimits</code>-ben.</li>
<li><strong>Ingyenes eszközök</strong> (<code>/tools/*</code>, vendégként is): Turnstile, IP-throttle, domainenkénti 1 órás cache; regisztrációkor a megvizsgált cím monitorrá válik.</li>
<li><strong>Ügynökségi funkciók</strong> (Premium, Platinum): ügyfélcsoportok, havi riport (<code>/reports/ÉÉÉÉ-HH</code>, PDF-letöltés a <code>dompdf</code>-fel, böngészős nyomtatás, havi e-mail összefoglaló a PDF-fel csatolva), és csak olvasható, visszavonható megosztó link az ügyfélnek (<code>/shared/reports/token</code>; a token csak hash-ként tárolódik, a link a létrehozáskor egyszer látszik).</li>
<li><strong>Ajánlóprogram:</strong> <code>/r/kód</code> meghívó link, a meghívó a meghívott első kifizetett számlájának összegét írja jóvá. A jóváírás a <code>MONITORING_REFERRAL_APPLY_CREDIT=true</code> env-vel kapcsolható be (alapból ki: csak nyilvántartás). <strong>Visszaélés-védelem:</strong> a meghívott IP-je és böngészője (süti) hash-elve összevetődik a meghívóéval és a meghívó korábbi meghívásaival, a gyanús meghívás és a havi 10 jutalom feletti jutalma visszatartva marad: <code>php artisan referrals:review</code> listáz, <code>referrals:review ID --approve|--reject</code> dönt. <strong>Visszatérítés:</strong> a meghívott teljes visszatérítése (<code>charge.refunded</code>) a jutalom után 30 napon belül visszavonja a jutalmat, és a már jóváírt Stripe-egyenleget levonja; részleges visszatérítés nem hat.</li>
</ul>

<h2 id="utemezes">Ütemezett parancsok</h2>
<p>Mind csak a primary régióban fut, <code>onOneServer()</code>-rel (a <code>routes/console.php</code>-ban).</p>
<table class="table table-sm">
<thead><tr><th>Parancs</th><th>Mikor</th><th>Mit csinál</th></tr></thead>
<tbody>
<tr><td><code>monitors:dispatch-due</code></td><td>percenként</td><td>az esedékes monitorokhoz ellenőrző jobot küld a <code>checks</code> queue-ra</td></tr>
<tr><td><code>monitors:self-check</code></td><td>percenként</td><td>saját életjel: scheduler-jelzés, worker életjel-job, queue-késés, riasztás a superadminoknak</td></tr>
<tr><td><code>monitors:telegram-poll</code></td><td>percenként (ha van bot token)</td><td>a Telegram csatornák összekötése a <code>/start kód</code> üzenetekkel</td></tr>
<tr><td><code>monitors:enforce-plan-limits</code></td><td>óránként</td><td>a csomag korlátján túli monitorok szüneteltetése, csomagváltás után újraindítás</td></tr>
<tr><td><code>monitors:aggregate-daily</code></td><td>00:20</td><td>napi aggregátumok (uptime, válaszidő) a nyers mérésekből</td></tr>
<tr><td><code>monitors:audit-due</code></td><td>02:15</td><td>az esedékes weboldal-auditok a <code>checks</code> queue-ra</td></tr>
<tr><td><code>monitors:prune-results</code></td><td>03:30</td><td>a csomag megőrzésénél régebbi nyers mérések és a 400 napnál régebbi aggregátumok törlése</td></tr>
<tr><td><code>monitors:send-monthly-reports</code></td><td>minden hónap 1-jén 06:00</td><td>az előző havi riport e-mail összefoglalója az ügynökségi csomagoknak (az ütemezés és a hónaphatárak a <code>MONITORING_TIMEZONE</code> globális időzónáján, alapból Europe/Budapest, nem a felhasználók profil-időzónáján; akinél a profilon kikapcsolták a <code>users.monthly_report_enabled</code>-et, az nem kap levelet)</td></tr>
</tbody>
</table>

<h2 id="queue-worker">Queue és worker</h2>
<p>Az ellenőrző és audit jobok a <code>checks</code> queue-ra mennek (<code>App\Support\MonitoringQueues</code>); a riasztás-kézbesítő job (<code>SendChannelAlertJob</code>) az <code>external</code> queue-ra. Helyben a <code>monitoring-queue-worker</code> minden queue-t feldolgoz. Élesben a <code>checks</code> kapjon <strong>saját SQS queue-t és saját, skálázható worker-szolgáltatást</strong>, hogy a sok, lassú hálózati hívás ne tartsa fel a leveleket és a többi jobot (ROADMAP 9/8. döntés). Az ellenőrző job <code>tries = 1</code> (nem próbálkozik újra: a következő ciklus úgyis jön), monitoronként egyedi (<code>ShouldBeUnique</code>), időkorlátja 120 mp.</p>
<p>Méretezés: egy worker-folyamat az ellenőrzések nagy részét a hálózatra várva tölti, ezért egy task több párhuzamos folyamatot is futtasson (<code>queue:work --queue=checks</code> folyamatonként). Hogy mennyi kell, a <a href="#terheles">terheléses próba</a> méri ki.</p>

<h2 id="infra-terv">Infrastruktúra-terv (production)</h2>
<p>Ez a terv a base Terraform/ECS-sablonjára (<a href="{{ route('admin.docs.deploy-production') }}">{{ __('admin-docs.pages.deploy-production.title', [], 'hu') }}</a>, <a href="{{ route('admin.docs.aws') }}">{{ __('admin-docs.pages.aws.title', [], 'hu') }}</a>) épül; <strong>a megvalósítás a tulajdonossal közös munka</strong> (a Terraform-repó nem része ennek a projektnek).</p>
<ul>
<li><strong>Web:</strong> a base web-szolgáltatása változatlanul (autoscaling a kérésszám szerint).</li>
<li><strong>Queue-worker (checks):</strong> külön ECS-szolgáltatás, <code>queue:work --queue=checks,external</code>, saját SQS queue, autoscaling az SQS-backlogra (cél: egy task kb. 100 várakozó job). A többi queue-t (mail, default, audit-logs) a base worker viszi.</li>
<li><strong>Scheduler:</strong> pontosan egy task a <code>schedule:work</code>-kel (a <code>onOneServer()</code> a többszörös futást kizárja, de a scheduler maga ne legyen több példányban feleslegesen).</li>
<li><strong>Adatbázis, Redis, DynamoDB:</strong> a base szerint (RDS/Aurora MySQL, ElastiCache Redis; a monitoring a MySQL-ben tárol, DynamoDB csak a base moduljaihoz kell).</li>
<li><strong>Kimenő forgalom:</strong> a worker taskok privát alhálózatban, NAT Gateway mögött fussanak, a NAT Gateway-ek <strong>Elastic IP-vel</strong> (lásd lent), hogy a kimenő IP-k fixek legyenek.</li>
<li><strong>Cloudflare:</strong> a web előtt (WAF, bot-védelem); a <code>/health/monitoring</code> és a <code>/bot</code> ne kerüljön botvédelmi kihívás mögé.</li>
</ul>

<h2 id="kimeno-ip">Fix kimenő IP-k</h2>
<p>A felhasználók tűzfalaiban engedélyezni kell, honnan érkeznek az ellenőrzések. Ehhez: (1) a worker taskok NAT Gateway-ének Elastic IP-jét rögzíteni (régiónként/AZ-nként egy-egy), (2) az IP-ket a <code>MONITORING_OUTBOUND_IPS</code> env-be vesszővel elválasztva beírni. Ezek jelennek meg a nyilvános <code>/bot</code> oldalon és a <code>/bot/ips.txt</code>-ben (tűzfal-szabályokhoz). Az env üresen az oldal jelzi, hogy a lista az indulásig kerül ki. A User-Agent: <code>MonitoringBot/1.0 (+/bot URL)</code> (<code>config/monitoring.php</code>, <code>user_agent</code>).</p>

<h2 id="onfelugyelet">Saját magunk monitorozása</h2>
<ul>
<li><code>monitors:self-check</code> (percenként): rögzíti a scheduler életjelét, életjel-jobot küld a <code>checks</code> queue-ra (a worker futása és a queue késése ebből látszik), kiértékeli az állapotot. Hiba: a scheduler vagy a worker 3 percnél régebben jelzett, a queue késése 120 mp fölött van, vagy 5 percnél régebben esedékes (de ki nem küldött) monitor van. A superadminok e-mailt kapnak (az első hibánál azonnal, tartós hibánál 30 percenként, a helyreálláskor egyszer).</li>
<li><code>GET /health/monitoring</code>: publikus JSON, 200 ha minden rendben, 503 különben (aggregált számokkal). <strong>Ezt egy külső, független szolgáltatásnak kell figyelnie</strong> (pl. egy másik felhőből ingyenes uptime-figyelő): ha maga a scheduler is leáll, a <code>self-check</code> sem fut, és csak ez a külső figyelés veszi észre. Ez az 503-as válasz minden hibatípusra (scheduler, worker, queue-késés, késő monitorok) riaszt.</li>
</ul>

<h2 id="terheles">Terheléses próba</h2>
<ul>
<li><strong>Lekérdezésszint (CI-ben fut):</strong> <code>tests/Feature/Monitoring/MonitoringScaleTest</code>: 500 esedékes monitor kiküldése ~504 lekérdezéssel (monitoronként egy feltételes UPDATE), egy ellenőrzés futása 3 lekérdezéssel; 500 ellenőrzés hálózat nélkül ~3 mp alatt fut le egy folyamatban. Ez az N+1-et és a monitorszámmal romló lassulást védi.</li>
<li><strong>Valódi átfutás (kézzel, staging):</strong> <code>php artisan monitors:load-test --user=ID --url=https://a-te-teszt-cimed --monitors=500</code>: létrehozza a monitorokat, kiküldi őket, és méri a teljes átfutást és a teljesítményt (ellenőrzés/mp). A célpont nyilvános, általad üzemeltetett cím legyen. A kiküldés minden esedékes monitort érint, ezért éles adaton ne futtasd (élesben csak <code>--force</code>-szal fut). Takarítás: <code>--cleanup</code>. Ha a teljes átfutás 60 mp fölött van, percenkénti ütemezésnél a queue lemarad: több worker-folyamat kell.</li>
</ul>

<h2 id="piacra-lepes">Piacra lépés: forrás-mérés, megosztás, partnerek</h2>
<ul>
<li><strong>Forrás-mérés:</strong> a nyitóoldal, az ingyenes eszközök, a meghívó link és a partneroldal a látogató első érintését (az <code>utm_source</code>, <code>utm_medium</code>, <code>utm_campaign</code> paraméterekből; ezek nélkül a külső hivatkozó oldal gazdagépéből, a meghívó linkeknél <code>referral-program</code>, egyébként <code>direct</code>) a sessionbe teszik (<code>capture-attribution</code> middleware, csak vendég GET-kérésre). Regisztrációkor a <code>RecordSignupAttribution</code> listener a <code>signup_attributions</code> táblába menti (felhasználónként egy sor; IP-t és teljes Referert nem tárol, csak a gazdagépet). Az első érintés marad, kivéve ha az első csak <code>direct</code> vagy külső hivatkozó volt, a későbbi pedig kifejezett <code>utm_source</code>-t hoz. Az értékek kisbetűsek, legfeljebb 64 karakteresek, csak <code>[a-z0-9._-]</code> marad.</li>
<li><strong>Admin &rarr; Marketing</strong> (<code>/admin/marketing</code>, superadmin): csatornánként (forrás, médium, kampány) a regisztrálók száma, a most fizetők (aktív vagy próbaidős Stripe-előfizetés) és a konverzió, időszak szerint (7/30/90/365 nap, minden idők). A posztok és üzenetek kész szövegei, a linkek elnevezési szabályával: <code>docs/outreach/</code>.</li>
<li><strong>Megosztás:</strong> az ingyenes eszközök eredményoldalán „Küldd el az ügyfeleidnek” blokk: másolható link (<code>utm_source=share&amp;utm_medium=tool-result</code>) és e-mail-sablon, így a továbbadott linkből jött regisztráció is mérhető.</li>
<li><strong>Partnerek:</strong> publikus <code>/partners</code> oldal tárhelycégeknek és ügynökségeknek (a sitemapben is). A partner saját linkje <code>?utm_source=partner-&lt;cégnév&gt;&amp;utm_medium=partner</code>, a számok a Marketing oldalon partnerenként látszanak; a jutalék vagy kedvezmény feltétele nincs eldöntve (ROADMAP 9/11.), a kifizetés kézi. A kapcsolati cím a <code>MONITORING_CONTACT_EMAIL</code>.</li>
</ul>

<h2 id="env">Környezeti változók</h2>
<ul>
<li><code>MONITORING_OUTBOUND_IPS</code> - a fix kimenő IP-k (vesszővel elválasztva).</li>
<li><code>MONITORING_CONTACT_EMAIL</code> - a <code>/bot</code> oldalon megjelenő kapcsolati cím (alapértelmezés: a levelek feladója).</li>
<li><code>MONITORING_TELEGRAM_BOT_TOKEN</code>, <code>MONITORING_TELEGRAM_BOT_USERNAME</code> - a Telegram csatornához (nélkülük a csatorna nem kínálható fel).</li>
<li><code>MONITORING_REFERRAL_APPLY_CREDIT</code> - az ajánlói Stripe-jóváírás bekapcsolása (alapból ki).</li>
<li><code>TURNSTILE_SITE_KEY</code>, <code>TURNSTILE_SECRET_KEY</code> - az ingyenes eszközök captchája; kulcs nélkül a védelem csendben kikapcsol, élesben kötelező.</li>
<li><code>STRIPE_*</code> és az árak: <code>config/stripe-products.php</code>, <code>stripe:sync-plan-prices</code> (ROADMAP 4.2).</li>
</ul>

<h2 id="jogi">Jogi dokumentumok</h2>
<p>Az ÁSZF és az adatkezelési tájékoztató termékre szabott <strong>tervezete</strong> a <code>docs/legal-drafts/</code> mappában van (magyarul és angolul), a feltöltés lépéseivel. Ügyvédi átnézés nélkül nem publikálható; a publikálás a <code>/admin/compliance</code> felületen történik.</p>
