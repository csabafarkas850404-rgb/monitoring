<p>Ez az oldal azt gyűjti össze, mi a teendő egy <strong>új régió</strong> indításakor: üzleti, jogi, adózási, kód-, infra- és üzemeltetési oldalról. Egy már működő régióba nyitott új ország (pl. EU-n belül Ausztria) egyszerűbb, az külön oldal: <a href="{{ route('admin.docs.expansion-country') }}">{{ __('admin-docs.pages.expansion-country.title', [], 'hu') }}</a>. Az ott leírt országonkénti lépések (pénznem, ÁFA, nagykorúság, SMS, Cloudflare, tesztelés) az új régió minden országára is vonatkoznak; ez az oldal a régió-szintű többletet adja.</p>
@include('admin.docs.partials.legal-disclaimer')

<h2>Mit jelent az új régió</h2>
<p>A kódban kétféle régió van, és egy új régió indításánál mindkettő szóba kerülhet:</p>
@include('admin.docs.partials.region-concepts')
<p>Az első a <strong>jogi régió</strong> (Admin &rarr; Jogi megfelelőség &rarr; Régiók: saját ÁSZF, saját fogyasztóvédelmi szabályok), a második az <strong>adatközpont</strong> (<code>APP_REGION</code>, saját AWS-stack). Új jogi régióhoz <strong>nem mindig kell</strong> új adatközpont:</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Változat</th>
<th>Példa</th>
<th>Új infra</th>
<th>Mikor</th>
</tr>
</thead>
<tbody>
<tr><td><strong>A</strong> - új jogi régió a meglévő adatközpontból</td><td>Egyesült Királyság, Svájc, Norvégia</td><td>Nem</td><td>Ha a késleltetés elfogadható, és nincs jogi előírás az adat helyben tartására. Ez a kisebb lépés: jog, adó és kód.</td></tr>
<tr><td><strong>B</strong> - új jogi régió és új adatközpont</td><td>USA, Ausztrália</td><td>Igen, teljes második stack</td><td>Ha a késleltetés (EU-USA kb. 100 ms, EU-Ausztrália kb. 250-300 ms kérésenként, a chatnél is) vagy a kapacitás miatt kell. Az A változat minden teendője, plusz 5-6. pont.</td></tr>
<tr><td><strong>C</strong> - új adatközpont meglévő jogi régióhoz</td><td>második EU-s adatközpont</td><td>Igen</td><td>Ritka; a méretprofilok (<a href="{{ route('admin.docs.aws') }}#aws-tiers">Méretprofilok</a>) a kapacitást egy régión belül is bírják. Csak az 5-6. pont vonatkozik rá.</td></tr>
</tbody>
</table></div>
<p>Ha jogszabály írja elő, hogy az adat <strong>nem hagyhatja el a régiót</strong>, egyik változat sem elég: az a teljes rendszer home-régiós átalakítása (lásd <a href="{{ route('admin.docs.databases') }}#s7-1">{{ __('admin-docs.pages.databases.title', [], 'hu') }} 7.1</a>), nem csak egy új stack.</p>
<p><strong>A régió kódja</strong> pontosan 2 karakter (az elfogadási napló <code>region_code</code> oszlopa miatt). Ha a jogi régiónak később saját adatközpontja lesz, a kódja egyezzen az <code>APP_REGION</code>-nel (pl. <code>US</code>), mert a chat-üzenetek tárolási régióját a jogi régió kódjából a <code>data_center_by_legal_region</code> térkép oldja fel adatközponttá (5.1 pont); egy saját adatközpont nélküli jogi régióhoz (pl. <code>UK</code>) elég egy sor a térképben, a kódnak ilyenkor nem kell egyeznie az <code>APP_REGION</code>-nel.</p>

<h2>1. Üzleti döntések</h2>
<ul>
<li><strong>Változat és időzítés</strong> (fent), go/no-go mérőszámok, költségkeret. A B változat egy második stackje a starter méretprofilban is kb. havi $210-240, plusz a régiók közti adatforgalom (<a href="{{ route('admin.docs.aws-costs') }}">{{ __('admin-docs.pages.aws-costs.title', [], 'hu') }}</a>).</li>
<li><strong>Jogi személy</strong>: a magyar cég értékesít-e a régióba, vagy helyi cég kell (adó, felelősség, bankszámla). A kód ma <strong>egy Stripe-fiókot és egy számlázót</strong> (Billingo, magyar cég) feltételez; helyi cég külön Stripe-fiókkal és számlázóval nagy kódváltozás (3. pont).</li>
<li><strong>Ár és pénznem</strong>: a régió pénzneme (ma USD és AUD van; pl. GBP és CAD nincs), árszint pénznemenként. A Stripe Price-okon a pénznem <em>currency option</em>-ként kell.</li>
<li><strong>Fizetési módok</strong>: a régióban szokásos módok a Stripe Dashboardon (a Checkout ezeket kínálja fel).</li>
<li><strong>Indulási piac</strong>: városonkénti indulás (a Felfedezés 100 km-es körzetben keres), marketing (<a href="{{ route('admin.guides.advertising') }}">Reklámozás útmutató</a>), mobilapp-áruházak, védjegy a régióban.</li>
<li><strong>Ügyfélszolgálat és moderáció</strong>: időzóna-lefedettség (a jelentések, fellebbezések és támogatási jegyek a régió nappali idejében érkeznek), nyelv.</li>
<li><strong>Domain</strong>: ugyanaz a domain földrajzi forgalomirányítással (B változat, 6.3) vagy saját országos domain. A mobilapp és a deep linkek egy domainre épülnek.</li>
</ul>

