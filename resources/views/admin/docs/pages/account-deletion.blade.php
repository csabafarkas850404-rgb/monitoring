<p>Ez az oldal azt írja le, mi történik, amikor egy felhasználó (vagy egy admin) <strong>törli a fiókot</strong>:
mi lesz az előfizetéssel és a visszatérítéssel, mit őrzünk meg, és hogyan védekezünk a visszaélések ellen
(tiltott felhasználó visszatérése, valamint a "használ, töröl, újraregisztrál, újra elál" ciklus) e-mail-, bankkártya- és telefonszám-jelekkel.
A visszatérítések általános logikája: <a href="{{ route('admin.docs.refund-policy') }}">{{ __('admin-docs.pages.refund-policy.title', [], 'hu') }}</a>.
A nyitott jogi/üzleti teendők: <a href="{{ route('admin.docs.todo') }}#fioktorles-es-visszaeles-elleni-vedelem-2026-10-12">Nyitott teendők</a>.</p>
<blockquote class="doc-note">
<p><strong>Üzleti szabályok (2026-10-12):</strong></p>
<ul>
<li>A fiók törlése az előfizetést <strong>azonnal</strong> megszünteti, a kifizetett, de fel nem használt időszakra <strong>nincs visszatérítés</strong>.
Kivétel a törvényi 14 napos elállási jog (EU): ezt a usernek a törlés <strong>előtt</strong> kell megtennie az Előfizetés oldal <em>Elállok</em> gombjával (lásd 4.5b); ilyenkor a <strong>visszajáró összeg azonnal, admin nélkül visszajár</strong> (a fel nem használt időszak arányos része, vagy ha nincs rögzített azonnali teljesítés kérés, a teljes összeg; kivéve az ismételt vásárlót, akinél az admin dönt). A törlés után az anonimizált fiókot már nem tudjuk azonosítani.</li>
<li>A <strong>tiltott</strong> felhasználó e-mail-címével nem lehet újra regisztrálni; a tiltott fiók bankkártyájával vagy igazolt telefonszámával érkező új fiók
<strong>automatikusan korlátozott állapotba kerül</strong>, és egy admin dönt róla (nem automatikus tiltás).</li>
<li>A <strong>vásárlással rendelkező, törölt</strong> fiók e-mail-címével vagy bankkártyájával újraregisztrált fiók 12 hónapig <strong>nem kérhet önkiszolgáló visszatérítést</strong>
(az újraregisztrációt magát nem tiltjuk).</li>
</ul>
</blockquote>

<h2>1. A törlés folyamata</h2>
<ol>
<li>A user a <em>Fiók</em> oldalon a <em>Fiók törlése</em> gombra kattint, ami megnyit egy megerősítő ablakot
(<code class="doc-ref" title="resources/views/account/edit.blade.php">account/edit.blade.php</code>). Az ablak
felsorolja a következményeket: mi törlődik/anonimizálódik, mit kell megőriznünk jogszabály miatt, és hogy
az e-mail-címe (és vásárlás esetén a kártyája) hash-ét megőrizzük visszaélés ellen.</li>
<li>Aktív előfizetésnél sárga doboz mondja ki, hogy az előfizetés azonnal megszűnik, nincs visszatérítés. Ha az
előfizetés megvásárlása óta még nem telt el 14 nap, a doboz az elállási jogra és az ügyfélszolgálati linkre is
figyelmeztet. Alternatívaként az adatexport kérése (vagy, ha van kész és le nem járt export, a letöltése) és a "csak lemondom az előfizetést" (a fizetett időszak végéig használható) link is ott van.</li>
<li>A <strong>kötelező jelölőnégyzetet</strong> (<code>acknowledge_deletion</code>) a szerver is ellenőrzi
(<code class="doc-ref" title="app/Http/Controllers/AccountController.php">AccountController::destroy()</code>); hiányában a törlés nem fut le,
és az ablak hibaüzenettel újranyílik (<code>data-auto-open-modal</code>). Az útvonal szándékosan nincs <code>password.confirm</code> (jelszó-/kódmegerősítés) mögött: a véletlen törlés ellen a kötelező jelölőnégyzet véd (tulajdonosi döntés, 2026-11-04). A mobil API <code>DELETE /api/v1/account</code> végpontja ugyanezt a szolgáltatást hívja, de ott friss megerősítés (<code>api.confirmed</code>: jelszó vagy e-mailes kód) is kell, és a refresh tokenek, a push-tokenek és az aktuális access token kezelése is a válasz előtt megtörténik - lásd az <a href="{{ route('admin.docs.api') }}">{{ __('admin-docs.pages.api.title', [], 'hu') }}</a> 5/d pontját.</li>
<li>A tényleges törlés (<code class="doc-ref" title="app/Services/AccountDeletionService.php">AccountDeletionService::deleteAccount()</code>) sorrendben. Az előfizetések lemondása után az összes MySQL-írás (jelek megőrzése, a sorok törlése, a profil és a user anonimizálása) <strong>egy tranzakcióban</strong> fut: ha bármelyik lépés elhasal, minden visszagördül, és nem marad félig törölt, de még belépni tudó fiók. A többi tár (a profilkép az S3-on, a DynamoDB-adatok és az audit-kitakarás jobjai) és a cache-ürítés csak a sikeres commit után következik:
<ol type="a">
<li><strong>az Apple refresh token(ek) visszavonása</strong> (<code>AppleAuthService::revokeAllFor()</code>; csak a mobilappban Apple-lel belépett usernél van tárolt token): az App Store 5.1.1(v) előírja. Az előfizetések lemondása ELŐTT fut, és ha az Apple nem érhető el vagy elutasítja, a törlés <strong>megszakad</strong> (a fiók érintetlen marad). Az Apple által már érvénytelennek jelölt token (<code>invalid_grant</code>) nem hiba.</li>
<li><strong>minden, a Stripe-ban még élő előfizetés azonnali lemondása</strong> időarányos jóváírás nélkül - nem csak az érvényeseké: a sikertelen megújítás utáni (<code>past_due</code>), a behajthatatlan
(<code>unpaid</code>) és a hiányos (<code>incomplete</code>) előfizetés nyitott számláját a Stripe tovább próbálta beszedni, korábban a
törölt fiók kártyáját is terhelte. A lemondás a Stripe-ban leállítja a nyitott számlák automatikus beszedését. Végül
a Stripe-ban is lekérdezi a vevő élő előfizetéseit (<code>subscriptions-&gt;all(['customer' =&gt; ...])</code>), így egy el nem jutott
webhook miatt a helyi táblából hiányzó előfizetés is megszűnik. Ha bármelyik Stripe-hívás elhasal, a törlés
<strong>megszakad</strong>, hogy ne maradjon élő, fizető előfizetés törölt fiók mellett. A törlés előtt kifizetett, de csak utána
feldolgozott fizetésről a webhook és a számla-job a törölt fiókot is megtalálja, és kiállítja a számlát (a
számlázási adatok megmaradnak);</li>
<li><strong>a jelek megőrzése</strong> (lásd 2. pont) - még az anonimizálás előtt, mert utána az e-mail már nem a valódi;</li>
<li>a social fiókok, az API refresh tokenek, a régió-előzmény, a tiltások (a saját és a rá vonatkozók), a támogatási jegyek (a válaszaikkal együtt, a vendégként ugyanezzel az e-mail-címmel beadottak is), a hibaoldali "értesítsetek a javításról" feliratkozások (<code>error_subscriptions</code>: a fiókhoz kötöttek, és megerősített címnél az ugyanezzel a címmel beadottak - e-mail-címet tárolnak, és lezáráskor levél menne rájuk), az adatexport sora és fájlja (<code>account_exports</code>, S3 <code>account-exports/</code>), a profilkép és a profil személyes adatai (születési dátum, avatar) törlése;
<li>a <strong>monitoring-adatok</strong> (<code>App\Services\MonitoringAccountData::erase()</code>): a monitorok (a soft-delete-eltek is, végleg; a mérések, incidensek, auditok, napi összesítések és a csatorna-/státuszoldal-kapcsolatok az adatbázis cascade-jével), az ügyfélcsoportok, a riasztási csatornák (titkosított címekkel és webhook-titkokkal), a státuszoldalak, a riport-megosztó linkek, a meghívó-kód és a regisztrációs forrás-mérés. A <code>users</code> sor anonimizálása nem törli fizikailag a sort, ezért az adatbázis <code>cascadeOnDelete</code> kulcsai nem futnak: ezt a lépést kifejezetten el kell végezni, különben a törölt fiók monitorjai tovább futnának és riasztanának. A meghívások (<code>referrals</code>) sora a számviteli elszámolás miatt megmarad, de a meghívott IP-/eszköz-hash-e törlődik;</li>
<li>az értesítések és a push-tokenek (DynamoDB, <code>DeleteUserDynamoDataJob</code>) és a régi audit-bejegyzések személyes adatainak háttérben történő törlése/kitakarása;</li>
<li>a user sor anonimizálása és soft-delete: a név helyőrző szöveg, az e-mail <code>deleted-{id}@deleted.local</code>, és nullázódik a függő e-mail-csere címe (<code>pending_email</code>), a jelszó, a "remember me" token, a TOTP-titok és megerősítése (<code>mfa_totp_secret</code>, <code>mfa_totp_confirmed_at</code>), a telefonszám, a hash-e és az igazolás ideje, valamint a régió- és országkódok. Megmarad: a <code>stripe_id</code> (a törlés utáni visszatérítés/vita webhookjai ezzel találják meg a fiókot), a jogi elfogadások (<code>accepted_compliance</code>, a hozzájárulás bizonyítéka) és a felfüggesztés adatai. A számlák és a fizetési napló számviteli megőrzés miatt megmaradnak; a jogi elfogadási napló jogi bizonyítékként. A bejelentések (<code>user_reports</code>) és a fellebbezések <strong>váza</strong> (ok, státusz, időpontok) visszaélés-megelőzési célból megmarad, de a személyes tartalmuk kitakarva (<code>AccountDeletionService::anonymizeModerationRecords()</code>): bejelentőként a leírás és a pillanatkép általa írt üzenetei (a másik fél üzenetei bizonyítékként maradnak), bejelentettként a leírás, a pillanatkép, az AI-összefoglaló és a döntési megjegyzés, fellebbezőként az üzenet és az admin válasza. A fiók elleni <strong>még függő</strong> bejelentések admin nélkül, "Elutasítva" státusszal (megjegyzés nélkül) lezárulnak (nincs kit felfüggeszteni; a bejelentő nem kap értesítést), a fiók függő fellebbezése pedig elutasítottként - különben örökre a moderációs sorban és a vezérlőpult teendői között maradnának.</li>
<li>végül a user minden cache-elt adatának ürítése (<code>UserCacheClearingService</code>).</li>
</ol>
<p><strong>párhuzamosság és részleges hiba:</strong> a törlés fiókonként zárat vesz (<code>account_deletion:{id}</code> cache-zár), így egy dupla elküldés vagy egy egyidejű admin-törlés nem fut le kétszer (a második „a törlés már folyamatban van” üzenetet kap); egy már törölt fiókon a hívás nem csinál semmit. A commit utáni lépések (avatar- és exportfájl, a DynamoDB- és az audit-job indítása, cache-ürítés) külön-külön védettek: egy hiba csak jelentésre kerül, a többi lefut, és a felhasználó sikeres törlést lát (kijelentkeztetve). A visszamaradt adatot a „Törölt fiók ellenőrzése” oldal mutatja. A web- és az admin-törlés nem teszi blacklistre a kiadott mobil access tokeneket (az csak a token azonosítóját ismeri), de nem is kell: az <code>api.gates</code> middleware minden kérésnél betölti a usert, a soft-delete-elt sor nem található, így 401 jön. Csak a gate nélküli, claim-alapú útvonalakon él a token a lejáratáig (alapból 5 percig).</p></li>
</li>
</ol>
<p>Az admin által indított törlés (<a href="{{ route('admin.docs.admin-users') }}">{{ __('admin-docs.pages.admin-users.title', [], 'hu') }}</a>)
ugyanezt a szolgáltatást használja, tehát ugyanezek a szabályok érvényesek. Ugyanígy a napi <code>users:delete-unverified</code>
parancs is, ami a 3 napnál régebben regisztrált, soha nem aktivált, nem admin fiókokat törli (lásd
<a href="{{ route('admin.docs.auth') }}">{{ __('admin-docs.pages.auth.title', [], 'hu') }}</a> 2. pont). Ezek a napi
statisztikában fióktörlésként számítanak.</p>

