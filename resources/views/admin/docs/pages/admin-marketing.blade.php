<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Marketing oldal megmutatja, melyik csatorna (poszt, LinkedIn-üzenet, tárhelypartner, ajánlói link) hozott regisztrálót, és közülük hányan fizetnek most. Így látszik, megérte-e egy posztolás vagy egy outreach-kör, és ebből lehet a partnerek jutalékát is megállapítani.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Egy poszt vagy üzenetkör után 2-3 nappal, majd egy hónap múlva a fizetők számához.</li>
<li>Partner jutalékának vagy kedvezményének megállapításakor (a partner forrása <code>partner-&lt;cégnév&gt;</code>).</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>A kiadott linkekbe tegyél <code>utm_source</code>, <code>utm_medium</code>, <code>utm_campaign</code> paramétert (kész szövegek és elnevezések: <code>docs/outreach/</code>).</li>
<li>Válaszd ki az időszakot (7, 30, 90, 365 nap vagy minden idők). A táblázat forrás, médium és kampány szerint csoportosít.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Csak olvasás. Az első érintés számít; a regisztráció előtti látogatások nem számolódnak külön.</li>
<li>Utm-paraméter nélküli belépés a külső hivatkozó oldal gazdagépe alatt, ennek hiányában <code>direct</code> alatt jelenik meg.</li>
<li>A „most fizető” az aktív vagy próbaidős Stripe-előfizetést jelenti; a már lemondott ügyfél nem számít bele.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A partnerekkel a számokról (csak összesítve, ügyféladat nélkül), a pénzügyi felelőssel a jutalék kifizetéséről.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route: <code>GET /admin/marketing</code> (<code>admin.marketing.index</code>), kontroller: <code>AdminMarketingController</code>, query paraméter: <code>days</code> (7, 30, 90, 365 vagy 0). Superadmin.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li>Rögzítés: a <code>capture-attribution</code> middleware (<code>CaptureAttribution</code>, <code>AttributionResolver</code>) a vendég GET-kéréseken a sessionbe teszi az első érintést; a <code>RecordSignupAttribution</code> listener a <code>Registered</code> eseményre menti.</li>
<li>Összesítés: <code>MarketingAttributionReport::rows()</code>, egy csoportosított lekérdezés korrelált alkérdéssel a <code>subscriptions</code> táblára, legfeljebb 200 sor.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>MySQL <code>signup_attributions</code> (felhasználónként egy sor, a felhasználó törlésekor törlődik), <code>subscriptions</code>. Személyes adatot nem tárol (se IP, se teljes Referer).</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Domain/Monitoring/Http/Middleware/CaptureAttribution.php</code>, <code>app/Domain/Monitoring/Support/AttributionResolver.php</code>, <code>app/Domain/Monitoring/Listeners/RecordSignupAttribution.php</code>, <code>app/Domain/Monitoring/Services/MarketingAttributionReport.php</code>, <code>resources/views/admin/marketing/index.blade.php</code>; teszt: <code>tests/Feature/Monitoring/SignupAttributionTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>Utm-paraméter nélküli linkről érkező regisztráció „direct” vagy hivatkozó-gazdagép alatt látszik: a mérés csak a paraméterezett linkekre pontos.</li>
<li>Az érték kisbetűsre alakul, és legfeljebb 64 karakter, csak betű, szám, pont, kötőjel és alsóvonás marad; az eltérő írásmód külön sorba kerül, ezért tartsd az elnevezési szabályt.</li>
<li>A konverzió kis mintán félrevezető; néhány regisztrálóból ne vonj le végső következtetést.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Lefutott <code>signup_attributions</code> migráció; Superadmin szerepkör (+ MFA).</li>
</ul>
