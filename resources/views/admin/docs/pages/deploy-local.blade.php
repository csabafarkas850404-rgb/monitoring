@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb', 's3', 'sns']])
<p>Ez a dokumentum végigvezet azon, hogyan húzd fel a monitoring projektet egy vadonatúj
gépen, a repo klónozásától a bejelentkezésig. A projekt <strong>teljesen Docker
alapú</strong> helyi fejlesztésre - a host gépen NEM kell PHP/Composer/MySQL/Redis,
csak Docker + Node.js (a frontend asseteket kényelmesebb hoston buildelni,
de az is mehetne konténerből).</p>
<h2>1. Előfeltételek</h2>
<ul>
<li>
<p><strong>Docker</strong> + <strong>Docker Compose</strong> (v2, a <code>docker compose</code> alparancs).</p>
</li>
<li>
<p><strong>Node.js</strong> (20 vagy 22) + <strong>npm 10 vagy újabb</strong> (a frontend build-hez,
<code>package.json</code> <code>vite</code>-ot használ). A Debian/Ubuntu <code>npm</code> csomagja (9.2.0)
hibás: a más platformokra szánt opcionális bináris csomagokat (rolldown,
tailwind, lightningcss) rosszul kezeli, ettől a <code>node_modules</code> elcsúszik, és
a későbbi <code>npm install</code>-ok "Cannot read properties of null (reading
'edgesOut')" hibával elhasalnak. Ilyenkor sudo nélkül, a saját
felhasználódnak telepíts újabbat (a <code>~/.local/bin</code> legyen a <code>PATH</code> elején),
majd egy <code>npm ci</code>-vel építsd újra a <code>node_modules</code>-t:</p>
<pre class="doc-code"><code class="language-bash">npx -y npm&#64;10 install -g npm&#64;10 --prefix "$HOME/.local"
npm --version   # 10.x
npm ci
</code></pre>
</li>
<li>
<p>Opcionális: <strong><a href="https://github.com/FiloSottile/mkcert" target="_blank" rel="noopener noreferrer">mkcert</a></strong>, ha
helyben is érvényes (nem böngésző-figyelmeztetéses) HTTPS tanúsítványt
szeretnél - lásd 6. pont, e nélkül is működik az app HTTP-n.</p>
</li>
</ul>
<h2>2. Repo klónozása</h2>
<pre class="doc-code"><code class="language-bash">git clone &lt;repo-url&gt; monitoring
cd monitoring
</code></pre>
<h2>3. Composer hitelesítés</h2>
<p>A projekt minden függősége nyilvános (Packagist), a <code>composer install</code>-hoz
nincs szükség <code>auth.json</code>-ra. (Korábban a hibabejelentő, az admin-naplózó, a nyelvválasztó és a
süti-hozzájárulás külön, privát <code>csafa/*</code> csomag volt; ezek kódja ma az <code>app/</code>
alatt van, lásd a <a href="{{ route('admin.docs.admin-error-reporter') }}">hibabejelentő</a> és a
<a href="{{ route('admin.docs.admin-db-logs') }}">DB-napló</a> oldalát.)</p>
<h2>4. <code>.env</code> létrehozása</h2>
<pre class="doc-code"><code class="language-bash">cp .env.example .env
</code></pre>
<p><strong>Projektnév (<code>APP_SLUG</code>).</strong> Az <code>.env</code> <code>APP_SLUG</code> kulcsa (alapérték:
<code>monitoring</code>) adja a konténerek (<code>&lt;slug&gt;-php-container</code> stb.), a docker network és az nginx
<code>&lt;slug&gt;.test</code> aliasának nevét, valamint a JWT audience, a session cookie és a hibanapló
<code>source</code> alapértékét; a megjelenített név az <code>APP_NAME</code>. Ebben a dokumentumban a
<code>monitoring-...</code> konténer- és hostnevek az alapértékre vonatkoznak: más <code>APP_SLUG</code>-nál
a <code>monitoring</code> előtag helyére azt kell érteni. A <code>docker compose</code> service-nevek
(<code>monitoring-php</code>, <code>monitoring-mysql</code> stb.) viszont fixek, azok nem változnak.
Új termék indítása (klón + <code>upstream</code> remote) a <code>README.md</code> "Új termék indítása" szakaszában
van.</p>
<p>A legtöbb env változó (Stripe, Billingo, Firebase,
AWS) üresen maradhat lokál fejlesztéshez - az érintett funkciók (fizetés,
számlázás, push) ilyenkor csendben ki vannak kapcsolva
vagy hibaüzenettel jeleznek, lásd a részletes modul-dokumentumokat
(<a href="{{ route('admin.docs.payment') }}">{{ __('admin-docs.pages.payment.title', [], 'hu') }}</a>, <a href="{{ route('admin.docs.invoicing') }}">{{ __('admin-docs.pages.invoicing.title', [], 'hu') }}</a>,
<a href="{{ route('admin.docs.notifications') }}">{{ __('admin-docs.pages.notifications.title', [], 'hu') }}</a>). Ha ezeket a modulokat is ki akarod próbálni, a
kapcsolódó <code>.env</code> kulcsokat a linkelt dokumentumok "Tesztelés" fejezete
írja le részletesen.</p>
<p>A <code>.env</code>-ben alapból beállított kapcsolati adatok (<code>DB_HOST=127.0.0.1</code>,
<code>DB_DATABASE=monitoring</code>, <code>DB_USERNAME=root</code>, <code>REDIS_HOST=127.0.0.1</code>,
<code>DYNAMODB_LOCAL_ENDPOINT=http://127.0.0.1:8100</code> stb.) a lenti Docker
Compose stack portra-nyitott szolgáltatásaihoz illeszkednek - localhost-ként
kell hagyni, MERT a <code>monitoring-php</code> konténer <code>network_mode</code> nélkül, de a
<code>monitoring</code> docker networkön csatlakozik a többi konténerhez, és a
<code>docker-compose.yml</code> a host <code>127.0.0.1</code>-re is kiadja a szükséges portokat
(3296→MySQL, 6369→Redis, 8100→DynamoDB) - lásd 8. pont.</p>
<h2>5. <code>/etc/hosts</code> bejegyzés</h2>
<p>Az nginx konténer a <code>monitoring.test</code> domainre van konfigurálva
(<code class="doc-ref" title="docker/nginx/default.conf">docker/nginx/default.conf</code>):</p>
<pre class="doc-code"><code class="language-bash">echo "127.0.0.1 monitoring.test" | sudo tee -a /etc/hosts
</code></pre>
<p>Ezután <code>APP_URL</code> a <code>.env</code>-ben: <code>APP_URL=https://monitoring.test</code> (vagy
<code>http://monitoring.test:70</code>, lásd 6. pont). Az <code>.env.example</code> alapértéke
<code>APP_URL=http://localhost</code>, ezt át kell írni. Az nginx a <code>booker-dev.oninflo.hu</code>
hosztnevet is kiszolgálja (a <code>/etc/hosts</code>-ba ugyanúgy <code>127.0.0.1</code>-gyel
felvéve) - a fejlesztői gépen jelenleg ez az <code>APP_URL</code>.</p>
<h2>6. HTTPS tanúsítvány</h2>
<p>A <code class="doc-ref" title="docker/certs">docker/certs/</code> alatti <code>*.pem</code> fájlok a <code>.gitignore</code>-ban
vannak (a privát kulcs miatt, és mert egy másik gép mkcert CA-ját a böngésződ
úgysem ismerné), tehát <strong>minden fejlesztő a saját gépén generálja</strong> őket. Az
nginx 443-on ezeket várja (<code>monitoring.test+11.pem</code> / <code>monitoring.test+11-key.pem</code>,
lásd <code class="doc-ref" title="docker/nginx/default.conf">docker/nginx/default.conf</code>), nélkülük a
HTTPS nem indul el. Két lehetőség:</p>
<ul>
<li><strong>Egyszerűbb</strong>: fejlesztéskor egyszerűen a HTTP porton nyisd meg az
appot (<code>http://monitoring.test:70</code>) - ugyanaz a tartalom, nincs
tanúsítvány-figyelmeztetés.</li>
<li><strong>Ha ragaszkodsz a HTTPS-hez böngészőben is</strong>: telepítsd az mkcert-et,
futtasd <code>mkcert -install</code>-t (ez telepíti a helyi CA-t a rendszer/böngésző
tanúsítvány-tárolójába), majd generáld a két fájlt pontosan ezekkel a
fájlnevekkel, hogy az nginx config ne igényeljen módosítást:</li>
</ul>
@include('admin.docs.partials.mkcert')
<h2>7. Docker build + a MySQL/Redis/DynamoDB stack indítása</h2>
<p>A <code class="doc-ref" title="start-docker.sh">start-docker.sh</code> a helyes sorrendben (network →
MySQL primary+replica+Redis+DynamoDB → replikáció beállítása → PHP/queue/scheduler →
nginx) húzza fel a teljes stacket, és megvárja, amíg minden healthy:</p>
<pre class="doc-code"><code class="language-bash">./start-docker.sh
</code></pre>
<p>Ez elsőre buildeli is a <code>monitoring-php</code>/<code>monitoring-queue-worker</code> image-et (a
<code class="doc-ref" title="docker/php/Dockerfile">docker/php/Dockerfile</code> alapján) - ez pár percig
tarthat. <strong>Megjegyzés a fájl-tulajdonos jogosultságokról</strong>: a Dockerfile
<code>UID=1000</code>/<code>GID=1000</code> build-argokkal hoz létre egy <code>dockeruser</code>-t (ez a
leggyakoribb első Linux-user uid/gid egy gépen). Ha a te host-felhasználód
uid/gid-je NEM 1000/1000 (<code>id -u</code>/<code>id -g</code>), a konténerben létrehozott
fájlok (pl. <code>storage/logs/*</code>, cache) más tulajdonost kapnak, mint a host
usered - ez működést nem akadályoz, csak kényelmetlen (host oldalról
<code>sudo</code> kellhet egyes fájlok törléséhez). Ha ez zavar, add meg a build
argokat a <code>docker-compose.yml</code> <code>monitoring-php</code>/<code>monitoring-queue-worker</code>
<code>build:</code> szekciójában:</p>
<pre class="doc-code"><code class="language-yaml">build:
    dockerfile: ./docker/php/Dockerfile
    args:
        UID: "1001"   # a te uid-ed
        GID: "1001"   # a te gid-ed
</code></pre>
<h2>8. Composer + npm függőségek telepítése</h2>
<pre class="doc-code"><code class="language-bash">docker compose exec monitoring-php composer install
npm install
npm run build   # vagy `npm run dev` fejlesztés közben (Vite watch)
</code></pre>
<h2>9. Alkalmazás kulcs, migrációk, storage symlink</h2>
<pre class="doc-code"><code class="language-bash">docker compose exec monitoring-php php artisan key:generate
docker compose exec monitoring-php php artisan migrate
docker compose exec monitoring-php php artisan storage:link
</code></pre>
<p>A <code>migrate</code> a fenti <code>start-docker.sh</code> által már felállított MySQL
primary→replica replikációra ír - a migrációk (Schema builder) mindig a
write connection-t használják, lásd <a href="{{ route('admin.docs.aurora') }}">{{ __('admin-docs.pages.aurora.title', [], 'hu') }}</a>.</p>
<h2>10. DynamoDB táblák létrehozása</h2>
<p>A DynamoDB Local konténer üres induláskor - a projekt minden DynamoDB-s
modelljéhez (payments, audit log, FCM tokenek, jogi
elfogadások, értesítések, külső API napló - összesen 6 tábla) van egy-egy
dedikált, idempotens artisan parancs, amiket egyben is lefuttathatsz:</p>
<pre class="doc-code"><code class="language-bash">docker compose exec monitoring-php php artisan dynamodb:create-tables
</code></pre>
<p>(Külön-külön: <code>dynamodb:create-payments-table</code>, <code>create-audit-logs-table</code>, <code>create-fcm-tokens-table</code>,
<code>create-legal-acceptances-table</code>, <code>create-notifications-table</code>,
<code>create-external-api-logs-table</code>.)</p>
<p>Ellenőrzés a DynamoDB admin GUI-n: <a href="http://localhost:8001" target="_blank" rel="noopener noreferrer">http://localhost:8001</a>.</p>
<h2>11. Seed adatok (opcionális, de ajánlott)</h2>
<pre class="doc-code"><code class="language-bash">docker compose exec monitoring-php php artisan db:seed
</code></pre>
<p>Ez létrehoz egy jogi-megfelelőségi alapadatot (<code>LegalComplianceSeeder</code>),
egy fix dev-teszt usert (<code>TestUserSeeder</code>, lásd
<code class="doc-ref" title="database/seeders/TestUserSeeder.php">database/seeders/TestUserSeeder.php</code>),
a GYIK kategóriáit/tételeit (<code>FaqSeeder</code>) és egy <code>test&#64;example.com</code> factory-usert -
ezekkel tudsz először bejelentkezni. Demó adatokhoz (több user, matchek) lásd
<code class="doc-ref" title="database/seeders/DevMatchDemoSeeder.php">database/seeders/DevMatchDemoSeeder.php</code>:</p>
<pre class="doc-code"><code class="language-bash">docker compose exec monitoring-php php artisan db:seed --class=DevMatchDemoSeeder
</code></pre>
<h2>12. Ellenőrzés</h2>
<ul>
<li><a href="https://monitoring.test" target="_blank" rel="noopener noreferrer">https://monitoring.test</a> (vagy <a href="http://monitoring.test:70" target="_blank" rel="noopener noreferrer">http://monitoring.test:70</a>, lásd 6. pont)</li>
<li>DynamoDB admin: <a href="http://localhost:8001" target="_blank" rel="noopener noreferrer">http://localhost:8001</a></li>
<li>Bejelentkezés a <code>TestUserSeeder</code> által létrehozott userrel (lásd a
seeder forrását a pontos email/jelszóért).</li>
<li>Queue worker logja: <code>docker logs -f monitoring-queue-worker-container</code>
(lásd <a href="{{ route('admin.docs.queue') }}">{{ __('admin-docs.pages.queue.title', [], 'hu') }}</a>).</li>
<li>Scheduler logja: <code>docker logs -f monitoring-scheduler-container</code>. A <code>monitoring-scheduler</code>
service a <code>php artisan schedule:work</code>-öt futtatja (monitor-ellenőrzések, riportok, takarítás), és a
<code>start-docker.sh</code> indítja; nélküle a monitorok állapota nem frissül.</li>
</ul>
<h2>12.5 Csatlakozás a MySQL-hez grafikus klienssel (MySQL Workbench)</h2>
<p>A MySQL a hostról a compose által kitett porton érhető el (a stack futnia kell: <code>./start-docker.sh</code>). A bejegyzés a <code>New Connection</code> ablakban:</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr><th>Beállítás</th><th>Primary (írás-olvasás)</th><th>Replica (csak olvasás)</th></tr>
</thead>
<tbody>
<tr><td>Connection Method</td><td colspan="2">Standard (TCP/IP)</td></tr>
<tr><td>Hostname</td><td colspan="2"><code>127.0.0.1</code> (ne <code>localhost</code>: az socketet próbálna)</td></tr>
<tr><td>Port</td><td><code>HOST_PORT_MYSQL</code> az <code>.env</code>-ből (a monitoringnál <code>3396</code>; ha nincs megadva: <code>3296</code>)</td><td><code>HOST_PORT_MYSQL_REPLICA</code> (a monitoringnál <code>3397</code>; alapérték: <code>3297</code>)</td></tr>
<tr><td>Username</td><td colspan="2"><code>DB_USERNAME</code> az <code>.env</code>-ből (helyben <code>root</code>)</td></tr>
<tr><td>Password</td><td colspan="2"><code>DB_PASSWORD</code> az <code>.env</code>-ből (helyben <code>root</code>), a <code>Store in Vault...</code> gombbal mentve</td></tr>
<tr><td>Default Schema</td><td colspan="2"><code>DB_DATABASE</code> (a monitoringnál <code>monitoring</code>); a teszt- és Dusk-adatbázis: <code>monitoring_test</code>, <code>monitoring_dusk</code></td></tr>
</tbody>
</table></div>
<ul>
<li>A kapcsolat nem SSL-es: a <code>Use SSL</code> legyen <code>No</code> (helyi fejlesztés).</li>
<li>A <code>monitoring-mysql</code>, <code>monitoring-redis</code> stb. nevek csak a Docker hálózaton belül működnek (a PHP konténer használja őket); a hostról mindig <code>127.0.0.1</code> + a fenti kitett port.</li>
<li>A replica csak olvasásra való (a replikáció a <code>monitoring-mysql-replica-init</code> konténerrel áll be); írni csak a primaryn szabad.</li>
<li>Másik projekt (pl. a booker) stackje más portokon fut, így a kettő egyszerre is csatlakoztatható külön kapcsolatként.</li>
<li>Ha a kapcsolat <code>Can't connect</code> hibát ad: <code>docker ps</code>, hogy fut-e a <code>monitoring-mysql-container</code> (<code>healthy</code>), és <code>grep HOST_PORT_MYSQL .env</code> a tényleges portért.</li>
</ul>

<h2>12.6 Helyi e-mailek (regisztrációs aktiváló levél, jelszó-visszaállítás)</h2>
<p>Helyben az <code>.env</code>-ben <code>MAIL_MAILER=log</code> van: a levelek <strong>nem mennek ki</strong> sehova, a teljes üzenet
(a hivatkozásokkal együtt) a naplóba kerül. A levelek a <code>mail</code> queue-n mennek, ezért a <code>monitoring-queue-worker-container</code>
futnia kell. Az aktiváló (vagy jelszó-visszaállító) hivatkozás kikeresése:</p>
<pre><code>docker exec monitoring-php-container sh -c 'grep -o "http[^ \"&lt;&gt;]*email/verify[^ \"&lt;&gt;]*" storage/logs/laravel-$(date +%F).log | tail -1'</code></pre>
<p>A találatot a böngészőbe másolva a fiók aktiválódik (a hivatkozás 60 percig érvényes). Ha valódi kézbesítést szeretnél, állíts be egy
SMTP-szolgáltatót az <code>.env</code>-ben (<code>MAIL_MAILER=smtp</code>, <code>MAIL_HOST</code>, <code>MAIL_PORT</code>, ...).</p>

<h2>13. Automata tesztek</h2>
<p>A fő adatbázis helyben alapból <code>sqlite :memory:</code> (<code class="doc-ref" title="phpunit.xml">phpunit.xml</code>) -
a fejlesztői <code>monitoring</code> MySQL adatbázishoz nem nyúl. A DynamoDB-ben külön
<code>_test</code> táblákat használ (<code>php artisan dynamodb:create-test-tables --env=testing</code>), (a tábla nevét lásd
<code>App\Models\Concerns\UsesTestScopedTable</code>; a <code>make test</code> és a <code>make test-mysql</code> létrehozza a teszttáblákat, ha hiányzik). A tesztek nem támaszkodhatnak a fejlesztői <code>.env</code> értékeire:
a CI a <code>.env.example</code>-t használja (más nyelv, kikapcsolt SMS-belépés, üres közösségi kliens-azonosítók), ezért ami a tesztnek kell,
azt a <code>phpunit.xml</code> vagy maga a teszt állítja be. Ha egy teszt a környezetet átállítja (<code>$this-&gt;app['env']</code>), a Dynamo-modellek a
<code>_test</code> utótag nélküli táblákat célozzák: ott a DynamoDB-írásokat (audit-job) le kell fogni. A Redist a fejlesztői
konténeren éri el, de saját adatbázis-indexen (dev: 0/1, Dusk: 2/3,
PHPUnit: 4/5, a "másik régió" teszt-kapcsolata: 6) és <code>test:</code> előtagú
pub/sub csatornákkal (lásd <code class="doc-ref" title="phpunit.xml">phpunit.xml</code>):</p>
<pre class="doc-code"><code class="language-bash">docker compose exec monitoring-php php -d memory_limit=2G vendor/bin/phpunit
</code></pre>
<p>A teljes futáshoz 2G memória kell (a konténer alapértéke 512M): az <code>AdminNavLinksSmokeTest</code> a helyi
<code>storage/sql-cache-admin-log</code> profiler-fájljait is listázza, ezekből fejlesztés közben több tízezer gyűlik össze.
A <code>make test</code> ugyanígy futtatja. Egy-egy tesztfájlhoz elég az alapérték.</p>
<p><strong>Egyidejű futások:</strong> a tesztek közös, valódi tárolókat használnak (a <code>_test</code>
DynamoDB-táblák és a teszt Redis
adatbázisok), ezért két párhuzamos futás egymás adatát rontja, és
véletlenszerű hibák jönnek (külön-külön futtatva mind zöldek). A
<code class="doc-ref" title="tests/bootstrap.php">tests/bootstrap.php</code> ezért fájl-zárral
(<code>storage/framework/phpunit.lock</code>) sorba állítja a futásokat: a második
futás kiírja, hogy vár, és az első végeztével indul (30 perc után zár nélkül
indul). Kikapcsolható: <code>PHPUNIT_NO_LOCK=1</code>.</p>
<p><strong>MySQL-en (mint a CI):</strong> a CI (<code class="doc-ref" title=".github/workflows/tests.yml">.github/workflows/tests.yml</code>)
MySQL-en futtatja a csomagot, mert az SQLite több hibát nem fog meg (pl.
unsigned oszlopba írt negatív érték, tranzakción kívüli írás). Helyben
ugyanez egy KÜLÖN <code>monitoring_test</code> adatbázison:</p>
<pre class="doc-code"><code class="language-bash">make test-mysql
make test-mysql FILE=tests/Feature/SomeTest.php
</code></pre>
<p><strong>Böngészőtesztek (Laravel Dusk, <code>tests/Browser</code>):</strong> a selenium konténer
Chrome-jával futnak, külön <code>monitoring_dusk</code> adatbázison, a 2-3-as Redis
adatbázison és <code>_dusk</code> suffixű DynamoDB-táblákon (az
<code>APP_ENV=dusk.local</code> miatt, lásd <code>App\Models\Concerns\UsesTestScopedTable</code>) -
ezeket a <code>make test-dusk</code> hozza létre, és a <code>DuskTestCase</code> minden teszt
előtt kiüríti. A <code>.env.dusk.local</code> generált fájl: a <code>.env.example</code>-ből és a
<code class="doc-ref" title="tests/Browser/env/local.env">tests/Browser/env/local.env</code> eltéréseiből
áll össze (a CI ugyanígy a <code>ci.env</code>-ből), így új kulcsnál nem kell kézzel
frissíteni:</p>
<pre class="doc-code"><code class="language-bash">make test-dusk
make test-dusk FILE=tests/Browser/LoginTest.php
</code></pre>
<p>A Dusk-tesztek a lefordított frontendet (<code>public/build</code>) használják - JS-
módosítás után előbb <code>npm run build</code> kell.</p>
<p><strong>JS unit-tesztek (Vitest, <code>tests/js</code>):</strong> a <code>resources/js</code> modulok (pl. az
avatar- és űrlap-helperek, az olvasatlan-jelvény) jsdom-
környezetben, a hoston futnak (a PHP-konténerben nincs Node):</p>
<pre class="doc-code"><code class="language-bash">make test-js
make test-js FILE=tests/js/unread-badges.test.js
</code></pre>
<p>A tesztek a felületi szövegeket a fordítási kulcsokból veszik (<code>__()</code>), a
böngésző nyelve magyarra van rögzítve (<code>tests/DuskTestCase.php</code>). Admin
oldalakra nincs Dusk teszt - azokat a feature tesztek fedik le.</p>
<p><strong>Statikus elemzés (Larastan/PHPStan, 5-ös szint):</strong> a <code>phpstan.neon</code>
az <code>app</code>, <code>config</code>, <code>database</code> és <code>routes</code> mappákat elemzi, a
meglévő, nem javított találatokat a <code>phpstan-baseline.neon</code> rögzíti. Csak <strong>új</strong>
hibára bukik (a CI-ban a PHPUnit job Pint utáni lépése ugyanezt futtatja):</p>
<pre class="doc-code"><code class="language-bash">make stan
</code></pre>
<p>Egy baseline-bejegyzés javítása után a fájlból törölni kell (a PHPStan egy már nem
előforduló bejegyzést hibaként jelez) - a baseline újragenerálása:
<code>docker exec monitoring-php-container vendor/bin/phpstan analyse --memory-limit=2G --generate-baseline phpstan-baseline.neon</code>.
Új kódban ne a baseline-t bővítsd: a hibát javítsd (relációkhoz <code>&#64;return HasMany&lt;Model, $this&gt;</code>
típusjegyzet kell, a modellek <code>casts()</code>-át az elemző a <code>parseModelCastsMethod</code> beállítással
olvassa). A DynamoDB-modellek attribútumai <code>&#64;property mixed</code> jegyzetekkel szerepelnek az osztály docblockjában.</p>
<p><strong>FIGYELEM:</strong> a teszt-adatbázist sose <code>--env=testing</code>-gel kezeld (pl.
<code>php artisan migrate:fresh --env=testing</code>) - <code>.env.testing</code> nincs, ezért az
a fejlesztői <code>.env</code>-re, vagyis a <code>monitoring</code> adatbázisra esik vissza és
kiüríti. Ha kell, mindig explicit <code>-e DB_DATABASE=monitoring_test</code>-tel.</p>
<p>(Ne a <code>composer.json</code> <code>test</code> scriptjét/<code>php artisan test</code>-et használd, ha
kifejezetten a nyers PHPUnit kimenetet szeretnéd - mindkettő ugyanazt a
suite-ot futtatja, csak a <code>php artisan test</code> Laravel-formázott kimenetet ad.)</p>
<h2>13.5 AWS-hez kötött opcionális részek: S3 és SMS</h2>

<p>Lokálisan alapból <strong>nincs szükség AWS-re</strong> (a fájlok a helyi lemezre kerülnek, az SMS-kód a naplóba). Két funkcióhoz kell valódi AWS-hozzáférés:</p>
<ul>
<li><strong>S3 (fájlfeltöltés)</strong>: profilkép, jogi dokumentumok és GYIK publikálása, számla-PDF és audit archívum. Külön fejlesztői bucket és szűk jogú IAM user kell, majd az <code>AWS_*</code> változók a <code>.env</code>-ben - lépésről lépésre: <a href="{{ route('admin.docs.aws-s3-setup') }}">{{ __('admin-docs.pages.aws-s3-setup.title', [], 'hu') }}</a>.</li>
<li><strong>SMS (AWS SNS)</strong>: a valódi SMS-küldéshez (<code>SMS_DRIVER=sns</code>) SNS-jogosultság, költségkeret és a sandbox-ba felvett saját telefonszám kell; költségek is: <a href="{{ route('admin.docs.aws-sms-setup') }}">{{ __('admin-docs.pages.aws-sms-setup.title', [], 'hu') }}</a>.</li>
</ul>
<p>Az összes AWS-szolgáltatás (DynamoDB, SES, SQS, CloudWatch, Cost Explorer stb.) beállításának áttekintése és a környezetenkénti különbségek: <a href="{{ route('admin.docs.aws') }}">{{ __('admin-docs.pages.aws.title', [], 'hu') }}</a>.</p>

<h2>13.6 A nyitóoldal bemutató képernyőképeinek újragenerálása</h2>
<p>A vendég nyitóoldal carouselje (<code>resources/views/welcome.blade.php</code>, <code>public/images/showcase/&lt;nyelv&gt;/</code>) egy Platinum
csomagos, több ügyfelet kezelő fiók képernyőképeit mutatja asztali és mobil nézetben, minden támogatott nyelven. A képeket a Dusk
<code>ShowcaseScreenshotsTest</code> készíti: demo-adatokat (14 monitor, ügyfélcsoportok, riasztási csatornák, státuszoldalak, incidensek)
tölt a <code>monitoring_dusk</code> adatbázisba, bejelentkezik, és oldalanként két képet ment (1366x860 és 390x844). A teszt a rendes Dusk-futásban kihagyja
magát, csak a <code>SHOWCASE_SCREENSHOTS=1</code> változóval fut (a Selenium konténer és a <code>make dusk-env</code> előfeltétel, mint a többi Dusk-tesztnél; a JS/CSS-t előbb <code>npm run build</code>):</p>
<pre><code>make dusk-env
docker compose up -d monitoring-selenium
docker exec -e SHOWCASE_SCREENSHOTS=1 monitoring-php-container php artisan dusk tests/Browser/ShowcaseScreenshotsTest.php
python3 tests/Browser/showcase/optimize.py</code></pre>
<ul>
<li>Egy nyelvre: <code>-e SHOWCASE_LOCALES=en</code>. A nyelvek a <code>config/language-selector.php</code> listáját követik.</li>
<li>A nyers PNG-k a <code>tests/Browser/screenshots/</code>-ba kerülnek (nem verziózott), az <code>optimize.py</code> a <code>public/images/showcase/</code>-be írja a WebP fájlokat (~1,5 MB összesen).</li>
<li>Ha új oldal kerül a carouselbe: a teszt oldallistája, a <code>welcome.blade.php</code> <code>$showcaseSlides</code> tömbje és a <code>pages.welcome.showcase_*</code> nyelvi kulcsok (mind a hat nyelven) együtt módosítandók.</li>
</ul>

<h2>14. Pentest eszközök (opcionális)</h2>
<p>A <code class="doc-ref" title="docker-compose.yml">docker-compose.yml</code> egy <code>pentest</code>
<a href="https://docs.docker.com/compose/how-tos/profiles/" target="_blank" rel="noopener noreferrer">compose profile</a>
mögött két konténert definiál: egy saját, több nyílt forráskódú eszközt
tartalmazó <code>monitoring-pentest-toolbox</code> image-et
(<code class="doc-ref" title="docker/pentest/Dockerfile">docker/pentest/Dockerfile</code>: <code>nmap</code>,
<code>sqlmap</code>, <code>ffuf</code>, <code>nuclei</code>, <code>testssl.sh</code>, pár
<a href="https://github.com/danielmiessler/SecLists" target="_blank" rel="noopener noreferrer">SecLists</a>
szólista) és a hivatalos <a href="https://www.zaproxy.org/" target="_blank" rel="noopener noreferrer">OWASP ZAP</a>
image-et daemon módban. Ezek a sima <code>./start-docker.sh</code>/<code>docker compose up</code>-pal
<strong>NEM</strong> indulnak el - <code>profiles</code> nélkül a compose teljesen kihagyja
őket, csak explicit kéréssel futnak:</p>
<pre class="doc-code"><code class="language-bash">docker compose --profile pentest up -d
</code></pre>
<p>Ez elsőre buildeli is a <code>monitoring-pentest-toolbox</code> image-et (hasonlóan a 7.
ponthoz), és felhúzza a <code>monitoring-pentest-zap</code> konténert is (ZAP REST API a
hoszt <code>8090</code> portján, <code>http://localhost:8090</code>). Mindkettő a <code>monitoring</code> docker
hálózaton csatlakozik, tehát <strong>csak a saját konténereinket</strong> (elsősorban a
<code>monitoring-nginx</code>-et) érik el - külső géphez, a hoszt más folyamataihoz vagy az
internethez nincs hozzáférésük. A <code>monitoring-nginx</code> szervíz emiatt egy
<code>monitoring.test</code> hálózati aliast is felvesz a <code>monitoring</code> hálózaton
(<code class="doc-ref" title="docker-compose.yml">docker-compose.yml</code>) - így a
pentest-konténerekből <code>https://monitoring.test</code> néven, kézi <code>/etc/hosts</code>-szerkesztés
nélkül is pontosan az a hosztnév illeszkedik, amire a 6. pontban tárgyalt
mkcert-tanúsítvány (<code class="doc-ref" title="docker/certs">docker/certs/</code>) ki van
állítva.</p>
<h3>14.1 nmap - port/szolgáltatás-felderítés</h3>
<pre class="doc-code"><code class="language-bash">docker compose exec monitoring-pentest-toolbox nmap -sV -p- --min-rate 500 monitoring-nginx
</code></pre>
<h3>14.2 testssl.sh - TLS-beállítások</h3>
<pre class="doc-code"><code class="language-bash">docker compose exec monitoring-pentest-toolbox testssl.sh --quiet --sneaky --openssl-timeout 10 monitoring.test:443
</code></pre>
<h3>14.3 nuclei - ismert CVE-k/rossz konfigok</h3>
<p>Az alapértelmezett <code>-c</code>/<code>-rate-limit</code> egy gyenge fejlesztői gépen (főleg
Xdebuggal) könnyen "unresponsive"-nak jelzi a célt - <code>-mhe</code> (max host error)
megemelésével ez elkerülhető:</p>
<pre class="doc-code"><code class="language-bash">docker compose exec monitoring-pentest-toolbox nuclei -u https://monitoring.test -tags cve,exposure,misconfig,default-login -mhe 500 -ni
</code></pre>
<h3>14.4 ffuf - elérhető útvonalak/fájlok felderítése</h3>
<pre class="doc-code"><code class="language-bash">docker compose exec monitoring-pentest-toolbox ffuf -u https://monitoring.test/FUZZ -w /opt/wordlists/common.txt -k -mc 200,301,302,401,403,500,503
</code></pre>
<h3>14.5 sqlmap - SQL injection</h3>
<p>A <code>--forms</code> kapcsoló nem mindig találja meg az űrlapot (pl. ha az
<code>action</code> egy másik hosztnévre - itt <code>APP_URL</code>-re - mutat), ezért
megbízhatóbb explicit <code>--data</code>-val, a <code>--csrf-token</code>/<code>--csrf-url</code>
kapcsolókkal (ezek minden kéréshez friss <code>_token</code>-t kérnek le, a Laravel
CSRF-middleware-je emiatt nem dobja el rögtön a kéréseket):</p>
<pre class="doc-code"><code class="language-bash">docker compose exec monitoring-pentest-toolbox sqlmap -u "https://monitoring.test/login" \
    --data "email=test@example.com&amp;password=x&amp;remember=&amp;_token=placeholder" \
    --csrf-token=_token --csrf-url="https://monitoring.test/login" \
    -p email,password --batch --level=1 --risk=1
</code></pre>
<h3>14.6 OWASP ZAP - automatizált web-scan (REST API)</h3>
<p>A ZAP daemon API-kulcs nélkül fut (<code>api.disablekey=true</code>, lásd
<code class="doc-ref" title="docker-compose.yml">docker-compose.yml</code>) - ez
<strong>csak</strong> azért biztonságos, mert a <code>8090</code> port a hoszt
<code>localhost</code>-jára van kiadva, kívülről nem érhető el. Spider (a publikusan
elérhető linkek feltérképezése):</p>
<pre class="doc-code"><code class="language-bash">curl -s "http://localhost:8090/JSON/spider/action/scan/?url=https://monitoring.test&amp;recurse=true"
# a visszaadott scanId-vel:
curl -s "http://localhost:8090/JSON/spider/view/status/?scanId=0"
curl -s "http://localhost:8090/JSON/spider/view/results/?scanId=0"
</code></pre>
<p>Hitelesített/aktív scanhez (form-kitöltés, payload-ek küldése) lásd a ZAP
dokumentációját (<code>/JSON/ascan/action/scan/</code>) - ez sok kérést generál, lásd a
lenti figyelmeztetést.</p>
<h3>Leállítás</h3>
<pre class="doc-code"><code class="language-bash">docker compose --profile pentest down
</code></pre>
<p><strong>FIGYELEM:</strong></p>
<ul>
<li>Ezeket az eszközöket <strong>csak</strong> a <code>monitoring.test</code>/<code>monitoring-nginx</code> helyi
konténer ellen használd - sose a <code>booker-dev.oninflo.hu</code> hosztnév, és sose
másik gép/éles környezet ellen (jogosulatlan pentest más rendszer ellen
jogsértő).</li>
<li>Az aktív/fuzzing-scanek (ffuf nagy szólistával, nuclei sok sablonnal,
ZAP active scan, sqlmap magasabb <code>--level</code>/<code>--risk</code>-szel) rengeteg
kérést generálnak - fontos funkciókat (pl. bejelentkezési
rate-limitet/abuse-limitet, lásd <code class="doc-ref" title="app/Http/Middleware/LightThrottle.php">LightThrottle</code>)
is kiválthatnak. Érdemes előtte egy gyors MySQL-dumpot venni, hogy biztosan
visszaállítható legyen:</li>
</ul>
<pre class="doc-code"><code class="language-bash">docker exec monitoring-mysql-container mysqldump -uroot -proot --set-gtid-purged=OFF --databases monitoring | gzip > monitoring-backup-pentest-elott.sql.gz
</code></pre>
<ul>
<li>A <code class="doc-ref" title="docker/pentest/reports">docker/pentest/reports/</code> és
<code class="doc-ref" title="docker/pentest/zap-reports">docker/pentest/zap-reports/</code>
mappák (<code>.gitignore</code>-olva) a géped lokális kimenet-tárolói - ide írathatod
az eszközök riportjait (<code>-o</code>/<code>-oC</code> kapcsolók), hogy a konténer
megszűnésekor se vesszenek el.</li>
</ul>
<h2>15. Hibaelhárítás</h2>
<p><strong>MySQL konténer <code>unhealthy</code>, log: <code>Failed to find valid data directory</code>.</strong>
A <code class="doc-ref" title="docker-compose.yml">docker-compose.yml</code> a <code>docker/mysql/data</code> és
<code>docker/mysql/replica-data</code> mappákat bind-mountolja <code>/var/lib/mysql</code>-ként
(<code>.gitignore</code>-olt, gépenként helyi állapot). Ha ezek a mappák egy másik
gépről lettek átmásolva (pl. <code>rsync</code>/<code>scp</code>-vel, tar-archívumból) és a
másolás hiányos volt (könyvtárstruktúra megvan, de az <code>ibdata1</code>/tábla-fájlok
hiányoznak), a MySQL nem tud elindulni. Megoldás: ürítsd ki mindkét mappa
tartalmát egy eldobható root konténerrel (host-oldali <code>sudo</code> helyett, mert
a fájlok a MySQL image <code>mysql</code> useréhez, uid 999-hez tartoznak), majd
indítsd újra:</p>
<pre class="doc-code"><code class="language-bash">docker compose stop monitoring-mysql monitoring-mysql-replica monitoring-mysql-replica-init
docker run --rm -v "$(pwd)/docker/mysql/data:/target" alpine sh -c 'rm -rf /target/* /target/.[!.]*'
docker run --rm -v "$(pwd)/docker/mysql/replica-data:/target" alpine sh -c 'rm -rf /target/* /target/.[!.]*'
./start-docker.sh
</code></pre>
<p><strong>A replika üres marad, pedig a primary-n van adat.</strong> A
<code>monitoring-mysql-replica-init</code> idempotens (<code class="doc-ref" title="docker/mysql/setup-replica.sh">docker/mysql/setup-replica.sh</code>) -
ha egyszer már sikeresen replikál (akár egy üres primary-val), egy
későbbi <code>docker compose up</code>/<code>start-docker.sh</code> <strong>nem</strong> dumpol újra, még ha
azóta migráltál/seedeltél is a primary-n. Ha ez történt, kézzel
újra kell szinkronizálni - lásd <a href="{{ route('admin.docs.aurora') }}#s2">{{ __('admin-docs.pages.aurora.title', [], 'hu') }}</a> 2. pontját a
replikáció-ellenőrzés parancsaihoz; a teljes újraszinkronizáláshoz állítsd
le a replikát (<code>STOP REPLICA; RESET REPLICA ALL; RESET MASTER;</code>), végezz
friss <code>mysqldump --all-databases --single-transaction --set-gtid-purged=ON</code>-t
a primary-ról, töltsd be a replicába, majd indítsd újra a
<code>CHANGE REPLICATION SOURCE TO ... SOURCE_AUTO_POSITION = 1; START REPLICA;</code>
parancsokat (pontosan úgy, ahogy <code>setup-replica.sh</code> teszi).</p>
<p><strong>"already exists" hiba migráció közben (<code>reported_errors</code>,
<code>error_subscriptions</code>, <code>logged_events</code>).</strong> A hibabejelentő táblái korábban egy
külön csomag 7 migrációjából jöttek, ma táblánként egy create migráció van
(<code>2026_05_18_000000_create_reported_errors_table</code>,
<code>2026_05_18_000001_create_error_subscriptions_table</code>,
<code>2026_09_22_000000_create_logged_events_table</code>). Ha a <code>migrations</code> táblában
egy migráció <strong>régi néven</strong> szerepel, mert a fájlt időközben átnevezték vagy
összevonták, a Laravel újra megpróbálja lefuttatni, és
"already exists" hibát dob (a régi migrációs sorokat - <code>create_error_reporter_tables</code>,
<code>add_*_to_reported_errors_table</code>, <code>*_logged_events_table</code>,
<code>make_user_id_nullable_on_error_subscriptions_table</code> - törölni, az újakat felvenni kell).
Ellenőrzés: <code>php artisan migrate:status</code>, majd
ha egy <code>Pending</code> sor olyan táblát hozna létre, ami már létezik, igazítsd a
<code>migrations</code> tábla rekordját a jelenlegi fájlnévhez
(<code>UPDATE migrations SET migration = '&lt;jelenlegi_fájlnév_php_nélkül&gt;' WHERE migration = '&lt;régi_név&gt;';</code>),
majd futtasd újra a <code>migrate</code>-et.</p>
<p><strong><code>Vite manifest</code> hiba a böngészőben.</strong> Futtasd <code>npm run build</code>-et (vagy
<code>npm run dev</code>-et fejlesztés közben) - lásd <code class="doc-ref" title="AGENTS.md">AGENTS.md</code>.</p>