<h2>2. Jogi teendők</h2>

<h3>2.1 Az admin felületen</h3>
<ol>
<li><strong>Régió</strong> (Jogi megfelelőség &rarr; Régiók): név és 2 karakteres kód (lásd fent).</li>
<li><strong>Országok</strong>: a régió országai, a régióhoz rendelve. Amíg a publikált dokumentumokhoz nincs szövegük, az országokból nem lehet regisztrálni.</li>
<li><strong>ÁSZF</strong>: a régiónak saját ÁSZF kell (régiós dokumentumtípus). Tervezet, majd publikálás; a publikálás csak akkor megy át, ha a régió minden országához van szöveg.</li>
<li><strong>Adatkezelési tájékoztató és marketing-nyilatkozat</strong>: ezek <strong>globálisak</strong>. Az új országok szövege verzióváltás nélkül hozzáadható, de az új régió szinte biztosan <strong>tartalmi</strong> módosítást kíván (új adatfeldolgozók, adattovábbítás, a régió adatvédelmi jogai). Ez új verzió, és <strong>minden felhasználót</strong> újra-elfogadásra kér: időzítsd.</li>
</ol>
<p>Részletek: <a href="{{ route('admin.docs.admin-compliance') }}">{{ __('admin-docs.pages.admin-compliance.title', [], 'hu') }}</a>.</p>

<h3>2.2 A régió jogrendje (jogásszal)</h3>
<p>Az alábbiak <strong>példák</strong> a tipikus kérdésekre, nem teljes lista. A visszatérítési szabályok kutatási forrása ma csak az EU-t és az USA-t fedi le (<a href="{{ route('admin.docs.refund-policy') }}">{{ __('admin-docs.pages.refund-policy.title', [], 'hu') }}</a>); más régióhoz új jogi felmérés kell.</p>
<ul>
<li><strong>Adatvédelem</strong>: a régió saját adatvédelmi joga (pl. UK GDPR, amely EU-s szolgáltatótól is brit képviselőt kér; az USA-ban államonkénti törvények, pl. Kalifornia; Ausztráliában a Privacy Act). B változatban az EU-s felhasználók adatai is átkerülnek az új adatközpontba (az Aurora Global Database és a DynamoDB Global Tables az egész adatbázist replikálja), ami <strong>harmadik országba történő adattovábbítás</strong>: jogalap (pl. megfelelőségi határozat, általános szerződési feltételek) és a tájékoztató módosítása kell, még a bekapcsolás előtt.</li>
<li><strong>Fogyasztóvédelem és elállás</strong>: a kód jogszabályi elállást csak EU-s felhasználónak ad (az <em>Elállok</em> gomb és az azonnali teljesítés checkboxa csak nekik jelenik meg). Ha a régióban hasonló jog van (pl. az Egyesült Királyságban 14 napos elállás), az kódváltozás (4. pont). Az USA-ban az automatikus megújítás államonkénti szabályai közül ma három van beépítve (Maine, New York, Illinois).</li>
<li><strong>Online biztonság és társkereső-szabályok</strong>: pl. az Egyesült Királyságban az Online Safety Act (kockázatértékelés, jogellenes tartalom, életkor-ellenőrzés), Ausztráliában az eSafety-szabályok és a társkereső iparági kódex, az USA egyes államaiban (pl. New Jersey, Texas) tájékoztatási kötelezettség arról, végez-e a szolgáltató háttérellenőrzést.</li>
<li><strong>Nagykorúság</strong>: a <code class="doc-ref" title="config/adult-age.php">config/adult-age.php</code> régiós értékei (az USA-ban Alabama és Nebraska 19, Mississippi 21; Kanadában tartományonként). Államonkénti ellenőrzéshez a Cloudflare <code>X-Region-Code</code> fejléce kell, nélküle az ország legszigorúbb korhatára érvényes.</li>
<li><strong>ÁSZF-tartalom</strong>: irányadó jog, joghatóság, vitarendezés (az EU-s online vitarendezési platform már nem létezik: 2025-07-20-án megszűnt, a 2024/3228 EU rendelet alapján, így a hivatkozási kötelezettség is; a helyi fogyasztói vitarendezési szerv és hatóság adatai régiónként kellenek), szolgáltatói adatok.</li>
<li><strong>Marketing</strong>: a hozzájárulás az alkalmazásban mindenhol önkéntes és alapból ki nem pipált, ami szigorúbb a legtöbb régió elvárásánál; SMS-marketing nincs.</li>
</ul>

