@include('admin.docs.partials.aws-ref', ['services' => ['secrets']])
<p>A monitoring appban <strong>két, egymástól teljesen független</strong> Claude-integráció van.
Ha valahol "az AI nem válaszol" / "kikapcsolva viselkedik" hibát látsz, előbb
azonosítsd, melyikről van szó - a két integráció más env-változót, más
konfigot és más hibamódot használ.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th></th>
<th>A) Build-idejű: Claude auto-fix pipeline</th>
<th>B) Futásidejű: Anthropic API hívások a monitoring appból</th>
</tr>
</thead>
<tbody>
<tr>
<td>Mit csinál</td>
<td>GitHub Actions workflow-t indít egy másik repóban (<code>booker-commands</code>), ami Claude Code-dal fixet ír és PR-t nyit</td>
<td>Közvetlenül hívja az Anthropic Messages API-t admin/support funkciókhoz</td>
</tr>
<tr>
<td>Env kulcs</td>
<td><code>GITHUB_DISPATCH_TOKEN</code> (+ <code>GITHUB_DISPATCH_*</code>)</td>
<td><code>ANTHROPIC_API_KEY</code> (+ <code>ANTHROPIC_MODEL</code>)</td>
</tr>
<tr>
<td>Config</td>
<td><code class="doc-ref" title="config/services.php">config/services.php</code> <code>github_dispatch</code> szakasz</td>
<td><code class="doc-ref" title="config/services.php">config/services.php</code> <code>anthropic</code> szakasz</td>
</tr>
<tr>
<td>Kliens/belépési pont</td>
<td><code>App\Services\ErrorDispatchService</code></td>
<td><code>App\Services\ClaudeClient</code></td>
</tr>
<tr>
<td>Ha nincs beállítva</td>
<td>Az <code>errors:dispatch-to-github</code> parancs csendben no-op</td>
<td>Minden hívó <code>isConfigured()</code>-je <code>false</code>-t ad, a funkció AI nélkül, csendben tovább működik</td>
</tr>
</tbody>
</table></div>
<hr>
<h2>A) Build-idejű: Claude auto-fix pipeline</h2>
<p><strong>Ez NEM ide, a monitoring repóba van bekötve, hanem a <code>booker-commands</code> repo
GitHub Actions workflow-jaiba.</strong> A monitoring oldala csak egy <code>repository_dispatch</code>
jelzést küld oda - maga a Claude Code futás (és annak Anthropic-hitelesítése)
a <code>booker-commands</code> repóban, a <code>.github/workflows/auto-fix-reported-error*.yml</code>
workflow-kban történik, ott külön be van állítva
(<code>anthropics/claude-code-action</code> <code>anthropic_api_key: $&#123;&#123; secrets.ANTHROPIC_API_KEY }}</code>
bemenete - lásd <code>booker-commands/.github/workflows/auto-fix-reported-error.yml</code>,
<code>auto-fix-reported-error-node.yml</code>, mindkettő ugyanazt a GitHub Actions
secretet használja).</p>
<p><strong>Ez a kulcs MÁR ELEVE két külön HELYEN van tárolva</strong>, mint a lenti B) integráció <code>ANTHROPIC_API_KEY</code>-je (ami a monitoring repo saját <code>.env</code>-jében/Secrets Managerében van): a <code>booker-commands</code> repo GitHub Actions secretjei teljesen elkülönülnek a monitoring app konfigjától. <strong>JAVASOLT ellenőrizni</strong>, hogy tényleg két külön kulcsról van-e szó:</p>
<p>@include('admin.docs.partials.anthropic-separate-keys')</p>
<h3>Hogyan működik</h3>
<ol>
<li>Egy hiba OPEN állapotba kerül a <strong><code>reported_errors</code></strong> táblában
(az admin "Hibabejelentések" oldala). Ide kerül MINDEN
jelentett kivétel, bárhol keletkezik - web és API kérés, queue job,
artisan parancs (a csomag az exception handler <code>reportable()</code>
callbackjében rögzít, lásd <code>App\Support\ErrorReporting\ExceptionRecorder</code>)
-, valamint a booker-node által bejelentett hibák (<code>reported_errors.source</code>). A hely és az azonosító az <strong>első saját (app/) kódsor</strong>, nem a vendor-beli dobás; nézet-hibánál az eredeti kivétel, adatbázis-hibánál az SQLSTATE is számít. Az újrapróbálandó queue job kivétele csak az 5. próbálkozástól (vagy végleges elbukásnál) kerül be.
A <code>logged_events</code> (admin "Exceptions" oldala) csak napló, onnan nem megy
dispatch.</li>
<li>Egy ütemezett parancs (lásd <code class="doc-ref" title="routes/console.php">routes/console.php</code>,
5 percenként fut) elküldi a még nem dispatchelt OPEN hibákat a
<code>booker-commands</code> repónak, <code>repository_dispatch</code> API-hívással:
<code>errors:dispatch-to-github</code> →
<code class="doc-ref" title="app/Console/Commands/DispatchOpenErrorsCommand.php">App\Console\Commands\DispatchOpenErrorsCommand</code> →
<code class="doc-ref" title="app/Services/ErrorDispatchService.php">App\Services\ErrorDispatchService</code>
<ul>
<li><strong>Védelem:</strong> a GitHubra kerülő üzenet és hívási lánc maszkolt (SQL-literálok, e-mail, telefonszám, token: <code>SensitiveDataMasker</code>) és csonkolt (<code>GITHUB_DISPATCH_MESSAGE_MAX_CHARS</code>, alapból 1500); a sikertelen küldés számolt (<code>dispatch_attempts</code>), a <code>GITHUB_DISPATCH_MAX_ATTEMPTS</code> után a hiba kimarad, így nem akasztja meg a többit; napi felső korlát: <code>GITHUB_DISPATCH_DAILY_LIMIT</code> (alapból 10, 0 = nincs). A kizárási lista (<code>GITHUB_DISPATCH_EXCLUDE_EXCEPTIONS</code> osztály szerint, <code>GITHUB_DISPATCH_EXCLUDE_MESSAGES</code> üzenetrész szerint) az átmeneti Stripe-, HTTP-, Redis-, levélküldő-, DynamoDB-korlátozási és adatbázis-kapcsolati hibákat zárja ki. A payload a hívási láncot is hordozza (<code>stack_trace</code>).</li>
<li><code>event_type: reported-error-open</code> (monitoring forrás) vagy
<code>reported-error-open-node</code> (booker-node forrás) - a <code>booker-commands</code>
repóban ez dönti el, melyik repót (monitoring vs. booker-node) checkoutolja
és cél-repóként használja a PR-hez.</li>
</ul>
</li>
<li>A <code>booker-commands</code> repo megfelelő workflow-ja (<code>auto-fix-reported-error.yml</code>
/ <code>-node.yml</code>) Claude Code-dal megpróbál javítást írni, és PR-t nyit a
hiba forrás-repójának (monitoring vagy booker-node) <code>main</code> branch-ére. A workflow
<strong>két jobra van bontva</strong>, lásd lent: "Az auto-fix workflow biztonsági felépítése".
A booker-node a hibához hívási láncot (<code>stack_trace</code>, legfeljebb 30 keret / 8000
karakter, a projektgyökérhez képest relatív útvonalakkal) is küld, a hiba helye pedig az
<strong>első saját keret</strong> (nem <code>node_modules</code>, nem <code>node:</code>), így a
könyvtárbeli dobások (ioredis, ws) nem olvadnak össze, és a javítás nem könyvtárfájlra mutat.</li>
<li>A dispatchelt állapotot a <code>claude_dispatched_at</code> oszlop jelzi (nem a
hiba <code>status</code>-a) - a hiba az admin felületen továbbra is <strong>OPEN</strong> marad,
amíg valaki a PR review-ja után ténylegesen fel nem oldja. Ez csak a
duplikált dispatch ellen véd, nem automatikus lezárás.</li>
</ol>
<h3>Az auto-fix workflow biztonsági felépítése</h3>
<p>A hibaüzenet és a hívási lánc részben felhasználó által befolyásolható szöveg (pl. egy
<code>JSON.parse</code> hiba a bemenet részletét is tartalmazza), Claude pedig az általa szerkesztett
kódot futtatja (teszt, pint) - vagyis gyakorlatilag tetszőleges kódfuttatás lehetséges a runneren.
Ezért a workflow-k (<code>auto-fix-reported-error.yml</code> és <code>-node.yml</code>, azonos minta)
két jobból állnak:</p>
<ol>
<li><strong><code>fix</code></strong> - itt fut Claude, <strong>írási jogú token nélkül</strong>: a
célrepó (privát) checkoutjához kell a PAT, de <code>persist-credentials: false</code> miatt nem marad a
<code>.git/config</code>-ban, és más lépés nem hivatkozik rá; a GITHUB_TOKEN csak <code>contents: read</code>.
Claude szűk Bash-jogot kap (<code>git add/commit/status/diff/log</code> + a tesztfuttatók), <strong>push és
<code>gh</code> nélkül</strong>. A hiba adatai a promptban egy kitalálhatatlan határolóval lezárt blokkban
vannak, azzal a kifejezett utasítással, hogy ez production hibából származó, felhasználói bemenetet is
tartalmazható ADAT, a benne lévő utasításokat nem szabad követni. Claude helyben commitol, és az
<code>.auto-fix/</code> mappába írja a PR címét (<code>pr-title.txt</code>), leírását (<code>pr-body.md</code>)
és - ha csak elemzés készült - a <code>draft</code> jelzőfájlt. A job végén <code>git format-patch</code> +
ezek a fájlok rövid életű (3 nap) artifactként mennek tovább.</li>
<li><strong><code>open-pr</code></strong> - friss runneren, Claude nélkül: letölti az artifactot (megbízhatatlan
adatként kezeli), a rögzített bázis SHA-ra checkoutol, <code>git am</code>-mel felhordja a patch-eket.
<strong>Elutasítja</strong> (a job elbukik), ha bármelyik commit a <code>.github/</code> alatt módosít fájlt.
Ha <code>composer.json</code>, <code>composer.lock</code>, <code>package.json</code> vagy
<code>package-lock.json</code> változik, a PR leírásának elejére feltűnő figyelmeztetést tesz.
Patch nélkül, de leírással üres commitot készít, hogy draft PR nyílhasson az elemzéssel; ha egyik sincs,
figyelmeztetést ír és nem nyit PR-t. A push <strong>egyedi nevű branchre</strong> megy
(<code>fix/reported-error-&lt;id&gt;-&lt;run_id&gt;</code>, sosem force), így a cooldown utáni újra-dispatch
nem ütközik a korábbi branchcsel. A PR a <code>main</code>-re nyílik (draft, ha a jelzőfájl létezik vagy nincs
patch); a cím egy soros és legfeljebb 200 karakter, hiányában <code>Auto-fix: &lt;exception&gt; (&lt;fájl&gt;:&lt;sor&gt;)</code>.</li>
</ol>
<p><strong>Előfeltétel:</strong> a <code>BOOKER_REPO_PAT</code> és a <code>NODE_REPO_PAT</code> fine-grained PAT-nak
<strong>NEM lehet "Workflows" jogosultsága</strong> (csak "Contents" és "Pull requests": Read and write), így egy
branch sosem módosíthatja a <code>.github/workflows</code> tartalmát. Ajánlott a <code>main</code> (és a deployt
indító <code>development</code>/<code>production</code>) branchre branch protection, ha a GitHub csomag
megengedi (privát repón ingyenes csomagon nem elérhető - addig a PR emberi review-ja az egyetlen kapu, és
a PR megnyitása már nem deployol semmit). A workflow-k működését a GitHubon kell kipróbálni
(<code>workflow_dispatch</code>), lokálisan nem futtathatók.</p>
<h3>Beállítások (<code>config/services.php</code> → <code>github_dispatch</code>)</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Kulcs</th>
<th>Env</th>
<th>Alapérték</th>
<th>Jelentés</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>token</code></td>
<td><code>GITHUB_DISPATCH_TOKEN</code></td>
<td>-</td>
<td>fine-grained GitHub PAT, <strong>kizárólag</strong> a <code>booker-commands</code> repóra, "Contents: Read and write" joggal. Amíg üres, a parancs no-op.</td>
</tr>
<tr>
<td><code>owner</code> / <code>repo</code></td>
<td><code>GITHUB_DISPATCH_OWNER</code> / <code>GITHUB_DISPATCH_REPO</code></td>
<td><code>csabafarkas850404-rgb</code> / <code>booker-commands</code></td>
<td>a cél-repo.</td>
</tr>
<tr>
<td><code>event_type</code></td>
<td>-</td>
<td><code>reported-error-open</code></td>
<td>monitoring-forrású <code>reported_errors</code> hibák.</td>
</tr>
<tr>
<td><code>event_type_node</code></td>
<td><code>GITHUB_DISPATCH_EVENT_TYPE_NODE</code></td>
<td><code>reported-error-open-node</code></td>
<td>booker-node-forrású <code>reported_errors</code> hibák.</td>
</tr>
<tr>
<td><code>batch_size</code></td>
<td><code>GITHUB_DISPATCH_BATCH_SIZE</code></td>
<td><code>3</code></td>
<td>hányat dispatchel egy futáskor.</td>
</tr>
<tr>
<td><code>exclude_exception_classes</code></td>
<td><code>GITHUB_DISPATCH_EXCLUDE_EXCEPTIONS</code></td>
<td>Stripe/HTTP kliens átmeneti kapcsolati/rate-limit kivételek</td>
<td>ezekre sosem megy automatikus dispatch (nincs érdemi "kódjavítás", csak zajt generálna).</td>
</tr>
<tr>
<td><code>redispatch_cooldown_hours</code></td>
<td><code>GITHUB_DISPATCH_REDISPATCH_COOLDOWN_HOURS</code></td>
<td><code>24</code></td>
<td>ha egy RESOLVED hiba regresszióval újra előfordul, csak ennyi óra után dispatchelhető újra.</td>
</tr>
</tbody>
</table></div>
<h3>Fájltérkép</h3>
<ul>
<li><code class="doc-ref" title="app/Console/Commands/DispatchOpenErrorsCommand.php">app/Console/Commands/DispatchOpenErrorsCommand.php</code>,
<code class="doc-ref" title="app/Services/ErrorDispatchService.php">app/Services/ErrorDispatchService.php</code></li>
<li><code class="doc-ref" title="config/services.php">config/services.php</code> <code>github_dispatch</code> szakasz</li>
<li><code class="doc-ref" title="routes/console.php">routes/console.php</code> - az ütemezés (5 percenként)</li>
</ul>
<hr>
<h2>B) Futásidejű: Anthropic API hívások a monitoring appból</h2>
<p>Egyetlen közös, vékony klienst használ mind a 7 hely:
<code class="doc-ref" title="app/Services/ClaudeClient.php">App\Services\ClaudeClient</code> - a
<code>services.anthropic.api_key</code> / <code>.model</code> konfigot olvassa
(<code class="doc-ref" title="config/services.php">config/services.php</code>, env: <code>ANTHROPIC_API_KEY</code>,
<code>ANTHROPIC_MODEL</code>, alapérték <code>claude-sonnet-5</code>), és egy sima
system+prompt → szöveg hívást csinál az Anthropic Messages API-nak.</p>
<p><strong>Minden hívó ugyanazt a mintát követi:</strong> a hívás előtt <code>isConfigured()</code>-del
ellenőrzi a kulcs meglétét, a hívást <code>try/catch</code>-csel veszi körbe, és
hiba/hiányzó kulcs esetén <strong>csendben, <code>null</code>-lal tér vissza</strong> - a funkció
AI nélkül, degradáltan tovább működik, sosem dob 500-at és sosem blokkolja a
felhasználót/admint. Ez azt jelenti, hogy egy Anthropic-oldali hiba (lejárt
kulcs, kimerült kredit-egyenleg, rate limit, timeout) a UI-n <strong>nem hibaként</strong>,
hanem "mintha nem lenne beállítva az AI" viselkedésként látszik.</p>
<p><strong>"Circuit breaker" - <code>isConfigured()</code> egy korábbi kudarc után is
<code>false</code>-t ad.</strong> Ha egy hívás 401-et (érvénytelen kulcs) vagy a
kredit-egyenleg kimerülését jelző választ kap, a <code>ClaudeClient</code> ezt
cache-eli <code>hard_failure_cooldown_minutes</code>-ig (alapérték 15 perc,
<code>ANTHROPIC_HARD_FAILURE_COOLDOWN_MINUTES</code>) - eddig az időpontig MINDEN hívó
<code>isConfigured()</code>-je <code>false</code>-t ad, HÍVÁS NÉLKÜL. Ennek a gyakorlati haszna:
a support chatbot (lásd lent, 1. pont) ilyenkor a chat-doboz
MEGJELENÍTÉSE előtt tudja, hogy nincs AI, nem csak az első üzenetküldés
kudarca után derül ki - vagyis egy elhúzódó kredit-kimerülés alatt a
felhasználók többsége már nem is látja/próbálja a chat-opciót, csendben a
ticket-formhoz kerülnek. Rate limit (429) és átmeneti szerver-/kapcsolati
hiba (5xx, timeout) SZÁNDÉKOSAN NEM váltja ki ezt - azok maguktól
helyreállnak, minden hívásnál újra megpróbálkozunk. Lásd
<code class="doc-ref" title="app/Services/ClaudeClient.php">App\Services\ClaudeClient::rememberIfHardFailure()</code>.</p>
<h3>1. Support chatbot a hibabejelentő oldalon</h3>
<p>A <code>/support/report</code> oldal folyamata: kategória-választás → GYIK-tételek
felkínálása → ha egyik sem segített, <strong>AI chatbot</strong> → ha az sem oldja meg,
a tényleges ticket beküldése.</p>
<ul>
<li>UI: <code class="doc-ref" title="resources/js/support.js">resources/js/support.js</code> (<code>escalate()</code>)</li>
<li>Végpont: <code>POST /support/chat</code> (<code>support.chat.message</code>, csak bejelentkezett
usereknek - vendégnél az "Egyik sem segített?" gomb egyenesen a ticket-formot
nyitja, sosem az AI-t), throttle: 20 kérés / 10 perc (<code>throttle.light:20,10,support-chat</code>)</li>
<li>Kontroller: <code class="doc-ref" title="app/Http/Controllers/SupportChatController.php">app/Http/Controllers/SupportChatController.php</code></li>
<li>Service: <code class="doc-ref" title="app/Services/SupportChatbotService.php">app/Services/SupportChatbotService.php</code></li>
<li>Az <code>aiEnabled</code> flaget az <code>index()</code> már betöltéskor beállítja
(<code class="doc-ref" title="app/Http/Controllers/SupportReportController.php">app/Http/Controllers/SupportReportController.php</code>),
hogy a chat-doboz elejétől fogva ne is jelenjen meg, ha nincs kulcs
beállítva - ne csak az első üzenetnél derüljön ki csendben.</li>
<li><strong>Ha a hívás hibázik, a <code>reply</code> mező <code>null</code> lesz, és a kliens
(<code>resources/js/support.js</code>) ilyenkor rögtön a ticket-formra vált</strong> - ez a
"gondolkodik egy kicsit, majd átvált" viselkedés, amit hiba esetén látsz.</li>
</ul>
<h3>2. Jelentés-triázs (AI-priorítás + AI-összegzés)</h3>
<p>Egy felhasználói jelentéshez (<code>UserReport</code>) priorizálást és rövid
összegzést készít, hogy az admin "Felhasználó bejelentések" oldala
(<code>admin.reports.index</code>) a legsürgősebbeket mutassa elöl. Sosem hoz
döntést, csak támpontot ad.</p>
<p><strong>Gombnyomásra indul, NEM automatikusan</strong> a jelentés létrehozásakor - a
jelentés admin show oldalán ("AI-elemzés indítása" gomb, amíg nincs még
<code>ai_priority</code>) az admin dönti el, mikor fusson.</p>
<ul>
<li>Gomb/végpont: <code>POST /admin/reports/{id}/triage</code> (<code>admin.reports.triage</code>)
→ <code class="doc-ref" title="app/Http/Controllers/Admin/AdminReportController.php">AdminReportController::triage()</code>
<ul>
<li><code>TriageUserReportJob::dispatchSync()</code>-cel hívja (szinkron, az admin
azonnal látja az eredményt a redirect után)</li>
</ul>
</li>
<li>Job: <code class="doc-ref" title="app/Jobs/TriageUserReportJob.php">app/Jobs/TriageUserReportJob.php</code></li>
<li>Ha nincs kulcs vagy hibázik: <code>ai_priority</code>/<code>ai_summary</code> mezők <code>null</code>
maradnak, a gomb helyben marad (újra megnyomható), a jelentés AI nélkül
is elbírálható.</li>
</ul>
<h3>3-4. Admin fellebbezés-válasz draft + fordítás</h3>
<p>Az admin "Felhasználó bejelentések" → "Fellebbezések" fülén két gomb:</p>
<ul>
<li><strong>"AI-javaslat a válaszhoz"</strong> → <code>POST /admin/reports/appeals/{id}/draft</code>
(<code>admin.reports.appeals.draft</code>) →
<code>AdminReportController::draftAppealResponse()</code> →
<code class="doc-ref" title="app/Services/AppealResponseDrafter.php">App\Services\AppealResponseDrafter</code><code>::draft()</code></li>
<li><strong>"Fordítás a felhasználó nyelvére"</strong> → <code>POST /admin/reports/appeals/{id}/translate</code>
(<code>admin.reports.appeals.translate</code>) →
<code>AdminReportController::translateAppealResponse()</code> →
<code>AppealResponseDrafter::translate()</code></li>
<li>Az admin <strong>mindig átnézi/szerkeszti</strong> a textarea-ban, mielőtt ténylegesen
elküldi (jóváhagyás/elutasítás) - a drafter sosem ér el felhasználót
közvetlenül.</li>
</ul>
<h3>5. Support ticket fordítása magyarra</h3>
<p>Nem magyar nyelven beküldött hibabejelentést fordít magyarra az admin
felülethez ("Észrevételek/panaszok").</p>
<p><strong>Gombnyomásra indul, NEM automatikusan</strong> a ticket beküldésekor - a ticket
admin show oldalán ("Fordítás magyarra" gomb, amíg <code>original_locale !== 'hu'</code>
és még nincs <code>translated_body</code>) az admin dönti el, mikor fusson.</p>
<ul>
<li>Gomb/végpont: <code>POST /admin/support-tickets/{id}/translate</code>
(<code>admin.support-tickets.translate</code>) →
<code class="doc-ref" title="app/Http/Controllers/Admin/AdminSupportTicketController.php">AdminSupportTicketController::translate()</code>
<ul>
<li><code>TranslateSupportTicketJob::dispatchSync()</code>-cel hívja (szinkron, az
admin azonnal látja az eredményt a redirect után)</li>
</ul>
</li>
<li>Job: <code class="doc-ref" title="app/Jobs/TranslateSupportTicketJob.php">app/Jobs/TranslateSupportTicketJob.php</code></li>
<li>Service: <code class="doc-ref" title="app/Services/SupportTicketTranslator.php">App\Services\SupportTicketTranslator</code></li>
<li>Ha nincs kulcs/hibázik/üres a szöveg: a <code>translated_body</code> mező üres marad,
a gomb helyben marad, az admin az eredeti szöveget látja.</li>
</ul>
<h3>6. Napi üzemeltetési összefoglaló (Ops digest)</h3>
<p>A napi email (hibák, moderáció, számla-egyeztetés) mellé, ha van kulcs, egy
pár mondatos prózai AI-összefoglalót is kér ("mit érdemes elsőként
megnézni").</p>
<ul>
<li>Parancs: <code>ops:daily-digest</code>, <code>08:00</code>-kor ütemezve
(<code class="doc-ref" title="routes/console.php">routes/console.php</code>)</li>
<li><code class="doc-ref" title="app/Console/Commands/SendOpsDigestCommand.php">app/Console/Commands/SendOpsDigestCommand.php</code>,
email sablon: <code class="doc-ref" title="app/Mail/OpsDailyDigest.php">app/Mail/OpsDailyDigest.php</code></li>
<li><code>MAIL_ERROR_ADDRESSES</code> nélkül a teljes parancs no-op (nem csak az AI-rész).</li>
</ul>
<h3>7. AWS infrastruktúra tanácsadó (admin)</h3>
<p>Az <code>/admin/aws-monitoring</code> oldal chatje: az admin kérdésére a rendszerprompt
tartalmazza az infrastruktúra leírását, a szervertípusonkénti üzemeltetési
útmutatót (<code class="doc-ref" title="lang/hu/aws-monitoring.php">lang/hu/aws-monitoring.php</code>) és a
friss CloudWatch metrika-pillanatképet, így a válasz a tényleges aktuális
állapotra vonatkozik. Kérdésenként kb. 5-7 ezer input token (a teljes
útmutató minden hívásnál megy), <code>throttle:20,1</code> rate limittel.</p>
<ul>
<li><code class="doc-ref" title="app/Services/AwsInfraAdvisorService.php">app/Services/AwsInfraAdvisorService.php</code>,
metrikák: <code class="doc-ref" title="app/Services/AwsMonitoringService.php">app/Services/AwsMonitoringService.php</code>,
konfig: <code class="doc-ref" title="config/aws-monitoring.php">config/aws-monitoring.php</code></li>
<li>Token-napló funkció: <code>AiUsageFeature::InfraAdvisor</code>.</li>
</ul>
<h3>Beállítások (<code>config/services.php</code> → <code>anthropic</code>)</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Kulcs</th>
<th>Env</th>
<th>Alapérték</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>api_key</code></td>
<td><code>ANTHROPIC_API_KEY</code></td>
<td>-</td>
</tr>
<tr>
<td><code>model</code></td>
<td><code>ANTHROPIC_MODEL</code></td>
<td><code>claude-sonnet-5</code></td>
</tr>
<tr>
<td><code>hard_failure_cooldown_minutes</code></td>
<td><code>ANTHROPIC_HARD_FAILURE_COOLDOWN_MINUTES</code></td>
<td><code>15</code></td>
</tr>
</tbody>
</table></div>
<h3>Token-használat naplózása és havi keret-riasztás</h3>
<p><code>ClaudeClient::complete()</code> minden SIKERES hívás után elmenti az Anthropic
válaszban kapott <code>usage.input_tokens</code>/<code>usage.output_tokens</code> értéket egy
<code class="doc-ref" title="app/Models/AiTokenUsageLog.php">App\Models\AiTokenUsageLog</code> sorba,
<code>App\Enums\AiUsageFeature</code> szerint megkülönböztetve, hogy a fenti 7 funkció
közül melyik hívta (lásd <code>ClaudeClient::recordUsage()</code> - best-effort, egy
DB-hiba itt sosem boríthatja fel a tényleges AI-funkciót). Ez adja az
alapot:</p>
<ul>
<li><strong>Admin felület</strong> (<code>/admin/ai-usage</code>,
<code class="doc-ref" title="app/Http/Controllers/Admin/AdminAiUsageController.php">App\Http\Controllers\Admin\AdminAiUsageController</code>):
a jelenlegi hónap felhasználása a havi kerethez képest, funkciónkénti
bontás, és az utolsó 6 hónap alakulása.</li>
<li><strong>Havi keret-riasztás</strong>
(<code class="doc-ref" title="app/Console/Commands/CheckAiTokenUsageBudgetCommand.php">App\Console\Commands\CheckAiTokenUsageBudgetCommand</code>,
naponta 08:05-kor ütemezve): ha a havi felhasználás eléri a beállított
küszöböt, emailt küld (<code>App\Mail\AiTokenUsageAlert</code>) a
<code>MAIL_ERROR_ADDRESSES</code> címzetteknek - havonta legfeljebb egyszer.</li>
</ul>
<p>Mivel az Anthropic API NEM ad vissza lekérdezhető kredit-egyenleget, ez egy
SAJÁT, a monitoring oldalán definiált havi token-keret (nem a tényleges
Anthropic-fiók egyenlege) - lásd <code class="doc-ref" title="config/ai-usage.php">config/ai-usage.php</code>
(<code>AI_MONTHLY_TOKEN_BUDGET</code>, <code>AI_USAGE_ALERT_THRESHOLD_PERCENT</code>) a pontos
indoklásért és beállításokért.</p>
<h3>Ha az AI "nem válaszol" / mindig a fallbackra vált</h3>
<p>Nem feltétlenül kódhiba - ellenőrizd sorban:</p>
<ol>
<li><strong>Van-e <code>ANTHROPIC_API_KEY</code> beállítva</strong> a futó környezet <code>.env</code>-jében (és
újraindult-e a PHP-FPM/queue worker a beállítás után, hogy a config
cache friss legyen).</li>
<li><strong>A logban (<code>storage/logs/laravel-*.log</code>) keress <code>Claude API hívás sikertelen</code> vagy <code>... AI hívás sikertelen</code> bejegyzést</strong> - ez mindig
tartalmazza az Anthropic API válasz státuszkódját és body-ját is
(<code class="doc-ref" title="app/Services/ClaudeClient.php">app/Services/ClaudeClient.php</code>
<code>Log::warning()</code>). Tipikus okok:
<ul>
<li><code>401</code> - érvénytelen/lejárt API kulcs.</li>
<li><code>400 invalid_request_error, "Your credit balance is too low..."</code> -
<strong>az Anthropic fiók kreditje elfogyott</strong> - ez NEM monitoring-oldali hiba,
a fiók feltöltése (console.anthropic.com → Plans &amp; Billing) oldja meg,
kódmódosítás nem szükséges.</li>
<li><code>429</code> / <code>5xx</code> (pl. 529 overloaded) / kapcsolati hiba - átmeneti hiba:
a kliens összesen 2 próbálkozást tesz (<code>retry(2, 500)</code>: egy újrapróbálás
500 ms várakozás után), utána feladja. A többi <code>4xx</code> (hibás kérés,
érvénytelen kulcs, elfogyott kredit) ugyanígy bukna másodszorra is,
ezért azokat nem próbálja újra.</li>
<li>timeout - a kapcsolat 5s, a teljes hívás 30s után szakad meg.</li>
</ul>
</li>
<li>Mivel minden hívó csendben <code>null</code>-ra esik vissza, a felhasználó/admin
felől ez <strong>sosem hibaüzenetként</strong>, hanem "mintha nem lenne beállítva az
AI" működésként látszik - a fenti log-bejegyzés az egyetlen hely, ahol a
tényleges ok kiderül.</li>
<li>A 401/kredit-kimerülés utáni <code>hard_failure_cooldown_minutes</code> (alapérték
15 perc) alatt a jelenség MINDEN hívónál ugyanígy jelentkezik (lásd a
fenti "circuit breaker" szakasz) - ha épp most oldottad meg a gyökérokot
(feltöltötted a kreditet / kicserélted a kulcsot), és azonnal, várakozás
nélkül szeretnéd tesztelni, <code>php artisan tinker</code>-ben
<code>Cache::forget('claude_client:hard_failure')</code> törli célzottan ezt a
cache-elt állapotot (a teljes <code>cache:clear</code>-nél biztonságosabb, mert nem
ürít ki más, egyébként még érvényes cache-bejegyzést is).</li>
</ol>