<h3>1.1 Ellenőrzés: mi maradt meg egy törlés után?</h3>
<p>Egy törölt (a user vagy az admin által törölt) fiók után megmaradt adatokat az admin <strong>Felhasználók</strong> oldal <em>Törölt fiók ellenőrzése</em> linkje alatti oldal
(<code>admin.users.deleted-data</code>, <code>AdminUserController::deletedData()</code>, <code>AccountResidualDataService</code>) listázza tárhelyenként: mennyi és milyen formában maradt, és mi az, aminek már nem lenne szabad bent lennie.
Azonosító (ID) vagy az anonimizált <code>deleted-ID@deleted.local</code> cím alapján keres, jogosultság: a Felhasználók oldaléval azonos (<code>admin.permission:users</code>).
A megmaradó rekordok személyes mezői kitakarva jelennek meg (pl. a számlázási név első és utolsó betűje), nyers érték nem kerül a kimenetre. A szövegek az admin nyelvén jelennek meg (<code>admin.deleted_data.*</code>).</p>
<ul>
<li><strong>Törlődnie kell</strong> (OK, ha 0): közösségi fiókok, refresh tokenek, régió-előzmény, tiltások, támogatási jegyek, hibaértesítő feliratkozások, a fiókhoz kötött visszaélés-jelek, a monitoring-táblák sorai (<code>monitors</code>, <code>monitor_checks</code>, <code>maintenance_windows</code>, <code>monitor_groups</code>, <code>alert_channels</code>, <code>status_pages</code>, <code>report_shares</code>, <code>referral_codes</code>, <code>signup_attributions</code>: egy összesített sor), az adatexport sora (MySQL <code>account_exports</code>; a fájl az S3-on - a sor hiányából nem látszik, de a törlés commit utáni lépése törli), az értesítések és a push-tokenek (DynamoDB).</li>
<li><strong>Anonimizálva marad</strong>: a <code>users</code> sor (e-mail <code>deleted-{id}@deleted.local</code>, a személyes mezők üresek; a <code>stripe_id</code> megmarad), a profil-sor, a bejelentések és a fellebbezések (a váz megmarad, a személyes tartalmuk üres). Ha valamelyikben szöveg maradt, a sor <em>HIBA</em>.</li>
<li><strong>Szándékosan megmarad</strong>: számlázási fiók, számlák, visszatérítések, elállási nyilatkozatok, előfizetések, a jogi elfogadási napló és a DynamoDB fizetési napló (darabszámmal, a személyes értékek kitakarva).</li>
<li>Ha valami bent maradt, aminek törlődnie kellett volna, a sor <em>HIBA</em> jelzést kap, és az oldal tetején piros összegzés látszik.</li>
<li>A DynamoDB-s törlés háttérjobban fut, ezért közvetlenül a törlés után még látszhat: frissítsd az oldalt pár másodperc múlva.</li>
<li>Nem vizsgálja: az audit-naplót (a <code>RedactUserAuditTrailJob</code> kitakarja), a visszaélés-jelek hash-eit (az <code>APP_KEY</code> nélkül nem keresők vissza) és a Stripe-nél tárolt adatot (a Stripe-fiók a Dashboardon törölhető).</li>
</ul>

