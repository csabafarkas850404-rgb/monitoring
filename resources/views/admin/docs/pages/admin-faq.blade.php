@include('admin.docs.partials.aws-ref', ['services' => ['s3']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A GYIK (gyakran ismételt kérdések) menüben szerkeszted azt a tartalmat, amit a felhasználók a nyilvános <code>/faq</code> oldalon látnak, és amit a hibabejelentő (súgó) felület először felkínál megoldásként, mielőtt a felhasználó AI-chatbotot használna vagy jegyet (support ticket) nyitna. A jó GYIK csökkenti a beérkező jegyek számát.</p>
<p>A tartalom <strong>kategóriákból</strong> (témakörökből) és azokon belüli <strong>kérdés-válasz tételekből</strong> áll, magyar és angol (kötelező), valamint német, francia és spanyol (opcionális) nyelven. Az arab fordítás (<code>database/seeders/faq/ar.php</code>, <code>lang/ar</code>) megvan, de az arab nyelv RTL-támogatás hiányában ki van kapcsolva (<code>config/language-selector.php</code>), ezért a szerkesztő sem kínálja fel.</p>
<p>Az induló tartalmat (az összes nem admin aloldal kérdései, mind az öt nyelven) a <code>FaqSeeder</code> tölti fel - ez csak üres GYIK-táblákba seedel, a meglévő (szerkesztett) tartalmat sosem írja felül.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Új funkció indításakor, ha várható a felhasználói kérdés.</li>
<li>Ha a <a href="{{ route('admin.docs.admin-support-tickets') }}">Support jegyek</a> között ismétlődő kérdés van - érdemes GYIK-tételt írni belőle.</li>
<li>Ha egy szabály vagy ár megváltozott, és a GYIK szövege elavult.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li><strong>Kategória felvétele</strong>: egyedi kulcs (betű, szám, kötőjel, aláhúzás; ez azonosítja a témát), címek nyelvenként (hu, en kötelező), sorrend, aktív-e, és hogy <strong>vendég is bejelenthet-e</strong> ebben a témában.</li>
<li><strong>Tétel felvétele</strong> a kategórián belül: kérdés és válasz hu/en (de, fr, es, ar opcionális), sorrend, aktív-e. A válasz formázható szövegszerkesztőben íródik.</li>
<li>Mentés után a változás <strong>még nem látszik a nyilvános oldalon</strong>. A <strong>Publikálás</strong> gombbal tölthető fel az aktuális tartalom.</li>
<li>Elavult tételt ne töröld, hanem inaktiváld, ha később még kelleni fog; az inaktív tétel nem jelenik meg.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>A <strong>nyilvános GYIK oldal és a hibabejelentő lista</strong> a publikált tartalmat mutatja (S3 JSON), tehát csak publikálás után frissül.</li>
<li>Az <strong>AI-súgó chatbot</strong> viszont a kategória aktív tételeit közvetlenül az adatbázisból, <strong>publikálás nélkül</strong> is felhasználja (magyar szöveggel) - a frissen mentett, még nem publikált tartalom tehát már a chatbot válaszaiban megjelenhet.</li>
<li>A kategória <strong>törlésekor a tételei is törlődnek</strong>, a hozzá tartozó support jegyek viszont megmaradnak (a kategóriájuk üres lesz).</li>
<li>A kategória kulcsa a hibabejelentő témaválasztó listájának azonosítója; a "vendég is bejelenthet" kategóriákat a nem bejelentkezett látogatók is látják a hibabejelentőben.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>Az ügyfélszolgálattal/support felelőssel: mik a leggyakoribb kérdések, mi legyen vendégként bejelenthető téma.</li>
<li>Jogásszal, ha a válasz jogi vagy fizetési feltételt ír le (ez nem helyettesíti az ÁSZF-et).</li>
<li>A termékfelelőssel az árak/szabályok pontos szövegéről.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>/admin/faq</code> (<code>admin.faq.*</code>): lista, kategória és tétel űrlapok (<code>categories.create|edit|store|update|destroy</code>, <code>items.create|edit|store|update|destroy</code>). Kontroller: <code>App\Http\Controllers\Admin\AdminFaqController</code>. Middleware: <code>auth</code> + <code>admin</code> (csak Superadmin).</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><strong>Mentés:</strong> <code>StoreFaqCategoryRequest</code> (egyedi <code>key</code>, <code>alpha_dash</code>, max. 100; <code>title.hu|en</code> kötelező) és <code>StoreFaqItemRequest</code> (<code>question|answer.hu|en</code> kötelező, <code>de|fr|es|ar</code> opcionális). A válasz HTML-jét az <code>AdminFaqController::sanitizeAnswer()</code> locale-onként a <code>LegalDocumentSanitizer</code>-rel (HTMLPurifier whitelist) tisztítja - a válasz a nyilvános oldalon nyers kimenettel jelenik meg, ez a tárolt XSS elleni védelem.</li>
<li><strong>Azonnali élesedés:</strong> nincs külön publikálási lépés. A <code>FaqCategory</code>/<code>FaqItem</code> minden mentése és törlése (<code>booted()</code> hook) törli a <code>published_faq_content</code> cache-t, így a módosítás azonnal látszik.</li>
<li><strong>Kiszolgálás:</strong> <code>FaqContentService::getContent()</code> az aktív kategóriákat és aktív tételeket sorrend szerint olvassa a DB-ből (<code>toContentArray()</code>, minden nyelvvel együtt), és 1 órára cache-eli. A <code>getLocalized()</code> a kért nyelvet adja (<code>Localization::pick</code>: kért nyelv → tartalék nyelv → első elérhető).</li>
<li>Felhasználók: <code>FaqController</code> (<code>/faq</code>), <code>SupportReportController</code> (hibabejelentő; a <code>FaqCategory::allowedKeysFor($user)</code> vendégnek csak a <code>guest_reportable</code> kategóriákat engedi), <code>SupportChatbotService</code> (a kategória aktív tételei magyarul, élő DB-ből).</li>
<li>A <code>FaqCategory</code>/<code>FaqItem</code> modellek <code>HasQueuedAudits</code>-ot használnak (Audit napló).</li>
<li><strong>Seed:</strong> <code>php artisan db:seed --class=FaqSeeder</code> (a <code>DatabaseSeeder</code> is hívja). A szövegek nyelvenként a <code>database/seeders/faq/{locale}.php</code> fájlokban vannak, a sorrendet és a kulcsokat a <code>hu.php</code> adja; a <code>:placeholder</code> értékeket (keretek, lejáratok, sugár) seedeléskor a konfigurációból tölti ki (<code>FaqSeeder::placeholders()</code>). Nem eseménykövető (<code>WithoutModelEvents</code>: nincs audit sor), és nem publikál. Csak üres táblákba ír - újraseedeléshez előbb törölni kell a kategóriákat. A lokális reset (<code>local:reset</code>, Teszt → Lokális reset) a GYIK-táblákat nem üríti; ha üresek, a <code>FaqSeeder</code>-rel tölti fel őket.</li>
<li><strong>Oldal-linkek a válaszokban:</strong> seedeléskor a <code>FaqSeeder::linkPageNames()</code> az oldalakat megnevező kiemeléseket (pl. <code>&lt;strong&gt;„Fiókom”&lt;/strong&gt;</code>) az oldalra mutató relatív linkké alakítja. A név→oldal párokat a <code>FaqSeeder::PAGE_LINKS</code> adja (route név → a felület feliratának fordítási kulcsai), a nyelvenkénti idézőjeleket a <code>QUOTES</code>; így a link szövege mindig a felületen látható név, az URL pedig a route-ból jön. Új oldal felvételekor ide kell felvenni. Admin felületen kézzel szerkesztett válaszba a linket a szövegszerkesztő link-gombjával lehet tenni.</li>
<li><strong>Kereső a nyilvános oldalon:</strong> a <code>/faq</code> tetején kereső mező és témakör-gombok vannak (<code>resources/js/faq.js</code>, kliensoldali: a renderelt kérdés-válaszokban keres, kis-/nagybetű- és ékezetfüggetlenül, szavanként; a találatos kategóriák kinyílnak). A kategóriák horgonya <code>#faq-{kulcs}</code> (pl. <code>/faq#faq-login</code> közvetlenül kinyitja). Böngészőteszt: <code>tests/Browser/FaqSearchTest.php</code>.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>MySQL <code>faq_categories</code>, <code>faq_items</code> (FK: kategória törlése kaszkádolt), <code>support_tickets.faq_category_id</code> (<code>nullOnDelete</code>); Cache.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Services/FaqContentService.php</code>, <code>config/support.php</code> (<code>faq.cache_key|cache_ttl</code>), <code>resources/views/admin/faq/*</code>.</li>
<li><code>database/seeders/FaqSeeder.php</code>, <code>database/seeders/faq/*.php</code> (a seed szövegei).</li>
<li>Teszt: <code>tests/Feature/AdminFaqControllerTest.php</code>, <code>tests/Feature/FaqPageTest.php</code>, <code>tests/Feature/FaqSeederTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li><strong>Mentés ≠ publikálás.</strong> A leggyakoribb hiba, hogy a javítás elmarad a nyilvános oldalról, mert nem nyomták meg a Publikálás gombot. Törlés után is publikálni kell, különben a törölt tétel még látszik.</li>
<li>A kategória <strong>kulcsát</strong> ne változtasd feleslegesen: a hibabejelentő témaválasztása erre épül, és az eltűnt/átnevezett kulcsú kategória a már megnyitott űrlapokból elutasított beküldést okozhat.</li>
<li>Ha egy nyelv (pl. német) üres, a felhasználó a tartalék nyelv (alapértelmezés szerint angol) szövegét látja - ellenőrizd, hogy a magyar és angol szöveg egyaránt pontos.</li>
<li>A <code>vendég is bejelenthet</code> kapcsoló <strong>nem bejelentkezett látogatók</strong> számára nyit meg témát - csak általános, nem személyes adathoz kötött témáknál kapcsold be.</li>
<li>A mentés azonnal éles, a chatbot is a mentett, aktív tartalmat használja - félkész vagy hibás választ ne ments aktívként (a tételt az „Aktív” kapcsolóval lehet elrejteni).</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Jogosultság: Superadmin szerepkör (+ MFA).</li>
</ul>
