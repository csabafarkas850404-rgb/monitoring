@include('admin.docs.partials.aws-ref', ['services' => ['sns', 'env']])
<p>Cél: a <strong>valódi SMS-küldés</strong> (AWS SNS) kipróbálása lokálisan vagy a pre-prod környezetben - az admin
<strong>Teszt → SMS küldés</strong> oldalán (<a href="{{ route('admin.docs.admin-test-sms') }}">{{ __('admin-docs.pages.admin-test-sms.title', [], 'hu') }}</a>),
illetve a telefonos belépés bekapcsolása előtt. Alapból (<code>SMS_DRIVER=log</code>) nem megy ki valódi SMS: a kód a
<code>storage/logs/laravel-*.log</code>-ba kerül (és számonként 10 percig a cache-be, ahonnan a Dusk-tesztek kiolvassák), AWS-hozzáférés nem kell.</p>

<h2>1. AWS-oldali teendők (egyszer)</h2>
<ol>
<li><strong>Régió.</strong> Válassz egy SNS-régiót, ahol SMS-küldés elérhető (pl. <code>eu-central-1</code>), és ezt add meg az <code>AWS_SNS_REGION</code>-ben. Az SMS-beállítások (sandbox, költségkeret) <strong>régiónként</strong> külön vannak.</li>
<li><strong>IAM jogosultság.</strong> A <code>.env</code>-ben lévő <code>AWS_ACCESS_KEY_ID</code> / <code>AWS_SECRET_ACCESS_KEY</code> IAM userének kell egy <code>sns:Publish</code> jog (SMS-küldéshez nincs topic, ezért a <code>Resource</code> <code>*</code>). Minimális policy:
<pre class="doc-code"><code class="language-json">{
  "Version": "2012-10-17",
  "Statement": [{ "Effect": "Allow", "Action": "sns:Publish", "Resource": "*" }]
}</code></pre>
Ezt érdemes <em>külön</em> fejlesztői IAM userhez kötni (ne az éles kulcsot használd lokálisan). A létrehozás lépései ugyanazok, mint az <a href="{{ route('admin.docs.aws-s3-setup') }}#s1">S3 útmutató 1. pontjában</a>; egy userre több policy is csatolható.</li>
<li><strong>Költségkeret (spend limit).</strong> AWS konzol → SNS → <em>Text messaging (SMS)</em> → <em>Account spend limit</em>. Állíts be szándékosan alacsony havi keretet (pl. 1-5 USD), hogy egy hiba vagy szkriptelt küldés ne költsön sokat. A keret elérése után az AWS leállítja a küldést.</li>
<li><strong>SMS sandbox.</strong> Új AWS-fiók az <em>SMS sandbox</em>-ban indul: csak <strong>előre ellenőrzött (verified)</strong> telefonszámokra küldhet (régiónként legfeljebb 10-re), és a havi keret is csak 1 USD. Felvétel: SNS → <em>Text messaging (SMS)</em> → <em>Sandbox destination phone numbers</em> → <em>Add phone number</em>: add meg a saját számodat (nemzetközi formában, <code>+36...</code>), az AWS SMS-ben kódot küld, amit ugyanitt kell megadnod. Fejlesztéshez ez elég.</li>
<li><strong>(Később, éles küldéshez)</strong> a sandboxból az SNS konzol <em>Exit SMS sandbox</em> gombjával lehet kilépni; ez egy AWS Support-kérést nyit a kért új keretösszeggel (az első válasz jellemzően 24 órán belül jön). Fejlesztéshez ez nem szükséges.</li>
</ol>

<h2>2. Alkalmazás-oldali beállítás</h2>
<pre class="doc-code"><code class="language-bash">SMS_DRIVER=sns
AWS_SNS_REGION=eu-central-1
# opcionális alfanumerikus feladó (nem minden országban támogatott):
AWS_SNS_SENDER_ID=
# a telefonos belépéshez (a teszt-oldalhoz nem kell):
LOGIN_SMS_ENABLED=true
LOGIN_SMS_ALLOWED_COUNTRIES=HU
</code></pre>
<p>Ezután futtasd a <code>php artisan config:clear</code> parancsot, és az admin <strong>Teszt → SMS küldés</strong> oldalán küldj
próba-SMS-t a saját (sandboxban verified) számodra. Hibánál az oldal az AWS hibakódját mutatja
(pl. <code>AuthorizationError</code> = hiányzó <code>sns:Publish</code> jog; sandbox-hiba = a szám nincs
ellenőrizve). Visszaállás: <code>SMS_DRIVER=log</code>.</p>

