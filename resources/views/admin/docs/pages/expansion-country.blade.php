<p>Ez az oldal azt gyűjti össze, mi a teendő, ha egy <strong>már működő jogi régióba</strong> (ma: <code>EU</code>) új országot nyitunk, például Magyarország után Ausztriát vagy Németországot. Új jogi régió (pl. US, UK) vagy új adatközpont indítása külön oldal: <a href="{{ route('admin.docs.expansion-region') }}">{{ __('admin-docs.pages.expansion-region.title', [], 'hu') }}</a>. A Cloudflare-lépések kattintásonként az <a href="{{ route('admin.guides.countries') }}">Országok megnyitása útmutatóban</a> vannak; ez az oldal a teljes listát adja üzleti, jogi, adózási, kód- és infra-oldalról.</p>
@include('admin.docs.partials.legal-disclaimer')

<h2>Röviden: mi kell országonként</h2>
<p>Egy meglévő régióba nyitott ország <strong>nem igényel új infrát</strong>: ugyanaz az adatközpont szolgálja ki, a régió ÁSZF-je érvényes rá, és az EU-s elállási szabály automatikusan vonatkozik rá (a régió alapján). Országonként ezek kellenek:</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Terület</th>
<th>Mi kell</th>
<th>Hol</th>
</tr>
</thead>
<tbody>
<tr><td>Ország és régió</td><td>Az ország felvétele, a régióhoz rendelve, alapértelmezett nyelvvel</td><td>Admin &rarr; Jogi megfelelőség &rarr; Országok</td></tr>
<tr><td>ÁSZF (régiós), adatkezelési tájékoztató és marketing-nyilatkozat (globális)</td><td>Az ország szövege a már publikált verziókhoz, verzióváltás nélkül</td><td>Admin &rarr; Jogi megfelelőség &rarr; Dokumentumok, <em>Szöveg nélküli országok</em></td></tr>
<tr><td>Pénznem</td><td>Az ország pénzneme (ma minden EU-tagállam EUR, HU: HUF), és a pénznem a Stripe Price-okon</td><td><code class="doc-ref" title="config/pricing.php">config/pricing.php</code>, Stripe Dashboard</td></tr>
<tr><td>ÁFA</td><td>Az ország kulcsa (EU-s magánszemélynél a vevő országáé)</td><td><code class="doc-ref" title="config/invoicing.php">config/invoicing.php</code> <code>vat_rates</code>, Stripe Tax</td></tr>
<tr><td>Nagykorúság</td><td>Az ország korhatára (ez a lista egyben az ismert országok listája)</td><td><code class="doc-ref" title="config/adult-age.php">config/adult-age.php</code></td></tr>
<tr><td>Nyelv</td><td>Ha az ország nyelve nincs a felület nyelvei között: új nyelv (külön projekt, lásd 4.3)</td><td><code class="doc-ref" title="config/language-selector.php">config/language-selector.php</code>, <code>lang/</code></td></tr>
<tr><td>SMS-es belépés</td><td>Az ország felvétele az engedélyezett országok közé</td><td><code>LOGIN_SMS_ALLOWED_COUNTRIES</code> env</td></tr>
<tr><td>Cloudflare</td><td>Az ország felvétele a WAF engedélyezett listájába (az utolsó lépés)</td><td>Cloudflare Dashboard</td></tr>
</tbody>
</table></div>