<h3>1.2 Adatexport (GDPR 15., 20. cikk): kérés, háttérjob, letöltés</h3>
<p>A <em>Fiók</em> oldal <em>Adataim letöltése</em> kártyája már nem szinkron JSON-letöltés (az egész export egy webkérésben épült fel a memóriában, a 60 mp-es webkorlát alatt, a nagy fiókoknál időtúllépéssel vagy memóriahibával): a gomb csak <strong>kéri</strong> az exportot, a fájlt a háttérben a <code>GenerateAccountExportJob</code> (<code>default</code> queue) készíti el.</p>
<ul>
<li><strong>Állapot:</strong> userenként egy sor az <code>account_exports</code> táblában (<code>AccountExportStatus</code>: <code>pending</code>, <code>processing</code>, <code>ready</code>, <code>failed</code>). Új kérés akkor indulhat, ha nincs függő vagy futó export; egy 60 percnél (<code>ACCOUNT_EXPORT_STALE_AFTER_MINUTES</code>) régebbi, elakadt (elveszett job) sor nem zárja ki a usert. A kérés a sort újrahasznosítja, és a régi fájlt az új megírása UTÁN törli. A kérés útja: <code>AccountExportRequestService::request()</code> (webes <code>POST /account/export</code>, <code>account.export</code>; API: <code>POST /api/v1/account/export</code>), a <code>throttle.light:3,60,account-export</code> változatlan.</li>
<li><strong>Memóriahatár:</strong> az <code>AccountExportService::writeTo()</code> a JSON-t folyamatosan írja egy helyi ideiglenes fájlba; a szakaszok (profil, monitorok, csoportok, riasztási csatornák, státuszoldalak, megosztások, számlák, fizetések, audit-események) kis tömbök. A kész fájl <code>writeStream</code>-mel kerül az <code>s3_exports</code> diszkre (<code>account-exports/{user_id}/{uuid}.json</code>, privát). A kimenet szerkezete (kulcsok, értékek) a korábbi szinkron exportéval azonos; az érvénytelen UTF-8 bájtokat a kódolás helyettesíti, így egy hibás régi bejegyzés nem buktatja az egész exportot.</li>
<li><strong>Régió:</strong> a fájl a kérést kiszolgáló (a user otthoni) régió diszkjén él, régiók közötti másolat nincs; a sor <code>region_code</code> mezője az <code>APP_REGION</code>. Másodlagos régióban a bucket a primary régió general bucketje (<code>create_s3_buckets = false</code>), a fájlok prefixe ott is <code>account-exports/</code>.</li>
<li><strong>Siker:</strong> a sor <code>ready</code>, kitöltve a <code>path</code>, <code>size_bytes</code>, <code>completed_at</code> és az <code>expires_at</code> (<code>ACCOUNT_EXPORT_RETENTION_DAYS</code>, alapból 7 nap); a user e-mailt kap (<code>AccountExportReadyNotification</code>, <code>mail</code> queue, a user nyelvén, a lejárat dátumával), a levél linkje a belépést kérő <code>account.export.download</code> útvonalra mutat. <strong>Hiba:</strong> 3 próbálkozás után a <code>failed()</code> a sort <code>failed</code>-re állítja, és nem hagy részleges fájlt; a Fiók oldal újrapróbáló gombot mutat.</li>
<li><strong>Letöltés:</strong> <code>GET /account/export/download</code> (API: <code>GET /api/v1/account/export/download</code>) csak a saját, kész és le nem járt fájlt streameli; egyébként 404. A GDPR-jogok útvonalai (<code>RIGHTS_ROUTES</code>: <code>account.export</code>, <code>account.export.download</code>) a jogi elfogadás kapuját átengedik, ugyanúgy, mint a korábbi útvonal; a profil- és az e-mail-kapu a <code>account.*</code> mintán át nem zárja őket.</li>
<li><strong>Audit:</strong> a job nem auditál (nincs kérés-kontextusa), ezért a <code>account_export_requested</code> a kérés, a <code>account_exported</code> a letöltés pillanatában, a kérő/letöltő IP-jével kerül a naplóba.</li>
<li><strong>Takarítás:</strong> a napi <code>account-exports:prune</code> (<code>onOneServer</code>, minden régióban fut) törli a lejárt fájlokat és sorokat, valamint a megőrzési idő óta <code>failed</code> sorokat, de csak a saját <code>region_code</code>-jú sorokat (a primary régió a régió nélküli, régi sorokat is). A booker-infra S3 lifecycle szabálya (<code>account-exports/</code> prefix, <code>account_export_retention_days</code> + 7 nap) csak védőháló. A fióktörlés a sort és a fájlt is törli; egy közben futó job a sor hiányát látva maga törli a már feltöltött fájlt.</li>
</ul>

<h2>2. Visszaélés elleni jelek (hash-ként)</h2>
<p>Nyers érték (e-mail, kártyaszám, telefonszám) <strong>nem marad meg</strong>. Az
<code class="doc-ref" title="app/Services/AbuseBlocklistService.php">AbuseBlocklistService</code> minden jelet a fajtájával előtagolva
HMAC-SHA256-tal (kulcs: <code>APP_KEY</code>) hash-el. Két tábla van (migráció: <code>create_abuse_blocklist_entries_table</code>):</p>
<ul>
<li><code>abuse_blocklist_entries</code> (<code>kind</code>, <code>value_hash</code>, <code>reason</code>, <code>expires_at</code>) - a tiltott és a vásárlással rendelkező törölt fiókok jelei.
Modell: <code>AbuseBlocklistEntry</code>, a lejárt sorokat a napi <code>model:prune</code> törli.</li>
<li><code>user_abuse_signals</code> (<code>user_id</code>, <code>kind</code>, <code>value_hash</code>, <code>first_seen_at</code>, <code>last_seen_at</code>, <code>cleared_at</code>) - melyik <em>élő</em> fiókhoz melyik
kártya/telefonszám tartozik. Ebből tudjuk felfüggesztéskor/törléskor, mit kell a blocklistre másolni. A törléskor a fiók sorai törlődnek. Modell: <code>UserAbuseSignal</code>.</li>
</ul>

