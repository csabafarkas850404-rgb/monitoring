<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>Az Útmutatók menü három lépésről lépésre haladó, magyar nyelvű admin-útmutatót tartalmaz olyan teendőkhöz, amelyek ritkák, többlépcsősek és több rendszert (alkalmazás, Cloudflare, AWS, Stripe, hirdetési platformok) érintenek:</p>
<ul>
<li><strong>Első lépések kirakás után</strong> - mit kell az adminnak beállítania az első éles indítás után, mielőtt a felhasználók regisztrálhatnak (belépés és MFA, jogi régiók és országok, jogi dokumentumok publikálása, GYIK és támogatás, fizetés és belépés ellenőrzése, monitorozás, élesítés előtti utolsó lépések).</li>
<li><strong>Országok megnyitása (Cloudflare)</strong> - hogyan engedélyezhető a rendszer új országokra: Cloudflare ország-fejléc és szűrés, az origin lezárása, az ország felvétele (jogi, ár, adó, nyelv), tesztelés.</li>
<li><strong>Reklámozás (Google, Facebook)</strong> - hogyan hirdethető az alkalmazás Google Ads-ben és Meta felületeken, és mire kell figyelni társkereső hirdetésnél (előkészítés, mérés, jogi szempontok).</li>
</ul>

<h3>Mikor kell használni</h3>
<ul>
<li>Az első éles indításkor végigmenni az "Első lépések" listán, sorrendben.</li>
<li>Új ország indítása előtt az "Országok megnyitása" útmutatót követni.</li>
<li>Hirdetési kampány indítása előtt a "Reklámozás" útmutatót.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Válaszd ki az útmutatót az Útmutatók csoportból vagy az oldal jobb oldali listájából.</li>
<li>Haladj sorban a számozott szakaszokon; minden szakasz lépésekből áll, a kiemelt sárga megjegyzések a kockázatokat jelzik (ezeket mindig olvasd el).</li>
<li>Ahol más admin oldalra hivatkozik (pl. Jogi megfelelőség, GYIK, Tranzakciók), az adott oldal tetején lévő Útmutató kártya részletes leírást ad.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Az útmutatók <strong>statikus szövegek</strong>: nem hajtanak végre semmit, nem ellenőrzik, hogy egy lépés kész-e.</li>
<li>Az útmutató lépései több szolgáltató felületén (Cloudflare, AWS, Stripe, Google, Meta) történnek, amelyek kezelőfelülete változhat - a leírt menüútvonalak eltérhetnek az aktuálistól.</li>
<li>A lépések egy része jogi, adózási vagy biztonsági következménnyel jár (jogi dokumentumok, adó-regisztráció, az origin lezárása, hirdetési szabályok).</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>Jogásszal: jogi dokumentumok, új ország, hirdetési szabályok; könyvelővel: adózás új országban.</li>
<li>Infrastruktúra-felelőssel: Cloudflare és AWS lépések; marketing felelőssel: hirdetések.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>GET /admin/guides/first-steps</code>, <code>/admin/guides/countries</code>, <code>/admin/guides/advertising</code> (<code>admin.guides.first-steps|countries|advertising</code>); kontroller: <code>AdminGuideController::show()</code>, a <code>guide</code> paramétert a route <code>defaults()</code>-ja adja. Middleware: <code>auth</code> + <code>admin</code> (csak Superadmin).</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li>Nincs háttérfolyamat és adatbázis. A tartalom a <code>lang/{hu,en}/admin-guides.php</code> fordításfájlból épül (<code>guides.&lt;kulcs&gt;</code>: <code>title</code>, <code>summary</code>, <code>icon</code>, <code>intro</code>, <code>sections[]</code> <code>title</code>/<code>items[]</code>/<code>code</code>/<code>note</code>); a nézet (<code>resources/views/admin/guides/show.blade.php</code>) szakaszonként kártyát renderel, jobb oldalt az útmutatók listájával.</li>
<li>Az engedélyezett útmutatók listája a <code>AdminGuideController::GUIDES</code> konstans; ismeretlen kulcs 404. Új útmutató: konstans + fordítás + a <code>config/admin-nav.php</code> csempe (a route-ok automatikusan generálódnak).</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>Nincs. Az útmutatók hivatkoznak a Cloudflare, AWS, Stripe, Billingo, Google Ads és Meta felületekre, de nem hívják őket.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Http/Controllers/Admin/AdminGuideController.php</code>, <code>lang/hu/admin-guides.php</code>, <code>lang/en/admin-guides.php</code>, <code>resources/views/admin/guides/show.blade.php</code>; teszt: <code>tests/Feature/Admin/AdminGuideControllerTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li><strong>Az origin lezárása (Országok megnyitása, 3. lépés) biztonsági követelmény.</strong> Ha a terheléselosztó nem csak a Cloudflare címeiről fogad forgalmat, az országfejléc hamisítható, és az ország-szűrés, a jogi dokumentum-választás megkerülhető.</li>
<li>Az országszűrő (WAF) szabálynál vedd fel a saját IP-címed kivételként, különben külföldről kizárhatod magad az adminból; a Stripe webhook forgalmát át kell engedni.</li>
<li>A jogi dokumentumok publikálása minden felhasználóra kötelezően újra-elfogadtatást jelent: csak jogász által jóváhagyott szöveget publikálj (lásd Megfelelőség).</li>
<li>A szöveges útmutatók elavulhatnak: a konfigurációs fájlokra, parancsokra és külső felületek menüire hivatkozó lépéseket kiadás vagy szolgáltatói változás után ellenőrizni kell. Ha eltérést találsz, jelezd a fejlesztőnek, hogy javítsa a fordításfájlt.</li>
<li>A reklámozási útmutató általános iránymutatás; a hirdetési platformok társkereső-szabályai és a célországok jogszabályai eltérhetnek és változnak - kampány előtt ellenőrizd az aktuális feltételeket.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Cloudflare-, AWS-, Stripe- és hirdetési fiók-hozzáférés az érintett lépésekhez; Superadmin szerepkör (+ MFA) az útmutatók megnyitásához.</li>
</ul>