<h2>3. Pre-prod / development és production környezet</h2>
<p>Itt nem IAM user kulcsot, hanem az ECS <strong>task role</strong>-t (<code>app_task</code>) használjuk: az <code>AWS_ACCESS_KEY_ID</code>/<code>AWS_SECRET_ACCESS_KEY</code>
maradjon üres a Secrets Manager titokban, és a task role-nak kell <code>sns:Publish</code> jog. Ezt az infra-repók (<code>booker-infra/iam.tf</code>, <code>booker-infra-dev/iam.tf</code>) app task policy-ja tartalmazza (<code>SnsSms</code> statement: <code>sns:Publish</code>, <code>Resource: *</code>, mert telefonszámra küldésnél nincs erőforrás-ARN) - <code>terraform apply</code> után él.
Az env-eket (<code>SMS_DRIVER=sns</code>, <code>AWS_SNS_REGION</code>, <code>LOGIN_SMS_ENABLED=true</code>, <code>LOGIN_SMS_ALLOWED_COUNTRIES</code>) a deployolt taskokra az <a href="{{ route('admin.docs.aws') }}#aws-env"><code>APP_EXTRA_ENV_JSON</code></a> (development: <code>DEV_APP_EXTRA_ENV_JSON</code>) GitHub repository variable adja át - kész példa az AWS oldalon. Amíg nincs megadva, a <code>log</code> driver él, és semmilyen SMS nem megy ki (nincs költség). A sandbox és a költségkeret a <strong>fiók és régió</strong> szintű beállítása, vagyis a development és a production ugyanazt a fiókot használja, ha ugyanabban a régióban futnak.</p>

<h2>4. Költségek</h2>
<ul>
<li><strong>Az SMS-ek díjazottak, üzenetenként (SMS-szegmensenként)</strong>, a célország és sokszor a mobilszolgáltató szerint eltérő áron. A pontos magyar árat az <a href="https://aws.amazon.com/sns/sms-pricing/" target="_blank" rel="noopener">AWS SNS SMS árlistájáról</a> vedd (országválasztóval), a ténylegesen számlázott összeget pedig az első küldések után az SNS napi felhasználási jelentése és a számla mutatja. Tájékoztató nagyságrend: Magyarországra jellemzően néhány cent / SMS (kb. 0,05-0,10 USD) - ezt <strong>nem</strong> az AWS-ből ellenőriztem, mindig az aktuális árlista a mérvadó.</li>
<li>Az SNS-kérések (<code>Publish</code>) díja elhanyagolható az SMS díjához képest; a belépési kód SMS-ei rövidek (1 szegmens), a hosszabb üzenet több szegmensnek számít. Külön SMS-szabad kerete nincs az AWS ingyenes szintnek.</li>
<li>Az alapértelmezett típus ("Transactional") a magasabb kézbesítési prioritású; nincs külön felára. Dedikált feladószám (long code / short code) bérlése <strong>külön havi díj</strong> - ehhez az alkalmazás nem igényli, fejlesztéshez nem kell.</li>
<li>Fejlesztésnél a költséget a sandbox (max. 10 saját szám), a spend limit és az alkalmazás saját védelmei (10 perc alatt 5 küldés IP-nként, captcha minden küldésnél a weben, napi 5 SMS / szám / IP és összesen 15 SMS / szám, csak az engedélyezett országok) is korlátozzák. <strong>A mobil API-n (<code>POST /api/v1/auth/phone/send</code>, <code>/account/phone</code>) captcha nincs</strong>: ott az IP-nkénti throttle és a számonkénti napi limitek védenek, a replay-védett App Check (Play Integrity / App Attest, lásd az api oldal 2/a. fejezetét), és a sok különböző számra küldő visszaélés ellen a globális SMS-megszakító (lásd lent) és a spend limit - a mobil SMS-es belépést ezért a spend limit beállítása UTÁN kapcsold be.</li>
<li><strong>Globális SMS-megszakító (költségplafon).</strong> A számonkénti limitek sok számra, sok IP-ről nem állítják meg az SMS pumpingot, ezért az <code>App\Services\PhoneCodeService</code> az <strong>összes</strong> kiküldött SMS-t is számolja: óránként legfeljebb <code>LOGIN_SMS_GLOBAL_HOURLY_LIMIT</code> (alapérték 300) és naponta (UTC) legfeljebb <code>LOGIN_SMS_GLOBAL_DAILY_LIMIT</code> (alapérték 2000); 0 az adott korlátot kikapcsolja. Az alapértékeket a várható valódi belépési forgalom fölé állítsd (az SMS-es belépés a belépések kis része), de a napi keret &times; SMS-ár legyen elviselhető napi költség. Túllépéskor nem megy SMS: a web fordított hibaüzenetet mutat, az API 503 <code>sms_temporarily_unavailable</code>-t ad, a számonkénti számlálók nem fogynak, az audit naplóba <code>phone_code_global_limit</code> kerül, és a hibajelentő <strong>óránként egyszer riaszt</strong> (ablakonként). Egy riasztás tehát vagy támadást, vagy túl alacsony keretet jelent: nézd meg az audit naplót és a tényleges forgalmat, és szükség esetén emeld a keretet. Ára: <strong>+1 Redis-kör</strong> SMS-küldésenként (egy Lua-script növeli az óránkénti és a napi számlálót).</li>
</ul>

<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>Soha ne tedd be az <em>éles</em> AWS-kulcsot a lokális <code>.env</code>-be SMS-hez; külön fejlesztői IAM usert használj <code>sns:Publish</code> joggal.</li>
<li>A <code>.env</code> nem kerülhet a repóba; az SMS-küldő kulcsok is ide tartoznak.</li>
<li>Az SMS-ben a telefonszám és a szöveg (benne a kóddal) az AWS-hez kerül (adatfeldolgozó) - lásd <a href="{{ route('admin.docs.login-privacy-checklist') }}">{{ __('admin-docs.pages.login-privacy-checklist.title', [], 'hu') }}</a>.</li>
</ul>
</div>
