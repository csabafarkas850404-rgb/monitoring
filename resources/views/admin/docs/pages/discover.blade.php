<p>Hogyan találkoznak a felhasználók: a <strong>Felfedezés</strong> a közelben lévő, egymásnak megfelelő
felhasználókat mutatja, a kártyára kattintás <strong>lájk</strong>, és a <strong>match</strong> csak viszonzott lájknál jön létre.
A személyes találkozás gyorsítósávja a <strong>QR-meghívó</strong>, ami azonnal matchet hoz létre. A match után
a felek a chatben írhatnak egymásnak (lásd <a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a>).</p>
<hr>
<h2>1. Fájltérkép</h2>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Fájl</th>
<th>Szerep</th>
</tr>
</thead>
<tbody>
<tr>
<td><code class="doc-ref" title="app/Services/DiscoverService.php">DiscoverService</code></td>
<td>Kik jelenhetnek meg a Felfedezésben (<code>candidates()</code>), és kit lehet lájkolni (<code>isCandidate()</code>)</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Services/MatchesService.php">MatchesService</code></td>
<td>Lájk (<code>likeUser()</code>), QR-match (<code>createMatchForUser()</code>), match létrehozása, megszüntetése, a matchek listája</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Services/LikeQuotaService.php">LikeQuotaService</code></td>
<td>A havi lájk-keret számlálója (<code>consume()</code>/<code>release()</code>)</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Services/UserLocationService.php">UserLocationService</code></td>
<td>A helyzet rögzítése (heartbeat), a közeli userek PostGIS-lekérdezése, a Platinum kézi helyzete</td>
</tr>
<tr>
<td><code class="doc-ref" title="app/Services/QrService.php">QrService</code></td>
<td>QR-meghívó generálása és elfogadása</td>
</tr>
<tr>
<td><code>DynamoUserLike</code>, <code>DynamoUserMatch</code></td>
<td>A <code>likes</code> és <code>matches</code> DynamoDB-táblák (lásd <a href="{{ route('admin.docs.databases') }}">{{ __('admin-docs.pages.databases.title', [], 'hu') }}</a>)</td>
</tr>
<tr>
<td><code>DiscoverController</code>, <code>MatchController</code>, <code>QrController</code>, <code>LocationController</code></td>
<td>A végpontok: <code>/discover</code> (a szűrő mentése: <code>PUT /discover/filter</code>), <code>/match/{user}</code>, <code>/matches</code>, <code>/qr/*</code>, <code>/location</code></td>
</tr>
</tbody>
</table></div>
<h2>2. Ki jelenik meg a Felfedezésben</h2>
<p>A <code>DiscoverService::candidates()</code> két lépésben szűr:</p>
<ol>
<li><strong>Közelség (PostgreSQL/PostGIS):</strong> a user tárolt pontjától <code>LOCATION_DISCOVER_RADIUS_KM</code> (alapból 100 km)
sugáron belüli, az elmúlt <code>LOCATION_DISCOVER_MAX_LOCATION_AGE_DAYS</code> (30) napban frissült helyzetű userek,
legfeljebb <code>LOCATION_DISCOVER_NEARBY_LIMIT</code> (2000) darab, a legközelebbiek. Tárolt helyzet nélkül a lista üres
("helyzet szükséges" üzenet).</li>
<li><strong>Kizárások és preferencia (MySQL):</strong> kiesik, akivel már matchelt, akit már lájkolt, akit letiltott vagy
aki őt letiltotta, a felfüggesztett user, a kitöltetlen profilú (nincs nem megadva), akivel a "Kit keresel?"
beállítás nem kölcsönös, és akit a user saját <strong>szűrője</strong> (kor, lásd lent) kizár. A maradékból véletlen sorrendben legfeljebb <code>LOCATION_DISCOVER_MAX_CANDIDATES</code>
(200) kerül a válaszba.</li>
</ol>
<h3>A Felfedezés szűrője</h3>
<p>A Felfedezés tetején egy szűrő-kártya áll: <strong>kit keresel</strong> (nő, férfi, bárki), <strong>kor</strong> tól-ig (18-99 év) és
<strong>távolság</strong> tól-ig (0 km-től a globális sugárig, alapból 100 km). Amíg a user nem mentett szűrőt, a kártya magától nyitva van, és a
lista csak a mentés után töltődik be; utána összezárva a beállítások "chip"-jei látszanak, a <em>Szűrő módosítása</em> gombbal nyitható.
A mentés <code>PUT /discover/filter</code> (<code>DiscoverController::updateFilter()</code>).</p>
<ul>
<li><strong>Tárolás:</strong> a <code>profiles</code> táblán: a "kit keresel" a meglévő <code>looking_for</code> oszlopban (a profil-oldalról ez a mező
kikerült, az a szűrő része), a többi a <code>discover_age_min</code>, <code>discover_age_max</code>, <code>discover_distance_min_km</code>,
<code>discover_distance_max_km</code> oszlopokban (NULL = nincs korlát; a szélső értékeket NULL-ként mentjük). A felületen a kor csúszkával és számmal, a távolság egyetlen számmal (legfeljebb) állítható; a <code>discover_distance_min_km</code> mindig NULL (0 km), a felület nem kéri. Külön tábla vagy külön olvasás
nincs: a szűrő a profil-cache-sel (<code>Profile::cachedByUserId()</code>) együtt jön, amit a Felfedezés amúgy is olvas. Új user szűrője
akkor "beállítatlan", ha a <code>looking_for</code> üres.</li>
<li><strong>Nem:</strong> a <code>looking_for</code> a korábbi kölcsönös preferencia-szűrés alapja is, ezért ez továbbra is a lájkra érvényes szabály
(<code>DiscoverService::isCandidate()</code>), nem csak a lista szűkítése.</li>
<li><strong>Kor:</strong> a <code>profiles.birthdate</code> tartományszűrése a MySQL-lépésben, a már legfeljebb néhány ezres (elsődleges kulcs szerinti
<code>whereIn</code>) jelölthalmazon: index nem kell. A 18 és a 99 "nincs korlát", így a születési dátum nélküli profil nem esik ki.</li>
<li><strong>Távolság:</strong> a PostGIS-lépésben. A felső határ a <code>ST_DWithin</code> sugara (sosem nagyobb a globális sugárnál), az alsó
határ egy <code>NOT ST_DWithin</code> feltétel a KNN-rendezés mellett (a GiST index a távolság-sorrendet így is adja, a legközelebbieket átugorja).
A szűrő csak a <em>listát</em> szűkíti: a lájk távolság-ellenőrzése (<code>isCandidate()</code>) a globális sugarat nézi, így egy már megmutatott
kártya a szűrő módosítása után is lájkolható.</li>
</ul>
<p><strong>Kliens-oldali hibakezelés.</strong> Ha a lista betöltése elbukik (hálózat, szerverhiba), a Felfedezés és a Matchek oldal külön „nem sikerült
betölteni” állapotot mutat „Próbáld újra” gombbal, nem az üres állapotot (az azt sugallná, hogy nincs kit mutatni, illetve hogy a user elvesztette a
matcheit). Lájknál a szerver üzenete jelenik meg (elfogyott keret, letiltott vagy a körzetből elköltözött user); ha a matchelés az adott userrel már nem lehetséges
(409, 403), a kártya eltűnik. A kártyák avatarjai <code>loading="lazy"</code>-vel töltődnek (a lista akár 200 kártya).</p>
<p>A három kizáró lista (matchelt, lájkolt, letiltott userek) cache-e egyetlen Redis-körben (<code>MGET</code>) jön a
memóba, a hiányzót a saját forrása tölti (DynamoDB <code>Query</code>, illetve MySQL). A páros műveletek (match létrejötte,
unmatch, letiltás) a két fél listáját egy körben dobják el (<code>App\Support\BatchedCacheForget</code>).</p>
<p>A kiadott lista ID-it a rendszer <code>LOCATION_DISCOVER_SHOWN_CANDIDATES_TTL_MINUTES</code> (15) percig megjegyzi: egy
ezekről a kártyákról érkező lájknál a távolságot nem kérdezi le újra a Postgresből, a felfüggesztést és a
preferenciát viszont frissen ellenőrzi. Egy <em>korlátozott</em> (jelentés miatt ellenőrzésre váró) user megjelenhet,
de neki és tőle új lájk nem adható (lásd 3. pont).</p>
<p><strong>Helyzet:</strong> a böngésző rendszeresen elküldi a GPS-pontot (<code>POST /location</code>, <code>resources/js/app.js</code>). Írás
csak akkor történik, ha legalább <code>LOCATION_MIN_UPDATE_INTERVAL_MINUTES</code> (5) perc eltelt, és a user legalább
<code>LOCATION_MIN_UPDATE_DISTANCE_KM</code> (1) km-t mozdult; egy helyben maradva naponta egyszer frissül az időbélyeg, hogy
ne essen ki a Felfedezésből. A helymegosztás a Fiók oldalon kikapcsolható: ilyenkor a tárolt pont törlődik.
<strong>Platinum</strong> csomaggal a user egy listás várost választhat a GPS helyett (Értesítések oldal); a többiek is ott látják.
Ha a csomagja megszűnik, a következő GPS-heartbeat visszaírja a valódi helyzetet.</p>
<h2>3. Lájk és match</h2>
<ul>
<li><strong>Lájk:</strong> a kártyára kattintás (<code>POST /match/{user}</code>) a <code>MatchesService::likeUser()</code>-t hívja. Előtte a
<code>DiscoverService::isCandidate()</code> ellenőrzi, hogy a célpont megjelenhetne-e a user Felfedezésében - különben egy
közvetlen kéréssel bárkit lájkolni lehetne.</li>
<li><strong>Tiltások:</strong> önmagát nem lájkolhatja; letiltás bármelyik irányban, vagy ha bármelyikük korlátozott, a válasz
ugyanaz az általános "nem lehetséges" üzenet (nem árul el semmit a másik userről).</li>
<li><strong>Match:</strong> ha a másik fél már korábban lájkolta a usert, a match azonnal létrejön ("Új match!"), különben a
lájk vár a viszonzásra ("Lájkoltad!"). Egyidejű kölcsönös lájknál a DynamoDB feltételes írása dönti el, melyik kérés
hozza létre a matchet; mindkét fél "match" választ kap. Az új matchről értesítést csak az első lájkoló kap, a második
azonnal látja az eredményt.</li>
<li><strong>Lejárat:</strong> a viszonzatlan lájk <code>LIKES_TTL_DAYS</code> (90) nap után lejár (DynamoDB TTL); utána a két user
újra megjelenhet egymásnak. A lájk nem vonható vissza.</li>
<li><strong>Megszüntetés és letiltás:</strong> unmatch vagy letiltás mindkét irányú lájkot törli, különben az első új lájk
azonnal újra matchet hozna. Fióktörléskor csak a leadott lájkok törlődnek (a kapottak a TTL-lel járnak le).</li>
<li><strong>Ismert korlát:</strong> "ki lájkolt engem" lekérdezés nincs (ahhoz GSI kellene a <code>likes</code> táblán), és többrégiós
üzemben két régióból érkező egyidejű lájk elveszhet - lásd <a href="{{ route('admin.docs.todo') }}">{{ __('admin-docs.pages.todo.title', [], 'hu') }}</a>.</li>
</ul>
<h2>4. A havi lájk-keret</h2>
<p>A keretet a <code>SubscriptionPlan::monthlyLikeLimit()</code> adja: Free 50, Standard 500, Premium 1500, Platinum korlátlan.
A csomagot a lájk a cache-ből olvassa (<code>SubscriptionPlan::cachedForUser()</code>, lásd a fizetés doksi csomag-cache
részét), nem lájkonként az előfizetés-sorokból.
Egy egységet használ minden <strong>új</strong> lájk és minden <strong>elfogadott QR-meghívó</strong>; a matchek száma nincs korlátozva.
A számláló a cache-ben él a hónap végéig (<code>LikeQuotaService</code>, a kulcs neve történeti okból <code>matches_count:{id}:{hónap}</code>).
A keretbe ütköző, elutasított kísérlet nem növeli a számlálót (különben egy hónap közbeni csomagváltás után az új keretből is levonódna).</p>
<ul>
<li>A növelés atomi, és a megnövelt értéket hasonlítja a kerethez, így két egyidejű kérés sem lépheti túl.</li>
<li>Nem fogyaszt: a már meglévő lájk újraküldése (dupla kattintás), a DynamoDB-hiba miatt elbukott lájk, és a már
létező matchre futó QR-elfogadás - ezeknél az egység visszajár (<code>release()</code>).</li>
<li>Elfogyott keretnél a lájk elutasítva (<code>MonthlyLikeLimitReachedException</code>, "Elérted a havi lájk-keretedet").
Nagyobb csomagra váltva az új keret azonnal érvényes.</li>
</ul>
<h2>5. A matchek listája</h2>
<p>A Matchek és az Üzenetek oldal a legutóbbi aktivitás szerinti legfrissebb <code>CHAT_MAX_LISTED_MATCHES</code> (500) matchet
listázza (<code>MatchesService::getMatchesForUserWithDetails()</code>). A felfüggesztett partner nem jelenik meg (a match
megmarad, a fellebbezés jóváhagyása után visszajön) - lásd <a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a>, Jogosultság.</p>
<h2>6. QR-meghívó</h2>
<ol>
<li><strong>Generálás</strong> (<code>/qr/invite</code>): a <code>QrService::generateForUser()</code> egy 60 percig érvényes kódot ad. Napi és havi
keret csomagonként (<code>SubscriptionPlan::dailyQrInvitationLimit()</code>/<code>monthlyQrInvitationLimit()</code>: Free 1/5, Standard 2/15,
Premium 3/30, Platinum 5/korlátlan); a Superadminnak nincs kerete. Minden generált kód fogyaszt, az újragenerált is.</li>
<li><strong>Beolvasás</strong> (<code>GET /qr/accept/{kód}</code>): csak megmutatja, kitől jött a meghívó, a kódot nem használja el (egy
link-előnézet így nem fogyaszthatja). Vendéget a belépésre irányít, a kódot a sessionbe teszi: belépés után az
oldal visszajön, regisztráció/onboarding után pedig a kezdőoldal viszi vissza a meghívóhoz.</li>
<li><strong>Elfogadás</strong> (<code>POST /qr/accept/{kód}</code>): zár alatt fut (két egyidejű elfogadás közül csak egy nyerhet), a kód
csak sikeres match után használódik el. A match azonnal létrejön, a Felfedezés szűrői nélkül (a két user személyesen
találkozott), a letiltás és a korlátozás viszont itt is tilt. Mindkét fél értesítést kap, és az elfogadó lájk-keretéből
egy egység fogy.</li>
</ol>