<h2>3. Adó és számlázás</h2>
<ul>
<li><strong>EU-n kívüli vevő</strong>: a Billingo-számla az áfa tárgyi hatályán kívüli kódot kapja (<code>ÁTHK</code>, <code>INVOICE_OUTSIDE_EU_VAT_CODE</code>), a helyi adót a Stripe Tax szedi be. Könyvelői döntés kell arról, mi kerüljön a számlára, ha a Stripe helyi adót is beszed (lásd <a href="{{ route('admin.docs.todo') }}">{{ __('admin-docs.pages.todo.title', [], 'hu') }}</a>).</li>
<li><strong>Helyi adóregisztráció</strong> (tájékoztató, könyvelővel ellenőrizendő): az Egyesült Királyságban a nem ott letelepedett digitális szolgáltatónak jellemzően az első eladástól; Ausztráliában évi 75 000 AUD fölött (GST); Kanadában évi 30 000 CAD fölött (GST/HST); az USA-ban államonként, a gazdasági küszöb (nexus) elérésekor. A regisztrációkat a Stripe Taxben is fel kell venni.</li>
<li><strong>Számlázási cím</strong>: az államot ma csak USA-s címnél kéri a rendszer (<code>BillingController</code>, <code class="doc-ref" title="config/us-states.php">config/us-states.php</code>). Ahol az adó tartományonként eltér (pl. Kanada: GST, HST, QST), a tartomány bekérése kódváltozás.</li>
<li><strong>Pénznem</strong>: <code class="doc-ref" title="config/pricing.php">config/pricing.php</code> (<code>currency_by_country</code>, <code>locale_by_currency</code>), a Stripe Price-ok pénzneme, és hogy a Billingo az adott devizában kiállítja-e a számlát.</li>
<li><strong>Helyi cég esetén</strong>: külön számlázó (új <code>InvoiceProvider</code>, lásd <a href="{{ route('admin.docs.invoicing') }}#s7">{{ __('admin-docs.pages.invoicing.title', [], 'hu') }} 7</a>), külön számlaszám-sorozat, és valószínűleg külön Stripe-fiók: ez ma nem támogatott.</li>
</ul>