<h3>2.1 A három jel</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Jel (<code>kind</code>)</th>
<th>Honnan jön</th>
<th>Normalizálás</th>
<th>Hol védekezik</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>email</code></td>
<td>A <code>users.email</code> (nem kerül a <code>user_abuse_signals</code> táblába)</td>
<td>kisbetű, <code>+címke</code> levágva, Gmailnél a pontok nélkül</td>
<td>Tiltottnál: a jelszavas, a social és az SMS regisztráció, valamint az e-mail-csere elutasítja (<code>EmailNotBlocklisted</code> szabály, általános üzenettel). Vásárlásos törölt fióknál: ismételt önkiszolgáló visszatérítés tiltása</td>
</tr>
<tr>
<td><code>card</code></td>
<td>A Stripe <code>charge.succeeded</code> webhook <code>payment_method_details.card.fingerprint</code> mezője (<code>StripeWebhookController::handleChargeSucceeded()</code>) - ugyanaz a kártyaszám mindig ugyanazt adja, extra Stripe-hívás nélkül</td>
<td>nincs (a Stripe értéke)</td>
<td>Tiltottnál: tiltott kártyával fizető fiók korlátozott állapotba kerül. Vásárlásos törölt fióknál: ugyanezzel a kártyával fizető új fiók nem kér önkiszolgáló visszatérítést</td>
</tr>
<tr>
<td><code>phone</code></td>
<td>Az SMS-kóddal <strong>igazolt</strong> telefonszám (E.164): SMS-es regisztrációkor és a fiókbeállításokban a szám hozzáadásakor menti az <code>AbuseSignalService::recordAndEnforce()</code> (<code>PhoneLoginController</code>, <code>AccountPhoneController</code>). Felfüggesztéskor a fiók <em>aktuális</em> igazolt száma akkor is bekerül, ha még nem volt jelsora (a <code>users.phone</code> titkosított)</td>
<td>nincs (a szám a bevitel után trimmelt)</td>
<td>Csak tiltottnál: tiltott fiók számát igazoló új fiók korlátozott állapotba kerül. Vásárlásos törölt fióknál <strong>szándékosan nem</strong> mentjük (újraosztott számnál ártatlan user önkiszolgáló visszatérítését tiltanánk)</td>
</tr>
</tbody>
</table></div>
<p>A telefon-jel csak azon a két ponton keletkezik, ahol a felhasználó SMS-kóddal igazol egy számot; aki jelszóval vagy közösségi fiókkal regisztrált és nem adott meg telefonszámot, annak nincs telefon-jele. A kártya-jel minden kártyás fizetésnél megvan.</p>

<h3>2.2 Mikor kerül be, mikor törlődik</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Ok (<code>reason</code>)</th>
<th>Mikor kerül be</th>
<th>Meddig él</th>
<th>Mit jelent</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>banned</code></td>
<td>Felfüggesztéskor (<code>UserSafetyService::suspend()</code> → <code>AbuseSignalService::blockOnSuspension()</code>): a fiók e-mailje, minden kártya-jele és az aktuális igazolt telefonszáma. Felfüggesztett fiók törlésekor is (a törlés a számot kitörli, ezért a hash-t előtte mentjük)</td>
<td>A tiltás feloldásáig. Fellebbezés jóváhagyásakor (<code>unsuspend()</code>) törlődik - kivéve azt a jelet, amit egy <em>másik</em> még felfüggesztett fiók is használ</td>
<td>E-mail: regisztráció tiltva. Kártya/telefonszám: az új fiók korlátozott állapotba kerül, admin dönt (2.3)</td>
</tr>
<tr>
<td><code>deleted_with_purchase</code></td>
<td>Olyan fiók törlésekor, amelynek volt előfizetése vagy kiállított számlája: az e-mail és a kártya jelei</td>
<td><code>config('abuse-blocklist.retention_months')</code> = <strong>12 hónap</strong> (újabb törlés megújítja)</td>
<td>A regisztrációt <strong>nem</strong> tiltja. Az új fiók nem kérhet önkiszolgáló visszatérítést (<code>VoluntaryRefundService::refundCurrentPeriod()</code>, kapcsoló: <code>deny_repeat_refund</code>), az admin visszatérítések oldalán pedig figyelmeztetés látszik az egyező jelekkel</td>
</tr>
</tbody>
</table></div>
<ul>
<li>Egy meglévő <code>banned</code> bejegyzést a <code>deleted_with_purchase</code> nem gyengít le.</li>
<li>A törvényi elállást az ügyfélszolgálat/admin <strong>egyedileg</strong> bírálja el, a rendszer azt automatikusan nem tiltja le.</li>
<li>Normál (nem tiltott, nem vásárlásos) törlésnél semmi nem marad meg, a fiók jelsorai is törlődnek.</li>
</ul>

<h3>2.3 Automatikus korlátozás és admin ellenőrzés</h3>
<p>Ha egy fiók kártya- vagy telefon-jele egy <em>tiltott</em> bejegyzéssel egyezik, az <code>AbuseSignalService::recordAndEnforce()</code>
<strong>korlátozott</strong> állapotba teszi (<code>UserSafetyService::restrict()</code>): új matchet nem köthet, a meglévő beszélgetései mennek tovább. Ez <strong>nem tiltás</strong>,
mert egy kártya vagy telefonszám nem feltétlenül ugyanaz az ember (kölcsönkért kártya, újraosztott telefonszám), és a kizárólag automatizált, érdemi következményű döntés a GDPR 22. cikke miatt is kényes.</p>
<p>A korlátozott fiókok az admin <em>Felhasználó bejelentések</em> oldal <em>Jel-egyezések</em> fülén jelennek meg
(<a href="{{ route('admin.docs.admin-reports') }}">{{ __('admin-docs.pages.admin-reports.title', [], 'hu') }}</a>). Két döntés van:</p>
<ul>
<li><strong>Hamis találat (feloldás):</strong> a fiók jelei <code>cleared_at</code>-et kapnak (többé nem korlátoznak), a korlátozás feloldódik, ha nincs más függő jelentés.</li>
<li><strong>Felfüggesztés:</strong> mivel a felfüggesztés és a fellebbezés jelentéshez kötött, az admin nevében egy "Egyéb" okú, azonnal intézkedettnek jelölt jelentés készül; a user e-mailt kap, és fellebbezhet.</li>
</ul>

<h2>3. Ismert korlátok</h2>
<ul>
<li><strong>Megkerülhető.</strong> Új e-mail-címmel, új kártyával (eldobható virtuális kártyák) vagy új telefonszámmal (új SIM) a védelem kijátszható. Célja a lassítás, nem a kizárás.</li>
<li><strong>Hamis pozitívok.</strong> Kölcsönkért kártya vagy újraosztott telefonszám (egy kitiltott régi számát később más kapja meg) miatt ártatlan felhasználó is korlátozásba kerülhet - ezért van az admin döntés.</li>
<li><strong>APP_KEY-csere</strong> esetén a hash-ek nem számolhatók újra (nyers érték nincs), a blocklist hatása megszűnik.</li>
<li>A bevezetés <strong>előtt</strong> felfüggesztett fiókoknak a felfüggesztéskori bejegyzések nem jöttek létre - ezt pótolja az egyszeri <code>abuse:backfill-suspended</code> parancs (lásd 3.1)..</li>
<li>Aki telefonszám nélkül regisztrált, annak nincs telefon-jele; az e-mail és a kártya így is véd. Eszköz-süti nincs: az a gyenge, könnyen megkerülhető jel miatt (és a sütilista/jogi teher miatt) megszűnt.</li>
<li>A "13 napig használ, töröl, újraregisztrál" ciklus csak az <em>önkiszolgáló</em> visszatérítést zárja el; az elállási kérés az adminhoz kerül, és ott dől el.</li>
<li>A <code>charge.succeeded</code> webhook-eseményt a Stripe endpointnál <strong>fel kell iratni</strong> (lásd <a href="{{ route('admin.docs.payment') }}#s1-4c">{{ __('admin-docs.pages.payment.title', [], 'hu') }} 1.4c</a>); enélkül nem keletkezik kártya-jel.</li>
</ul>

