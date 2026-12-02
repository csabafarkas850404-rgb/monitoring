@include('admin.docs.partials.aws-ref', ['services' => ['s3', 'cloudfront']])
<p>Ez a dokumentum azt írja le, hogyan működik a statikus asset-ek (a Vite
által fordított JS/CSS a <code>public/build</code>-ből, illetve a <code>public/images</code>
mappa - pl. avatar SVG-k) <code>local</code>/S3 közötti választhatósága, és hogyan
állítsd be lokálisan, ha ki akarod próbálni az S3-as módot.</p>
<p>Éles bevezetéshez lásd <a href="{{ route('admin.docs.deploy-production') }}#s5">{{ __('admin-docs.pages.deploy-production.title', [], 'hu') }}</a> 5. pont
("Statikus asset-ek (Vite build, public/images) - local vs S3") - ez a
dokumentum a mechanizmust és a lokális kipróbálást fedi részletesen.</p>
<h2>1. Hogyan működik</h2>
<h3>1.1 Mit NEM érint</h3>
<p>Ez a funkció <strong>kizárólag</strong> a statikus/fordított asset-eket érinti - a
felhasználók által feltöltött fájlokat (pl. avatar kép feltöltés, ha van
ilyen), az audit log archívumot (<code>s3_audits</code>) és a számla PDF archívumot
(<code>s3_invoices</code>) <strong>nem</strong>. Azok saját, ettől független diszkeket használnak
(lásd <code class="doc-ref" title="config/filesystems.php">config/filesystems.php</code>).</p>
<h3>1.2 A kapcsoló: <code>ASSET_DRIVER</code></h3>
<p>A <code class="doc-ref" title="config/app.php">config/app.php</code> <code>asset_driver</code>/<code>asset_url</code> kulcsai az
<code>ASSET_DRIVER</code> env változó alapján állnak be:</p>
<ul>
<li><strong><code>local</code></strong> (alapértelmezett): <code>asset_url</code> az <code>ASSET_URL</code>-t veszi át (ha az
nincs beállítva, üres marad), ami a keretrendszer eredeti viselkedése - minden generált URL az <code>APP_URL</code>-ről indul, a
webszerver (nginx) szolgálja ki közvetlenül a <code>public/</code> mappát. <strong>Ez a
jelenlegi, változatlan működés</strong> - ha nem állítasz be semmit, semmi nem
változik.</li>
<li><strong><code>s3</code></strong>: <code>asset_url</code> az <code>ASSET_URL</code> env-re áll (üresen <code>AWS_URL</code>-re esik
vissza) - ez egy S3 bucket URL-je, vagy elé rakott CDN (pl. CloudFront)
domain-je lehet.</li>
</ul>
<p>Ez a <code>config('app.asset_url')</code> érték <strong>minden</strong> URL-generálást befolyásol,
mert:</p>
<ul>
<li>Laravel <code>asset()</code> helpere (<code>Illuminate\Routing\UrlGenerator::asset()</code>) ezt
használja root-ként ahelyett, hogy az <code>APP_URL</code>-t venné - lásd
<code>vendor/laravel/framework/src/Illuminate/Routing/RoutingServiceProvider.php</code>.</li>
<li>A Blade <code>&#64;vite(...)</code> direktíva és a <code>Vite::asset()</code> hívások (lásd
<code>vendor/laravel/framework/src/Illuminate/Foundation/Vite.php</code>
<code>assetPath()</code>) alapból ugyanezt az <code>asset()</code> helpert hívják URL-generáláshoz
<ul>
<li>tehát a Vite build kimenetére (JS/CSS/manifest) is automatikusan
érvényes, külön beállítás nélkül.</li>
</ul>
</li>
</ul>
<p>Vagyis a kódban SEHOL nem kell <code>if (config('app.asset_driver') === 's3')</code>
típusú elágazást írni - minden meglévő <code>asset('images/...')</code> és <code>&#64;vite([...])</code>
hívás (lásd pl.
<code class="doc-ref" title="resources/views/components/avatar-manager.blade.php">resources/views/components/avatar-manager.blade.php</code>,
<code class="doc-ref" title="resources/views/layouts/app.blade.php">resources/views/layouts/app.blade.php</code>)
automatikusan a helyes forrásra fog mutatni, akármelyik driver van
bekapcsolva.</p>
<h3>1.3 Az <code>s3_assets</code> disk</h3>
<p>A <code class="doc-ref" title="config/filesystems.php">config/filesystems.php</code> <code>s3_assets</code> diszkje egy
<strong>publikus</strong> (<code>visibility =&gt; public</code>) S3 disk - ellentétben az
<code>s3_audits</code>/<code>s3_invoices</code> diszkekkel (amik privátak, mert személyes adatot
tartalmaznak), ezeknek az objektumoknak nyilvánosan elérhetőnek KELL
lenniük, hiszen a böngésző tölti be őket közvetlenül.</p>
<p>A bucket kiválasztása: <code>AWS_ASSETS_BUCKET</code>, ha üres, az <code>AWS_BUCKET</code>-et
használja (ugyanaz a fallback-minta, mint az audit/számla archívumoknál) -
tehát <strong>nem kötelező külön bucketet létrehozni</strong>, ugyanaz a bucket is
megteszi, más prefix (<code>build/</code>, <code>images/</code>) alatt.</p>
<h3>1.4 A feltöltés: <code>php artisan assets:sync-s3</code></h3>
<p><strong>Fontos: az <code>ASSET_DRIVER=s3</code> beállítása önmagában NEM tölt fel semmit</strong> -
csak azt mondja meg a Laravel-nek, hogy milyen URL-eket generáljon. A
tényleges fájlokat az
<span class="doc-ref" title="app/Console/Commands/SyncAssetsToS3Command.php"><code>assets:sync-s3</code></span> parancs
tölti fel:</p>
<pre class="doc-code"><code class="language-bash">php artisan assets:sync-s3
</code></pre>
<ul>
<li><code>ASSET_DRIVER</code> nem <code>s3</code> esetén no-op-ol (figyelmeztetéssel).</li>
<li>A <code>public/build</code> (Vite build kimenet) és <code>public/images</code> mappák teljes
tartalmát feltölti az <code>s3_assets</code> diszkre, a <code>public/</code>-hoz képesti relatív
útvonalon (pl. <code>public/build/assets/app-XXXX.js</code> →
<code>build/assets/app-XXXX.js</code> a bucketben) - ez azért fontos, mert az
<code>asset()</code>/<code>&#64;vite</code> által generált URL-ek is ugyanezt a relatív útvonalat
várják el az <code>ASSET_URL</code>/bucket gyökere után.</li>
<li><strong>Nem inkrementális</strong> - minden futtatás mindent felülír. A Vite
build-elt fájlnevei tartalom-hash-eltek (<code>app-9C0GXBPQ.js</code>), így egy
változatlan fájl újrafeltöltése ártalmatlan, csak nem a leghatékonyabb;
nagyobb projektnél ez később <code>aws s3 sync</code>-re cserélhető, ha számít a
sebesség.</li>
<li>Mindig <code>npm run build</code> UTÁN kell futtatni (a parancs a <code>public/build</code>
aktuális, lemezen lévő tartalmát tölti fel, nem maga buildel).</li>
</ul>
<h3>1.5 Folyamatábra</h3>
<pre class="doc-code"><code>npm run build            → public/build/* (lemezen, mindig, driver-től függetlenül)
php artisan assets:sync-s3  → public/build/* + public/images/* felmegy az s3_assets diszkre (CSAK ha ASSET_DRIVER=s3)

Böngésző kérés → Blade &#64;vite/asset() → config('app.asset_url') alapján generált URL
  - ASSET_DRIVER=local → http://&lt;APP_URL&gt;/build/assets/app-XXXX.js  (nginx szolgálja ki)
  - ASSET_DRIVER=s3    → https://&lt;ASSET_URL vagy AWS_URL&gt;/build/assets/app-XXXX.js  (S3/CDN szolgálja ki)
</code></pre>
<h2>2. Lokális kipróbálás lépésről lépésre</h2>
<p>Ehhez egy valódi (teszt) S3 bucket és AWS hozzáférés kell - ha nincs ilyened,
ez a szakasz átugorható, <code>ASSET_DRIVER=local</code> mellett minden a jelenlegi
módon működik.</p>
<h3>2.1 AWS oldal (egyszer)</h3>
<ol>
<li>Hozz létre egy S3 bucketet (vagy használd a meglévő <code>AWS_BUCKET</code>-et, ha
már van a <code>.env</code>-ben - lásd 1.3 pont, külön bucket nem kötelező).</li>
<li><strong>Publikus olvasás engedélyezése.</strong> @include('admin.docs.partials.s3-public-acl') Két lehetőség:
<ul>
<li><strong>(A) ACL-ek engedélyezése</strong> a bucketen (Permissions → Object Ownership
→ "ACLs enabled" / "Bucket owner preferred") - a legegyszerűbb, gyors
kipróbáláshoz megfelelő.</li>
<li><strong>(B, ajánlott élesre) Bucket policy közvetlen publikus olvasásra</strong>,
ACL-ek bekapcsolása nélkül - ehhez a <code>s3_assets</code> disk <code>visibility</code>
kulcsát ki kell venni/<code>private</code>-ra állítani (config/filesystems.php),
és helyette egy bucket policy-t felvenni:
<pre class="doc-code"><code class="language-json">{
  "Version": "2012-10-17",
  "Statement": [{
    "Effect": "Allow",
    "Principal": "*",
    "Action": "s3:GetObject",
    "Resource": "arn:aws:s3:::&lt;BUCKET_NÉV&gt;/build/*"
  }, {
    "Effect": "Allow",
    "Principal": "*",
    "Action": "s3:GetObject",
    "Resource": "arn:aws:s3:::&lt;BUCKET_NÉV&gt;/images/*"
  }]
}
</code></pre>
(Ha közös bucketet használsz az audit/számla archívumokkal, a policy
Resource-ját mindenképp szűkítsd a <code>build/*</code>/<code>images/*</code> prefixekre,
nehogy a privát archívum-objektumok is publikusan olvashatóvá
váljanak!)</li>
<li><strong>(C, élesben ez van beépítve) CloudFront Origin Access Controllal</strong>:
a booker-infra <code>public</code> disztribúciója (<code class="doc-ref" title="booker-infra/cloudfront.tf">cloudfront.tf</code>,
<code>enable_public_cdn</code>) a general bucket <code>build/</code>, <code>images/</code> és
<code>legal-documents/</code> mappáit szolgálja ki, a bucket teljes publikus
hozzáférése tiltva marad. Ha az <code>AWS_PUBLIC_CDN_URL</code> meg van adva
(a <code>public_cdn_url</code> output), az asset-URL erre esik vissza (ha nincs
külön <code>ASSET_URL</code>), és az <code>s3_assets</code> disk ACL nélkül
(<code>private</code>) tölt fel. Csak a general bucketre vonatkozik: külön
<code>AWS_ASSETS_BUCKET</code> esetén ezt a CDN-t nem használhatod.</li>
</ul>
</li>
<li>IAM felhasználó/kulcs <code>s3:PutObject</code>+<code>s3:GetObject</code> (és ha (A)-t
választottad, <code>s3:PutObjectAcl</code>) jogosultsággal a bucketre - a meglévő
<code>AWS_ACCESS_KEY_ID</code>/<code>AWS_SECRET_ACCESS_KEY</code> is jó, ha már van ilyen a
<code>.env</code>-ben (lásd <a href="{{ route('admin.docs.deploy-local') }}">{{ __('admin-docs.pages.deploy-local.title', [], 'hu') }}</a>).</li>
</ol>
<h3>2.2 <code>.env</code> beállítása</h3>
<pre class="doc-code"><code class="language-dotenv">AWS_ACCESS_KEY_ID=&lt;a te kulcsod&gt;
AWS_SECRET_ACCESS_KEY=&lt;a te titkos kulcsod&gt;
AWS_DEFAULT_REGION=eu-central-1
AWS_BUCKET=&lt;a bucket neve&gt;
# Csak akkor tölts ki, ha KÜLÖN bucketet használsz az assetekhez:
AWS_ASSETS_BUCKET=

ASSET_DRIVER=s3
# Ha nincs CDN elöl, hagyd üresen - ilyenkor a disk a virtuális-hosztolt S3
# URL-t (https://&lt;bucket&gt;.s3.&lt;region&gt;.amazonaws.com) adná vissza a `-&gt;url()`
# hívásra, DE mivel az `asset_url` config expliciten AWS_URL-re esik vissza,
# állítsd be az alábbit is, ha nem CloudFront-ot használsz:
AWS_URL=https://&lt;bucket&gt;.s3.&lt;region&gt;.amazonaws.com
ASSET_URL=
</code></pre>
<p>Megjegyzés: ha CloudFront-ot (vagy más CDN-t) teszel a bucket elé, az
<code>ASSET_URL</code>-be a CDN domain-t írd (pl. <code>https://cdn.pelda.hu</code>), NE az
<code>AWS_URL</code>-t módosítsd - az <code>AWS_URL</code> a fájltárolás (<code>s3</code> disk) URL-je is
egyben, azt nem feltétlenül akarod CDN mögé tenni. A booker-infra saját CDN-jéhez
(C) az <code>AWS_PUBLIC_CDN_URL</code> való: az az asset-ek és a jogi dokumentumok
URL-jét is beállítja, a többi S3-diszkét nem.</p>
<h3>2.3 Build + feltöltés + ellenőrzés</h3>
<pre class="doc-code"><code class="language-bash">npm run build
php artisan assets:sync-s3
</code></pre>
<p>Várt kimenet: <code>20 fájl felszinkronizálva az s3_assets diszkre.</code> (a pontos
szám a <code>public/build</code>/<code>public/images</code> aktuális tartalmától függ).</p>
<p>Ellenőrzés böngészőben/curl-lal:</p>
<pre class="doc-code"><code class="language-bash">php artisan tinker --execute="echo asset('images/avatars/male-1.svg');"
# → https://&lt;bucket&gt;.s3.&lt;region&gt;.amazonaws.com/images/avatars/male-1.svg
curl -I "$(php artisan tinker --execute="echo asset('images/avatars/male-1.svg');")"
# → HTTP/1.1 200 OK, ha a bucket policy/ACL jól áll
</code></pre>
<p>Majd nyisd meg az app-ot (<code>APP_URL</code>) böngészőben, és nézd meg a DevTools
Network fülön, hogy a <code>.css</code>/<code>.js</code>/kép kérések ténylegesen az S3/CDN
domain-ről mennek-e.</p>
<h3>2.4 Visszaállás local módra</h3>
<pre class="doc-code"><code class="language-dotenv">ASSET_DRIVER=local
</code></pre>
<p>Nincs más teendő - a bucketben maradt fájlok nem zavarnak semmit
(ártalmatlanul ott maradnak), az app azonnal visszatér a <code>public/</code>-ból
történő kiszolgáláshoz. Ha configot cache-eltél (<code>php artisan config:cache</code>),
ne felejtsd el frissíteni/törölni (<code>php artisan config:clear</code>).</p>
<h2>3. Gyakori hibák</h2>
<ul>
<li><strong><code>AccessControlListNotSupported</code> / <code>AccessDenied</code> feltöltéskor</strong> - lásd
2.1/2. pont, a bucket Object Ownership beállítása tiltja az ACL-eket.</li>
<li><strong>A <code>&#64;vite</code>/<code>asset()</code> továbbra is <code>APP_URL</code>-t ad vissza <code>ASSET_DRIVER=s3</code>
mellett</strong> - valószínűleg <code>config:cache</code> van érvényben egy korábbi
<code>.env</code>-állapotból; futtasd újra a <code>php artisan config:cache</code>-t (vagy
<code>config:clear</code>-t fejlesztői környezetben).</li>
<li><strong>A böngészőben 403 jön a JS/CSS/kép URL-ekre</strong> - a fájlok fel vannak
töltve, de nem publikusan olvashatók (ACL/bucket policy hiányzik vagy
rossz prefixre szól, lásd 2.1/2. pont).</li>
<li><strong><code>assets:sync-s3</code> "Nem található feltöltendő fájl..."</strong> - nincs
lefuttatva előtte <code>npm run build</code> (a <code>public/build</code> mappa üres/nem
létezik).</li>
</ul>