<h2>0. Egyszeri előfeltételek (az első külföldi ország előtt)</h2>
<p>Ezek nem országonként ismétlődnek, de az első nem magyar ország előtt kötelezők:</p>
<ul>
<li><input disabled type="checkbox"> <strong>Ország-fejléc és Cloudflare</strong>: az alkalmazás az országot az <code>X-Country-Code</code> fejlécből veszi, de élesben csak akkor fogadja el, ha a <code>TRUST_COUNTRY_HEADER</code> be van kapcsolva (<code class="doc-ref" title="config/legal-compliance.php">config/legal-compliance.php</code>). Enélkül <strong>minden látogató magyarnak számít</strong> (<code>LEGAL_DEFAULT_COUNTRY_CODE</code>): magyar ÁSZF, HUF-ár, magyar korhatár. A fejlécet a <code class="doc-ref" title="booker-infra/cloudflare.tf">booker-infra cloudflare.tf</code> állítja be (<code>enable_cloudflare</code>).</li>
<li><input disabled type="checkbox"> <strong>Az origin lezárása</strong>: az ALB csak a Cloudflare IP-iről fogadjon forgalmat, különben a fejléc hamisítható (az útmutató 3. lépése).</li>
<li><input disabled type="checkbox"> <strong>Impresszum</strong>: valós cégadatok (ma fiktív, lásd <a href="{{ route('admin.docs.todo') }}">{{ __('admin-docs.pages.todo.title', [], 'hu') }}</a>) és fordítás az új ország nyelvére (<code>lang/*/impressum.php</code>).</li>
<li><input disabled type="checkbox"> <strong>OSS-regisztráció</strong>: a kód az első naptól a vevő országának ÁFA-kulcsát számolja fel EU-s magánszemélynek, ehhez OSS kell (lásd a todo oldal adózási pontjait).</li>
<li><input disabled type="checkbox"> <strong>Stripe Tax</strong>: döntés a bekapcsolásáról (<code>STRIPE_AUTOMATIC_TAX_ENABLED</code>, <a href="{{ route('admin.docs.payment') }}#s1-4d">Fizetés 1.4d</a>). Bekapcsolva a Stripe számolja a kulcsot, és a számla ezt veszi át.</li>
<li><input disabled type="checkbox"> <strong>Az EU-s jogi alapok jóváhagyása</strong>: <a href="{{ route('admin.docs.refund-aszf-checklist') }}">{{ __('admin-docs.pages.refund-aszf-checklist.title', [], 'hu') }}</a>, <a href="{{ route('admin.docs.refund-prelaunch-legal-checklist') }}">{{ __('admin-docs.pages.refund-prelaunch-legal-checklist.title', [], 'hu') }}</a>.</li>
</ul>

<h2>1. Üzleti döntések</h2>
<ul>
<li><strong>Indulási terület</strong>: a Felfedezés 100 km-es körzetben keres (<code>LOCATION_DISCOVER_RADIUS_KM</code>), ezért egy társkereső gyakorlatilag városonként indul. Üres Felfedezés mellett az új felhasználók gyorsan lemorzsolódnak, ezért döntsd el, mely városokra koncentrál az indulási marketing.</li>
<li><strong>Ár és pénznem</strong>: az ár pénznemenként egy, ugyanaz a Stripe Price a pénzneme szerinti <em>currency option</em>-nel. Minden EUR-os ország ugyanazt az árat látja; országonként eltérő árszint (pl. alacsonyabb vásárlóerő miatt) ma nem lehetséges, az kódváltozás. A nem euróövezeti EU-tagállamok (PL, CZ, SE, DK, RO) is EUR-t látnak (egyszerűsítés); a helyi pénznem (pl. PLN) bevezetése döntés kérdése (lásd 3. és 4. pont).</li>
<li><strong>Fizetési módok</strong>: a Checkout a Stripe Dashboardon engedélyezett módokat kínálja fel, a kód nem rögzít listát. Döntsd el, kell-e helyi mód (pl. iDEAL - NL, Bancontact - BE, BLIK - PL), és ellenőrizd, hogy támogatja-e az ismétlődő terhelést (előfizetés).</li>
<li><strong>Nyelv</strong>: a felület nyelvei ma: angol, magyar, német, francia, spanyol (<code>config('language-selector.locales')</code>). Más nyelvű országnál döntés: angol felülettel indul-e, vagy előbb új nyelv készül (4.3).</li>
<li><strong>Ügyfélszolgálat és moderáció</strong>: a jelentések, fellebbezések és támogatási jegyek az ország nyelvén is érkeznek. Kell hozzá nyelvi kapacitás és a GYIK az adott nyelven.</li>
<li><strong>Marketing</strong>: <a href="{{ route('admin.guides.advertising') }}">Reklámozás útmutató</a>; a társkereső-hirdetések szabályai országonként eltérhetnek.</li>
<li><strong>Mobilapp</strong>: elérhetőség az ország App Store / Google Play áruházában, korhatár-besorolás.</li>
<li><strong>Költség</strong>: az SMS ára országonként eltér; a Stripe díja nem EGT-s kártyánál magasabb; a forgalom növekedése méretprofil-váltást igényelhet (<a href="{{ route('admin.docs.aws') }}#aws-tiers">Méretprofilok</a>).</li>
</ul>

<h2>2. Jogi teendők</h2>

<h3>2.1 Jogi dokumentumok az admin felületen</h3>
<ol>
<li><strong>Ország felvétele</strong> (Jogi megfelelőség &rarr; Országok): ISO-kód a listából, név, régió és alapértelmezett nyelv. <strong>A régiót elsőre jól add meg</strong>: ha később másik régióba teszed az országot, a már regisztrált felhasználók eltárolt régiója (<code>default_region_code</code>) nem változik, így a régi régió ÁSZF-jét kapják, és a chat tárolási régiója is a régi marad.</li>
<li>Felvétel után, amíg a publikált dokumentumokhoz nincs szövege, az országból <strong>nem lehet regisztrálni</strong>, és tartós költözésnek sem választható (<code>LegalComplianceService::uncoveredDocumentTypes()</code>). Ez szándékos és biztonságos köztes állapot.</li>
<li><strong>Szövegek</strong> (Dokumentumok): a típus (ÁSZF-nél a régió) legfrissebb publikált verziója alatti <em>Szöveg nélküli országok</em> űrlapon add meg az ország szövegét az ÁSZF-hez, az adatkezelési tájékoztatóhoz és a marketing-nyilatkozathoz. A szöveg ugyanabba a verzióba kerül, a meglévő felhasználóknak nem kell újra elfogadniuk.</li>
<li>Ez csak a már publikált tartalom <strong>fordítására</strong> való. Ha az országhoz tartalmi eltérés kell (pl. nemzeti kikötés), új, magasabb verziót kell publikálni, és az <strong>minden felhasználót</strong> újra-elfogadásra kér: időzítsd.</li>
<li>Az azonos alapnyelvű országok szövege automatikusan bemásolódik (pl. a német szöveg az osztrák országba). Ellenőrizd, hogy a másolt szöveg jogilag is illik-e az új országra (pl. hatóság, irányadó jog, elérhetőségek).</li>
</ol>
<p>Részletek: <a href="{{ route('admin.docs.admin-compliance') }}">{{ __('admin-docs.pages.admin-compliance.title', [], 'hu') }}</a>.</p>

<h3>2.2 Országspecifikus ellenőrzés jogásszal</h3>
<p>Az EU-s szabályok egységesek, de a tagállamok több ponton szigorítanak. Az alábbiak <strong>példák</strong>, a teljes listát a jogász adja:</p>
<ul>
<li><strong>Elállás és fogyasztóvédelem</strong>: a 14 napos elállás nemzeti átültetése eljárási többletet írhat elő; a kód egységes EU-képletet használ (<code>EuWithdrawalRefundPolicy</code>, <a href="{{ route('admin.docs.refund-prelaunch-legal-checklist') }}">{{ __('admin-docs.pages.refund-prelaunch-legal-checklist.title', [], 'hu') }}</a> 2. pont).</li>
<li><strong>Előfizetés lemondása</strong>: egyes országok formai követelményt írnak elő (pl. Németországban az online kötött tartós szerződések felmondó gombja). Ellenőrizni kell, hogy az Előfizetés oldal <em>Lemondás</em> gombja megfelel-e.</li>
<li><strong>Szolgáltatói azonosítás</strong>: egyes országokban szigorúbb (pl. a német Impressum-követelmény); az impresszum oldalt az ország nyelvén is ki kell adni.</li>
<li><strong>Nagykorúság</strong>: a <code class="doc-ref" title="config/adult-age.php">config/adult-age.php</code> értéke tájékoztató jellegű, jogász ellenőrizze.</li>
<li><strong>Adatvédelem</strong>: a GDPR közös, de az illetékes helyi felügyeleti hatóság és a tájékoztató nyelve országonként változik.</li>
<li><strong>Marketing</strong>: az e-mail- és push-marketing nemzeti szabályai; a hozzájárulás az alkalmazásban mindenhol önkéntes és alapból ki nem pipált.</li>
<li><strong>Hirdetés</strong>: a társkereső-hirdetések helyi szabályai (lásd a Reklámozás útmutatót).</li>
</ul>

<h2>3. Adó és számlázás</h2>
<ul>
<li><strong>ÁFA</strong>: EU-s magánszemélynek nyújtott elektronikus szolgáltatásnál a vevő országának kulcsa érvényes. Forrása a Stripe Tax által kiszámolt kulcs, ennek hiányában a <code class="doc-ref" title="config/invoicing.php">config/invoicing.php</code> <code>vat_rates</code> táblája (<code>VatRateResolver</code>). A tábla a 27 tagállamból 26-ot tartalmaz (Finnország tört kulcsa hiányzik, lásd todo), így egy új EU-országnál általában csak a kulcsot kell ellenőrizni. A táblát évente egyeztetni kell az EU hivatalos listájával.</li>
<li><strong>OSS</strong>: egyetlen regisztráció lefedi az összes tagállamot; az új ország a negyedéves OSS-bevallásban jelenik meg. A Stripe Taxben nem kell új regisztráció egy újabb tagállamhoz.</li>
<li><strong>Számla (Billingo)</strong>: a számla nyelve a vevő nyelve, ha a Billingo ismeri (de, en, fr, hr, hu, it, ro, sk), egyébként angol (<code>BillingoInvoiceProvider::resolveLanguage()</code>). Devizás számlánál a teljesítés napi MNB-árfolyam érvényes (könyvelővel megerősítendő, lásd todo).</li>
<li><strong>Számlázási cím</strong>: csak felvett jogi országot lehet megadni, ezért a vevő a 2.1 lépés előtt nem tud számlázási címet rögzíteni.</li>
<li><strong>Új pénznem</strong> (pl. PLN): könyvelővel és a Billingóval egyeztetni, hogy az adott devizában kiállítható-e a számla, és a Stripe kifizetés (payout) átváltási díja is számít.</li>
</ul>

<h2>4. Kód és konfiguráció</h2>

<h3>4.1 Konfiguráció (kódváltozás + deploy)</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Hely</th>
<th>Mit</th>
<th>Mikor kell</th>
</tr>
</thead>
<tbody>
<tr><td><code class="doc-ref" title="config/adult-age.php">config/adult-age.php</code> <code>countries</code></td><td>Az ország korhatára. Ez az ismert országok egyetlen forrása (<code>App\Support\Countries</code>): az admin csak innen vehet fel jogi országot.</td><td>Ha az ország hiányzik (ma Európa, Amerika és Óceánia országai szerepelnek). Ha a korhatár államonként eltér, a <code>subdivisions</code> is.</td></tr>
<tr><td><code class="doc-ref" title="database/data/cities.php">database/data/cities.php</code></td><td>A Platinum kézi helyzet városlistája, csak az ismert országokból</td><td>Ha az ország új a fenti listában: <code>php artisan locations:build-city-list cities15000.txt</code> (GeoNames-export, a forrásfájl nincs verziókezelve)</td></tr>
<tr><td><code class="doc-ref" title="config/pricing.php">config/pricing.php</code> <code>currency_by_country</code></td><td>Az ország megjelenített pénzneme</td><td>Ha az ország hiányzik (ma EU-27, US, AU). Hiányában a <code>config('invoicing.currency')</code> (HUF) jelenik meg.</td></tr>
<tr><td><code class="doc-ref" title="config/pricing.php">config/pricing.php</code> <code>locale_by_currency</code>, <code>zero_decimal_currencies</code></td><td>Formázás</td><td>Új pénznemnél. A <code>zero_decimal_currencies</code> előtt ellenőrizd a pénznem <code>minorUnit</code> értékét (a fájl docblockja).</td></tr>
<tr><td><code class="doc-ref" title="config/invoicing.php">config/invoicing.php</code> <code>vat_rates</code>, <code>eu_member_states</code></td><td>ÁFA-kulcs, EU-tagság</td><td>EU-tagállamnál a kulcs ellenőrzése</td></tr>
<tr><td><code>LOGIN_SMS_ALLOWED_COUNTRIES</code></td><td>Az SMS-es belépés országai (env, vesszővel elválasztva, <code class="doc-ref" title="config/login.php">config/login.php</code>)</td><td>Ha az SMS-es belépés be van kapcsolva. Env-változás, nem kód: <code>APP_EXTRA_ENV_JSON</code> vagy a Secrets Manager titok, majd deploy.</td></tr>
<tr><td><code class="doc-ref" title="app/Services/RefundPolicyResolver.php">RefundPolicyResolver</code></td><td>Visszatérítési szabály</td><td>EU-régiós országnál nincs teendő: a régió alapján az EU-s szabály érvényes.</td></tr>
</tbody>
</table></div>
<p>A <code>tests/Feature/CountryListConsistencyTest.php</code> ellenőrzi, hogy minden országkódos config csak ismert országot használ, és minden ismert országnak van megjelenítendő neve. Futtasd a módosítás után.</p>

<h3>4.2 Admin felületen (kód nélkül)</h3>
<ul>
<li>Jogi megfelelőség: ország és szövegek (2.1).</li>
<li>GYIK: tartalom az ország nyelvén, ha az új nyelv (<a href="{{ route('admin.docs.admin-faq') }}">{{ __('admin-docs.pages.admin-faq.title', [], 'hu') }}</a>).</li>
<li>Admin által létrehozott fiókhoz is felvett jogi ország kell (<a href="{{ route('admin.docs.admin-users') }}">{{ __('admin-docs.pages.admin-users.title', [], 'hu') }}</a>).</li>
</ul>

<h3>4.3 Új nyelv (ha kell)</h3>
<p>Külön, nagyobb feladat, nem országonkénti rutin:</p>
<ul>
<li><code>lang/&lt;új nyelv&gt;/</code>: minden fordítási fájl. A projekt szabálya ma hat nyelvet ír elő (hu, en, de, fr, es, ar); az új nyelvet ebbe a szabályba (<code class="doc-ref" title=".ai/guidelines/base-saas.md">.ai/guidelines/base-saas.md</code>, AGENTS.md) és a nyelvi tesztekbe is fel kell venni.</li>
<li><code class="doc-ref" title="config/language-selector.php">config/language-selector.php</code>: <code>locales</code> és <code>labels</code>. A jogi ország alapértelmezett nyelve csak innen választható.</li>
<li>GYIK seed (<code class="doc-ref" title="database/seeders/faq">database/seeders/faq/</code>) és az admin GYIK-tartalom; az e-mailek és az impresszum a fordítási fájlokból jönnek.</li>
<li>Jogi dokumentumok szövege az új nyelven; a számla nyelve angol, ha a Billingo nem ismeri a nyelvet.</li>
<li>Mobilapp-fordítás.</li>
</ul>

<h2>5. Infra</h2>
<ul>
<li><strong>Nincs új AWS-erőforrás</strong>: ugyanaz az adatközpont szolgálja ki az országot. Új adatközpont csak a késleltetés, a kapacitás vagy jogi adat-helyben-tartási követelmény miatt kellhet, lásd <a href="{{ route('admin.docs.expansion-region') }}">{{ __('admin-docs.pages.expansion-region.title', [], 'hu') }}</a>.</li>
<li><strong>Cloudflare WAF</strong>: ha az engedélyezett országokra szűrsz, az országkód felvétele a szabály listájába. Ez legyen az <strong>utolsó</strong> lépés (6. pont).</li>
<li><strong>SMS (SNS)</strong>: a havi költségkeret (spend limit) emelése, ha a forgalom nő; az alfanumerikus feladó nem minden országban támogatott, és egyes országok feladó-regisztrációt kérnek (<a href="{{ route('admin.docs.aws-sms-setup') }}">{{ __('admin-docs.pages.aws-sms-setup.title', [], 'hu') }}</a>).</li>
<li><strong>E-mail (SES)</strong>: nincs teendő; a küldő domain közös.</li>
<li><strong>Kapacitás és költség</strong>: a riasztások és az <a href="{{ route('admin.docs.aws') }}#aws-tiers">méretprofil</a> figyelése; költség: <a href="{{ route('admin.docs.aws-costs') }}">{{ __('admin-docs.pages.aws-costs.title', [], 'hu') }}</a>.</li>
</ul>

<h2>6. Sorrend (indítási forgatókönyv)</h2>
<ol>
<li><input disabled type="checkbox"> Üzleti döntés és költségkeret (1. pont), egyeztetés a jogásszal és a könyvelővel (2-3. pont).</li>
<li><input disabled type="checkbox"> A szövegek elkészítése és jóváhagyása az ország nyelvén: ÁSZF, adatkezelési tájékoztató, marketing-nyilatkozat, impresszum, GYIK.</li>
<li><input disabled type="checkbox"> Kód- és konfiguráció-módosítás (4.1), tesztek, deploy.</li>
<li><input disabled type="checkbox"> Stripe: a pénznem a Price-okon, helyi fizetési módok, Stripe Tax ellenőrzése.</li>
<li><input disabled type="checkbox"> Admin: az ország felvétele a helyes régióval. Innentől az országból a regisztráció tiltott, amíg nincs szöveg.</li>
<li><input disabled type="checkbox"> Admin: a szövegek hozzáadása a publikált verziókhoz.</li>
<li><input disabled type="checkbox"> Az SMS-országlista bővítése (ha kell).</li>
<li><input disabled type="checkbox"> A Cloudflare WAF megnyitása az országra.</li>
<li><input disabled type="checkbox"> Tesztelés (7. pont), majd a marketing indítása.</li>
</ol>

<h2>7. Tesztelés</h2>
<ul>
<li>VPN-nel az országból: a <code>/payment</code> oldalon a helyes pénznem, a regisztrációnál a régió ÁSZF-je az ország nyelvén, a korhatár-ellenőrzés.</li>
<li>Stripe teszt módban fizetés az ország számlázási címével: a számlán a helyes ÁFA-kulcs és pénznem, a számla nyelve.</li>
<li>Az Előfizetés oldalon az <em>Elállok</em> gomb megjelenik (EU-s jogosultság).</li>
<li>SMS-teszt az ország egy számára (<a href="{{ route('admin.docs.admin-test-sms') }}">{{ __('admin-docs.pages.admin-test-sms.title', [], 'hu') }}</a>).</li>
<li>Egy meglévő felhasználót nem állít meg a checkpoint (nem volt verzióváltás).</li>
<li>A Cloudflare Security &rarr; Events oldalán nincs legitim forgalom blokkolva.</li>
</ul>

<h2>Vigyázat</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>Ha a Cloudflare-t az ország felvétele és a szövegek előtt nyitod meg, az onnan érkezők nem tudnak regisztrálni (ismeretlen vagy szöveg nélküli ország). A WAF megnyitása az utolsó lépés.</li>
<li>Az ország régiójának későbbi módosítása a már regisztrált felhasználókra nem hat (2.1).</li>
<li>A szöveg utólagos hozzáadása csak fordításra való; tartalmi változás új verzió, és az mindenkit újra-elfogadásra kér.</li>
<li>Ha az országnak nincs pénzneme a <code>config/pricing.php</code>-ban, a csomagok HUF-ban jelennek meg; ha a pénznem a Stripe Price-on hiányzik, a Price alap pénznemében.</li>
<li><code>TRUST_COUNTRY_HEADER</code> nélkül minden kérés magyarnak számít, bármelyik országot is veszed fel.</li>
</ul>
</div>
