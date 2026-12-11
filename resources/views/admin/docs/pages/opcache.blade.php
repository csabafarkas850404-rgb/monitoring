@include('admin.docs.partials.aws-ref', ['services' => ['deploy']])
<h2>0. Megéri-e OPcache-t használni AWS Fargate-en?</h2>
<p><strong>Igen, egyértelműen</strong> - ez platformtól függetlenül szinte mindig megéri éles
PHP-nél, a Fargate/konténeres jelleg ezen nem változtat: az OPcache a
lefordított PHP bytecode-ot egy megosztott memóriaterületen (shared memory,
NEM lemezen) cache-eli a PHP-<strong>folyamaton belül</strong>, így minden kérésnél
elmarad az összes betöltött <code>.php</code> fájl újra-parse-olása/compile-olása -
tipikusan <strong>2-5x-ös válaszidő-javulás</strong> egy Laravel-méretű alkalmazásnál,
gyakorlatilag ingyen (nincs trade-off, ami miatt éles környezetben
kikapcsolva hagynád).</p>
<p>Két, kifejezetten Fargate-specifikus szempont, amit érdemes tudni (ezeket
ez a funkció alapértelmezetten már helyesen kezeli, lásd 2. pont):</p>
<ul>
<li><strong><code>opcache.validate_timestamps=0</code> ajánlott.</strong> Alapértelmezetten (<code>=1</code>) az
OPcache minden kérésnél <code>stat()</code>-olja az összes betöltött fájlt, hogy
észrevegye, ha megváltozott (élő, hosszan futó szerveren hasznos, ha ott
szerkeszted a kódot). Egy Fargate task image-e viszont <strong>immutable</strong> - a
kód SOSEM változik egy futó konténerben élőben, minden deploy egy vadonatúj
image (= új task) - tehát ez a per-kérés <code>stat()</code>-elgetés tiszta, felesleges
overhead, amit nyugodtan (és érdemes) kikapcsolni.</li>
<li><strong>A cache NEM oszlik meg a taskok között, és minden taskindításnál üres.</strong>
Az OPcache shared memory-ja <strong>egyetlen konténer/folyamat élettartamára</strong>
szól - egy autoscaling event (új task indul) vagy deploy után az adott
task cache-e üresen indul, és az első néhány kérés/fájl-betöltés
alkalmával töltődik fel ("warm-up"). Ez nem hátrány a nem-Fargate esethez
képest (egy hagyományos szerveren is üres a cache restart után), csak
fontos tudni, hogy NEM egy központi, tartósan megosztott cache-ről van
szó - minden taskpéldánynak megvan a saját, független OPcache-e.</li>
</ul>
<h2>1. Hogyan működik ez a projektben</h2>
<h3>1.1 Miért NEM a Laravel <code>.env</code>/<code>config()</code> a kapcsoló</h3>
<p>Fontos architekturális korlát, ami miatt ez a funkció <strong>nem</strong> a
<code class="doc-ref" title="config/app.php">config/app.php</code>-ban él, mint pl. az
<a href="{{ route('admin.docs.assets') }}">ASSET_DRIVER</a>: az <code>opcache.enable</code>, <code>opcache.enable_cli</code> és
<code>opcache.memory_consumption</code> mind <strong><code>PHP_INI_SYSTEM</code></strong> típusú direktívák -
ezek KIZÁRÓLAG a PHP-folyamat indulásakor, a <code>php.ini</code>/<code>conf.d/*.ini</code>
fájlokból állíthatók be, <strong>futásidőben (<code>ini_set()</code>) NEM módosíthatók</strong>. A
Laravel <code>.env</code> fájlját viszont a <code>Dotenv</code> csomag a <strong>userland bootstrap
alatt</strong>, tehát MÁR a <code>php.ini</code> feldolgozása UTÁN tölti be (lásd
<code class="doc-ref" title="bootstrap/app.php">bootstrap/app.php</code> teteje) - mire egy <code>env('OPCACHE_ENABLE')</code>
hívás lefutna, a PHP-folyamat OPcache-konfigurációja már régen eldőlt.</p>
<p>Emiatt ez a kapcsoló a <strong>konténer/infra szinten</strong> dől el: a
<code class="doc-ref" title="docker/php/opcache.ini">docker/php/opcache.ini</code> fájl PHP-natív
<code>${VAR}</code> env-interpollációt használ
(lásd <a href="https://www.php.net/manual/en/configuration.file.php" target="_blank" rel="noopener noreferrer">php.net/manual/en/configuration.file.php</a>),
ami a PHP-folyamat <strong>valódi OS környezeti változóit</strong> olvassa be a
<code>php.ini</code> feldolgozásakor - nem a Laravel <code>.env</code>-jét.</p>
<h3>1.2 A fájlok</h3>
<ul>
<li><code class="doc-ref" title="docker/php/opcache.ini">docker/php/opcache.ini</code> - a tényleges
direktívák, <code>${OPCACHE_ENABLE}</code> stb. interpollációval. <strong>Ugyanaz a fájl</strong>
mindkét image-ben (lokál dev ÉS éles) - a különbség csak abban van, hogy
milyen env értékek kerülnek elé (lásd lent).</li>
<li><code class="doc-ref" title="docker/php/Dockerfile">docker/php/Dockerfile</code> - lokál dev
alapértékek (<code>ENV OPCACHE_...</code>): <code>enable=1</code>, <code>enable_cli=1</code>,
<code>memory_consumption=128</code>, <strong><code>validate_timestamps=1</code></strong> (a kód élőben,
bind mount-tal változik, lásd <code>docker-compose.yml</code> <code>.:/var/www/html</code>).</li>
<li><code class="doc-ref" title="docker/production/Dockerfile">docker/production/Dockerfile</code> - éles
alapértékek: ugyanaz, de <strong><code>validate_timestamps=0</code></strong> (lásd 0. pont
indoklása).</li>
<li><code class="doc-ref" title="docker-compose.yml">docker-compose.yml</code> - a <code>monitoring-php</code> és
<code>monitoring-queue-worker</code> service-ek <code>environment:</code> blokkja a Dockerfile-beli
alapértékeket a <code>.env</code>-ből felülírhatóvá teszi, image-újraépítés nélkül
(lásd 2. pont).</li>
</ul>
<h3>1.3 Miért van <code>OPCACHE_ENABLE_CLI</code> külön</h3>
<p>A <code>php-fpm</code> (web, HTTP-kérések) és a <code>php artisan ...</code> (CLI - queue worker,
scheduler, egyszeri parancsok) <strong>két különböző SAPI/folyamat</strong>, saját,
egymástól független OPcache-példánnyal - az <code>opcache.enable</code> csak a
web-SAPI-ra vonatkozik, a CLI-re az <code>opcache.enable_cli</code> külön. Ez a
projektben kifejezetten releváns, mert a <code>monitoring-queue-worker</code> (lásd
<code>docker-compose.yml</code>, éles: külön ECS service, lásd
<a href="{{ route('admin.docs.deploy-production') }}#s3">{{ __('admin-docs.pages.deploy-production.title', [], 'hu') }}</a> 3. pont) egy <strong>hosszan futó</strong>
<code>php artisan queue:work</code> folyamat - ugyanúgy profitál az OPcache-ből, mint
egy web-kérés, ezért mindkét Dockerfile-ban <code>enable_cli=1</code> az alapérték
(a hivatalos PHP CLI SAPI alapértelmezése ezzel szemben <code>0</code>/kikapcsolt
lenne, mert egy tipikus, egyszer lefutó és kilépő CLI szkriptnél a
bemelegítés nem térülne meg - ez a projekt esete a hosszan futó worker
miatt más).</p>
<h2>2. Lokális kipróbálás</h2>
<p>Alapból (üres <code>.env</code> OPCACHE_* sorokkal) a <code>docker/php/Dockerfile</code> ENV
alapértékei érvényesülnek (<code>enable=1</code>, <code>enable_cli=1</code>,
<code>memory_consumption=128</code>, <code>validate_timestamps=1</code>) - ez gyakorlatilag
megegyezik a PHP 8.5 saját alapértelmezésével (OPcache PHP 8.5 óta mindig
be van fordítva és <code>opcache.enable=1</code> az alapértéke), tehát <strong>jelenleg is
ez fut</strong>, csak eddig nem volt explicit/hangolható.</p>
<h3>2.1 Ki/bekapcsolás vagy hangolás</h3>
<p><code>.env</code>:</p>
<pre class="doc-code"><code class="language-dotenv">OPCACHE_ENABLE=0
</code></pre>
<p>majd a <code>monitoring-php</code> (és ha a queue workert is érinti, a
<code>monitoring-queue-worker</code>) konténer újraindítása - <strong>image-újraépítés NEM
kell</strong>, mert az <code>environment:</code> blokk <code>docker compose up</code>/<code>restart</code> alatt is
újraolvassa a <code>.env</code>-et:</p>
<pre class="doc-code"><code class="language-bash">docker compose up -d monitoring-php monitoring-queue-worker
</code></pre>
<h3>2.2 Ellenőrzés</h3>
<pre class="doc-code"><code class="language-bash">docker compose exec monitoring-php php -i | grep -i "opcache.enable\|opcache.memory\|opcache.validate"
</code></pre>
<p>Vagy alkalmazásból (pl. <code>php artisan tinker</code> - ez a CLI SAPI-t, tehát az
<code>OPCACHE_ENABLE_CLI</code> értékét tükrözi):</p>
<pre class="doc-code"><code class="language-bash">docker compose exec monitoring-php php artisan tinker --execute="var_dump(function_exists('opcache_get_status') ? opcache_get_status(false) : null);"
</code></pre>
<p>Ha az OPcache be van kapcsolva, a <code>opcache_get_status()</code> egy tömböt ad
vissza (<code>opcache_enabled =&gt; true</code>, <code>memory_usage</code>, <code>opcache_statistics</code> -
köztük <code>hits</code>/<code>misses</code>, amik pár kérés után emelkedni kezdenek); ha ki van
kapcsolva vagy a függvény nem létezik (elméletileg PHP 8.5-ön mindig
létezik, mivel az OPcache mindig be van fordítva), <code>null</code>-t kapsz.</p>
<h3>2.3 Élő kódszerkesztés és <code>validate_timestamps</code></h3>
<p>Lokálban hagyd <code>OPCACHE_VALIDATE_TIMESTAMPS=1</code>-en (ez az alapértelmezett) -
ez biztosítja, hogy egy bind mountolt fájl szerkesztése után a következő
kérés MÁR az új kódot futtatja (a <code>revalidate_freq</code> alapértelmezetten 2
másodperc - tehát nem minden egyes kérésnél stat-ol, de gyakorlatilag
azonnalinak érződik). Ha <code>validate_timestamps=0</code>-ra állítod lokálban is
(pl. hogy szimuláld az éles viselkedést), a kódváltozások <strong>csak
konténer-újraindítás után</strong> látszanak - ez gyakori "miért nem történik
semmi a kódváltoztatás után" hiba forrása, ha valaki elfelejti visszaállítani.</p>
<h2>3. Éles (Fargate) - mit kell tudni</h2>
<p>Teljes deploy-checklist: <a href="{{ route('admin.docs.deploy-production') }}#s1">{{ __('admin-docs.pages.deploy-production.title', [], 'hu') }}</a> 1. pont.
Röviden:</p>
<ul>
<li>@include('admin.docs.partials.opcache-prod-defaults')</li>
<li><strong><code>memory_consumption</code> mérete a task memóriakorlátjához képest</strong>: 128 MB
bőven elég egy Laravel-méretű kódbázishoz (a teljes app-kód lefordított
bytecode-ja jellemzően jóval ez alatt van) - ne állítsd túl alacsonyra
(a cache "wasted"-té válik, folyamatosan kiürül/újratöltődik - lásd
<code>opcache_get_status()</code> <code>memory_usage.wasted_memory</code> mezőjét, ha ezt
gyanítod), de a Fargate task memóriakorlátjához (<code>--memory</code> az ECS task
definitionben) képest ez elhanyagolható tétel, nem kell vele
spórolni.</li>
<li><strong>Ne felejtsd el, hogy <code>validate_timestamps=0</code> mellett a fájlrendszer
MTIME-alapú invalidáció ki van kapcsolva</strong> - ez helyes és szándékos
immutable image mellett, DE ha valaha (pl. hotfix célból) egy futó
konténerbe mégis manuálisan bemásolnál egy módosított fájlt (<code>docker exec</code>/<code>ecs exec</code>), az a cache-elt (régi) verzió miatt <strong>nem fog
érvényesülni</strong>, amíg a konténer/task újra nem indul - ne lepődj meg
rajta, ha ilyet próbálsz.</li>
</ul>
<h2>4. Gyakori hibák</h2>
<ul>
<li><strong><code>opcache.enable=</code> (üres) hiba/figyelmeztetés</strong> - ha egy <code>OPCACHE_*</code> env
változó a konténer VALÓDI OS környezetéből teljesen hiányzik (pl. valaki
kiszedte a Dockerfile <code>ENV</code> sorát, vagy egy egyedi ECS task definition
nem örökli a Dockerfile-beli alapértéket), a <code>${VAR}</code> interpolláció üres
string lesz - mindig legyen a Dockerfile-ban (vagy a task definition-ben)
explicit alapérték mind a négy kulcsra, ne csak a <code>.env</code>-ben/README-ben.</li>
<li><strong>A <code>.env</code>-ben átírt <code>OPCACHE_*</code> nem látszik a konténerben</strong> - a Laravel
<code>.env</code>-jét az alkalmazáskód sosem olvassa ehhez (lásd 1.1 pont); a
<code>docker-compose.yml</code> <code>environment:</code> blokkja adja tovább - ha ez hiányzik
vagy elgépelt kulcsnév van benne, a Dockerfile-beli alapérték marad
érvényben.</li>
<li><strong>Kódváltoztatás nem látszik lokálban</strong> - lásd 2.3 pont
(<code>validate_timestamps=0</code> maradt bekapcsolva tévedésből).</li>
</ul>

