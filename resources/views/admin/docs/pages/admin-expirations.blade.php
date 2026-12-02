<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Lejáratok oldal minden olyan dolog <strong>lejárati dátumát</strong> egy helyen tartja nyilván, aminek a lejárta üzemzavart vagy költséget okozhat: HTTPS-tanúsítványok, domainek, API-kulcsok, előfizetések, szerződések és egyéb tételek. A közelgő lejáratokról a rendszer e-mailben figyelmeztet, így nem derül ki csak a leállásnál, hogy lejárt egy tanúsítvány vagy domain.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Minden új domain, külső szolgáltatás, API-kulcs, szerződés vagy előfizetés beszerzésekor vedd fel a lejáratát.</li>
<li>Megújításkor frissítsd a lejárati dátumot (ezzel az emlékeztetők újraindulnak).</li>
<li>Ha emlékeztető e-mailt kaptál, innen látod a részleteket és a megjegyzést (kinél, hol kell megújítani).</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Kattints az új tétel felvételére, add meg a nevet, a kategóriát (tanúsítvány, domain, API-kulcs, előfizetés, szerződés, egyéb), a lejárati dátumot és opcionálisan a megjegyzést (pl. hol és ki újítja meg, költség).</li>
<li>A lista lejárati dátum szerint rendezett; látod a hátralévő napokat is (lejártnál negatív).</li>
<li>A <strong>kézi</strong> tételeket szerkesztheted és törölheted. Az <strong>automatikus</strong> tételek (a HTTPS-tanúsítvány) nem módosíthatók: a napi ellenőrzés tartja karban őket.</li>
<li>Megújítás után szerkeszd a dátumot az új lejáratra.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>A rendszer <strong>14 és 7 nappal a lejárat előtt</strong> küld összesítő e-mailt a hibaértesítési címzetteknek; minden tételről minden küszöbnél csak egyszer. A lejárati dátum módosítása az emlékeztetőket újraindítja.</li>
<li>Az automatikus tételek (a beállított weboldal-címek HTTPS-tanúsítványa) naponta frissülnek a tényleges tanúsítványból.</li>
<li>Az oldal nem újít meg semmit - csak nyilvántart és emlékeztet.</li>
<li>Ha nincs beállított címzett-lista, az e-mail nem megy ki, és az oldal erre figyelmeztet.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A pénzügyi felelőssel az előfizetések és szerződések megújításának költségéről; az infrastruktúra-felelőssel a tanúsítványok és domainek megújításáról.</li>
<li>Szerződés-lejáratnál a jogi/üzleti kapcsolattartóval.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>/admin/expirations</code> (<code>admin.expirations.*</code>: <code>index</code>, <code>create</code>, <code>store</code>, <code>edit</code>, <code>update</code>, <code>destroy</code>); kontroller: <code>AdminExpirationController</code>; middleware: <code>auth</code> + <code>admin</code> (csak Superadmin).</li>
<li>Az automatikus tétel (<code>auto_key</code> nem null) szerkesztése/törlése <code>403</code>.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li>Validáció (<code>StoreExpirationRequest</code>): <code>name</code> (max. 255), <code>category</code> (<code>ExpirationCategory</code>: certificate, domain, api_key, subscription, contract, other), <code>expires_on</code> (dátum), <code>notes</code> (max. 2000).</li>
<li><strong>Napi ellenőrzés:</strong> <code>expirations:check</code> (<code>routes/console.php</code>, 07:00, <code>withoutOverlapping</code>, <code>onOneServer</code>): (1) <code>ExpirationService::refreshTlsCertificates()</code> a <code>config('expirations.tls_hosts')</code> (<code>EXPIRATION_TLS_HOSTS</code>, alapból az <code>APP_URL</code> hosztja) minden hosztjára TLS-kapcsolatot nyit (<code>TlsCertificateInspector</code>, 10 mp időkorlát, <code>EXPIRATION_TLS_CONNECT_ADDRESS</code> felülírhatja a címet), kiolvassa a lejáratot, és az <code>auto_key = tls:{host}</code> tételt felveszi/frissíti; a nem elérhető hosztot figyelmeztetésként jelzi, a tétele nem frissül. (2) <code>dueReminders()</code>: azok a tételek, amelyek lejáratáig a hátralévő napok ≤ 14 vagy ≤ 7 (<code>notify_days_before</code>), és az adott küszöbnél még nem értesítettek (<code>notified_days_before</code> JSON); egy darab <code>ExpirationReminder</code> összesítő e-mail a <code>MAIL_ERROR_ADDRESSES</code> címekre, majd <code>markNotifiedAt()</code>.</li>
<li><code>Expiration::booted()</code>: az <code>expires_on</code> módosításakor a <code>notified_days_before</code> nullázódik (az emlékeztetők újraindulnak).</li>
<li>Már lejárt tétel is bekerül az emlékeztetőbe (negatív hátralévő napok), egyszer küszöbönként.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>MySQL <code>expirations</code>; kimenő TLS-kapcsolat a figyelt hosztok 443-as portjára; levélküldés (mail).</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Services/ExpirationService.php</code>, <code>app/Console/Commands/CheckExpirationsCommand.php</code>, <code>app/Models/Expiration.php</code>, <code>app/Support/TlsCertificateInspector.php</code>, <code>config/expirations.php</code>; teszt: <code>tests/Feature/Admin/AdminExpirationControllerTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>Az e-mail csak akkor megy ki, ha be van állítva a <code>MAIL_ERROR_ADDRESSES</code> (az oldal jelzi, ha nincs) <strong>és</strong> fut a scheduler. Enélkül a lejárat csendben elmúlik.</li>
<li>Az emlékeztetők csak két időpontban (14 és 7 nappal előtte) mennek ki; ha egy tételt kevesebb mint 7 nappal a lejárat előtt veszel fel, azonnal a következő futásnál kap egy összesítést, de több nem jön - a megújítási határidőt a tételnél tárold a megjegyzésben.</li>
<li>Az automatikus tétel csak a konfigurált hosztok tanúsítványát követi. Ha új domain/aldomain kerül be, a fejlesztővel vedd fel az <code>EXPIRATION_TLS_HOSTS</code>-ba (vagy veszd fel kézzel egy tételként).</li>
<li>A nem elérhető host tétele nem frissül - hosszabb ideig tartó figyelmeztetés a naplóban a hálózati elérésre utal, nem feltétlenül a tanúsítványra.</li>
<li>Az oldalon <strong>ne tárolj titkot</strong> (API-kulcs értékét, jelszót): a megjegyzés elérhető az adminisztrátoroknak és az audit naplóba is bekerül; csak a lejáratot és a megújítás helyét rögzítsd.</li>
<li>A törlés végleges, és nem kérdez vissza az emlékeztetőkről: ha még él a szolgáltatás, ne töröld a tételt.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Futó scheduler (<code>expirations:check</code>), beállított <code>MAIL_ERROR_ADDRESSES</code> és működő levélküldés; az automatikus tételekhez kimenő HTTPS-hozzáférés a figyelt hosztokhoz.</li>
<li>Jogosultság: Superadmin szerepkör (+ MFA).</li>
</ul>
