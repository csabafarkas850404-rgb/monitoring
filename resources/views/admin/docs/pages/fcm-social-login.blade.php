<p>Ez a dokumentum lépésről lépésre bemutatja, hogyan szerezheted be a szükséges kulcsokat és hitelesítő adatokat (credentials) a Laravel alapú webalkalmazásod <strong>FCM Web Push értesítéseihez</strong>, valamint a <strong>Google</strong> és <strong>Facebook</strong> Social Login integrációjához (teszt környezettel).</p>
<hr>
<h2>1. Firebase Cloud Messaging (FCM) Credentials Létrehozása (Web Push Értesítésekhez)</h2>
<p>A Web Push értesítések küldéséhez és fogadásához szükség van a Firebase projekt beállítására mind a frontend (fcm_token megszerzése), mind a backend (Laravel értesítés küldés) oldalon.</p>
<h3>A) Firebase Projekt Létrehozása</h3>
<ol>
<li>Nyisd meg a <a href="https://console.firebase.google.com/" target="_blank" rel="noopener noreferrer">Firebase Console</a> oldalt.</li>
<li>Kattints az <strong>"Add project"</strong> (Projekt hozzáadása) gombra.</li>
<li>Add meg a projekt nevét (pl. <code>my-laravel-app</code>), majd kattints a <strong>Continue</strong> gombra.</li>
<li>(Opcionális) A Google Analytics engedélyezése/letiltása után kattints a <strong>Create project</strong> gombra.</li>
</ol>
<h3>B) Web App Hozzáadása (Frontend Config + VAPID Key)</h3>
<ol>
<li>A Firebase Dashboard-on kattints a <strong>Web ( <code>&lt;/&gt;</code> )</strong> ikonra a projekt beállításoknál.</li>
<li>Add meg az alkalmazás becenevét (pl. <code>Laravel Web App</code>), majd kattints a <strong>Register app</strong> gombra.</li>
<li>A megjelenő <code>firebaseConfig</code> objektum tartalmára szükséged lesz a frontend JS kódodban:
<ul>
<li><code>apiKey</code></li>
<li><code>authDomain</code></li>
<li><code>projectId</code></li>
<li><code>storageBucket</code></li>
<li><code>messagingSenderId</code></li>
<li><code>appId</code></li>
</ul>
</li>
<li><strong>VAPID Key (Web Push certificate) megszerzése:</strong>
<ul>
<li>Menj a <strong>Project Settings</strong> (fogaskerék ikon a bal felső sarokban) -&gt; <strong>Cloud Messaging</strong> fülre.</li>
<li>Görgess le a <strong>Web configuration</strong> szekcióhoz.</li>
<li>A <strong>Web Push certificates</strong> résznél kattints a <strong>Generate key pair</strong> gombra.</li>
<li>A generált kulcs lesz a <strong>VAPID Public Key</strong> (ezt használd a frontend <code>getToken()</code> hívásánál).</li>
</ul>
</li>
</ol>
<h3>C) Service Account JSON Beszerzése (Laravel Backend-hez)</h3>
<p>A Laravel oldalon (pl. <code>kreait/laravel-firebase</code> vagy <code>laravel-notification-channels/fcm</code> csomag használatakor) a szerver oldali API hívásokhoz Service Account szükséges:</p>
<ol>
<li>Menj a <strong>Project Settings</strong> -&gt; <strong>Service accounts</strong> fülre.</li>
<li>Kattints a <strong>Generate new private key</strong> gombra.</li>
<li>Egy <code>.json</code> kiterjesztésű fájl fog letöltődni. Ezt biztonságosan tárold a Laravel projekten belül (pl. <code>storage/app/firebase/service-account.json</code> - <strong>ne kerüljön verziókezelésbe</strong>), és add meg az útvonalát (vagy magát a JSON tartalmát egy sorban) a <code>.env</code> <code>FIREBASE_CREDENTIALS</code> kulcsában (<code>config/services.php</code> <code>firebase.credentials</code>). Ha üres, a push funkció csendben ki van kapcsolva. A frontend <code>firebaseConfig</code> értékei a <code>VITE_FIREBASE_*</code> kulcsokba kerülnek (<code>VITE_FIREBASE_API_KEY</code>, <code>_PROJECT_ID</code>, <code>_AUTH_DOMAIN</code>, <code>_MESSAGING_SENDER_ID</code>, <code>_APP_ID</code>, <code>_VAPID_KEY</code>).</li>
</ol>
<hr>
<h3>2a) Google Belépés (Google OAuth 2.0 Credentials)</h3>
<p>A Google belépés teszteléséhez a Google Cloud Console-ban hozhatsz létre fejlesztői projektet.</p>
<h4>Lépések:</h4>
<ol>
<li>Nyisd meg a <a href="https://console.cloud.google.com/" target="_blank" rel="noopener noreferrer">Google Cloud Console</a> felületét.</li>
<li>Hozz létre egy új projektet (pl. <code>Laravel Test Auth</code>).</li>
<li><strong>OAuth consent screen (Bejelentkezési képernyő) beállítása:</strong>
<ul>
<li>Bal oldali menü: <strong>APIs &amp; Services</strong> -&gt; <strong>OAuth consent screen</strong>.</li>
<li>Válaszd az <strong>External</strong> (Külső) lehetőséget, majd kattints a <strong>Create</strong> gombra.</li>
<li>Töltsd ki az alapvető adatokat (App name, User support email, Developer contact info).</li>
<li><strong>Teszt felhasználók hozzáadása (Fontos teszteléshez!):</strong>
<ul>
<li>A <strong>Test users</strong> szekcióban kattints az <strong>+ ADD USERS</strong> gombra.</li>
<li>Add meg a saját Google e-mail címedet és a tesztelő kollégák e-mail címeit. Így a még nem jóváhagyott (In Testing) alkalmazással is be tudsz lépni!</li>
</ul>
</li>
</ul>
</li>
<li><strong>Credentials (Hitelesítő adatok) létrehozása:</strong>
<ul>
<li>Bal oldali menü: <strong>APIs &amp; Services</strong> -&gt; <strong>Credentials</strong>.</li>
<li>Kattints a <strong>+ CREATE CREDENTIALS</strong> -&gt; <strong>OAuth client ID</strong> lehetőségre.</li>
<li>Application type: <strong>Web application</strong>.</li>
<li>Name: <code>Laravel Web Client</code>.</li>
<li><strong>Authorized JavaScript origins:</strong> a monitoring <code>APP_URL</code>-je, helyben <code>https://booker-dev.oninflo.hu</code> (lásd lent, "Hibaelhárítás" szakasz, miért kell HTTPS).</li>
<li><strong>Authorized redirect URIs:</strong> <code>https://booker-dev.oninflo.hu/login/google/callback</code> - <strong>FIGYELEM</strong>: a Google a <code>.test</code> végződést NEM fogadja el ("Invalid Redirect: must end with a public top-level domain"), ezért helyben a <code>booker-dev.oninflo.hu</code> nevet használjuk (lásd lent, "Helyi fejlesztői domain" szakasz). <strong>FIGYELEM</strong>: a monitoring route-ja <code>/login/{provider}/callback</code> (lásd <code>routes/web.php</code>), NEM <code>/auth/{provider}/callback</code> - ez utóbbi egy másik, gyakori Socialite-konvenció, de ebben a projektben nem ez van bekötve.</li>
<li>Kattints a <strong>Create</strong> gombra.</li>
</ul>
</li>
<li>Megkapod a <strong>Client ID</strong>-t és a <strong>Client Secret</strong>-et.</li>
</ol>
<hr>
<h3>2b) Facebook Belépés (Facebook Login Teszt Környezettel)</h3>
<p>A Meta (Facebook) szigorú előírásokat alkalmaz, de biztosít teszt fiókokat és teszt alkalmazásokat (Test Apps) a fejlesztéshez.</p>
<h4>Lépések:</h4>
<ol>
<li>Nyisd meg a <a href="https://developers.facebook.com/" target="_blank" rel="noopener noreferrer">Meta for Developers</a> oldalt és lépj be a Facebook fiókoddal.</li>
<li>Kattints az <strong>My Apps</strong> -&gt; <strong>Create App</strong> gombra.</li>
<li>Válaszd az <strong>Authenticate and request data from users with Facebook Login</strong> opciót (vagy <strong>Other</strong> -&gt; <strong>Consumer</strong> típus).</li>
<li>Add meg az alkalmazás nevét (pl. <code>Laravel Dev Login</code>).</li>
</ol>
<h4>Teszt Környezet Beállítása (Test App &amp; Test Users):</h4>
<p>A Facebook lehetőséget ad egy teljesen izolált <strong>Test App</strong> létrehozására:</p>
<ol>
<li>A meglévő dev appod műszerfalán a bal felső sarokban válaszd ki az app neve melletti dropdownt, és kattints a <strong>Create Test App</strong> gombra. Ez létrehoz egy külön ID-val rendelkező teszt alkalmazást.</li>
<li><strong>Facebook Login termék hozzáadása:</strong>
<ul>
<li>A bal oldali menüben adja hozzá a <strong>Facebook Login for Business</strong> vagy <strong>Facebook Login</strong> terméket.</li>
<li>Beállítások (Settings):
<ul>
<li><strong>Valid OAuth Redirect URIs:</strong> <code>https://booker-dev.oninflo.hu/login/facebook/callback</code> (a régi <code>https://monitoring.test/login/facebook/callback</code> mellé is felvehető) - <strong>FIGYELEM</strong>: a monitoring route-ja <code>/login/{provider}/callback</code> (lásd <code>routes/web.php</code>), NEM <code>/auth/{provider}/callback</code>, és a Facebook Login KIZÁRÓLAG <code>https://</code>-t fogad el, <code>http://</code>-t nem (lásd lent, "Hibaelhárítás" szakasz).</li>
</ul>
</li>
</ul>
</li>
<li><strong>Teszt Fiókok (Test Users) kezelése:</strong>
<ul>
<li>Bal oldali menü: <strong>App roles</strong> (vagy <strong>Roles</strong>) -&gt; <strong>Test Users</strong>.</li>
<li>Kattints az <strong>Add Test Users</strong> gombra. Létrehozhatsz szimulált Facebook fiókokat jelszóval, így nem kell a saját személyes profilodat használni a tesztelés során!</li>
</ul>
</li>
</ol>
<h4>Hitelesítő Adatok Beszerzése:</h4>
<ol>
<li>Bal oldali menü: <strong>App settings</strong> -&gt; <strong>Basic</strong>.</li>
<li>Másold ki az <strong>App ID</strong> és <strong>App Secret</strong> értékeket (az App Secret megjelenítéséhez meg kell adnod a FB jelszavadat).</li>
</ol>
<hr>
<h3>3) Hibaelhárítás: "Facebook észlelte, hogy [App] nem biztonságos kapcsolatot használ"</h3>
<p>Ha a Facebook bejelentkezés gombra kattintva ezt (vagy ennek angol megfelelőjét,
"Facebook has detected that [App] isn't using a secure connection to transfer
information") kapod, az <strong>nem app-oldali kódhiba</strong>, hanem a Meta platform
szintű, kikerülhetetlen megkötése: a Facebook Login <strong>kizárólag <code>https://</code>
redirect URI-t fogad el</strong> - ha a ténylegesen elküldött redirect URI
<code>http://</code>-vel kezdődik, a Facebook ezzel az üzenettel egyszerűen blokkolja a
bejelentkezést, mielőtt bármi történne.</p>
<p><strong>A monitoring projektben ennek tipikus oka az <code>.env</code> <code>APP_URL</code>-je</strong>, mert ebből
származik a <code>FACEBOOK_REDIRECT_URI</code> is (lásd <code>config/services.php</code>
<code>'facebook.redirect'</code>):</p>
<pre class="doc-code"><code>FACEBOOK_REDIRECT_URI="${APP_URL}/login/facebook/callback"
</code></pre>
<p>Ha az <code>APP_URL</code> a helyi dev HTTP-porton áll (<code>APP_URL=http://monitoring.test:70</code></p>
<ul>
<li>ez a <a href="{{ route('admin.docs.deploy-local') }}">{{ __('admin-docs.pages.deploy-local.title', [], 'hu') }}</a>-ben is dokumentált, teljesen jogos módja a projekt
lokális futtatásának NEM-Facebook funkciókhoz), a Facebooknak ténylegesen
<code>http://monitoring.test:70/login/facebook/callback</code> megy ki - ez váltja ki a
fenti hibát.</li>
</ul>
<p><strong>Megoldás Facebook Login teszteléséhez:</strong></p>
<ol>
<li>Állítsd át (ideiglenesen, vagy Facebook-teszteléshez tartósan) az
<code>.env</code>-ben:
<pre class="doc-code"><code>APP_URL=https://monitoring.test
</code></pre>
majd <code>php artisan config:clear</code> (vagy a php-fpm/queue konténer
újraindítása), mert az <code>APP_URL</code> config-cache-elve is lehet.</li>
<li>A böngészőben magát az oldalt is <strong><code>https://monitoring.test</code></strong>-en keresztül
nyisd meg (ne a <code>:70</code>-es HTTP porton) - a redirect URI a ténylegesen
meglátogatott oldalból, nem csak az <code>.env</code>-ből származik.</li>
<li>A Meta App Dashboardban (Facebook Login -&gt; Settings -&gt; Valid OAuth
Redirect URIs) pontosan ez legyen regisztrálva:
<pre class="doc-code"><code>https://monitoring.test/login/facebook/callback
</code></pre>
(lásd fent a "FIGYELEM" megjegyzést a <code>/login/{provider}/callback</code> route-ról.)</li>
<li><strong>Előfeltétel, hogy a <code>https://monitoring.test</code> egyáltalán hibátlanul
betöltsön a böngésződben</strong>: a <code>docker/certs/*.pem</code> fájlok nincsenek
verziókezelve, a saját gépeden kell generálni őket a helyi mkcert CA-val
(lásd <a href="{{ route('admin.docs.deploy-local') }}">{{ __('admin-docs.pages.deploy-local.title', [], 'hu') }}</a> "6. HTTPS tanúsítvány" szakasza). Generálás:
@include('admin.docs.partials.mkcert')
Ez önmagában nem a Facebook-hibát okozza (az a redirect URI sémája
miatt van), de enélkül a HTTPS oldal böngésző-figyelmeztetéssel töltene
be, mielőtt egyáltalán a Facebook-flow-ig eljutnál.</li>
</ol>
<hr>
<h3>4) Helyi fejlesztői domain: <code>booker-dev.oninflo.hu</code></h3>
<p>A Google OAuth csak publikus végződésű domaint (vagy <code>localhost</code>-ot) fogad el
redirect URI-ként, a <code>.test</code>-et nem. A redirect URI-t a Google nem hívja
meg, csak a formáját ellenőrzi - ezért elég, ha a SAJÁT gépünkön a név a
Dockerre mutat, DNS-rekord nem kell.</p>
<ol>
<li><code>/etc/hosts</code> (sudo):
<pre class="doc-code"><code>127.0.0.1 booker-dev.oninflo.hu
</code></pre>
</li>
<li>Tanúsítvány (mkcert, egyszer kell telepíteni és a helyi CA-t felvenni):
<pre class="doc-code"><code class="language-bash">sudo apt install mkcert libnss3-tools</code></pre>
@include('admin.docs.partials.mkcert', ['hosts' => 'monitoring.test "*.monitoring.test" booker-dev.oninflo.hu'])
<pre class="doc-code"><code class="language-bash">docker restart monitoring-nginx-container</code></pre>
(A fájlnevek maradnak, amiket a <code>docker/nginx/default.conf</code> hivatkozik.)</li>
<li><code>docker/nginx/default.conf</code> <code>server_name</code>-jében szerepel a
<code>booker-dev.oninflo.hu</code>, a <code>.env</code>-ben <code>APP_URL=https://booker-dev.oninflo.hu</code>.</li>
<li>A teljes belépési folyamatot ezen a hoston kell végigcsinálni (NE a
<code>monitoring.test</code>-en indítsd) - különben a session süti nem közös, és a
Socialite "InvalidStateException"-t dob a callbacknél.</li>
</ol>