<h3>3.1 Egyszeri feltöltés a korábbi felfüggesztésekre</h3>
<p>A blocklist-bejegyzések a <em>felfüggesztés pillanatában</em> keletkeznek, ezért a funkció bevezetése előtt felfüggesztett fiókoknál hiányoznak. Pótlás, a bevezetés után egyszer:</p>
<pre><code>php artisan abuse:backfill-suspended --dry-run      # csak számol, nem ír
php artisan abuse:backfill-suspended                 # e-mail + tárolt kártya/telefon jelek + az aktuális igazolt telefonszám
php artisan abuse:backfill-suspended --with-stripe   # + a Stripe-ból a fiókhoz csatolt kártyák</code></pre>
<ul>
<li>Minden jelenleg felfüggesztett, nem törölt fiók e-mail-címét és a <code>user_abuse_signals</code>-ban már tárolt jeleit a <code>banned</code> bejegyzések közé másolja (<code>AbuseSignalService::blockOnSuspension()</code>, ugyanaz, mint egy új felfüggesztésnél).</li>
<li><code>--with-stripe</code>: előbb lekéri a Stripe-tól a fiók Stripe-ügyfeléhez <em>jelenleg csatolt</em> kártyák ujjlenyomatát (<code>paymentMethods</code>), és elmenti a fiók jelei közé. A régebben lecsatolt vagy lecserélt kártya nem érhető el. Egy fiók Stripe-hibája nem állítja le a futást, csak figyelmeztetés.</li>
<li><strong>Idempotens</strong>: tetszőleges számban újrafuttatható, nem duplikál. A kimenet: felfüggesztett fiókok száma, lekért kártyák száma, új tiltott bejegyzések száma.</li>
<li>Már <em>törölt</em> felfüggesztett fiókra nem működik (az e-mailjük anonimizált, a nyers cím nem rekonstruálható).</li>
<li>A parancs a <code>app/Console/Commands/BackfillSuspendedAbuseSignalsCommand.php</code>-ban van, tesztje: <code>tests/Feature/BackfillSuspendedAbuseSignalsCommandTest.php</code>. Éles környezetben ECS-feladatként (one-off task) futtatandó, a többi artisan paranccsal azonos módon.</li>
</ul>

<h2>4. Példák</h2>
<p>A példákban szereplő személyek kitaláltak. A "jel" mindig a hash-elt érték, nyers adat nem tárolódik.</p>

<h3>4.1 Vásárlással rendelkező fiók törlése, majd újraregisztráció</h3>
<p><strong>Törléskor.</strong> Ha a fióknak volt előfizetése vagy kiállított számlája (volt vásárlás), a törlés pillanatában két dolog mentődik el (<code>deleted_with_purchase</code>):</p>
<ul>
<li>az e-mail-cím hash-e (kisbetűsítve, a <code>+címke</code> és a Gmail-pontok nélkül),</li>
<li>az eddigi fizetésekből ismert bankkártya(ák) hash-e (a Stripe ujjlenyomatából).</li>
</ul>
<p>Ez nem maga a cím vagy a kártyaszám, hanem visszafordíthatatlan kód. <strong>12 hónapig</strong> él, a törlés napjától számítva. Ha ugyanaz a jel újra törlődik egy vásárlásos fiókkal, a 12 hónap újraindul. Utána a napi <code>model:prune</code> automatikusan törli.</p>
<p><strong>Új fiók.</strong> Aki újra regisztrál (akár ugyanazzal az e-mail-címmel, akár új címmel, de ugyanazzal a kártyával fizet), az új fiókkal a 12 hónapon belül nem tudja használni az <em>önkiszolgáló visszatérítést</em>: ez az Előfizetés oldal "Lemondás és visszatérítés" gombja, ami ma az időarányos, önkéntes (goodwill) visszatérítést adja. Rákattintva ezt az üzenetet kapja: <em>"Ehhez az e-mail-címhez vagy bankkártyához korábban már tartozott vásárlással rendelkező fiók… írj az ügyfélszolgálatnak."</em></p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Időpont</th>
<th>Mi történik</th>
<th>Eredmény</th>
</tr>
</thead>
<tbody>
<tr>
<td>jan. 1.</td>
<td>Anna regisztrál, előfizet (kártya: <em>K1</em>). A <code>charge.succeeded</code> webhook elmenti a K1 hash-ét a fiókja jelei közé.</td>
<td>1 sor a <code>user_abuse_signals</code>-ban</td>
</tr>
<tr>
<td>jan. 13.</td>
<td>Anna törli a fiókját.</td>
<td>E-mail és K1 hash-e <code>deleted_with_purchase</code> bejegyzésbe kerül (lejárat: a következő év jan. 13.); a fiók jelsorai törlődnek</td>
</tr>
<tr>
<td>feb. 1.</td>
<td>Anna újra regisztrál <strong>ugyanazzal az e-mail-címmel</strong>, előfizet.</td>
<td>A regisztráció sikeres (nem tiltjuk)</td>
</tr>
<tr>
<td>feb. 14.</td>
<td>Rákattint a visszatérítés gombra.</td>
<td>Elutasítva, az ügyfélszolgálathoz irányítjuk (az e-mail egyezik)</td>
</tr>
<tr>
<td>feb. 14. (variáns)</td>
<td>Anna <strong>új e-mail-címmel</strong> regisztrált, de ugyanazzal a K1 kártyával fizetett.</td>
<td>Ugyanúgy elutasítva (a kártya egyezik; ez az első fizetés után áll fenn)</td>
</tr>
<tr>
<td>feb. 14. (variáns)</td>
<td>Új e-mail <em>és</em> új kártya.</td>
<td>A rendszer nem ismeri fel, a gomb működik. Ez a védelem korlátja</td>
</tr>
</tbody>
</table></div>
<p><strong>Mit nem jelent:</strong></p>
<ul>
<li>Nem tiltja az újraregisztrációt és az újabb vásárlást.</li>
<li>Nem tiltja a sima lemondást (a fizetett időszak végéig).</li>
<li>Nem zárja ki a törvényi elállási jogot: a kérést az ügyfélszolgálat/admin egyedileg bírálja el, ott egyező jelnél figyelmeztetés látszik (4.5).</li>
<li>Nem korlátozza a fiókot és nem tilt matchet. Ez csak a <em>tiltott</em> fiókok jeleinél történik (4.2-4.4).</li>
</ul>
<p><strong>Hogyan működik az egyezés:</strong></p>
<ul>
<li><em>E-mail:</em> az egyezés a regisztrációkor azonnal fennáll.</li>
<li><em>Kártya:</em> csak az új fiók első sikeres fizetése után kerül be a rendszerbe (a <code>charge.succeeded</code> webhookból), addig csak az e-mail egyezhet.</li>
<li><em>Mikor ellenőriz:</em> a rendszer a gombnyomás pillanatában nézi meg az egyezést (<code>VoluntaryRefundService::refundCurrentPeriod()</code>), nem előre. A 12 hónap lejárta után a bejegyzés törlődik, és a gomb újra működik.</li>
<li>A szabály egy kapcsolóval ki-be kapcsolható: <code>abuse-blocklist.deny_repeat_refund</code>. Jogi jóváhagyást igényel (lásd Nyitott teendők).</li>
</ul>

<h3>4.2 Törlés vásárlás nélkül</h3>
<p>Ede regisztrált, matchelt, de soha nem vásárolt (nincs előfizetése, nincs számlája), és törli a fiókját. <strong>Semmi nem marad meg</strong>: nincs blocklist-bejegyzés, a fiók jelsorai (kártya-, telefon-jel) is törlődnek, a telefonszám a fiókkal együtt törlődik. Ha Ede később újraregisztrál, teljesen új felhasználóként kezeljük.</p>