<h2>4. Kód: minden új jogi régiónál</h2>
<p>Az <a href="{{ route('admin.docs.expansion-country') }}#s4-1">országonkénti konfiguráción</a> (korhatár, városlista, pénznem, ÁFA, SMS) felül:</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Hely</th>
<th>Teendő</th>
</tr>
</thead>
<tbody>
<tr><td><code class="doc-ref" title="app/Services/RefundPolicyResolver.php">RefundPolicyResolver</code>, <code class="doc-ref" title="app/Services/RefundPolicies">app/Services/RefundPolicies/</code></td><td>A régió jogszabályi visszatérítési szabályai új policy-osztályként (ma: EU elállás és nem-megfelelőség, három USA-állam, minden más a <code>DefaultRefundPolicy</code>). A régiót a jogi régió kódja azonosítja (<code>LegalCountry::getRegionsForCountries()</code>).</td></tr>
<tr><td><code>WithdrawalRefundService::hasStatutoryRight()</code>, a checkout azonnali-teljesítés checkboxa</td><td>Ma csak az <code>EuWithdrawalRefundPolicy</code> ad elállási jogot. Hasonló helyi jognál bővíteni kell, a felületi szövegekkel együtt (6 nyelven).</td></tr>
<tr><td><code class="doc-ref" title="config/adult-age.php">config/adult-age.php</code> <code>subdivisions</code></td><td>Államonként eltérő korhatár; a Cloudflare <code>X-Region-Code</code> Transform Rule (<a href="{{ route('admin.guides.countries') }}">Országok megnyitása útmutató</a>, 2. lépés).</td></tr>
<tr><td><code>BillingController</code>, <code class="doc-ref" title="config/us-states.php">config/us-states.php</code></td><td>Állam/tartomány bekérése, ha az adó vagy a fogyasztóvédelem tartományonként eltér.</td></tr>
<tr><td><code class="doc-ref" title="config/pricing.php">config/pricing.php</code></td><td>Új pénznem (pl. GBP, CAD) a három kulcsban.</td></tr>
<tr><td>Felületi jogi szövegek (<code>lang/*</code>)</td><td>Az EU-s jogra hivatkozó szövegek (elállás, lemondás, tájékoztatók) régiós változata, ha kell.</td></tr>
<tr><td>Tesztek, dokumentáció</td><td><code>CountryListConsistencyTest</code>, a visszatérítési tesztek, a <a href="{{ route('admin.docs.refund-policy') }}">{{ __('admin-docs.pages.refund-policy.title', [], 'hu') }}</a> és ez az oldal.</td></tr>
</tbody>
</table></div>

<h2>5. Új adatközpont: kód</h2>
<p>Csak a B és C változatnál. Ma élesben egy adatközpont fut (<code>APP_REGION</code> üres), ilyenkor minden régiós logika no-op.</p>

<h3>5.1 Ami már kész</h3>
<ul>
<li><code>APP_REGION</code> és az "impossible travel" védelem (<code>EnsureRegionSwitchCooldown</code>, <code>REGION_SWITCH_COOLDOWN_MINUTES</code>).</li>
<li>Élő események (chat-badge, értesítés, pub/sub) a címzett régiójának Redisébe (<code>App\Support\RegionalRedis</code>, <a href="{{ route('admin.docs.chat') }}#s1-4">{{ __('admin-docs.pages.chat.title', [], 'hu') }} 1.4</a>); cross-region matchnél a presence elrejtése (<code>same_region</code>).</li>
<li>Régiónkénti <code>messages</code> tábla dual-write-tal (<code>WriteCrossRegionMessageJob</code>, <code>cross-region-messages</code> queue, <a href="{{ route('admin.docs.chat') }}#s1-5">{{ __('admin-docs.pages.chat.title', [], 'hu') }} 1.5</a>).</li>
<li>Determinisztikus <code>match_id</code> a Global Tables ütközésekhez (<a href="{{ route('admin.docs.databases') }}#s7-2">{{ __('admin-docs.pages.databases.title', [], 'hu') }} 7.2</a>).</li>
<li>A kijelentkezett API access tokenek listájának replikálása (<code>JWT_BLACKLIST_REPLICATE_TO</code>); a refresh tokenek a közös MySQL-ben.</li>
<li><strong>Jogi régió &rarr; otthoni adatközpont</strong>: a <code>config('region-guard.data_center_by_legal_region')</code> térkép és az egyetlen feloldó (<code>App\Support\DataCenter</code>). A <code>messages</code> kapcsolat-választás (<code>DynamoMessage::connectionForRegion()</code>) és a same-region/cross-region döntés (<code>ChatService::sendMessage()</code>) a feloldott adatközpontot nézi, nem a jogi kódot. A térképben nem szereplő jogi régió az elsődleges adatközpontra (<code>APP_PRIMARY_REGION</code>) esik vissza. Egy saját adatközpont nélküli jogi régióhoz (pl. <code>UK</code>) elég egy sor a térképben (<code>'UK' =&gt; 'EU'</code>).</li>
<li><strong>Régiók közti cache-ürítés</strong>: <code>App\Support\CrossRegionCache</code> a helyi törlés mellett a <code>CACHE_INVALIDATION_REPLICATE_TO</code> felsorolt Redis-kapcsolatain (<code>region_eu_cache</code>/<code>region_us_cache</code>, ugyanaz a kulcs-prefix) is törli a kulcsot; egy elérhetetlen régió nem akasztja meg a helyi műveletet (hibabejelentő). Ide tartozik a user-cache és a felfüggesztés (<code>User</code> mentés/törlés, <code>UserCacheClearingService</code>), a <code>UserRegion</code> cache, a jogi régiók/országok és dokumentumok cache-e, a jogi elfogadás cache-e és a GYIK. A konténerenkénti helyi réteg (<code>NodeLocalCache</code>, ~30 mp) távolról nem üríthető, ott a régi érték legfeljebb a TTL-ig él.</li>
<li><strong>Ütemezett feladatok</strong>: a <code>APP_PRIMARY_REGION</code> és <code>App\Support\DataCenter::isPrimary()</code> alapján a közös MySQL-t érintő, e-mailt vagy GitHub-issue-t küldő feladatok csak az elsődleges régióban futnak (<code class="doc-ref" title="routes/console.php">routes/console.php</code>, <code>-&gt;when($primaryOnly)</code>); a régiónkénti tárakat takarítók (<code>locations:prune-stale</code>, <code>audit-logs:flush-s3</code>, <code>push:dispatch-pending</code>, a helyi naplók) minden régióban. Üres <code>APP_REGION</code>/<code>APP_PRIMARY_REGION</code> esetén minden fut.</li>
<li><strong>Migráció csak az elsődleges régióból</strong>: a <code class="doc-ref" title="booker-commands/deploy/deploy.sh">booker-commands deploy.sh</code> <code>RUN_MIGRATIONS=false</code> kapcsolóval kihagyja a migrációt (a másodlagos régió pipeline-jában), az app oldalán nincs külön tiltás. Az elsődleges deploy fusson előbb.</li>
<li><strong>Stripe webhook kétszeres kézbesítése</strong>: a "feldolgozva" jelölés és a feldolgozási zár a közös MySQL-ben van (<code>stripe_webhook_events</code> tábla, <code>App\Models\StripeWebhookEvent</code>), így két régióba is érkező esemény egyszer fut le; a sorok 7 nap után törlődnek (<code>model:prune</code>).</li>
<li><strong>S3</strong>: minden régió az elsődleges régió bucketjeit használja (<code>AWS_S3_REGION</code>, booker-infra <code>create_s3_buckets = false</code> + <code>shared_s3_buckets</code>): a fájl-útvonalak a közös MySQL-ben vannak, replikáció nem kell. A nyilvános fájlokat a felhasználó CloudFront edge-ről kapja (profilképek: <code>AWS_AVATARS_URL</code>; jogi dokumentumok és S3-as asset-ek: <code>AWS_PUBLIC_CDN_URL</code>), így a régió távolsága neki nem számít: egy fájl az első kérés után a hozzá közeli edge-en marad. A régiók közti út csak a szerveroldali, ritka műveleteknél (feltöltés, számla-PDF) jelent kb. +100 ms-ot.</li>
<li><strong>E-mail</strong>: <code>AWS_SES_REGION</code> (üresen az <code>AWS_DEFAULT_REGION</code>), a másodlagos régió az elsődleges SES-identitásán küld (booker-infra <code>ses_region</code>, <code>create_ses_identity = false</code>).</li>
<li><strong>Infra névütközés</strong>: a booker-infra <code>name_suffix</code>, <code>app_region</code>/<code>primary_app_region</code> és <code>manage_dns_records</code> változói (6.1).</li>
</ul>

<h3>5.2 Ismert hiányok (a második adatközpont előtt megoldandók)</h3>
<ol>
<li><strong>Harmadik adatközpont</strong>: a régiók közti kapcsolatok (<code>config/database.php</code> <code>region_eu</code>/<code>region_us</code> és <code>region_*_cache</code> Redis, <code>config/dynamodb.php</code> <code>region_eu</code>/<code>region_us</code>, <code>config/region-guard.php</code> térképei) két régióra vannak megírva. Egy új kód (pl. <code>AU</code>) új kapcsolatokat és env-eket (<code>REDIS_AU_*</code>, <code>DYNAMODB_AU_*</code>) kér, és minden régiónak az összes többit ismernie kell (a <code>JWT_BLACKLIST_REPLICATE_TO</code> és a <code>CACHE_INVALIDATION_REPLICATE_TO</code> listán is).</li>
<li><strong>Írás a másodlagos régióból</strong>: az Aurora write forwarding csak a kapcsolaton beállított olvasási konzisztencia-szinttel (<code>aurora_replica_read_consistency</code>) továbbítja az írásokat; a <code>mysql</code> kapcsolat beállítását ehhez igazítani kell (az aktuális AWS-dokumentáció szerint ellenőrizendő). Az írás kb. +100 ms.</li>
<li><strong>DynamoDB Global Tables</strong>: a <code>dynamodb:create-tables</code> nem hoz létre replikát. A <a href="{{ route('admin.docs.databases') }}#s7">{{ __('admin-docs.pages.databases.title', [], 'hu') }} 7.</a> pont szerinti táblákhoz replika kell (parancs vagy kézi lépés), a többi tábla régiónként külön jön létre az új régióban.</li>
<li><strong>Helyadatok</strong>: régióváltáskor a régi régió Postgres-ében marad a koordináta, takarítani kell (<a href="{{ route('admin.docs.databases') }}#s7">{{ __('admin-docs.pages.databases.title', [], 'hu') }} 7.</a>). A Felfedezés csak a kiszolgáló régió felhasználóit látja.</li>
<li><strong>Admin nézetek</strong>: a régiónkénti adatok (audit napló, külső API napló, kérésnaplók, AWS monitorozás) csak a kiszolgáló régióból látszanak. Döntés, hogy ez elfogadható-e.</li>
</ol>

<h2>6. Új adatközpont: infra</h2>

<h3>6.1 Új stack</h3>
<ul>
<li><input disabled type="checkbox"> Ugyanaz a <code>booker-infra</code> repó, külön tfvars-szal és külön state-kulccsal (<code>versions.tf</code> backend <code>key</code>), saját <code>aws_region</code>-nel és <strong>nem átfedő</strong> <code>vpc_cidr</code>-rel (a production ma <code>10.42.0.0/16</code>, a development <code>10.43.0.0/16</code>): a VPC-k összekötéséhez kell.</li>
<li><input disabled type="checkbox"> <strong>Névütközés</strong>: az erőforrásnevek a <code>${project_name}-${environment}</code> mintát követik. Az IAM role-ok neve fiókszinten, az S3 bucketeké globálisan egyedi, így egy második <code>environment = "production"</code> stack ütközik. Az <code>environment</code> egyben az <code>APP_ENV</code> is, ezért a második stack <code>name_suffix</code>-et kap (pl. <code>"us"</code>; a deploy.sh-ban <code>NAME_SUFFIX</code>). A Route53 rekordokat a másodlagos stack ne írja felül: <code>manage_dns_records = false</code>.</li>
<li><input disabled type="checkbox"> GitHub OIDC provider: fiókonként egy, ezért <code>create_github_oidc_provider = false</code> és <code>github_oidc_provider_arn</code>.</li>
<li><input disabled type="checkbox"> ECR: régiós; a CI-nak mindkét régióba fel kell töltenie az image-et (vagy ECR-replikáció).</li>
<li><input disabled type="checkbox"> A két VPC összekötése (VPC peering vagy Transit Gateway), a security groupok a másik régió alhálózataira (Redis), lásd <code class="doc-ref" title="booker-infra/AWS.md">booker-infra AWS.md</code> 4. pont.</li>
<li><input disabled type="checkbox"> Méretprofil: a második stack is a starterrel indulhat (<a href="{{ route('admin.docs.aws') }}#aws-tiers">Méretprofilok</a>).</li>
</ul>

<h3>6.2 Adatbázisok és tárolók</h3>
<ul>
<li><input disabled type="checkbox"> <strong>Aurora MySQL</strong>: egy közös adatbázis marad (<a href="{{ route('admin.docs.databases') }}#s7-1">{{ __('admin-docs.pages.databases.title', [], 'hu') }} 7.1</a>). Az elsődleges clustert Aurora Global Database-zé kell alakítani, az új régióban másodlagos cluster jön létre. Ma az <code>aurora.tf</code> régiónként független clustert építene, ezért ez infra-kódváltozás; először egy próba-stacken, <code>scripts/plan-guard.sh</code>-val.</li>
<li><input disabled type="checkbox"> <strong>Aurora PostgreSQL</strong> (helyadatok): saját cluster az új régióban (ez a mai felépítés), majd <code>php artisan locations:create-table</code>.</li>
<li><input disabled type="checkbox"> <strong>Redis</strong>: saját ElastiCache, a másik régióból is elérhetően (hálózat, security group, TLS, jelszó).</li>
<li><input disabled type="checkbox"> <strong>DynamoDB</strong>: a régiós táblák az új régióban a bootstrap identitással (<code>DYNAMODB_CONNECTION=aws php artisan dynamodb:create-tables</code>, majd <code>dynamodb:protect-tables</code>), a globális táblákhoz replika (5.2/3). A <code>messages</code> tábla régiók közti eléréséhez a stackek <code>messages_peer_access</code> IAM userének kulcsát a másik stack titkába kell tenni (<code>DYNAMODB_EU_KEY</code>/<code>DYNAMODB_US_KEY</code> és <code>_SECRET</code>), és ki kell tölteni a <code>dynamodb_eu_region</code>/<code>dynamodb_us_region</code> tfvars-t. Ez kézi, egyszeri lépés.</li>
<li><input disabled type="checkbox"> <strong>SQS</strong>: saját sorok az új régióban, a <code>cross-region-messages</code> sorral együtt; a queue-worker ezt is figyelje.</li>
<li><input disabled type="checkbox"> <strong>S3 és CDN</strong>: az új stack nem hoz létre bucketet és CloudFrontot (<code>create_s3_buckets = false</code>, <code>shared_s3_buckets</code> az elsődleges bucketjei, <code>s3_region</code>, <code>shared_avatars_cdn_url</code> és <code>shared_public_cdn_url</code> az elsődleges stack <code>avatars_cdn_url</code>/<code>public_cdn_url</code> outputja), lásd 5.1.</li>
</ul>

<h3>6.3 Forgalomirányítás</h3>
<ul>
<li><input disabled type="checkbox"> Egy domain, földrajzi irányítással a régiók ALB-jeire: Route53 geolocation/latency rekordok vagy Cloudflare Load Balancing (fizetős kiegészítő) földrajzi irányítással. A Cloudflare mindkét origin előtt marad (ország-fejléc), és <strong>mindkét</strong> ALB csak a Cloudflare IP-iről fogad forgalmat.</li>
<li><input disabled type="checkbox"> ACM-tanúsítvány az új régióban; a booker-node a régió saját ALB-jén, ugyanazon az originen (<code>/ws</code>).</li>
<li><input disabled type="checkbox"> A Stripe webhook elég az elsődleges régióba (külön hostnév vagy útvonal-szabály); ha mégis mindkettőbe érkezik, a közös MySQL-es dedupe (5.1) egyszer dolgozza fel.</li>
<li><input disabled type="checkbox"> Az irányítás legyen stabil: régióváltáskor a session elvész, és a user a hűtési időre ki van zárva az új régióból (<a href="{{ route('admin.docs.deploy-production') }}#s10">{{ __('admin-docs.pages.deploy-production.title', [], 'hu') }} 10</a>).</li>
</ul>

<h3>6.4 Titkok és környezeti változók</h3>
<ul>
<li><input disabled type="checkbox"> Saját Secrets Manager titok az új régióban (a titkok régiósak).</li>
<li><input disabled type="checkbox"> <strong>Azonosnak kell lennie</strong> minden régióban: <code>APP_KEY</code> (a közös MySQL titkosított oszlopai, pl. telefonszám, MFA-titok, social refresh token ezzel vannak titkosítva) és <code>JWT_SECRET</code> (az API tokenek minden régióban érvényesek). A Stripe-kulcsok ugyanahhoz a fiókhoz tartoznak; a webhook-titok csak az elsődleges régióban kell.</li>
<li><input disabled type="checkbox"> <strong>Régiónként eltér</strong>: <code>APP_REGION</code> és <code>APP_PRIMARY_REGION</code> (booker-infra <code>app_region</code>/<code>primary_app_region</code>), a saját adatbázis-, Redis- és helyadat-végpontok (a deploy.sh oldja fel), a másik régió(k) elérése (<code>REDIS_EU_*</code>/<code>REDIS_US_*</code>, opcionálisan <code>REDIS_*_CACHE_HOST</code>, <code>DYNAMODB_EU_*</code>/<code>DYNAMODB_US_*</code>), <code>JWT_BLACKLIST_REPLICATE_TO</code>, <code>CACHE_INVALIDATION_REPLICATE_TO</code>, <code>AWS_S3_REGION</code>, <code>AWS_SES_REGION</code>.</li>
<li><input disabled type="checkbox"> SES: identitás, DKIM és production access az új régióban (napokig tarthat), ha nem az elsődleges SES-identitás készül használatra (<code>ses_region</code>, <code>create_ses_identity = false</code>, 5.1).</li>
<li><input disabled type="checkbox"> SMS: az <code>AWS_SNS_REGION</code> maradhat a meglévő; az USA-ba küldött SMS-hez regisztrált feladószám kell (toll-free vagy 10DLC), lásd <a href="{{ route('admin.docs.aws-sms-setup') }}">{{ __('admin-docs.pages.aws-sms-setup.title', [], 'hu') }}</a>.</li>
<li><input disabled type="checkbox"> CloudWatch-riasztások és a riasztási e-mail feliratkozások megerősítése az új régióban.</li>
</ul>

<h3>6.5 CI/CD és deploy</h3>
<ul>
<li><input disabled type="checkbox"> A <code>deploy-production.yml</code> ma egy <code>AWS_REGION</code>-t és egy <code>ECS_CLUSTER</code>-t ismer: régiónkénti futás kell (mátrix), a base-saas és a booker-node repóban is.</li>
<li><input disabled type="checkbox"> <code>deploy.sh</code>: migráció csak az elsődleges régióban (<code>RUN_MIGRATIONS=false</code> a másodlagosnál), a másodlagos utána deployol; a másodlagos régió adatbázis-végpontja a Global Database másodlagos clustere.</li>
<li><input disabled type="checkbox"> A development stack (<code>booker-infra-dev</code>) egy régiós; a multi-region felállást egy ideiglenes próba-stacken érdemes végigpróbálni.</li>
</ul>

<h2>7. Üzemeltetés</h2>
<ul>
<li><strong>Kiesési forgatókönyv</strong>: az író régió kiesésekor az Aurora Global Database kezelt failovere kb. 1 perc, legfeljebb kb. 1 mp adatvesztéssel (<a href="{{ route('admin.docs.databases') }}#s7-1">{{ __('admin-docs.pages.databases.title', [], 'hu') }} 7.1</a>); addig a másodlagos régióban az írások hibára futnak. A másodlagos régió kiesésekor a <code>cross-region-messages</code> sor feltorlódik, és a helyreálláskor feldolgozódik. Mindkettőt próba-stacken érdemes kipróbálni.</li>
<li><strong>Mentés</strong>: az Aurora mentése a globális clusteren, a DynamoDB Point-in-Time Recovery replikánként, a Postgres régiónként.</li>
<li><strong>Megfigyelés</strong>: riasztások és költség régiónként; a hibabejelentő közös (MySQL).</li>
<li><strong>Csapat</strong>: ügyfélszolgálat, moderáció és ügyelet a régió időzónájához igazítva.</li>
</ul>

<h2>8. Sorrend</h2>

<h3>8.1 A változat (új jogi régió, meglévő adatközpont)</h3>
<ol>
<li><input disabled type="checkbox"> Üzleti döntés, egyeztetés a jogásszal és a könyvelővel (1-3. pont).</li>
<li><input disabled type="checkbox"> Szövegek: a régió ÁSZF-je, a módosított adatkezelési tájékoztató, a marketing-nyilatkozat és az impresszum a régió nyelvén.</li>
<li><input disabled type="checkbox"> Kód (4. pont és az országonkénti konfiguráció), tesztek, deploy.</li>
<li><input disabled type="checkbox"> Stripe: pénznem, fizetési módok, adóregisztrációk a Stripe Taxben.</li>
<li><input disabled type="checkbox"> Admin: régió és országok, a régió ÁSZF-jének publikálása, az adatkezelési tájékoztató új verziója (minden felhasználót érint).</li>
<li><input disabled type="checkbox"> Cloudflare: <code>X-Region-Code</code> (ha államonként ellenőrzünk), a WAF megnyitása.</li>
<li><input disabled type="checkbox"> Tesztelés (9. pont), szűk körű indulás, majd marketing.</li>
</ol>

<h3>8.2 B változat (új adatközpont is)</h3>
<ol>
<li><input disabled type="checkbox"> Az 5.2 hiányainak megoldása, próba-stacken kipróbálva.</li>
<li><input disabled type="checkbox"> A jogi alap az adattovábbításhoz (2.2), a tájékoztató módosítása <strong>a replikáció előtt</strong>.</li>
<li><input disabled type="checkbox"> Elsődleges régió: <code>app_region</code>/<code>primary_app_region</code> beállítása, az Aurora átalakítása Global Database-zé (plan, plan-guard, apply).</li>
<li><input disabled type="checkbox"> Az új stack: apply, VPC-összekötés, DynamoDB-táblák és replikák, titkok, SES.</li>
<li><input disabled type="checkbox"> CI régiónként, első deploy a másodlagos régióba (migráció nélkül), a régiók közti kulcsok és végpontok cseréje, deploy mindkét régióba.</li>
<li><input disabled type="checkbox"> Földrajzi irányítás bekapcsolása, először csak az új régió országaira; megfigyelés.</li>
<li><input disabled type="checkbox"> Ezután a 8.1 lépései.</li>
</ol>

<h2>9. Tesztelés</h2>
<ul>
<li>Az országonkénti tesztek (<a href="{{ route('admin.docs.expansion-country') }}#s7">{{ __('admin-docs.pages.expansion-country.title', [], 'hu') }} 7</a>) a régió országaira, plusz: a régió ÁSZF-je, a visszatérítési és elállási viselkedés, a korhatár államonként (<code>X-Region-Code</code>).</li>
<li>B változatban: chat egy EU-s és egy új régiós user között (badge, push, mindkét régióban a másolat), régióváltás VPN-nel (hűtési idő), a Stripe webhook egyszer dolgozódik fel, az ütemezett összesítők egyszer mennek ki, egy felfüggesztés azonnal hat a másik régióban, a migrációs deploy-sorrend, failover-próba a próba-stacken.</li>
</ul>

<h2>Vigyázat</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>B változatban az EU-s felhasználók adatai is az új adatközpontba kerülnek: a jogalap és a tájékoztató módosítása a replikáció bekapcsolása előtt kell.</li>
<li>Az adatkezelési tájékoztató globális: egy új verziója minden felhasználót megállít a checkpointon.</li>
<li>A régió kódját jól válaszd meg: 2 karakter, és ha saját adatközpontja lesz, egyezzen az <code>APP_REGION</code>-nel.</li>
<li>Ne kapcsold be a földrajzi irányítást, amíg az 5.2 hiányai nyitottak, és amíg az <code>APP_REGION</code>/<code>APP_PRIMARY_REGION</code>, a <code>CACHE_INVALIDATION_REPLICATE_TO</code> és a <code>RUN_MIGRATIONS=false</code> (másodlagos) nincs beállítva: enélkül az ütemezett feladatok duplán futnak, a felfüggesztés a másik régióban érvénytelen marad, és a másodlagos deploy elbukik a migráción.</li>
<li>Az Aurora Global Database-zé alakítás az éles adatbázist érinti: előbb próba-stacken, plan-guarddal, mentés után.</li>
<li>Ugyanazzal az <code>environment</code> értékkel a második stack az IAM- és S3-nevekben ütközik: állíts be <code>name_suffix</code>-et (6.1).</li>
</ul>
</div>
