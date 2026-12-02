@include('admin.docs.partials.aws-ref', ['services' => ['sns']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>Az SMS teszt egy <strong>fejlesztői és tesztelői eszköz</strong>: egy próba-SMS-t küld a megadott számra <strong>ugyanazon a küldő-szolgáltatáson</strong> át, mint a telefonos belépés/regisztráció kódja. Így az AWS SNS-es SMS-küldés (hozzáférés, régió, feladó-azonosító, SNS sandbox) a telefonos belépés bekapcsolása <em>előtt</em>, valódi felhasználók nélkül kipróbálható.</p>
<p><strong>Éles környezetben nem érhető el</strong> (404), és a menüből is eltűnik.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Új környezet (lokális gép, pre-prod) átvételekor: működik-e az SNS-küldés.</li>
<li>A telefonos belépés (<code>LOGIN_SMS_ENABLED</code>) bekapcsolása előtt, az SNS költségkeret és a sandbox állapot ellenőrzéséhez.</li>
<li>Hibakeresésnél, ha a belépési kód SMS nem érkezik meg.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Az oldal tetején látod az aktív drivert (<code>SMS_DRIVER</code>), az SNS régiót, a feladó-azonosítót és az engedélyezett országokat.</li>
<li>Add meg a telefonszámot (nemzetközi vagy az első engedélyezett ország helyi formátumában), és küldd el.</li>
<li><strong><code>log</code> driver:</strong> nem megy ki valódi SMS, az üzenet a <code>storage/logs/laravel-*.log</code>-ba kerül (maszkolt számmal).</li>
<li><strong><code>sns</code> driver:</strong> valódi SMS megy ki. Lokálisan állítsd be: <code>SMS_DRIVER=sns</code>, <code>AWS_SNS_REGION</code>, és az AWS hozzáférést (<code>AWS_ACCESS_KEY_ID</code>/<code>AWS_SECRET_ACCESS_KEY</code>, az IAM userre <code>sns:Publish</code> jog kell) - a lépésenkénti AWS-teendőket és a költségeket a <a href="{{ route('admin.docs.aws-sms-setup') }}">{{ __('admin-docs.pages.aws-sms-setup.title', [], 'hu') }}</a> oldal írja le. Pre-prod környezetben az ECS task role-nak kell <code>sns:Publish</code> jog.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Az <code>sns</code> driver <strong>pénzbe kerül</strong> (SMS-enként), és az AWS-fiók <em>SNS SMS sandbox</em> módjában csak előre ellenőrzött (verified) telefonszámokra lehet küldeni - ezeket az AWS konzolon kell felvenni és a kapott kóddal megerősíteni. Éles küldéshez a fiókot ki kell léptetni a sandboxból.</li>
<li>A küldés a telefonos belépés <strong>közös <code>sms</code> kérés-korlátját</strong> használja (10 perc alatt 5 küldés), és csak az engedélyezett országokba (<code>LOGIN_SMS_ALLOWED_COUNTRIES</code>) enged küldeni.</li>
<li>A <code>log</code> driver nem bizonyít semmit az AWS-oldali működésről: csak az üzenet összeállítását és a hívási láncot próbálja ki.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>Az AWS-fiók gazdájával (SNS sandbox kilépés, költségkeret, <code>sns:Publish</code> jog); az adatkezelési felelőssel az SMS-es belépés bekapcsolása előtt.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>GET /admin/test/sms</code> (<code>.index</code>), <code>POST /admin/test/sms</code> (<code>.send</code>, <code>throttle.light:5,10,sms</code>); kontroller: <code>AdminTestSmsController</code>. Middleware: <code>non-production</code> (<code>EnsureNotProduction</code>, az <code>auth</code> előtt, így productionben vendégnek is 404) + <code>auth</code> + <code>admin</code> (csak Superadmin). Korábban a konstruktorban volt <code>abort_if()</code>, amitől productionben a <code>php artisan route:list</code> is elszállt.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li>A kontroller a <code>PhoneNumber::normalize()</code>-zal E.164 alakra hozza a számot (alapértelmezett régió: az első engedélyezett ország), a <code>PhoneNumber::region()</code>-nal ellenőrzi az országot, majd a konténerből kapott <code>SmsSender</code>-t hívja (<code>AppServiceProvider</code>: <code>log</code> → <code>LogSmsSender</code>, <code>sns</code> → <code>SnsSmsSender</code>, AWS SNS <code>publish</code>, "Transactional" típus).</li>
<li>Sikertelen küldésnél az <code>SnsSmsSender</code> kivétele (maszkolt szám + AWS hibakód) jelenik meg flash üzenetként.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>AWS SNS (<code>services.sns.*</code>: <code>AWS_SNS_REGION</code>, <code>AWS_SNS_SENDER_ID</code>, kulcsok vagy az ECS task role). Adatbázist nem érint.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Http/Controllers/Admin/AdminTestSmsController.php</code>, <code>app/Services/Sms/</code>, <code>resources/views/admin/test/sms.blade.php</code>; teszt: <code>tests/Feature/AdminTestSmsControllerTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li><strong>Az <code>sns</code> driver valódi SMS-t küld és számláz.</strong> Csak a saját, ellenőrzött számodra küldj, és az AWS-en állíts SNS költségkeretet (spend limit).</li>
<li>A <code>.env</code>-ben lévő AWS kulcsok ugyanazok, mint az S3-é: az IAM usernek külön <code>sns:Publish</code> jog kell, különben az AWS <code>AuthorizationError</code>-t ad.</li>
<li>Pre-prod/éles infrastruktúrán az alkalmazás ECS task role-jának (<code>app_task</code>) <code>sns:Publish</code> joga szükséges: a <code>booker-infra</code>/<code>booker-infra-dev</code> <code>iam.tf</code> tartalmazza (<code>SnsSms</code>), <code>terraform apply</code> után él; az <code>SMS_DRIVER=sns</code> env-et az <a href="{{ route('admin.docs.aws') }}#aws-env"><code>APP_EXTRA_ENV_JSON</code></a> adja át a taskoknak.</li>
<li>A feladó-azonosító (<code>AWS_SNS_SENDER_ID</code>) nem minden országban támogatott; ilyenkor az AWS figyelmen kívül hagyja, vagy hibát ad.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Nem éles környezet (<code>APP_ENV</code> ≠ <code>production</code>), Superadmin szerepkör (+ MFA, ha be van kapcsolva); <code>sns</code> driverhez AWS hozzáférés <code>sns:Publish</code> joggal, és (sandbox esetén) ellenőrzött célszám.</li>
</ul>