<h3>4.3 Tiltott felhasználó visszatérési kísérletei</h3>
<p>Bélát a moderáció felfüggeszti (jelentés alapján). A felfüggesztés pillanatában három dolog kerül a <code>banned</code> blocklistre: az e-mail-címe, a fiókjához tartozó kártyák és az igazolt telefonszáma hash-e.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Béla próbálkozása</th>
<th>Mi történik</th>
</tr>
</thead>
<tbody>
<tr>
<td>Ugyanazzal az e-mail-címmel regisztrál (akár <code>bela+uj@gmail.com</code> vagy <code>b.e.l.a@gmail.com</code> alakban)</td>
<td>A regisztráció <strong>elutasítva</strong> az általános "Ezzel az e-mail-címmel nem lehet regisztrálni" üzenettel (a tiltás tényét nem közöljük). Ugyanez a social és az SMS regisztrációnál, és az e-mail-cseréknél is</td>
</tr>
<tr>
<td>Új e-mail-címmel regisztrál, de <strong>ugyanazzal a telefonszámmal</strong> (SMS-es regisztráció vagy a fiókbeállításokban hozzáadott szám)</td>
<td>A regisztráció sikeres, de amint a számot SMS-kóddal igazolja, a hash egyezik: az új fiók <strong>korlátozott</strong> állapotba kerül (nem köthet új matchet), és megjelenik az admin <em>Jel-egyezések</em> fülén "telefonszám" jelöléssel</td>
</tr>
<tr>
<td>Új e-mail és új telefonszám, de ugyanazzal a kártyával fizet</td>
<td>A kártya-jel az első fizetéskor kerül be (webhook), egyezik: az új fiók <strong>korlátozott</strong> lesz, "bankkártya" jelöléssel a Jel-egyezések fülön</td>
</tr>
<tr>
<td>Új e-mail, új telefonszám (vagy nincs is), új kártya</td>
<td>A rendszer nem ismeri fel. A védelem korlátja</td>
</tr>
</tbody>
</table></div>

<h3>4.4 Admin döntés a Jel-egyezések fülön</h3>
<p><strong>Jogos találat.</strong> A "Béla2" nevű, új e-mail-című fiók korlátozott, "bankkártya" jellel. A fiók néhány órája regisztrált, a profilja azonos szövegű, mint Béláé. Az admin a <em>Felfüggesztés</em> gombot nyomja, a megjegyzés: "Ugyanaz a kártya, azonos profil." Eredmény: a fiók felfüggesztve, a felhasználó e-mailt kap és fellebbezhet; az admin nevében egy "Egyéb" okú, <em>intézkedett</em> jelentés keletkezik (ez köti a fellebbezést), és a Béla2 jelei is a tiltott listára kerülnek.</p>
<p><strong>Hamis találat (újraosztott szám).</strong> Cilit felfüggesztik; a mobilszolgáltató fél évvel később a számát Daninak adja ki. Dani SMS-sel regisztrál ezzel a számmal, és korlátozott lesz "telefonszám" jellel. Az admin látja, hogy Dani profilja, kora, nyelve teljesen más: <em>Hamis találat (feloldás)</em>. Eredmény: Dani korlátozása megszűnik (ha nincs más függő jelentés ellene), és Dani jelei <code>cleared_at</code>-et kapnak, tehát a telefon-jel Dani fiókját ezentúl <strong>nem korlátozza újra</strong> (egy másik, ugyanezt a számot igazoló új fiókot viszont igen). Ha Dani valóban rosszat tesz, az a normál jelentési úton megy.</p>
<p><strong>Közös jel két felfüggesztett fióknál.</strong> A és B felfüggesztett fiók ugyanazt a telefonszámot használta. A fellebbezése jóváhagyva: A feloldódik, de a telefon-jel a tiltott listán <strong>marad</strong>, mert B még felfüggesztett. Amikor B is feloldódik, a jel végre törlődik. Az e-mail-jel mindig az adott felhasználóé, az A feloldásakor törlődik.</p>

<h3>4.5 Admin visszatérítések oldal: figyelmeztetés</h3>
<p>Anna (4.1) feb. 14-én nem az önkiszolgáló gombot használja, hanem az ügyfélszolgálatnak ír, hogy 14 napon belül eláll. Az admin a Visszatérítések oldalon megkeresi az új fiókot, és sárga figyelmeztetést lát: <em>"Figyelem: ez a fiók (egyező jel: e-mail-cím, bankkártya) korábban egy vásárlással rendelkező, törölt fiókhoz tartozott (a megőrzési időn belül)…"</em>. A "Számítás" gomb a törvényi elállásnál ilyenkor <strong>az arányos részt javasolja</strong> (szabálykód: <code>EU_WITHDRAWAL_REPEAT_PRORATA</code>), nem a teljes összeget - a javaslatot az admin a mezőben felülírhatja. Ez csak javaslat és jelzés: az admin dönt (pl. kevesebb vagy több, vagy elutasítás, ha a visszaélés egyértelmű); a rendszer semmit nem tilt le helyette.</p>
<p><strong>Számpélda.</strong> Anna előfizetése 3 000 Ft / 30 nap, a 11. napon (20 nap van hátra) eláll. <em>Első alkalommal</em>, rögzített azonnali-teljesítés kérés nélkül (ma ilyen csak régi, a checkout-változtatás előtti előfizetésnél van) a javaslat a teljes 3 000 Ft (<code>EU_WITHDRAWAL_14D</code>). <em>Ismételt vásárlóként</em> (újraregisztráció, ugyanaz az e-mail/kártya) elfogadás nélkül is 20/30 × 3 000 = <strong>2 000 Ft</strong> a javaslat. Ha van rögzített elfogadás, mindkét esetben 2 000 Ft.</p>

<h3>4.5b Az "Elállok" gomb: automatikus (arányos) visszatérítés</h3>
<p>Az <strong>Előfizetés</strong> oldalon van egy dedikált <em>"Elállok a szerződéstől"</em> gomb (<code>WithdrawalController</code>, <code>WithdrawalRequestService</code>, <code>WithdrawalRefundService</code>). Csak azoknak látszik, akiket a <strong>jogszabály megillet</strong> (az EU elállási joga: a számlázási cím, ennek hiányában a regisztrált ország régiója alapján; a <code>RefundPolicyResolver</code> a <code>StatutoryWithdrawal</code> okra az <code>EuWithdrawalRefundPolicy</code>-t adja). Másoknak (pl. USA) nincs gomb, ott csak az önkéntes (goodwill) "Visszatérítés kérése" van. A gomb akkor jelenik meg, ha az előfizetés érvényes, a szerződéskötéstől számított 14 napon belül van, és még nem adott be nyilatkozatot. A fiók törlési ablakából is ide mutat a link (szintén csak a jogosultaknak).</p>
<p><strong>Üzleti szabály</strong> (2011/83/EU 14. cikk (3)-(4)): aki ezt a jogot a törvényből kapja, annak a visszajáró összeg azonnal visszajár, admin nélkül. A csomagválasztó "Fizetés indítása" szekciója az EU-s usernél minden fizetéskor kötelező checkbox-szal kéri az azonnali teljesítést és az arányos díj tudomásulvételét, és ezt a fizetési rekord őrzi (lásd 4.5c). Ha <strong>van</strong> rögzített kérés, a már igénybe vett időszak arányos díja levonódik, és csak a <strong>fennmaradó összeg</strong> jár vissza; ha <strong>nincs</strong> (pl. a checkout-változtatás előtt kötött előfizetés), a jogszabály szerint nincs levonás, a <strong>teljes összeg</strong> jár vissza.</p>
<ol>
<li><strong>Megerősítő oldal (felhasználó).</strong> A gomb egy külön oldalra visz: az előfizetés azonnal megszűnik, a visszajáró összeget (arányos rész, vagy kérés nélkül a teljes összeg) visszautaljuk, e-mailben visszaigazolunk, és a beadás után az elállás nem vonható vissza. Két lépés, hogy véletlen kattintás ne szüntesse meg az előfizetést.</li>
<li><strong>Beadás.</strong> Az <em>"Elállok a szerződéstől"</em> gomb rögzíti a nyilatkozatot (<code>withdrawal_requests</code>: felhasználó, Stripe-előfizetés, csomag, szerződéskötés és beadás ideje, elszámolási időszak), <strong>azonnal lemondja az előfizetést</strong> (jóváírás nélkül), majd a <code>WithdrawalRefundService::refund()</code> a nyilatkozat előfizetéséhez tartozó <strong>minden kiállított, még visszatéríthető számla</strong> visszajáró részét visszautalja a Stripe-on (az összeget az <code>EuWithdrawalRefundPolicy</code> számolja: a számla időszakának a nyilatkozat pillanatáig fel nem használt aránya; csomagváltáskor kiállított számlánál az időszak a számla kiállításától számít; ha az időszak ismeretlen, a kérelem függő marad, ha a teljes időszak elfogyott, visszatérítés nélkül lezárul) (<code>withdrawal_refund:{kérelem}:{számla}</code> idempotencia-kulccsal), elindítja a számla sztornóját/helyesbítő számláját, naplózza a fizetési naplóba és a <code>refunds</code> audit-táblába (<code>EU_WITHDRAWAL_14D</code>, "automatikus"), a nyilatkozat pedig <em>feldolgozott</em> lesz.</li>
<li><strong>Értesítés.</strong> A felhasználó visszaigazoló e-mailt kap (visszatérítve / feldolgozás alatt változat), az admin értesítést a <code>MAIL_ERROR_ADDRESSES</code> címekre, ami jelzi, hogy automatikusan visszatérítve van-e, vagy kézi teendő van.</li>
<li><strong>A felhasználó látja</strong> az Előfizetés oldalon a nyilatkozata állapotát.</li>
</ol>
<p><strong>Mikor NEM automatikus</strong> (a nyilatkozat ilyenkor <em>függő</em> marad, és az admin dolga):</p>
<ul>
<li><strong>Ismételt vásárló</strong> (az e-mail vagy a kártya egy korábbi, vásárlással rendelkező, törölt fiókhoz tartozott a megőrzési időn belül, <code>deny_repeat_refund</code>): a "13 napig használ, töröl, újraregisztrál, újra elál" visszaélés ellen nála az admin dönt, a Számítás az arányos részt javasolja (lásd 4.5).</li>
<li>Nincs visszatéríthető kiállított számla (pl. a számla még nem készült el), vagy a Stripe elutasította a visszatérítést: a kérelem megjegyzést kap, az admin kézzel rendezi.</li>
<li>Az automatikus visszatérítés kikapcsolva: <code>config('withdrawal.auto_refund')</code> = <code>false</code> (minden nyilatkozat admin-feldolgozásra vár).</li>
</ul>
<p>Ha a Stripe-lemondás elhasal, a nyilatkozat és a visszatérítés attól még megtörténik, az admin e-mailjében és a kérelem megjegyzésében jelezzük, hogy az előfizetést kézzel kell lemondani.</p>
<p><strong>Admin feldolgozás (a függő kérelmekre).</strong> A <em>Visszatérítések</em> oldal tetején a <em>Függő elállási nyilatkozatok</em> listában megjelenik. A <em>Megnyitás</em> gomb a felhasználó számláihoz visz: az ok előre <em>Jogszabályi elállás</em>, az előfizetés kezdete, az elállás dátuma és az elszámolási időszak előre kitöltve. Az admin a <em>Számítás</em> gombbal megnézi a javaslatot, szükség esetén módosítja az összeget, és elküldi: a Stripe visszautal, helyesbítő számla készül, a nyilatkozat <em>feldolgozott</em> lesz. Ha nincs visszatérítés (pl. határidőn túli vagy duplikált kérés), a lista soránál kötelező megjegyzéssel <em>lezárja</em> a kérelmet.</p>
<p>A hibabejelentő oldalon (<code>/support/report</code>) keresztül is lehet elállást kérni (az admin ilyenkor kézzel viszi tovább a Visszatérítések oldalon), de a dedikált gomb a javasolt út: dátummal rögzít, azonnal megszünteti az előfizetést, visszatérít és visszaigazol.</p>
<p><strong>Példák.</strong></p>
<ul>
<li><em>Normál eset:</em> Béla (magyar, EU) március 1-jén előfizet (Premium, 3 000 Ft / 30 nap), március 8-án az Előfizetés oldalon az <em>Elállok</em> gombra kattint, majd a megerősítő oldalon is. Az előfizetése azonnal megszűnik; mivel a fizetéskor kérte az azonnali indítást, a 7 napnyi használat díja levonódik, és a fennmaradó 23/30 × 3 000 = <strong>2 300 Ft</strong> azonnal visszautalásra kerül (a bankja néhány napon belül mutatja), e-mailt kap a visszatérítésről. Az Előfizetés oldalon ezt látja: feldolgozva, a visszatérítés elindítva. Az admin semmit nem csinál.</li>
<li><em>Ismételt vásárló:</em> Anna az előző hónapban vásárolt és törölte a fiókját, most újra regisztrált (ugyanaz az e-mail), előfizetett, és a 11. napon eláll. Az előfizetése megszűnik, e-mailt kap, de a pénz nem megy ki automatikusan: a kérelem a függő listában vár. Az admin megnyitja, a Számítás 20/30 × 3 000 = <strong>2 000 Ft</strong>-ot javasol (<code>EU_WITHDRAWAL_REPEAT_PRORATA</code>); az admin ezt elfogadja vagy módosítja.</li>
<li><em>Nem EU-s felhasználó:</em> egy amerikai felhasználónak nincs <em>Elállok</em> gombja, és a fiók törlésénél sincs elállás-hivatkozás; neki az önkéntes <em>Visszatérítés kérése</em> gomb marad (a hátralévő idő arányos részét adja).</li>
<li><em>Stripe-hiba:</em> a Stripe pillanatnyilag elutasítja a visszatérítést. A nyilatkozat rögzül, az előfizetés megszűnik, a kérelem <em>függő</em>, a megjegyzése "Az automatikus visszatérítés nem sikerült (…)", az admin e-mailben értesül, és a Visszatérítések oldalon kézzel utal.</li>
</ul>

<h3>4.5c Az "azonnali teljesítés" kérés forrása és a jelölőnégyzet</h3>
<p>A kérést a csomagválasztó "Fizetés indítása" szekciója rögzíti (<code>PaymentController::immediatePerformanceAttributes()</code>): az EU-s usernél, <strong>az ÁSZF-módtól függetlenül kötelező</strong> checkbox, a kipipálás időpontja és a megrendelt csomag a fizetési rekordra kerül (<code>immediate_performance_acknowledged_at</code>, <code>immediate_performance_plan</code>), új előfizetésnél és csomagváltásnál is, és a user visszaigazoló e-mailt kap a nyilatkozat szövegével (<code>ImmediatePerformanceConfirmationNotification</code>). Az "Elállok" gomb ezt a rekordot olvassa (<code>WithdrawalRefundService::immediatePerformanceAcknowledged()</code>). A Visszatérítések oldalon a <em>Jogszabályi elállás</em> ok melletti jelölőnégyzet (<em>"A user kifejezetten kérte/elfogadta az azonnali teljesítést"</em>) a kézi eseteknek (ismételt vásárló, hibajegyen érkezett kérés) <strong>előre ki van pipálva</strong>, ha az adott számla előfizetéséhez van rögzített kérés; ha az admin bepipálja, a Számítás az igénybe vett idő arányos díját levonja, ha nem, a teljes összeget javasolja (ismételt vásárlónál az arányos részt). Rögzített kérés nélkül csak akkor pipáld be, ha az elfogadás más módon bizonyítható.</p>

<h3>4.6 A kártya-jel keletkezése (webhook)</h3>
<p>Egy sikeres kártyás terhelésnél a Stripe ilyen <code>charge.succeeded</code> eseményt küld (a releváns rész):</p>
<pre><code>{
  "type": "charge.succeeded",
  "data": {
    "object": {
      "id": "ch_3Qx...",
      "customer": "cus_Abc123",
      "payment_method_details": {
        "type": "card",
        "card": { "fingerprint": "Xt5EWLLDS7FJjR1c" }
      }
    }
  }
}</code></pre>
<p>A <code>StripeWebhookController::handleChargeSucceeded()</code> a <code>customer</code> alapján megkeresi a felhasználót, a <code>fingerprint</code>-et HMAC-SHA256-tal hash-eli (<code>abuse-blocklist:card:Xt5EWLLDS7FJjR1c</code> + <code>APP_KEY</code>), és ezt menti: <code>user_abuse_signals</code>: <code>kind=card</code>, <code>value_hash=…</code>, <code>first_seen_at</code>/<code>last_seen_at</code>. Ugyanaz a kártya a következő havi megújulásnál csak a <code>last_seen_at</code>-et frissíti. Ha a hash egy <code>banned</code> bejegyzéssel egyezik, a fiók korlátozott lesz. Ha nem kártyás a fizetés (nincs <code>card</code> blokk), az esemény figyelmen kívül marad.</p>

<h3>4.7 A korábbi felfüggesztések feltöltése</h3>
<p>Két korábbi felfüggesztés van: Feri (volt Stripe-ügyfél, egy csatolt kártyával) és Gizi (nem fizetett). A bevezetés után:</p>
<pre><code>$ php artisan abuse:backfill-suspended --with-stripe --dry-run
Felfüggesztett fiók: 2.
Stripe-tól lekért kártya-ujjlenyomat: 1.
Próbafutás (--dry-run): semmi nem íródott.

$ php artisan abuse:backfill-suspended --with-stripe
Felfüggesztett fiók: 2.
Stripe-tól lekért kártya-ujjlenyomat: 1.
Új tiltott bejegyzés: 3.        # 2 e-mail + 1 kártya

$ php artisan abuse:backfill-suspended --with-stripe
Új tiltott bejegyzés: 0.        # idempotens, újrafuttatható</code></pre>
<p>A kártya-ujjlenyomat a Stripe-tól csak a fiókhoz <em>jelenleg csatolt</em> kártyáknál elérhető. Telefon-jel csak annak van, akinek igazolt telefonszáma van.</p>

<h2>5. Mit kell még megtenni</h2>
<p>Az adatkezelési tájékoztatóba be kell írni ezt az adatkezelést (jogos érdek, visszaélés-megelőzés, megőrzési idő), érdekmérlegelési feljegyzés kell hozzá,
és a "nincs újabb önkiszolgáló visszatérítés" szabályt jogilag jóvá kell hagyatni. A teljes lista: <a href="{{ route('admin.docs.todo') }}#fioktorles-es-visszaeles-elleni-vedelem-2026-10-12">Nyitott teendők</a>
és <a href="{{ route('admin.docs.refund-prelaunch-legal-checklist') }}">{{ __('admin-docs.pages.refund-prelaunch-legal-checklist.title', [], 'hu') }}</a>.</p>

<h2>6. Fájltérkép és tesztek</h2>
<ul>
<li><code class="doc-ref" title="app/Services/AccountDeletionService.php">app/Services/AccountDeletionService.php</code> - törlés, előfizetés-lemondás, megerősítő ablak adatai</li>
<li><code class="doc-ref" title="app/Services/AccountResidualDataService.php">app/Services/AccountResidualDataService.php</code>, <code class="doc-ref" title="app/Http/Controllers/Admin/AdminUserController.php">AdminUserController::deletedData()</code>, <code class="doc-ref" title="resources/views/admin/users/deleted-data.blade.php">deleted-data.blade.php</code> - a megmaradt adatok leltára (lásd 1.1)</li>
<li><code class="doc-ref" title="app/Services/AbuseBlocklistService.php">app/Services/AbuseBlocklistService.php</code> - normalizálás, hash, blocklist-bejegyzések</li>
<li><code class="doc-ref" title="app/Services/AbuseSignalService.php">app/Services/AbuseSignalService.php</code> - a fiókhoz tartozó jelek, felfüggesztés/törlés/feloldás, korlátozás, admin lista</li>
<li><code class="doc-ref" title="app/Http/Controllers/Auth/PhoneLoginController.php">PhoneLoginController</code>, <code class="doc-ref" title="app/Http/Controllers/AccountPhoneController.php">AccountPhoneController</code> - a telefon-jel rögzítése az SMS-igazolásnál</li>
<li><code class="doc-ref" title="app/Http/Controllers/StripeWebhookController.php">StripeWebhookController::handleChargeSucceeded()</code> - kártya-jel</li>
<li><code class="doc-ref" title="app/Models/AbuseBlocklistEntry.php">AbuseBlocklistEntry</code>, <code class="doc-ref" title="app/Models/UserAbuseSignal.php">UserAbuseSignal</code>, <code class="doc-ref" title="app/Enums/AbuseSignalKind.php">AbuseSignalKind</code>, <code class="doc-ref" title="app/Enums/AbuseBlocklistReason.php">AbuseBlocklistReason</code>, <code class="doc-ref" title="config/abuse-blocklist.php">config/abuse-blocklist.php</code> (megőrzési idő, <code>deny_repeat_refund</code>)</li>
<li><code class="doc-ref" title="app/Rules/EmailNotBlocklisted.php">app/Rules/EmailNotBlocklisted.php</code> - regisztráció és e-mail-csere</li>
<li><code class="doc-ref" title="app/Services/UserSafetyService.php">app/Services/UserSafetyService.php</code> - felfüggesztés/feloldás kapcsolódása</li>
<li><code class="doc-ref" title="app/Console/Commands/BackfillSuspendedAbuseSignalsCommand.php">app/Console/Commands/BackfillSuspendedAbuseSignalsCommand.php</code> - egyszeri feltöltés a korábbi felfüggesztésekre</li>
<li>Tesztek: <code>tests/Feature/AccountResidualDataTest.php</code> (mi törlődik, mi marad meg, az admin oldal), <code>tests/Feature/AbuseBlocklistTest.php</code> (hash-ek, törlés, felfüggesztés, korlátozás, visszatérítés-tiltás), <code>BackfillSuspendedAbuseSignalsCommandTest.php</code>, <code>PhoneSignalTest.php</code> (telefon-jel, admin fül), <code>StripeWebhookControllerTest.php</code> (kártya-jel), a regisztrációs tesztek (<code>Auth/RegisterControllerTest</code>, <code>PhoneLoginControllerTest</code>, <code>SocialLoginControllerTest</code>) és <code>Admin/AdminRefundControllerTest</code> (figyelmeztetés).</li>
</ul>
