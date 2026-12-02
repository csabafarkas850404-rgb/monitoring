<p>A base-saas natív Android/iOS appjait kiszolgáló API: alapelvek, kötelező fejlécek, az egységes hibaformátum és a hibakódok, a
hozzáférési kapuk, valamint a végpontok listája. A belépés és a tokenek részletei az
<a href="{{ route('admin.docs.auth') }}">{{ __('admin-docs.pages.auth.title', [], 'hu') }}</a> oldalon vannak. Az oldal fázisonként bővül: új
végpont mellé ide kerül a sora.</p>
<hr>
<h2>1. Alapelvek</h2>
<ul>
<li><strong>Verzió az útvonalban:</strong> minden végpont a <code>/api/v1</code> előtag alatt van, a route-nevek <code>api.v1.*</code>-ek
(<code>routes/api.php</code>). Visszafelé nem kompatibilis változás új verziót (<code>/api/v2</code>) kap; a régit addig tartjuk meg, amíg a
minimum appverzió (lásd lent) ki nem szorítja.</li>
<li><strong>Állapotmentes:</strong> nincs süti, session és CSRF; a hitelesítés <code>Authorization: Bearer</code> access tokennel történik.
A védett végpontok <code>jwt.auth</code> (adatbázis és Redis nélkül) vagy <code>JwtAuthMiddleware::strict()</code> (+1 Redis EXISTS: fiók,
személyes adat) middleware-t kapnak, a middleware mindig a route-on van.</li>
<li><strong>Fizetés nincs az appban:</strong> az API nem ad vissza árat, checkout-, Stripe-portál- vagy vásárlási linket; a csomag csak olvasható.
A csomaghoz kötött hibák csak hibakódot adnak (pl. <code>plan_required</code>), linket nem.</li>
<li><strong>Válaszok:</strong> API Resource osztályok (<code>App\Http\Resources</code>), ISO 8601 dátumok, a lapozható listák kurzorral.</li>
<li><strong>Részleges user csapda:</strong> a <code>jwt.auth</code> által beállított user (<code>JwtService::userFromClaims()</code>) csak az
<code>id</code>, <code>name</code>, <code>email</code>, <code>role</code>, <code>locale</code> és <code>email_verified_at</code> mezőket tartalmazza; a
<code>suspended_at</code>, <code>restricted_at</code>, <code>default_region_code</code> stb. null. Biztonsági döntéshez friss adatot kell betölteni,
a modellen soha nem szabad <code>save()</code>-et hívni, és a webes <code>Ensure*</code> middleware-ek nem tehetők API-route-ra (helyettük az
<code>api.gates</code>, lásd lent).</li>
<li><strong>A webes viselkedés nem változik:</strong> a közös logika service-ben van (pl. <code>AccessGateService</code>), a webes controller és az
API is azt hívja.</li>
</ul>

<h2>2. Fejlécek</h2>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Fejléc</th>
<th>Irány</th>
<th>Jelentés</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>Authorization: Bearer &lt;access token&gt;</code></td>
<td>kérés</td>
<td>A védett végpontokhoz. Hiányzó vagy hibás tokenre 401 (<code>token_missing</code>, <code>token_invalid</code>, <code>token_expired</code>, <code>token_revoked</code>) és <code>WWW-Authenticate</code> fejléc.</td>
</tr>
<tr>
<td><code>Accept-Language</code></td>
<td>kérés</td>
<td>A válaszok nyelve (<code>App\Support\ApiLocale</code>). Elsődleges, ha a támogatott nyelvek (<code>config('language-selector.locales')</code>: hu, en, de, fr, es) egyikét tartalmazza (a nyelvkód előtagja számít: <code>de-AT</code> a <code>de</code>). Hitelesített kérésnél ennek hiányában a JWT <code>locale</code> claimje, különben az alapértelmezett nyelv (<code>language-selector.default_locale</code>). A user <strong>mentett</strong> nyelvét (<code>users.locale</code>, ezen megy az e-mail és a push) a kérés sosem írja át; a mentésre a <code>PUT /api/v1/account/locale</code> szolgál.</td>
</tr>
<tr>
<td><code>X-App-Platform</code>: <code>ios</code> | <code>android</code></td>
<td>kérés</td>
<td>Az app platformja (az appverzió-ellenőrzéshez).</td>
</tr>
<tr>
<td><code>X-App-Version</code>: semver (<code>1.4.0</code>)</td>
<td>kérés</td>
<td>Az app verziója. Ha kisebb a platform minimumánál (<code>MOBILE_*_MINIMUM_VERSION</code>), a válasz <strong>426 <code>app_update_required</code></strong>, a <code>store_url</code> és a <code>minimum_version</code> mezővel. A fejléc nélküli, vagy értelmezhetetlen értékű kérés átmegy (a minimum termékdöntés, nem biztonsági határ); az előverzió kisebb a kiadásnál, a <code>+build</code> rész nem számít. A <code>GET /api/v1/app/config</code> kivétel, hogy egy elavult app is megkapja a tárhely-URL-t.</td>
</tr>
<tr>
<td><code>X-Firebase-AppCheck</code>: <code>&lt;App Check token&gt;</code></td>
<td>kérés</td>
<td>Az eszköz-hitelesítés tokenje (Firebase App Check: Play Integrity / App Attest), lásd a 2/a. fejezetet. A vendég auth-végpontokon és a pénzbe kerülő végpontokon kell, ha a szerveren az <code>enforce</code> mód él. Az SMS-küldő végpontokhoz és a regisztrációhoz korlátozott felhasználású (limited-use) tokent kérj: azt a szerver egyszer fogadja el.</td>
</tr>
<tr>
<td><code>X-Turnstile-Token</code>: <code>&lt;Turnstile token&gt;</code></td>
<td>kérés</td>
<td>Tartalék Play Integrity / App Attest nélküli eszközökhöz (pl. Google-szolgáltatások nélküli Huawei): az app egy Turnstile WebView-t mutat, és az eredményt ebben a fejlécben küldi. Csak akkor érvényes, ha a szerveren a <code>MOBILE_APP_CHECK_TURNSTILE_FALLBACK</code> be van kapcsolva és a Turnstile titkos kulcsa be van állítva. A token egyszer használatos.</td>
</tr>
<tr>
<td><code>Content-Type: application/json</code></td>
<td>kérés</td>
<td>Törzset hordozó írási kérésnél (POST/PUT/PATCH/DELETE) kötelező; más tartalomtípusra 415 <code>unsupported_media_type</code>. Egyetlen kivétel a <code>POST /api/v1/profile/avatar</code> (<code>multipart/form-data</code>).</td>
</tr>
<tr>
<td><code>Retry-After</code></td>
<td>válasz</td>
<td>429-es válaszban a várakozási idő másodpercben.</td>
</tr>
</tbody>
</table></div>

<h2>2/a. Visszaélés elleni védelem: App Check, JSON-törzs, CORS</h2>
<p>A webes oldalon a vendég-űrlapokat a Turnstile, a honeypot és a <code>bot-block</code> védi; az API-n ezek nincsenek, ezért az API-nak
saját védelme van, három rétegben.</p>
<h3>Eszköz-hitelesítés (<code>api.app-check</code>)</h3>
<p>A <code>App\Http\Middleware\RequireAppCheck</code> a Firebase App Check tokent ellenőrzi (Android: Play Integrity, iOS: App Attest / DeviceCheck).
Az app a tokent az <code>X-Firebase-AppCheck</code> fejlécben küldi. Az ellenőrzés normál esetben <strong>helyi</strong> JWT-ellenőrzés a Google nyilvános kulcsaival
(JWKS), amit a szerver 6 órára fájlban cache-el: kérésenként nincs hálózati hívás. A token <code>app_id</code>-ja a <code>MOBILE_APP_CHECK_APP_IDS</code> egyike kell legyen
(üresen a Firebase-projekt bármelyik appja jó; a projektet a token <code>aud</code> claimje rögzíti).</p>
<p><strong>Módok</strong> (<code>MOBILE_APP_CHECK_MODE</code>):</p>
<ul>
<li><code>off</code> (alap): a middleware nem csinál semmit, nulla I/O.</li>
<li><code>report</code>: ha van fejléc, ellenőriz, de <strong>mindent átenged</strong>. A hiányzó, érvénytelen, ismeretlen app-azonosítójú vagy nem ellenőrizhető tokent a hibajelentőn át jelzi, okonként óránként egyszer (<code>Cache::add</code>), hogy a hibajelentőt ne árassza el. Ez a bevezetés mérő fázisa: megmutatja, hány valódi kliens bukna el.</li>
<li><code>enforce</code>: hiányzó vagy érvénytelen tokenre <strong>403 <code>app_check_failed</code></strong> (az ismert hibaformátumban, a kérés nyelvén). A rutinszerű elutasítást nem jelenti (botforgalom), az infrastruktúra-hibát igen.</li>
</ul>
<p><strong>Infrastruktúra-hiba</strong> (a Google kulcsai elérhetetlenek és nincs cache-elt példány, a replay-hívás elbukott, nincs <code>FIREBASE_CREDENTIALS</code>): <code>enforce</code> módban a kérés <strong>zárva marad</strong> (403) - a nyitott meghibásodás épp egy kiesés idején kapcsolná ki a védelmet -, kivéve érvényes Turnstile-tartalék tokennél. Minden módban jelentjük (<code>[infrastruktúra-hiba]</code>), hogy a tulajdonos tudjon róla. Az app ilyenkor érvényes tokenre is 403-at kaphat: újrapróbálkozás előtt várjon, és a Turnstile-tartalékot ajánlja fel.</p>
<p><strong>Replay-védelem (<code>consume</code>).</strong> A <code>POST /auth/register</code>, <code>/auth/phone/send</code>, <code>/auth/phone/resend</code>, <code>/account/phone</code> és <code>/account/phone/resend</code> a tokent egyszer használatosként ellenőrzi: <strong>+1 Firebase API-hívás</strong> kérésenként, a már felhasznált token elutasított. Ezekhez az app minden kérésre új, korlátozott felhasználású (limited-use) tokent kérjen (<code>getLimitedUseToken()</code>).</p>
<p><strong>Turnstile-tartalék.</strong> Ha az App Check token hiányzik vagy érvénytelen, de az <code>X-Turnstile-Token</code> fejléc érvényes Turnstile-token, a kérés átmegy (a <code>consume</code> végpontokon is: a Turnstile-token eleve egyszer használatos). Csak <code>MOBILE_APP_CHECK_TURNSTILE_FALLBACK=true</code> és beállított <code>TURNSTILE_SECRET_KEY</code> mellett él.</p>
<p><strong>Hol van rajta.</strong></p>
<ul>
<li>A vendég auth-végpontokon: <code>login</code>, <code>register</code>, <code>email/resend</code>, <code>email/verify</code>, <code>password/forgot</code>, <code>password/reset</code>, <code>social/{provider}</code>, <code>social/complete</code>, <code>phone/send|resend|verify|complete</code>, <code>link/send</code>, <code>link/consume</code>.</li>
<li>A bejelentkezett, de pénzbe kerülő végpontokon: <code>POST /account/phone</code>, <code>/account/phone/resend</code> (SMS), <code>POST /auth/confirm/code</code> (e-mail), <code>POST /support/chat</code> (AI), <code>POST /support/tickets</code>.</li>
<li>Nincs rajta: <code>GET /app/config</code>, <code>GET /faq</code>, <code>POST /auth/refresh</code>, <code>/auth/logout</code>, <code>GET /auth/me</code> és minden egyéb végpont.</li>
</ul>
<p>A bejelentkezett végpontokon előbb a hitelesítés (és a megerősítés) dönt, az App Check utána jön. A meglévő IP- és e-mail-cím szerinti korlátok változatlanok. A sorrendet a Laravel middleware-prioritása adja: az IP-nkénti korlát (<code>throttle</code>, <code>throttle.light</code>) az App Check ELŐTT fut, így a Turnstile-tartalék és a replay-ellenőrzés külső hívásai IP-nként korlátosak maradnak (cserébe az elutasított botkérés is a közös, NAT-os IP keretébe számít); az e-mail-címenkénti <code>throttle.email</code> az App Check UTÁN, hogy egy hitelesítetlen bot ne zárhassa ki a cím tulajdonosát (pl. a jelszó-visszaállításból). A sorrendet teszt rögzíti (<code class="doc-ref" title="tests/Feature/Api/AppCheckMiddlewareTest.php">AppCheckMiddlewareTest</code>). A számmal megadott korlátok (<code>max,perc,előtag</code>) mind <code>throttle.light</code>-ot használnak (fix ablak, egyetlen Redis-kör; <code>X-RateLimit-*</code> fejléc nincs, a 429 <code>Retry-After</code> fejléce megmarad); a standard <code>throttle:&lt;név&gt;</code> csak a névvel hivatkozott limitereken (<code>api-login</code>, <code>api-refresh</code>, <code>api-social</code>) maradt, ahol a kliens a fejlécekből is dolgozhat.</p>
<p><strong>Bevezetési terv.</strong> (1) Firebase konzol, App Check: az Android app regisztrálása Play Integrity-vel, az iOS appé App Attesttel (DeviceCheck tartalékkal); (2) az App Check SDK az appokba, a token az <code>X-Firebase-AppCheck</code> fejlécben (a <code>consume</code> végpontokhoz limited-use token); (3) a szerveren <code>MOBILE_APP_CHECK_APP_IDS</code> kitöltése, <code>MOBILE_APP_CHECK_MODE=report</code>, és a hibajelentő figyelése, amíg a hiányzó/érvénytelen jelentések el nem fogynak; (4) a boltokba kikerült, App Check-es buildekre állított <code>MOBILE_*_MINIMUM_VERSION</code> mellett <code>MOBILE_APP_CHECK_MODE=enforce</code>. Az <code>off</code> és <code>report</code> között bármikor lehet váltani, visszaváltás <code>enforce</code>-ból sürgős esetben <code>report</code>-ra.</p>
<h3>JSON-only törzs (<code>RequireJsonBody</code>)</h3>
<p>Az <code>api</code> csoport minden írási kérése (POST/PUT/PATCH/DELETE), amelynek van bemenete (törzs vagy query string), csak <code>application/json</code> (vagy <code>*+json</code>) tartalomtípussal mehet, különben <strong>415 <code>unsupported_media_type</code></strong>. Ez zárja ki a böngészős &bdquo;simple request&rdquo;-eket (egy idegen oldalról, preflight nélkül küldhető űrlap-kódolt POST): az API-ra idegen oldal látogatói böngészőjéből nem lehet hitelesítő adatokat próbálgatni vagy SMS-t, e-mailt küldetni. Egyetlen, névvel felvett kivétel a <code>POST /api/v1/profile/avatar</code> (<code>multipart/form-data</code>; a <code>RequireJsonBody::MULTIPART_ROUTES</code> listája): ehhez JWT kell az <code>Authorization</code> fejlécben, amit egy idegen oldal nem küldhet. A booker-node <code>/api/internal/*</code> hívásai JSON-t küldenek, azokat ez nem érinti.</p>
<h3>CORS</h3>
<p>A <code>config/cors.php</code> <code>paths</code> listája üres: <strong>egyetlen útvonalra sincs CORS-engedély</strong>, a válaszok nem kapnak <code>Access-Control-*</code> fejlécet. A webes felület same-origin hív, a natív appok nem használnak CORS-t, a booker-node és a Stripe szerver-szerver hív. Ha valaha külső böngészős kliens kell, csak a konkrét útvonal és a konkrét származás vehető fel, soha <code>*</code>.</p>

<h2>3. Hibaformátum és hibakódok</h2>
<p>Minden <code>api/*</code> kérés hibája egységes JSON (<code>App\Support\ApiErrorResponse</code>, a <code>bootstrap/app.php</code> exception-renderelője;
a webes kérések válasza nem változik): <code>{"message": "lokalizált szöveg", "error": "snake_case_kod"}</code>. Validációnál ezen felül
<code>"errors": {"mező": ["üzenet"]}</code>. A <code>message</code> a kérés nyelvén van; a kliens a <code>error</code> kódra támaszkodjon.
A hibák továbbra is eljutnak az error-reporterhez (csak a renderelés változott). Az 500-as válasz soha nem tartalmaz részletet, még
<code>APP_DEBUG</code> mellett sem.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>HTTP</th>
<th><code>error</code></th>
<th>Mikor</th>
</tr>
</thead>
<tbody>
<tr><td>401</td><td><code>token_missing</code>, <code>token_invalid</code>, <code>token_expired</code>, <code>token_revoked</code></td><td>A <code>JwtAuthMiddleware</code> hibái. <code>token_expired</code>: frissíts (<code>POST /api/v1/auth/refresh</code>); a többinél jelentkeztesd ki a usert. <code>invalid_grant</code>: a refresh token érvénytelen vagy lejárt (a refresh végponton), jelentkeztesd be újra.</td></tr>
<tr><td>401</td><td><code>unauthenticated</code></td><td>Egyéb hitelesítési hiba.</td></tr>
<tr><td>403</td><td><code>account_suspended</code>, <code>email_not_verified</code>, <code>region_switch_cooldown</code>, <code>region_check_required</code>, <code>legal_acceptance_required</code>, <code>profile_incomplete</code></td><td>A hozzáférési kapuk (lásd lent). A belépésnél (<code>POST /api/v1/auth/login</code>) <code>account_suspended</code>, <code>email_not_verified</code> és <code>mfa_required</code> (admin fiók) is előfordul.</td></tr>
<tr><td>401, 403, 409, 410, 503</td><td><code>invalid_social_token</code> (401), <code>email_not_allowed</code> (403), <code>invalid_verification_link</code> (403), <code>social_email_taken</code> (409), <code>registration_expired</code> (410), <code>social_provider_unavailable</code> (503)</td><td>A 3. fázis végpontjai (regisztráció, aktiválás, közösségi belépés), lásd az 5/c pontot.</td></tr>
<tr><td>403, 409, 410, 429, 502</td><td><code>confirmation_required</code> (403), <code>invalid_login_link</code> (403), <code>phone_reconfirm_unavailable</code> (403), <code>phone_taken</code> (409), <code>last_sign_in_method</code> (409), <code>challenge_expired</code> (410), <code>resend_wait</code> (429), <code>sms_daily_limit</code> (429), <code>confirmation_locked</code> (429), <code>subscription_cancellation_failed</code> (502), <code>apple_revocation_failed</code> (502), <code>account_deletion_failed</code> (500)</td><td>A 4. fázis végpontjai (SMS-es és linkes belépés, megerősítés, fióktörlés, telefonszám), lásd az 5/d pontot. A <code>resend_wait</code> és a <code>confirmation_locked</code> <code>Retry-After</code> fejléccel és <code>retry_after</code> (másodperc) mezővel jön.</td></tr>
<tr><td>403, 409, 422</td><td><code>plan_required</code> (403), <code>like_quota_exceeded</code> (403), <code>match_not_allowed</code> (403), <code>report_not_allowed</code> (403), <code>already_matched</code> (409), <code>cannot_match_self</code> (422), <code>cannot_block_self</code> (422), <code>cannot_report_self</code> (422)</td><td>Az 5. fázis végpontjai (profil, felfedezés, match, hely, biztonság), lásd az 5/e pontot. A <code>plan_required</code> és a <code>like_quota_exceeded</code> link nélküli: az appban nincs fizetés. A <code>like_quota_exceeded</code> válaszában a <code>like_quota</code> (<code>limit</code>, <code>used</code>, <code>remaining</code>, <code>resets_at</code>).</td></tr>
<tr><td>403</td><td><code>forbidden</code></td><td>Egyéb tiltás (policy, a végpont saját szabálya).</td></tr>
<tr><td>404</td><td><code>not_found</code></td><td>Ismeretlen útvonal vagy nem létező erőforrás (a <code>ModelNotFoundException</code> is).</td></tr>
<tr><td>403</td><td><code>app_check_failed</code></td><td>Az eszköz-hitelesítés (App Check) hiányzik, érvénytelen vagy nem ellenőrizhető, <code>enforce</code> módban (lásd a 2/a. fejezetet). Az app frissítsen, a Turnstile-tartalék felajánlható.</td></tr>
<tr><td>415</td><td><code>unsupported_media_type</code></td><td>Törzset hordozó írási kérés nem JSON tartalomtípussal (a 2/a. fejezet).</td></tr>
<tr><td>405</td><td><code>method_not_allowed</code></td><td>Rossz HTTP-metódus.</td></tr>
<tr><td>422</td><td><code>validation_failed</code></td><td>Érvénytelen bemenet, <code>errors</code> mezővel.</td></tr>
<tr><td>426</td><td><code>app_update_required</code></td><td>Az app verziója kisebb a minimumnál (<code>store_url</code>, <code>minimum_version</code>).</td></tr>
<tr><td>429</td><td><code>too_many_requests</code></td><td>Túllépett kérésszám, <code>Retry-After</code> fejléccel.</td></tr>
<tr><td>503</td><td><code>sms_temporarily_unavailable</code></td><td>A globális SMS-megszakító működésbe lépett (<code>POST /auth/phone/send|resend</code>, <code>/account/phone</code>, <code>/account/phone/resend</code>): az összes SMS óránkénti vagy napi felső korlátja elfogyott, nem ment SMS. <code>Retry-After: 900</code>. Az app ajánlja fel az e-mailes belépést.</td></tr>
<tr><td>500</td><td><code>server_error</code></td><td>Váratlan hiba, részletek nélkül.</td></tr>
<tr><td>egyéb</td><td><code>bad_request</code>, <code>conflict</code>, <code>payload_too_large</code>, <code>unsupported_media_type</code>, <code>service_unavailable</code>, <code>request_failed</code></td><td>A HTTP-státuszból képzett általános kódok.</td></tr>
</tbody>
</table></div>

<h2>4. Hozzáférési kapuk (<code>api.gates</code>)</h2>
<p>A funkció-végpontok a hitelesítés után az <code>api.gates</code> middleware-en (<code>EnsureApiAccessGates</code>) is átmennek. Ugyanazok a szabályok,
mint a webes <code>Ensure*</code> middleware-eké, <strong>ugyanabból a kódból</strong> (<code>App\Services\AccessGateService</code>), de átirányítás helyett 403 és
gépi hibakód. A válasz nem tartalmaz linket: a teendőt az app tudja. A kapuk <strong>friss adatból</strong> döntenek (a JWT-claimekből épített részleges user
nem jó): a middleware a user teljes modelljét a webes guarddal azonos, cache-elt és invalidált user-providerből tölti be (<code>auth_user:{id}</code>), és ezt
állítja be az authentikált userré is, a kapuk pedig a webessel azonos cache-elt olvasásokat használják (<code>Profile::cachedByUserId()</code>,
<code>UserRegion::cached()</code>, a publikált jogi dokumentumok cache-e). Egy törölt user tokenjére 401 <code>token_invalid</code> a válasz.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Sorrend</th>
<th><code>error</code></th>
<th>Szabály (a webes megfelelő)</th>
</tr>
</thead>
<tbody>
<tr><td>1</td><td><code>account_suspended</code></td><td>A fiók fel van függesztve (<code>suspended_at</code>), <code>EnsureAccountNotSuspended</code>. A fellebbezés a weboldalon marad.</td></tr>
<tr><td>2</td><td><code>email_not_verified</code></td><td>Az e-mail-cím nincs megerősítve, <code>EnsureEmailIsVerified</code>.</td></tr>
<tr><td>3</td><td><code>region_switch_cooldown</code></td><td>"Impossible travel": a user utoljára megerősített infra-régiója más, és a váltás óta nem telt el a <code>REGION_SWITCH_COOLDOWN_MINUTES</code>, <code>EnsureRegionSwitchCooldown</code>. A régió rögzítése itt is megtörténik, mint a weben. A válasz a <code>retry_at</code> (ISO 8601, a várakozás vége) és a <code>retry_after_seconds</code> (hátralévő másodpercek, felfelé kerekítve) mezőt is tartalmazza, a webes <code>region-guard.blocked</code> oldal <code>availableAt</code> értékével azonos számításból (<code>AccessGateService::regionSwitchAvailableAt()</code>).</td></tr>
<tr><td>4</td><td><code>region_check_required</code></td><td>A kérés országa nincs a user alap- vagy ideiglenes régiójában, <code>EnsureLegalCompliance</code>.</td></tr>
<tr><td>5</td><td><code>legal_acceptance_required</code></td><td>Van elfogadandó jogi dokumentum (adatkezelési tájékoztató, a régió ÁSZF-je, marketing-hozzájárulás új verziója).</td></tr>
<tr><td>6</td><td><code>profile_incomplete</code></td><td>A profil nincs kitöltve, <code>EnsureProfileIsComplete</code>.</td></tr>
</tbody>
</table></div>
<p><strong>Kivételek:</strong> a webes kivétel-listák (route-nevek) helyett az API-n a route kér kivételt:
<code>EnsureApiAccessGates::skipping(AccessGate::ProfileIncomplete, ...)</code>. A profilkitöltő, a jogi elfogadó és hasonló, a kapu feloldására szolgáló
végpontok így kérhetik a megfelelő kapu kihagyását. Az <code>auth.*</code> végpontok (belépés, frissítés, kijelentkezés, <code>me</code>) szándékosan kapu nélküliek:
az app ezekkel jut el odáig, hogy a kapu hibakódját egyáltalán lássa. Az admin MFA-kapu az API-n nincs: MFA-köteles admin fiók nem kap tokent.</p>

<h2>5. Végpontok</h2>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Végpont</th>
<th>Névvel</th>
<th>Hitelesítés</th>
<th>Throttle</th>
<th>Leírás</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>GET /api/v1/app/config</code></td>
<td><code>api.v1.app.config</code></td>
<td>nincs (publikus)</td>
<td><code>throttle.light:60,1</code> (mint a hasonló webes olvasó-végpont, a <code>GET /location/cities</code>)</td>
<td>Az app indulási konfigurációja: platformonként <code>minimum_version</code>, <code>latest_version</code>, <code>store_url</code> (üres: <code>null</code>); <code>login_methods</code> (<code>password</code>, <code>email_link</code>, <code>sms</code>, <code>google</code>, <code>facebook</code>, <code>apple</code>: a <code>config/login.php</code> kapcsolóiból és a mobilappra érvényes feltételekből, <code>LoginMethods::isEnabledForApp()</code>: Google - van natív vagy webes kliens-azonosító, Facebook - app-azonosító és -titok, Apple - Bundle ID és aláíró kulcs); <code>locales</code> és <code>default_locale</code>; <code>urls</code> (webes URL-ek): <code>terms</code> (ÁSZF), <code>privacy_policy</code>, <code>support</code>, <code>appeal</code> (a felfüggesztett user nem kap tokent, ezért a fellebbezéshez a webre kell küldeni), <code>impressum</code>. Nincs benne ár, vásárlási vagy előfizetés-kezelő link (az App Store / Google Play a vásárlásra mutató külső linket kifogásolhatja). Nyilvános cache-fejléc (<code>max-age=60</code>), adatbázis-lekérdezés nélkül.</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/login</code></td>
<td><code>api.v1.auth.login</code></td>
<td>nincs</td>
<td><code>throttle:api-login</code> + email/IP zárolás</td>
<td>E-mail + jelszó, token-pár. Lásd az <a href="{{ route('admin.docs.auth') }}">{{ __('admin-docs.pages.auth.title', [], 'hu') }}</a> oldalt.</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/refresh</code></td>
<td><code>api.v1.auth.refresh</code></td>
<td>refresh token</td>
<td><code>throttle:api-refresh</code></td>
<td>Új token-pár, a refresh token forgatásával.</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/register</code></td>
<td><code>api.v1.auth.register</code></td>
<td>nincs</td>
<td><code>throttle.light:5,1</code> (mint a webes <code>/register</code>) + <code>throttle.email</code> 10/óra</td>
<td>Jelszavas regisztráció: <code>email</code>, <code>password</code>, <code>password_confirmation</code>, <code>country_code</code>, a jogi mezők (<code>terms</code>, opcionálisan <code>marketing_consent</code>). Szabályok és fiók-létrehozás a webessel közös (<code>UserRegistrationService</code>), Turnstile és honeypot nélkül (helyette replay-védett App Check). 201, <strong>token nélkül</strong>: <code>{status: verification_required, message, email}</code>; az aktiváló levél már úton van. Lásd az 5/c pontot.</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/email/resend</code></td>
<td><code>api.v1.auth.email.resend</code></td>
<td>nincs</td>
<td><code>throttle.light:6,1</code> + <code>throttle.email</code> 5/óra</td>
<td>Új aktiváló levél e-mail-cím alapján (<code>email</code>). A válasz mindig ugyanaz (200, <code>verification_email_requested</code>), akár létezik a fiók, akár nem, akár aktiválva van már.</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/email/verify</code></td>
<td><code>api.v1.auth.email.verify</code></td>
<td>az aláírt link (+ jelszó)</td>
<td><code>throttle.light:6,1</code> + fiókonként 5 hibás jelszó / 15 perc</td>
<td>A levél linkjének paraméterei: <code>id</code>, <code>hash</code>, <code>expires</code>, <code>signature</code>; jelszavas fióknál még <code>password</code>. Lásd az 5/c pontot (miért kell a jelszó).</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/password/forgot</code></td>
<td><code>api.v1.auth.password.forgot</code></td>
<td>nincs</td>
<td><code>throttle.light:5,1</code> (mint a webes) + <code>throttle.email</code> 5/óra</td>
<td><code>email</code>. A válasz mindig ugyanaz (200, <code>password_reset_requested</code>).</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/password/reset</code></td>
<td><code>api.v1.auth.password.reset</code></td>
<td>a levélbeli token</td>
<td><code>throttle.light:10,1</code> + <code>throttle.email</code> 10/óra</td>
<td><code>token</code>, <code>email</code> (vagy a link <code>encrypted_email</code> paramétere), <code>password</code>, <code>password_confirmation</code>. Nem léptet be; visszavonja a refresh tokeneket. Lásd az 5/c pontot.</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/social/{provider}</code></td>
<td><code>api.v1.auth.social.login</code></td>
<td>a provider tokenje</td>
<td><code>throttle:api-social</code> (30/perc IP-nként)</td>
<td><code>google</code>, <code>facebook</code> vagy <code>apple</code>, natív SDK-tokennel. Kikapcsolt provider: 404. Válasz: <code>status: authenticated</code> (token-pár) vagy <code>registration_incomplete</code>. Lásd az 5/c pontot.</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/social/complete</code></td>
<td><code>api.v1.auth.social.complete</code></td>
<td>a <code>registration_token</code></td>
<td><code>throttle.light:5,1</code> (mint a webes <code>/register/social/complete</code>)</td>
<td>A közösségi regisztráció befejezése: <code>registration_token</code> + a webes űrlap mezői. 201. Lásd az 5/c pontot.</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/phone/send</code></td>
<td><code>api.v1.auth.phone.send</code></td>
<td>nincs</td>
<td><code>throttle.light:5,10</code> (mint a webes <code>/login/phone</code>; <code>bot-block</code> nélkül)</td>
<td><code>phone</code> (E.164 vagy nemzeti formátum), opcionálisan <code>country_code</code> (a nemzeti formátum értelmezéséhez). 200 <code>{challenge_id, resend_after}</code>. Lásd az 5/d pontot.</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/phone/resend</code></td>
<td><code>api.v1.auth.phone.resend</code></td>
<td>a <code>challenge_id</code></td>
<td><code>throttle.light:5,10</code></td>
<td><code>challenge_id</code>. Új kód ugyanarra a számra. 200 <code>{challenge_id, resend_after}</code>; várakozás alatt 429 <code>resend_wait</code>.</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/phone/verify</code></td>
<td><code>api.v1.auth.phone.verify</code></td>
<td>a <code>challenge_id</code> + a kód</td>
<td><code>throttle.light:10,1</code></td>
<td><code>challenge_id</code>, <code>code</code>. Válasz <code>status</code>: <code>authenticated</code> (token-pár), <code>registration_incomplete</code> (új szám, <code>registration_token</code>), <code>email_confirmation_required</code> (régóta nem igazolt szám). Lásd az 5/d pontot.</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/phone/complete</code></td>
<td><code>api.v1.auth.phone.complete</code></td>
<td>a <code>registration_token</code></td>
<td><code>throttle.light:5,1</code> (mint a webes <code>/register/phone/complete</code>)</td>
<td>A telefonos regisztráció befejezése: <code>registration_token</code> + a webes űrlap mezői (<code>name</code>, <code>email</code>, <code>birthdate</code>, <code>gender</code>, <code>country_code</code>, jogi mezők). 201 <code>verification_required</code> <code>activation_token</code>-nel, token-pár nélkül.</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/link/send</code></td>
<td><code>api.v1.auth.link.send</code></td>
<td>nincs</td>
<td><code>throttle.light:6,1</code> (mint a webes <code>/login/link</code>) + <code>throttle.email</code> 10/óra</td>
<td><code>email</code>. 200 <code>{challenge_id, resend_after}</code>, akár van ilyen fiók, akár nincs; címenként 60 másodpercenként egy link (429 <code>resend_wait</code>).</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/link/consume</code></td>
<td><code>api.v1.auth.link.consume</code></td>
<td>a levélbeli token</td>
<td><code>throttle.light:10,1</code> (mint a webes link-beváltás)</td>
<td><code>token</code> (64 karakter, a link utolsó útvonalszegmense), opcionálisan <code>challenge_id</code>. Token-pár (<code>status: authenticated</code>, <code>removed_sign_in_methods</code>, <code>linked_provider</code>: a Facebook-belépés <code>challenge_id</code>-jével megerősített összekötés, különben <code>null</code>). Lásd az 5/d pontot.</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/confirm</code></td>
<td><code>api.v1.auth.confirm</code></td>
<td>strict + <code>api.gates</code> (a profil- és az aktiválás-kapu nélkül)</td>
<td><code>throttle.light:6,10</code> (mint a webes <code>password.confirm</code>)</td>
<td><code>password</code> (jelszavas usernél) vagy <code>code</code> (jelszó nélkülinél). 200 <code>{confirmation_token, expires_in}</code>. Lásd az 5/d pontot.</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/confirm/code</code></td>
<td><code>api.v1.auth.confirm.code</code></td>
<td>strict + <code>api.gates</code> (mint fent)</td>
<td><code>throttle.light:6,1</code></td>
<td>E-mailes megerősítő kód a jelszó nélküli usernek: 200 <code>{status: confirmation_code_sent, message, resend_after}</code>. Jelszavas usernél 404. Újraküldési várakozás: 429 <code>resend_wait</code>.</td>
</tr>
<tr>
<td><code>DELETE /api/v1/account</code></td>
<td><code>api.v1.account.destroy</code></td>
<td>strict + <code>api.gates</code> (mint fent) + <code>api.confirmed</code></td>
<td><code>throttle.light:10,60</code></td>
<td><code>acknowledge_deletion</code> (kötelező, igaz). 204. Lásd az 5/d pontot.</td>
</tr>
<tr>
<td><code>POST /api/v1/account/phone</code></td>
<td><code>api.v1.account.phone.send</code></td>
<td>strict + <code>api.gates</code> (mint fent) + <code>api.confirmed</code></td>
<td><code>throttle.light:5,10</code></td>
<td>Telefonszám hozzáadása: <code>phone</code> (+ <code>country_code</code>). 200 <code>{challenge_id, resend_after}</code>.</td>
</tr>
<tr>
<td><code>POST /api/v1/account/phone/resend</code></td>
<td><code>api.v1.account.phone.resend</code></td>
<td>mint fent</td>
<td><code>throttle.light:5,10</code></td>
<td><code>challenge_id</code>. Új kód ugyanarra a számra.</td>
</tr>
<tr>
<td><code>POST /api/v1/account/phone/verify</code></td>
<td><code>api.v1.account.phone.verify</code></td>
<td>mint fent</td>
<td><code>throttle.light:10,1</code></td>
<td><code>challenge_id</code>, <code>code</code>. 200 <code>{status: phone_added}</code>; másik fiók száma: 409 <code>phone_taken</code> (csak a kód ellenőrzése után derül ki, mint a weben).</td>
</tr>
<tr>
<td><code>DELETE /api/v1/account/phone</code></td>
<td><code>api.v1.account.phone.destroy</code></td>
<td>mint fent</td>
<td>-</td>
<td>204. Az utolsó belépési mód nem törölhető: 409 <code>last_sign_in_method</code> (<code>User::hasSignInMethodBesides()</code>). Az SMS-belépés kapcsolójától függetlenül elérhető.</td>
</tr>
<tr>
<td><code>PUT /api/v1/account/locale</code></td>
<td><code>api.v1.account.locale.update</code></td>
<td>strict (kapu nélkül)</td>
<td><code>throttle.light:20,1</code></td>
<td><code>locale</code> (hu, en, de, fr, es). 204. A mentett nyelvet (<code>users.locale</code>: az e-mailek és a push nyelve) állítja, a webes <code>SwitchLanguageController</code> megfelelője. A kérés nyelvét (<code>Accept-Language</code>) nem érinti. Kapu nélküli, hogy a kapuk által elzárt user nyelve is állítható legyen.</td>
</tr>
<tr>
<td><code>POST /api/v1/auth/logout</code></td>
<td><code>api.v1.auth.logout</code></td>
<td>strict</td>
<td>-</td>
<td>Kijelentkezés. Opcionális mezők: <code>all_devices</code> (minden eszköz refresh tokenje visszavonva, és a user összes iOS/Android push-tokenje törölve), <code>push_token</code> (az eszköz FCM-tokenje, törlődik, ha a useré). A push-token takarítása best-effort: a DynamoDB hibája nem buktatja a kijelentkezést.</td>
</tr>
<tr>
<td><code>GET /api/v1/auth/me</code></td>
<td><code>api.v1.auth.me</code></td>
<td>strict</td>
<td>-</td>
<td>A token claimjeiből a user alapadatai (<code>CurrentUserResource</code>, adatbázis nélkül).</td>
</tr>
<tr>
<td><code>GET /api/v1/realtime/token</code></td>
<td><code>api.v1.realtime.token</code></td>
<td>strict + <code>api.gates</code> (a profil-kapu nélkül)</td>
<td><code>throttle.light:30,1</code> (mint a webes <code>GET /chat/realtime-token</code>)</td>
<td>A booker-node websocket-belépője: <code>{token, expires_at, ws_url}</code> (<code>RealtimeTokenResource</code>, <code>Cache-Control: no-store</code>). Ugyanaz a logika, mint a webes végponté (<code>RealtimeSessionService</code>): a token kiadása és a matchelt partnerek presence-listájának (<code>watchable</code>) frissítése; a token aláírt <code>client</code> claimje <code>app</code> (a webes végponté <code>web</code>): ebből tudja a booker-node, hogy az app-csatornákra iratkoztassa a kapcsolatot (lásd az <code>app_state</code> üzenetet az 5/a pontban); a presence-írás hibája nem akadályozza a kiadást. Ha a real-time réteg nincs beállítva: 503, <code>error: realtime_unavailable</code> (az app HTTP-pollozásra vált). A webhez hasonlóan a profilkitöltést nem kéri.</td>
</tr>
<tr>
<td><code>POST /api/v1/devices/push-token</code></td>
<td><code>api.v1.devices.push-token.store</code></td>
<td>strict + <code>api.gates</code> (a profil-kapu nélkül)</td>
<td><code>throttle.light:20,60</code> (mint a webes <code>POST /push/subscribe</code>)</td>
<td>Body: <code>token</code> (FCM, legfeljebb 512 karakter), <code>platform</code> (<code>ios</code> vagy <code>android</code>). 204. Ugyanabba a <code>fcm_tokens</code> DynamoDB-táblába ír, mint a böngésző (<code>DynamoFcmToken::register()</code>); egy már másnál regisztrált tokent átvesz.</td>
</tr>
<tr>
<td><code>DELETE /api/v1/devices/push-token</code></td>
<td><code>api.v1.devices.push-token.destroy</code></td>
<td>strict (kapu nélkül)</td>
<td><code>throttle.light:20,60</code></td>
<td>Body: <code>token</code> (a <code>platform</code> elhagyható). 204, idempotens; másik user tokenjét nem törli. Kapu nélküli, hogy egy felfüggesztett vagy jogi elfogadásra váró user appja is le tudja venni az eszközét.</td>
</tr>
</tbody>
</table></div>

<h2>5/a. Push-értesítések (FCM)</h2>
<p>A push <strong>kliens-osztályonként</strong> (web / app) akkor megy ki, ha az esemény az osztály számára élőben (websocketen) nem jutott el, és az osztály nem pollozó-online
(<code>OfflinePushDispatcher</code>, lásd a <a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a> oldal 3.5 pontját). Az app osztályának
csak az <strong>előtérben</strong> lévő app számít élőnek: egy nyitva felejtett böngészőlap tehát nem nyomja el a telefon pushát, a háttérbe tett app pedig a sajátját nem
(lásd lent az <code>app_state</code> websocket-üzenetet); a küldést az <code>external</code> queue
<code>SendChatPushJob</code>/<code>SendNotificationPushJob</code> jobja végzi a <code>PushNotificationService</code>-szel. A címzett tokenjei <strong>platformonként
csoportosítva</strong> kapnak külön multicastot, a platformnak megfelelő csomagolással (az egyik platform hibája nem akadályozza a többit; az érvénytelen/ismeretlen
tokeneket a küldés törli). A platform nélküli (régi) token webesnek számít.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Platform</th>
<th>Csomagolás</th>
</tr>
</thead>
<tbody>
<tr><td><code>web</code></td><td><code>WebPushConfig</code> (magas sürgősség); a <code>data</code>-ban az <code>url</code> is (a böngésző erre navigál).</td></tr>
<tr><td><code>android</code></td><td><code>AndroidConfig</code>: chatnél magas, egyébként normál prioritás; <code>notification.channel_id</code> a configból (<code>services.firebase.android_channels</code>: <code>chat</code> és <code>default</code>); chatnél a <code>match_id</code> a <code>collapse_key</code> és a <code>notification.tag</code> (a beszélgetés értesítései egymást váltják).</td></tr>
<tr><td><code>ios</code></td><td><code>ApnsConfig</code>: <code>apns-priority: 10</code>, alapértelmezett hang; <code>thread-id</code> (chatnél a <code>match_id</code>, egyébként az értesítés típusa) és chatnél <code>apns-collapse-id</code> = <code>match_id</code>; <code>badge</code>, lásd lent.</td></tr>
</tbody>
</table></div>
<p><strong>A <code>data</code> app-semleges</strong> (csupa string): új üzenetnél <code>type=new_message</code>, <code>match_id</code>, <code>sender_id</code>; egyéb értesítésnél
<code>type</code> (az értesítés típusa, pl. <code>new_match</code>, <code>admin_message</code>) és <code>notification_id</code> (a <code>notifications</code> tábla <code>sort_key</code>-je).
Az <code>url</code> csak a webes tokenekhez kerül; a natív app a típusból és az azonosítókból navigál.</p>
<p><strong>iOS-badge:</strong> az ikonra a <em>chat-olvasatlan + értesítés-olvasatlan</em> összeg kerül (<code>UnreadCountsService</code>, ugyanaz az MGET, mint a webes
<code>GET /unread-counts</code>). Olcsó: a chat-számláló a küldéskor már frissült (egy Redis-olvasás), az értesítés-számláló hiányakor egyetlen DynamoDB Query számolja újra és
cache-eli. Csak iOS-tokennel rendelkező címzettnél, a háttérben (queue) fut; hiba esetén badge nélkül megy a push. Kikapcsolható: <code>FIREBASE_IOS_BADGE=false</code>.
A beszélgetésenkénti összevonás (<code>chat.push_coalesce_seconds</code>) miatt az ablakon belüli további üzenetnél nincs új push, így a badge az app megnyitásáig az első push
értékén maradhat; az app megnyitáskor úgyis a <code>GET /unread-counts</code>-ot kérdezi, és ő állítja a badge-et.</p>
<p><strong>Előtér/háttér jelzés (websocket).</strong> A booker-node websocketjén (<code>ws_url</code>, <code>?token=</code> a <code>GET /realtime/token</code> válaszából) az app két üzenetet használ:
<code>{"type":"app_state","state":"background"}</code> (az app háttérbe kerül) és <code>{"type":"app_state","state":"foreground"}</code> (visszatér); kapcsolódáskor alapból előtérben van.
Háttérben a szerver leiratkoztatja az app-csatornákról (a socket nyitva maradhat), így az esemény a telefonra pushként megy; előtérbe váltáskor visszairatkoztatja, és
<code>{"type":"app_state_ack","state":"foreground"}</code>-tal visszaigazolja. Az <strong>ack után</strong> az app szinkronizáljon a REST-ről (chat <code>?after=</code>, <code>GET /notifications</code>,
<code>GET /unread-counts</code>) a háttérben kapott eseményekért. Az állapotot a háttérbe váltáskor azonnal el kell küldeni (iOS-en a felfüggesztés előtti rövid ablakban); ha a jelzés
elmarad, a szerver ping/pong észlelése (kb. 30-60 mp) bontja a kapcsolatot, és a push addig is elmaradhat. Webes kapcsolat az <code>app_state</code>-et hibával utasítja el. A döntés osztályonkénti,
nem eszközönkénti: két telefon közül az egyik előtérben marad, akkor a másik sem kap pusht. Aktív webes kliens mellett a telefon alapból kap pusht
(<code>PUSH_MOBILE_WHEN_WEB_ACTIVE=false</code> kikapcsolja).</p>

<h2>5/b. Mélylinkek (Universal Links / App Links)</h2>
<p>Két publikus, session és süti nélküli, átirányítás nélküli JSON-fájl (<code>WellKnownController</code>; a <code>web</code> middleware-csoport egésze lemarad róluk,
<code>Cache-Control: public, max-age=3600</code>). Ha a platform adatai hiányosak, a fájl <strong>404</strong>, a böngészős működés ettől nem változik.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Névvel</th>
<th>Tartalom</th>
</tr>
</thead>
<tbody>
<tr><td><code>GET /.well-known/apple-app-site-association</code></td><td><code>well-known.apple-app-site-association</code></td><td><code>applinks.details[0]</code>: <code>appIDs</code> = <code>IOS_TEAM_ID.IOS_BUNDLE_ID</code>, <code>components</code> = a lenti útvonalak.</td></tr>
<tr><td><code>GET /.well-known/assetlinks.json</code></td><td><code>well-known.assetlinks</code></td><td>Digital Asset Links: <code>handle_all_urls</code>, <code>ANDROID_PACKAGE_NAME</code>, <code>ANDROID_SHA256_CERT_FINGERPRINTS</code>.</td></tr>
</tbody>
</table></div>
<p>Az appnak átadott útvonalak (<code>config/mobile.php</code> <code>deep_links.paths</code>): <code>/email/verify/*</code> (e-mail-aktiválás), <code>/password/reset/*</code>
(jelszó-visszaállítás), <code>/login/link/*</code> (belépő link), <code>/account/email/confirm/*</code> (e-mail-csere megerősítése), <code>/qr/accept/*</code> (QR-meghívó).
Minden más link a böngészőben nyílik. Androidon az útvonal-szűrést az app manifestjének intent-filterében kell megismételni (az <code>assetlinks.json</code> csak a
domain-app kapcsolatot igazolja). Az <code>apple-app-site-association</code> az Apple CDN-jén át is cache-elődik (frissítés akár napok); a CloudFront/ALB nem
irányíthatja át a <code>/.well-known</code> útvonalakat (lásd a todo oldalt).</p>

<h2>5/c. Regisztráció, aktiválás, jelszó, közösségi belépés</h2>
<p>A végpontok a webes megfelelőik szabályait követik (<code>Auth\RegisterController</code>, <code>VerificationController</code>, <code>ForgotPasswordController</code>,
<code>ResetPasswordController</code>, <code>SocialLoginController</code>); a közös rész service-ben van (<code>UserRegistrationService</code>, <code>PasswordResetService</code>,
<code>ApiAuthSessionService</code>, <code>MobileSocialLoginService</code>), ahol a web sessiont használ, ott az API stateless megfelelőt (aláírt link, registration_token). Turnstile
az API-n nincs: helyette az eszköz-hitelesítés (<code>api.app-check</code>, 2/a. fejezet), és minden vendég-végpont IP-nkénti ÉS e-mail-címenkénti, IP-független korlátot kap (<code>throttle.email</code>, <code>ThrottleByEmail</code>), a belépés pedig
címenkénti zárat is (20 hibás próba / 15 perc, bárhonnan; kompromisszum: a cím ismerője ideiglenesen zárolhatja az API-s belépést, a weben nem).</p>

<h3>Regisztráció és aktiválás</h3>
<ul>
<li><strong>Regisztráció:</strong> 201 <code>{status: verification_required, message, email}</code>, token nélkül - az aktiválatlan fiók nem léphet be (a belépés
<code>email_not_verified</code>-del utasít el). A <code>locale</code> a kérés nyelvéből (<code>Accept-Language</code>) jön.</li>
<li><strong>Aktiváló link:</strong> a levél a webes <code>/email/verify/{id}/{hash}?expires=..&amp;signature=..</code> linket tartalmazza, amit a 2. fázis universal linkje
nyit meg az appban; az app a négy paramétert küldi a <code>POST /auth/email/verify</code>-nak. Az aláírást és a lejáratot a szerver a webes <code>signed</code>
middleware-rel azonos módon ellenőrzi; minden hibás link (aláírás, lejárat, ismeretlen fiók, eltérő hash) ugyanazt a 403 <code>invalid_verification_link</code>
választ kapja.</li>
<li><strong>Jelszó az aktiváláshoz:</strong> a webes link csak a fiókkal belépett sessionben aktivál (<code>VerificationController::verify()</code> indoklása: a fiókot az aktiválja,
aki a belépési módot ÉS a postafiókot is birtokolja - különben az idegen címre regisztrált fiókot a cím tulajdonosa aktiválhatná, és a regisztráló megtartaná a hozzáférést). Az
API-n aktiválatlan user nem léphet be, ezért a jelszavas fióknál a <code>password</code> mező bizonyítja az első felet (hibás/hiányzó: 422; 5 hiba után 15 percre 429). A jelszó nélküli
(social, SMS) aktiválatlan fiók aktiválása <strong>átvétel</strong> (<code>UnverifiedAccountClaimService</code>, mint a belépő linknél és a jelszó-visszaállításnál): a többi belépési módja
törlődik. Már aktivált fióknál idempotens 200.</li>
</ul>

<h3>Jelszó-visszaállítás</h3>
<p>A levél a webes <code>/password/reset/{token}?encrypted_email=..</code> linkjét tartalmazza (universal link). Az app a <code>token</code>-t és az <code>encrypted_email</code>-t
küldheti a <code>POST /auth/password/reset</code>-nek (az <code>email</code> helyett; a szerver bontja ki), így a usernek nem kell újra beírnia a címét. A közös lépések
(<code>PasswordResetService</code>): aktiválatlan fiók átvétele, jelszócsere, a webes sessionök érvénytelenítése, a <code>PasswordReset</code> esemény (visszavonja a refresh tokeneket),
értesítő levél. <strong>Nem léptet be</strong>: az app az új jelszóval jelentkezik be. Hibás/lejárt token és ismeretlen cím: ugyanaz a 422 (<code>token</code> mező).</p>

<h3>Közösségi belépés (natív SDK-tokennel)</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Provider</th>
<th>Body</th>
<th>Ellenőrzés</th>
</tr>
</thead>
<tbody>
<tr><td><code>google</code></td><td><code>id_token</code></td><td>Az ID token aláírása a Google JWKS-ével (<code>firebase/php-jwt</code>), <code>iss</code> = <code>accounts.google.com</code>, <code>aud</code> = a configban felsorolt iOS-, Android- és web kliens-azonosítók egyike (<code>GOOGLE_IOS_CLIENT_ID</code>, <code>GOOGLE_ANDROID_CLIENT_ID</code>, <code>GOOGLE_CLIENT_ID</code>), lejárat, <code>email_verified</code>. A név nem kerül átvételre (mint a weben).</td></tr>
<tr><td><code>facebook</code></td><td><code>access_token</code></td><td>Graph API <code>debug_token</code>: érvényes, felhasználói token, és a MI appunké (<code>app_id</code>); utána a Socialite <code>userFromToken</code> (<code>appsecret_proof</code>-fal).</td></tr>
<tr><td><code>apple</code></td><td><code>identity_token</code>, <code>nonce</code>, <code>authorization_code</code>, opcionálisan <code>name</code></td><td>Az identity token aláírása az Apple JWKS-ével, <code>iss</code> = <code>appleid.apple.com</code>, <code>aud</code> = a Bundle ID, <strong>nonce</strong> (a token <code>nonce</code> claimje a nyers nonce vagy annak SHA-256 hexe; egy nonce egyszer használható, a replay 401), lejárat. Az <code>authorization_code</code>-ot az Apple token-végpontján váltjuk be (kliens-titok: a Team ID/Key ID/.p8 kulccsal ES256-tal aláírt JWT, <code>AppleClientSecret</code>), és a kapott <code>sub</code>-nak egyeznie kell; a kapott <strong>Apple refresh tokent titkosítva</strong> tároljuk (<code>social_accounts.refresh_token</code> + <code>refresh_token_client_id</code>), mert fióktörléskor vissza kell vonni (<code>AppleAuthService::revokeRefreshToken()</code>; a fióktörlés és a webes Fiók oldali leválasztás vonja vissza, lásd az 5/d pontot). A név csak az első belépéskor jön, a kliens küldi (a <code>registration_incomplete</code> válasz <code>name</code> mezője csak javaslat az űrlaphoz). A privát relay e-mail-cím érvényes, igazolt cím.</td></tr>
</tbody>
</table></div>
<p>A JWKS-ek cache-eltek (<code>login.social_app.jwks_ttl_minutes</code>, alapérték 6 óra); ismeretlen <code>kid</code>-nél egyszer újra lekérjük (kulcscsere). Ha a JWKS nem kérhető le, 503
<code>social_provider_unavailable</code> (nem 401: a token érvényessége nem dönthető el).</p>
<p><strong>A döntési szabályok a weben-ével azonosak</strong> (<code>MobileSocialLoginService</code>):</p>
<ul>
<li><strong>Ismert provider-fiók:</strong> belépés (<code>status: authenticated</code>, a <code>TokenPairResource</code> mezői + <code>removed_sign_in_methods</code>). Felfüggesztett fióknál 403
<code>account_suspended</code>, aktiválatlannál 403 <code>email_not_verified</code>. Az Apple refresh tokenje minden belépéskor frissül.</li>
<li><strong>Meglévő fiók ugyanazzal a provider által igazolt címmel:</strong> Google és Apple esetén a provider-fiók a meglévőhöz kötődik és belép; aktiválatlan fióknál <strong>átvétel</strong> (a
fiók többi belépési módja törlődik, a <code>removed_sign_in_methods</code> listázza, mint a web figyelmeztetése). <strong>Facebooknál</strong> a web a cím tulajdonosának belépő linkes megerősítését kéri (<code>PendingSocialLinkService</code>), ami ahhoz a böngésző-sessionhöz kötött, amelyben a belépést indították. Az API-n ennek a <code>challenge_id</code> felel meg:
200 <code>{status: email_confirmation_required, message, challenge_id}</code>, a cím tulajdonosának belépő link megy, az összekötendő Facebook-fiók a cache-ben vár a <code>challenge_id</code> alatt (a link élettartamáig). Az app a linket (universal link) a <code>POST /auth/link/consume</code>-nak adja
a <code>challenge_id</code>-vel: ez beléptet ÉS összeköt (<code>linked_provider: facebook</code>). <code>challenge_id</code> nélkül (másik eszközön megnyitott link) csak beléptet, összekötés nélkül - így egy idegen Facebook-fiókkal indított kísérlet a cím tulajdonosának kattintásával sem kötődik a fiókhoz.
Felfüggesztett fióknál 403, nincs levél. Kikapcsolt belépő linknél a web "belépő link kikapcsolva" ágával egyező 409 <code>social_email_taken</code> a válasz (belépés a korábbi móddal, majd összekötés a Fiók oldalon).</li>
<li><strong>Foglalt, de a provider által nem igazolt cím:</strong> 409 <code>social_email_taken</code>. Tiltólistás cím: 403 <code>email_not_allowed</code>.</li>
<li><strong>Új user:</strong> 200 <code>{status: registration_incomplete, registration_token, registration_token_expires_in, email, email_required, name}</code>. Az <code>email</code> a provider
címe (<code>null</code> és <code>email_required: true</code>, ha nem adott). A token véletlen, 15 percig érvényes (<code>login.social_app.registration_ttl_minutes</code>), a Redis cache-ben
titkosítva él (a webes session megfelelője), egyszer használható.</li>
<li><strong>Befejezés</strong> (<code>POST /auth/social/complete</code>): <code>registration_token</code>, <code>name</code>, <code>birthdate</code>, <code>gender</code>, <code>country_code</code>, a jogi
mezők, és <code>email</code>, ha a provider nem adott. 201. Igazolt cím esetén <code>status: authenticated</code> (token-pár), ha a user adta meg a címet: <code>verification_required</code>, token nélkül
(aktiváló levél megy). Lejárt/ismeretlen/felhasznált token: 410 <code>registration_expired</code>. A hibás beküldés nem emészti fel a tokent.</li>
</ul>
<p><strong>Sign in with Apple a weben is:</strong> az App Store 4.8 miatt, és mert aki iOS-en Apple-lel regisztrált, annak a weben is be kell tudnia lépni. Saját Socialite provider (<code>AppleSocialiteProvider</code>,
csomag nélkül): <code>GET /login/apple</code> (átirányítás, <code>response_mode=form_post</code>, nonce a sessionben), <code>POST /login/apple/callback</code> (<code>social.apple.callback</code>) és a
<code>GET /login/apple/callback</code>. Az Apple cross-site POST-ol, amit a Lax session-süti nem kísér: a POST-route ezért a <code>web</code> csoport nélkül (session és süti nélkül) fut, és a kódot/state-et
átirányítja a GET callbackre - különben új sessiont indítana és felülírná a user valódi session-sütijét. A web az Apple refresh tokenjét is eltárolja (ua. oszlopok, a Services ID-val mint kliens-azonosítóval).</p>

<h2>5/d. SMS-es és linkes belépés, megerősítés kényes művelethez, fióktörlés</h2>
<p>A végpontok a webes megfelelőik szabályait követik (<code>Auth\PhoneLoginController</code>, <code>Auth\LoginLinkController</code>, <code>Auth\ConfirmPasswordController</code>, <code>AccountPhoneController</code>,
<code>AccountController::destroy()</code>), a közös rész service-ben van (<code>PhoneCodeService</code>, <code>PhoneLoginService</code>, <code>PhoneLoginStepUpService</code>, <code>AccountPhoneService</code>,
<code>LoginLinkService</code>, <code>IdentityConfirmationCodeService</code>, <code>AccountDeletionService</code>). Ahol a web sessiont használ, az API állapotmentes megfelelője a <strong>kötési kulcs</strong>: a weben a
session, az API-n a szerver által kiadott <code>challenge_id</code> (40 karakter, véletlen).</p>

<h3>Kötési kulcs (challenge_id)</h3>
<p>A <code>PhoneCodeService</code> a kódot telefonszámonként, kötésenként és célonként (belépés / fiókhoz adás) tárolja, saját próbálkozás-számlálóval és újraküldési várakozással. A kötés a weben a
session véletlen azonosítója, az API-n a <code>challenge_id</code>: csak az a kliens küldhet újra vagy ellenőrizhet kódot, amelyik a <code>challenge_id</code>-t kapta (<code>PhoneChallengeStore</code>: a számot titkosítva
tartó cache-bejegyzés a kód élettartamáig, újraküldéskor meghosszabbítva). Egy másik művelet (belépés / fiókhoz adás) vagy másik user <code>challenge_id</code>-je 410 <code>challenge_expired</code>-et kap. A webes viselkedés nem változott.</p>

<h3>SMS-es belépés</h3>
<ul>
<li><strong>Küldés:</strong> <code>POST /auth/phone/send</code> - a szám normalizálása és az országlista (<code>login.sms.allowed_countries</code>) a webessel azonos (<code>PhoneLoginService::resolveNumber()</code>); hibás szám: 422 a
<code>phone</code> mezőn. Az újraküldési várakozás (<code>resend_seconds</code>) és a kétszintű napi limit (szám + IP, szám) ugyanúgy él: 429 <code>resend_wait</code> / <code>sms_daily_limit</code>. Kikapcsolt SMS-belépésnél 404.
<strong>Captcha az API-n nincs</strong> (Turnstile, csak tartalékként), és a <code>bot-block</code> User-Agent szűrő sem (a natív appok UA-ja nem böngészőé): az SMS-költséget az IP-nkénti throttle és a számonkénti napi limitek védik,
a tömeges, sok számra küldő automatizált visszaélés ellen replay-védett App Check (<code>api.app-check:consume</code>, lásd a 2/a. fejezetet) és az összes SMS-re érvényes globális megszakító (<code>LOGIN_SMS_GLOBAL_HOURLY_LIMIT</code>, <code>LOGIN_SMS_GLOBAL_DAILY_LIMIT</code>; túllépésnél 503 <code>sms_temporarily_unavailable</code>) véd. Az újraküldés a <code>POST /auth/phone/resend</code>.</li>
<li><strong>Ellenőrzés:</strong> <code>POST /auth/phone/verify</code> <code>{challenge_id, code}</code>. Hibás kód: 422 a <code>code</code> mezőn; kódonként legfeljebb <code>max_attempts</code> tipp, a kód egyszer használható, a challenge siker után elhasználódik.
A válasz <code>status</code> mezője:
<ul>
<li><code>authenticated</code> - a számhoz tartozó fiók belép (a TokenPairResource mezői + <code>removed_sign_in_methods</code>). Felfüggesztett fióknál 403 <code>account_suspended</code>, aktiválatlan címnél 403 <code>email_not_verified</code>, MFA-köteles adminnál 403 <code>mfa_required</code>.</li>
<li><code>registration_incomplete</code> - új szám: <code>registration_token</code> (véletlen, 15 percig érvényes - <code>login.sms.registration_ttl_minutes</code> -, titkosítva él a cache-ben, egyszer használható; a webes <code>phone_pending_registration</code> session-kulcs megfelelője), <code>registration_token_expires_in</code>, <code>phone_masked</code>.</li>
<li><code>email_confirmation_required</code> - <strong>régóta nem igazolt szám</strong> (<code>login.sms.reconfirm_after_days</code>, alapérték 90): a szolgáltatók egy számot idővel másnak adnak ki, ezért az SMS-kód nem elég; a fiók e-mail-címére belépő link ment (a címet a válasz nem árulja el).
A linket az app a <code>challenge_id</code>-vel együtt váltja be (lásd lent). Ha a belépő link ki van kapcsolva: 403 <code>phone_reconfirm_unavailable</code>.</li>
</ul></li>
<li><strong>Befejezés:</strong> <code>POST /auth/phone/complete</code> - a webes <code>/register/phone/complete</code> mezői (<code>CompletePhoneRegistrationRequest::rulesFor()</code>, közös) + <code>registration_token</code>. Az e-mail-címet a user adja, az nem igazolt:
201 <code>{status: verification_required, message, email, activation_token}</code>, <strong>token-pár nélkül</strong> (az aktiválatlan fiók nem léphet be). Lejárt/ismeretlen/felhasznált token: 410 <code>registration_expired</code>; a közben
foglalttá vált szám: 409 <code>phone_taken</code>. Tiltott szám visszaélés-jele a fiókot korlátozottá teszi (<code>AbuseSignalService</code>, mint a weben). A hibás beküldés nem emészti fel a tokent.</li>
<li><strong>Aktiválás a regisztráló eszközén:</strong> a jelszó nélküli (SMS, vagy a provider által nem igazolt címmel befejezett közösségi) regisztráció aktiválása a <code>POST /auth/email/verify</code>-nál átvétel (a belépési módok törlődnek, lásd 5/c). A weben a
regisztráló maga, a belépett sessionjében nyitja meg a linket, ez nem átvétel; az API-n ennek megfelelője az <code>activation_token</code> (a regisztráció válaszában, <code>EmailActivationBindingStore</code>: a hash-e a link élettartamáig él a cache-ben). Ha az app ezt
az <code>activation_token</code> mezőben visszaküldi az <code>email/verify</code>-nak, a fiók átvétel nélkül aktiválódik, és a telefonszám (vagy a közösségi kötés) megmarad. Token nélkül (a postafiók tulajdonosa másik eszközön nyitja meg) továbbra is átvétel. Jelszavas fióknál a token nem
helyettesíti a jelszót.</li>
</ul>

<h3>Belépő link</h3>
<ul>
<li><strong>Küldés:</strong> <code>POST /auth/link/send</code> <code>{email}</code> -> <code>{challenge_id, resend_after}</code>. A válasz akkor is ugyanaz, ha nincs fiók (a levél csak létező címre megy), és az újraküldési várakozás is címenként, a fiók létezésétől függetlenül él.
A levél a webes <code>/login/link/{token}</code> linkjét tartalmazza, amit a 2. fázis universal linkje nyit meg az appban. A webes köztes megerősítő oldal (a levelezők linkellenőrzése ellen) az API-n nem kell: a beváltás POST, amit csak az app hív.
A link-küldés <code>challenge_id</code>-je ma nem hordoz szerveroldali állapotot (az app tárolja, és a beváltásnál visszaküldheti); a telefonos belépés megerősítésénél a <code>phone/verify</code> <code>challenge_id</code>-jét kell használni.</li>
<li><strong>Beváltás:</strong> <code>POST /auth/link/consume</code> <code>{token, challenge_id?}</code> -> token-pár. Az "ugyanabban a böngészőben" szabály itt "ugyanazzal a <code>challenge_id</code>-vel": a telefonos belépés e-mailes megerősítését
(<code>PhoneLoginStepUpService</code>) csak az zárja le, aki a <code>phone/verify</code> <code>challenge_id</code>-jét küldi (frissül a szám igazolása; aktiválatlan címnél a fiók aktiválódik átvétel nélkül). <code>challenge_id</code> nélkül (másik eszközről) a link beléptet, de a szám igazolását nem frissíti -
mint a weben a másik böngészőben megnyitott link. Aktiválatlan fiók linkes belépése átvétel (<code>UnverifiedAccountClaimService</code>, <code>removed_sign_in_methods</code>). Érvénytelen, lejárt vagy felhasznált token: 403 <code>invalid_login_link</code>. A felfüggesztett / MFA-köteles
fióknál a link felhasználódik, de nem léptet be és átvételt sem végez. A függő megerősítés (a cache-ben, a <code>challenge_id</code> alatt) a link élettartamáig él.</li>
</ul>

<h3>Megerősítés kényes művelethez (<code>api.confirmed</code>)</h3>
<p>A webes <code>password.confirm</code> megfelelője. <code>POST /auth/confirm</code>: jelszavas usernél <code>{password}</code>, jelszó nélkülinél (social, belépő link, telefon) <code>{code}</code> - az e-mailes kódot a <code>POST /auth/confirm/code</code> küldi
(<code>IdentityConfirmationCodeService</code>: ugyanazok a limitek és zárolás, mint a weben; jelszavas usernél a kód nem helyettesítheti a jelszót, ott a kódküldés 404). Hibás jelszó/kód: 422; a kód zárolása: 429 <code>confirmation_locked</code>. A kényes végpontok
(jelenleg a fióktörlés és a telefonszám-végpontok) 403 <code>confirmation_required</code>-et adnak megerősítés nélkül, a válaszban <code>confirmation_method</code> (<code>password</code> vagy <code>email_code</code>), hogy az app tudja, mit kérjen. A válasz: <code>{confirmation_token, expires_in}</code>
(alapérték 10 perc, <code>JWT_CONFIRMATION_TTL_SECONDS</code>), amit az app az <code>X-Confirmation-Token</code> fejlécben küld. A token a <strong>userhez és a JWT <code>sid</code>-jéhez</strong> kötött (egy másik eszköz vagy user tokenje nem jó, kijelentkezés után a <code>sid</code> megszűnik),
a lejáratáig többször használható (a weben a megerősítés is az <code>auth.password_timeout</code> ideig él), és a cache-ben csak a hash-e áll. A middleware (<code>RequireApiConfirmation</code>) a <code>JwtAuthMiddleware</code> és az <code>api.gates</code> UTÁN fut: az utóbbi állítja be a teljes usert, a JWT-claimekből
épített részleges usernek nincs jelszava. A megerősítő végpontok a hiányos profillal és az aktiválatlan címmel is elérhetők (mint a webes <code>password.*</code>, <code>account.*</code> oldalak), a többi kapu él.</p>

<h3>Fióktörlés</h3>
<p><code>DELETE /api/v1/account</code> <code>{acknowledge_deletion: true}</code> -> 204. Ugyanaz az <code>AccountDeletionService</code>, mint a weben (a hatókör azonos: anonimizálás, soft delete, a számviteli és visszaélés-megelőzési rekordok megmaradnak; lásd a <a href="{{ route('admin.docs.account-deletion') }}">{{ __('admin-docs.pages.account-deletion.title', [], 'hu') }}</a> oldalt).
A webes törléssel ellentétben az API-n <strong>megerősítés kell</strong> (<code>api.confirmed</code>): a webes törlés tulajdonosi döntésre nincs <code>password.confirm</code> mögött, az API-n a kérés szerint igen. Kapuk: mint a webes <code>account.*</code> útvonalaknál, a hiányos profil és az aktiválatlan cím nem akadály;
a felfüggesztett fiók a weben sem törölheti magát (403 <code>account_suspended</code>).</p>
<ul>
<li><strong>Refresh tokenek:</strong> mind visszavonva (a szolgáltatás a sorokat törli), az aktuális access token a lejáratáig Redis-blacklistre kerül (a többi eszköz access tokenje a lejáratáig - legfeljebb 5 perc - él, de a <code>api.gates</code> a törölt usert 401 <code>token_invalid</code>-dal utasítja el, a frissítés pedig <code>invalid_grant</code>).</li>
<li><strong>Push-tokenek:</strong> a user iOS/Android tokenjei törlődnek (best-effort, mint a kijelentkezésnél); a webes tokeneket és a többi DynamoDB-adatot a <code>DeleteUserDynamoDataJob</code> törli.</li>
<li><strong>Apple-token visszavonása</strong> (App Store 5.1.1(v)): a <code>social_accounts</code> sorban tárolt Apple refresh tokent az <code>AppleAuthService::revokeAllFor()</code> vonja vissza az Apple REST végpontján, <strong>a törlés előtt</strong> (a service része, tehát a webes törlés is elvégzi). Ha az Apple nem érhető el vagy elutasítja: 502
<code>apple_revocation_failed</code>, a fiók <strong>érintetlen</strong>, az app később újrapróbálhatja. Az Apple által már érvénytelennek jelölt token (<code>invalid_grant</code>) nem hiba - különben az ilyen user sosem törölhetné a fiókját.</li>
<li><strong>Hibák:</strong> a Stripe-előfizetés lemondásának hibája 502 <code>subscription_cancellation_failed</code> (nem törlődött semmi), egyéb váratlan hiba 500 <code>account_deletion_failed</code>; mindkettő az error-reporterhez is eljut.</li>
</ul>

<h3>Telefonszám a fiókban</h3>
<p>A webes <code>AccountPhoneController</code> szabályai (<code>AccountPhoneService</code>), a kód a <code>challenge_id</code>-hez <strong>és a userhez</strong> kötött, és minden végpont megerősítést kér (<code>api.confirmed</code>), mint a weben a <code>password.confirm</code>. Hozzáadás: <code>POST /account/phone</code> -> <code>POST /account/phone/verify</code>;
hogy a szám másik fiókhoz tartozik-e, szándékosan csak a kód ellenőrzése után derül ki (409 <code>phone_taken</code>), különben bármelyik belépett user SMS nélkül kitalálhatná, kinek van fiókja egy számmal. Tiltott szám visszaélés-jele a fiókot korlátozottá teszi. Törlés: <code>DELETE /account/phone</code>;
az utolsó belépési mód nem törölhető (<code>User::hasSignInMethodBesides()</code>, 409 <code>last_sign_in_method</code>), az SMS-belépés kapcsolójától függetlenül.</p>

<h2>5/e. Profil, onboarding, felfedezés, match, hely, biztonság</h2>
<p>A webes <code>ProfileController</code>, <code>OnboardingController</code>, <code>DiscoverController</code>, <code>MatchController</code>, <code>LocationController</code> és <code>UserSafetyController</code> JSON-os megfelelői
(<code>App\Http\Controllers\Api\*</code>), a közös logika service-ben: <code>ProfileService</code>, <code>AvatarService</code>, <code>DiscoverService</code> (<code>candidateCards()</code>), <code>DiscoverLikeService</code> (a lájk és a
"megjelenhet-e a Felfedezésben" ellenőrzés), <code>MatchesService</code> (a lista és a kurzoros lapozás), <code>LikeQuotaService</code> (<code>snapshot()</code>), <code>UserLocationService</code> (<code>setManualCity()</code>),
<code>UserSafetyService</code> (<code>blockedUsersQuery()</code>). A válaszok <code>data</code> csomagolásúak; a lapozható listáknál a <code>meta</code> a <code>per_page</code> és a <code>next_cursor</code> (<code>null</code> az utolsó lapon).</p>
<p><strong>Kapuk és hitelesítés.</strong> A kapuk a webes kivételekkel egyeznek: az <em>onboarding, a profil (és a profilkép) és a koordináta-beküldés</em> a kitöltetlen profillal is elérhető
(<code>AccessGate::ProfileIncomplete</code> kivétel; az aktiválás, a felfüggesztés, a régió és a jogi kapu él), a <em>letiltottak listája</em> a webes <code>account.*</code> módjára a profil és az aktiválás nélkül is; minden más a teljes kapusorral megy
(<code>profile_incomplete</code> a profil kitöltéséig). A személyes adatot kezelő és az író végpontok <code>strict()</code> tokent kapnak (a kijelentkezett token nem módosíthat), a csak olvasó listák (<code>discover</code>, <code>matches</code>,
városlista, jelentési okok, szűrő) <code>jwt.auth</code>-ot.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Végpont</th>
<th>Névvel</th>
<th>Hitelesítés</th>
<th>Throttle</th>
<th>Leírás</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>GET /api/v1/profile</code></td>
<td><code>api.v1.profile.show</code></td>
<td>strict (profil-kapu nélkül)</td>
<td><code>throttle.light:60,1</code> (profile-show)</td>
<td>A saját profil: <code>name</code>, <code>gender</code>, <code>birthdate</code> (YYYY-MM-DD), <code>looking_for</code>, <code>avatar_url</code>, <code>illustrated_avatar_key</code>, <code>onboarding_step</code> (<code>details</code> / <code>avatar</code> / <code>complete</code>), <code>profile_complete</code>, <code>gender_editable</code>, <code>birthdate_editable</code>. Profil nélkül is válaszol (üres mezők, <code>details</code> lépés).</td>
</tr>
<tr>
<td><code>PATCH /api/v1/profile</code></td>
<td><code>api.v1.profile.update</code></td>
<td>strict (profil-kapu nélkül)</td>
<td><code>throttle.light:30,10</code> (profile-update)</td>
<td>Részleges módosítás: <code>name</code>, <code>gender</code>, <code>birthdate</code>. A nem és a születési dátum <strong>csak egyszer</strong> adható meg (<code>gender_editable</code> / <code>birthdate_editable</code>); a webbel ellentétben az utólagos módosítási kísérlet 422 (a mezőn), nem csendes figyelmen kívül hagyás - az azonos érték elfogadott. Az 1. fázis kor-szabálya (<code>AdultBirthdate</code>) él. Csak a nevet módosító kérés nem hoz létre üres profilsort. A "kit keresel" nem itt, hanem a Felfedezés szűrőjében állítható.</td>
</tr>
<tr>
<td><code>POST /api/v1/profile/avatar</code></td>
<td><code>api.v1.profile.avatar.update</code></td>
<td>strict (profil-kapu nélkül)</td>
<td><code>throttle.light:10,10</code> (avatar)</td>
<td>Multipart, <code>avatar</code> fájlmező (jpeg, png, gif, bmp, webp, avif; legfeljebb 8 MB és 2048x2048 px). Az <code>AvatarService</code> 480 px-es WEBP-re alakítja; a választott illusztrált avatart felváltja. Hibás vagy nem feldolgozható kép: 422 (<code>avatar</code>). Válasz: a frissített profil.</td>
</tr>
<tr>
<td><code>POST /api/v1/profile/avatar/illustrated</code></td>
<td><code>api.v1.profile.avatar.illustrated</code></td>
<td>strict (profil-kapu nélkül)</td>
<td><code>throttle.light:40,10</code> (avatar-illustrated)</td>
<td>Body: <code>key</code> (a <code>GET /profile/avatars</code> kulcsai). A feltöltött képet felváltja. Válasz: a frissített profil.</td>
</tr>
<tr>
<td><code>DELETE /api/v1/profile/avatar</code></td>
<td><code>api.v1.profile.avatar.destroy</code></td>
<td>strict (profil-kapu nélkül)</td>
<td><code>throttle.light:10,10</code> (avatar)</td>
<td>A profilkép (feltöltött vagy illusztrált) törlése; idempotens, a válasz a frissített profil (a törlés után az <code>onboarding_step</code> újra <code>avatar</code>).</td>
</tr>
<tr>
<td><code>GET /api/v1/profile/avatars</code></td>
<td><code>api.v1.profile.avatars</code></td>
<td>strict (profil-kapu nélkül)</td>
<td><code>throttle.light:60,1</code> (profile-avatars)</td>
<td>A választható illusztrált avatarok: <code>key</code>, <code>url</code>, <code>gender</code>, <code>group</code> (<code>classic</code> / <code>cheeky</code>). Alapból a user nemének avatarjai (nem nélkül az összes), a <code>?gender=male|female</code> felülírja.</td>
</tr>
<tr>
<td><code>GET /api/v1/onboarding</code></td>
<td><code>api.v1.onboarding.show</code></td>
<td>strict (profil-kapu nélkül)</td>
<td><code>throttle.light:60,1</code> (onboarding-show)</td>
<td>A regisztráció utáni kötelező lépések állapota: <code>step</code> (<code>details</code> -> <code>avatar</code> -> <code>complete</code>), <code>has_personal_details</code>, <code>has_avatar</code>, <code>profile_complete</code>, <code>minimum_age</code>, <code>max_birthdate</code> (a dátumválasztó felső határa). Az 1. lépés a <code>POST /onboarding/details</code>, a 2. a profilkép-végpontok (mint a weben).</td>
</tr>
<tr>
<td><code>POST /api/v1/onboarding/details</code></td>
<td><code>api.v1.onboarding.details.store</code></td>
<td>strict (profil-kapu nélkül)</td>
<td><code>throttle.light:30,10</code> (onboarding-details)</td>
<td>Body: <code>name</code>, <code>birthdate</code>, <code>gender</code> (a webes <code>StoreOnboardingDetailsRequest</code> szabályai). Idempotens: ha a személyes adatok már megvannak, nem ír (a második kérés a jelenlegi állapotot adja). Válasz: az onboarding állapota.</td>
</tr>
<tr>
<td><code>GET /api/v1/discover/filter</code></td>
<td><code>api.v1.discover.filter.show</code></td>
<td>jwt.auth + <code>api.gates</code></td>
<td><code>throttle.light:60,1</code> (discover-filter-show)</td>
<td>A mentett szűrő: <code>set</code> (hamis, amíg nincs mentve), <code>looking_for</code>, <code>age_min</code>, <code>age_max</code>, <code>distance_max</code> (km), és a <code>bounds</code> az app csúszkáihoz (kor 18-99, a távolság a Felfedezés globális sugara). A szélső értékek "nincs korlát"-ot jelentenek.</td>
</tr>
<tr>
<td><code>PUT /api/v1/discover/filter</code></td>
<td><code>api.v1.discover.filter.update</code></td>
<td>strict + <code>api.gates</code></td>
<td><code>throttle.light:20,1</code> (discover-filter)</td>
<td>Body: <code>looking_for</code> (<code>male</code> / <code>female</code> / <code>both</code>), <code>age_min</code>, <code>age_max</code>, <code>distance_max</code> (a webes <code>UpdateDiscoverFilterRequest</code>). A szélső értékeket NULL-ként tároljuk. Válasz: a mentett szűrő.</td>
</tr>
<tr>
<td><code>GET /api/v1/discover</code></td>
<td><code>api.v1.discover.index</code></td>
<td>jwt.auth + <code>api.gates</code></td>
<td><code>throttle.light:30,1</code> (discover)</td>
<td>A jelöltek: <code>id</code>, <code>name</code>, <code>avatar_url</code> (ugyanaz az adat, mint a webes <code>/discover/list</code>). <strong>Nincs lapozás</strong>: a lista a mostani kártyák véletlen sorrendű, legfeljebb <code>LOCATION_DISCOVER_MAX_CANDIDATES</code> elemű mintája; nincs "átugrás", a lájkolt, matchelt és letiltott userek kiesnek, a többi minden híváskor újrasorsolódik - egy újabb hívás a következő köteg. A <code>meta.location_required</code> igaz (és a lista üres), ha a usernek nincs tárolt koordinátája: előbb a <code>POST /location</code>. A <code>meta.like_quota</code> a havi lájk-keret.</td>
</tr>
<tr>
<td><code>GET /api/v1/matches</code></td>
<td><code>api.v1.matches.index</code></td>
<td>jwt.auth + <code>api.gates</code></td>
<td><code>throttle.light:60,1</code> (matches-list)</td>
<td>A matchek a legutóbbi aktivitás (utolsó üzenet, hiányában a match ideje) szerint csökkenően, kurzoros lapozással: <code>?limit=</code> (1-50, alapérték 20) és <code>?cursor=</code> (az előző lap <code>meta.next_cursor</code>-a, átlátszatlan; érvénytelen: 422). Elem: <code>user_id</code>, <code>name</code>, <code>avatar_url</code>, <code>match_id</code>, <code>matched_at</code>, <code>has_conversation</code>, <code>last_message</code> (<code>id</code>, <code>body</code> - lejárt üzenetnél null -, <code>sender_id</code>, <code>created_at</code>, <code>read</code>, <code>expired</code>), <code>same_region</code>. Ugyanaz az adat és sorrend, mint a chat áttekintőé, <code>CHAT_MAX_LISTED_MATCHES</code>-re korlátozott halmazból. A felfüggesztett és a törölt partnerek kiszűrődnek a lapokról, ezért egy lap rövidebb lehet a kért darabszámnál - a következő lapot a <code>next_cursor</code> jelzi, nem a lap hossza. Ha közben új üzenet érkezik, az érintett match előrébb kerül, így a lapozás legfeljebb egy elemet kihagyhat vagy duplán ad.</td>
</tr>
<tr>
<td><code>POST /api/v1/matches/{user}</code></td>
<td><code>api.v1.matches.like</code></td>
<td>strict + <code>api.gates</code></td>
<td><code>throttle.light:30,1</code> (match)</td>
<td>Lájk. A match akkor jön létre, ha a másik fél már lájkolta a usert. Válasz: <code>matched</code> és a lájk utáni <code>like_quota</code>. Hibák: 403 <code>like_quota_exceeded</code> (a <code>like_quota</code>-val, link nélkül), 403 <code>match_not_allowed</code> (a user nincs a Felfedezésben, letiltott vagy korlátozott - a válasz nem árul el semmit a másikról), 409 <code>already_matched</code>, 422 <code>cannot_match_self</code>, 404 nem létező user. Az ismételt lájk nem fogyaszt keretet.</td>
</tr>
<tr>
<td><code>POST /api/v1/matches/{user}/unmatch</code></td>
<td><code>api.v1.matches.unmatch</code></td>
<td>strict + <code>api.gates</code></td>
<td><code>throttle.light:30,1</code> (match)</td>
<td>Csak a matchet szünteti meg (nem tiltja le a másik felet) és a beszélgetést törli. 204, idempotens (nem létező matchre és userre is).</td>
</tr>
<tr>
<td><code>POST /api/v1/matches/mark-seen</code></td>
<td><code>api.v1.matches.mark-seen</code></td>
<td>strict + <code>api.gates</code></td>
<td><code>throttle.light:60,1</code> (matches-seen)</td>
<td>A matchlista megnyitásakor: az összes "új match" értesítést olvasottá teszi. Válasz: <code>new_match_user_ids</code> (ezeket jelölje az app "Új"-nak) és <code>unread_count</code>.</td>
</tr>
<tr>
<td><code>POST /api/v1/location</code></td>
<td><code>api.v1.location.update</code></td>
<td>strict (profil-kapu nélkül)</td>
<td><code>throttle.light:12,1</code> (location)</td>
<td>Body: <code>latitude</code>, <code>longitude</code>, <code>explicit</code> (nem kötelező; a "Helyzet megosztása" gombra igaz). Válasz: <code>updated</code>. A tényleges írás gyakoriságát az <code>UserLocationService::recordLocation()</code> dönti el (legalább 5 perc, legalább 1 km elmozdulás), ezért a legtöbb küldésnél <code>updated: false</code> - ez nem hiba. A kézi helyzetet a GPS nem írja felül.</td>
</tr>
<tr>
<td><code>GET /api/v1/location</code></td>
<td><code>api.v1.location.show</code></td>
<td>strict + <code>api.gates</code></td>
<td><code>throttle.light:60,1</code> (location-show)</td>
<td><code>manual_city</code> (<code>id</code>, <code>name</code>, <code>country</code>; null, ha a GPS-pont érvényes) és <code>manual_location_allowed</code> (a csomag engedi-e a kézi választást; csak olvasható jelzés).</td>
</tr>
<tr>
<td><code>GET /api/v1/location/cities</code></td>
<td><code>api.v1.location.cities</code></td>
<td>jwt.auth + <code>api.gates</code></td>
<td><code>throttle.light:60,1</code> (location-cities)</td>
<td><code>?country=HU</code>: egy támogatott ország választható városai (<code>id</code>, <code>name</code>).</td>
</tr>
<tr>
<td><code>POST /api/v1/location/manual</code></td>
<td><code>api.v1.location.manual.store</code></td>
<td>strict + <code>api.gates</code></td>
<td><code>throttle.light:10,10</code> (location-manual)</td>
<td>Body: <code>city_id</code>. <strong>Platinum-funkció</strong>: csomag nélkül 403 <code>plan_required</code> (link nélkül), ismeretlen városra 422. Válasz: a kézi helyzet állapota. A kézi pont addig él, amíg a user vissza nem állítja.</td>
</tr>
<tr>
<td><code>DELETE /api/v1/location/manual</code></td>
<td><code>api.v1.location.manual.destroy</code></td>
<td>strict + <code>api.gates</code></td>
<td><code>throttle.light:10,10</code> (location-manual)</td>
<td>Vissza a valódi helyzethez; csomagtól függetlenül elérhető (egy lejárt Platinum után is). 204, idempotens; a következő GPS-küldés írja be az új pontot.</td>
</tr>
<tr>
<td><code>GET /api/v1/users/blocked</code></td>
<td><code>api.v1.users.blocked</code></td>
<td>strict (profil- és aktiválás-kapu nélkül)</td>
<td><code>throttle.light:60,1</code> (blocked-users)</td>
<td>A letiltott userek, a legutóbbi tiltás elöl, kurzoros lapozással (<code>?limit=</code>, <code>?cursor=</code>): <code>user_id</code>, <code>name</code>, <code>avatar_url</code>, <code>blocked_at</code>. A törölt fiókok nem szerepelnek.</td>
</tr>
<tr>
<td><code>GET /api/v1/users/report-reasons</code></td>
<td><code>api.v1.users.report-reasons</code></td>
<td>jwt.auth + <code>api.gates</code></td>
<td><code>throttle.light:60,1</code> (report-reasons)</td>
<td>A jelentés választható okai a kérés nyelvén: <code>key</code> és <code>label</code>.</td>
</tr>
<tr>
<td><code>POST /api/v1/users/{user}/block</code></td>
<td><code>api.v1.users.block</code></td>
<td>strict + <code>api.gates</code></td>
<td><code>throttle.light:30,60</code> (user-block)</td>
<td>Letiltás; idempotens, 204. A köztük lévő match is megszűnik. Saját magát: 422 <code>cannot_block_self</code>; nem létező user: 404.</td>
</tr>
<tr>
<td><code>DELETE /api/v1/users/{user}/block</code></td>
<td><code>api.v1.users.unblock</code></td>
<td>strict + <code>api.gates</code></td>
<td><code>throttle.light:30,60</code> (user-block)</td>
<td>A tiltás feloldása; idempotens, 204. A megszűnt matchet nem állítja vissza.</td>
</tr>
<tr>
<td><code>POST /api/v1/users/{user}/report</code></td>
<td><code>api.v1.users.report</code></td>
<td>strict + <code>api.gates</code></td>
<td><code>throttle.light:10,60</code> (user-report)</td>
<td>Body: <code>reason</code> (a report-reasons kulcsai), <code>description</code> (nem kötelező, legfeljebb 2000 karakter). 201: <code>id</code>, <code>reason</code>, <code>created_at</code>. Csak olyan user jelenthető, akivel a jelentő találkozhatott (matchelt vele, vagy a körzetében van - <code>UserSafetyService::mayReport()</code>), egyébként 403 <code>report_not_allowed</code>; saját magát 422 <code>cannot_report_self</code>. A bizonyíték-mentés és az automatikus korlátozás (kiskorú jelzés) szinkron fut, mint a weben.</td>
</tr>
</tbody>
</table></div>
<p><strong>Hibakódok.</strong> A csomaghoz kötött hibák (<code>plan_required</code>, <code>like_quota_exceeded</code>) csak kódot és üzenetet adnak, linket, árat vagy csomagnevet nem. Az 5/e pont hibáit az
<code>App\Exceptions\ApiFeatureException</code> rendereli (<code>{message, error}</code> + a <code>like_quota</code> a keret-hibánál); a nyelvi szövegek a <code>lang/*/api-features.php</code>-ban és a webes
<code>matches</code>/<code>safety</code> fájlokban vannak.</p>

<h2>5/f. Chat, értesítések, jogi elfogadás, fiók, támogatás, csomag, QR-meghívó</h2>
<p>A webes <code>ChatController</code>, <code>NotificationController</code>, <code>UnreadCountsController</code>, <code>PresenceController</code>, <code>PublicComplianceController</code>, <code>AccountController</code>, <code>FaqController</code>,
<code>SupportReportController</code>, <code>SupportTicketController</code>, <code>SupportChatController</code>, <code>SubscriptionController</code> és <code>QrController</code> JSON-os megfelelői (<code>App\Http\Controllers\Api\*</code>). A közös logika service-ben van:
<code>ChatService</code> (<code>presentMessage()</code>), <code>LegalComplianceService</code> (<code>storeRequestRegion()</code>, <code>recordCheckpointAcceptance()</code>, <code>pendingDocumentsFor()</code>, <code>documentUrlsForAcceptances()</code>),
<code>AccountEmailChangeService</code>, <code>AccountPasswordService</code>, <code>SocialAccountUnlinkService</code>, <code>SupportTicketService</code>, <code>SubscriptionOverviewService</code> (csak az API-é), <code>QrService</code>.
A válaszok <code>data</code> csomagolásúak; a lapozható listáknál a <code>meta</code> a <code>per_page</code> és a <code>next_cursor</code> (<code>null</code> az utolsó lapon).</p>
<p><strong>Kapuk.</strong> A kapuk a megfelelő webes route-okéval egyeznek: a <em>chat</em> a profil-kapu nélkül (mint a webes chat-JSON), az <em>olvasatlan-számlálók és a presence</em> csak a felfüggesztés kapuját kérik (a webes háttér-végpont kivételek), a <em>jogi végpontok</em> az aktiválás, a profil, a régió és a jogi kapu nélkül
(ezekkel oldható fel a <code>region_check_required</code> és a <code>legal_acceptance_required</code>), a <em>fiók</em> és a <em>támogatás</em> a profil és az aktiválás nélkül, az értesítések, a csomag és a QR a teljes kapusorral. A <strong>chat, a jogi, a fiók és a támogatás</strong> végpontjai (üzenet, jegy, személyes adat) és minden író végpont
<code>strict()</code>, a csak olvasó értesítés-lista, csomag és QR-megtekintés <code>jwt.auth</code>, az olvasatlan-számlálók és a presence is <code>jwt.auth</code> (magas gyakoriságú háttér-hívások). Az e-mail- és jelszócsere, valamint a közösségi fiók leválasztása
<code>api.confirmed</code>-et kér (<code>X-Confirmation-Token</code>, mint a weben a <code>password.confirm</code>); a fióktörlés és a telefonszám a 4. fázis szerint.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Végpont</th>
<th>Névvel</th>
<th>Hitelesítés</th>
<th>Throttle</th>
<th>Leírás</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>GET /api/v1/chat/overview</code></td>
<td><code>api.v1.chat.overview</code></td>
<td>strict (profil-kapu nélkül)</td>
<td><code>throttle.light:60,1</code> (chat-overview)</td>
<td>A beszélgetések áttekintője: a <code>GET /matches</code> kurzoros listája (<code>MatchController::index()</code>, azonos adat és sorrend) a chat kapuival. A <code>has_conversation</code> és a <code>last_message</code> alapján választható szét az "új match" sáv és a beszélgetéslista.</td>
</tr>
<tr>
<td><code>GET /api/v1/chat/{user}/messages</code></td>
<td><code>api.v1.chat.messages</code></td>
<td>strict (profil-kapu nélkül)</td>
<td><code>throttle.light:120,1</code> (chat-messages)</td>
<td>A beszélgetés üzenetei időrendben (legrégebbi elöl). <code>?before=</code> (egy korábban kapott üzenet <code>id</code>-ja): az annál régebbi lap, ha a user felfelé görget; <code>?after=</code>: az annál újabb üzenetek (valós idejű esemény vagy push után); a kettő kizárja egymást (422). A <code>meta.has_more</code> jelzi a régebbi lapot; a lapméret szerveroldali (<code>chat.max_conversation_messages</code>). <strong>Az üzenet-<code>id</code> <code>#</code> karaktert tartalmaz: query-paraméterben <code>%23</code>-ként kell kódolni.</strong> Match nélkül 403 <code>not_matched</code>.</td>
</tr>
<tr>
<td><code>POST /api/v1/chat/{user}/messages</code></td>
<td><code>api.v1.chat.send</code></td>
<td>strict (profil-kapu nélkül)</td>
<td><code>throttle.light:60,1</code> (chat-send)</td>
<td>Body: <code>body</code> (kötelező, legfeljebb 2000 karakter). 201: az üzenet (<code>id</code>, <code>match_id</code>, <code>sender_id</code>, <code>recipient_id</code>, <code>body</code>, <code>created_at</code> ISO 8601, <code>read</code>). A címzett értesítése (valós idejű esemény, ennek hiányában push) a <code>ChatService</code> dolga. Hibák: 403 <code>not_matched</code>, 403 <code>user_blocked</code>.</td>
</tr>
<tr>
<td><code>POST /api/v1/chat/{user}/read</code></td>
<td><code>api.v1.chat.read</code></td>
<td>strict (profil-kapu nélkül)</td>
<td><code>throttle.light:120,1</code> (chat-read)</td>
<td>A partnertől kapott üzenetek olvasottnak jelölése; válasz: <code>marked_read</code> (hány üzenet). 403 <code>not_matched</code>.</td>
</tr>
<tr>
<td><code>GET /api/v1/chat/unread</code></td>
<td><code>api.v1.chat.unread</code></td>
<td>strict (profil-kapu nélkül)</td>
<td><code>throttle.light:60,1</code> (chat-unread)</td>
<td>Az összes olvasatlan üzenet az összes beszélgetésből, időrendben (egy olcsó index-lekérdezés).</td>
</tr>
<tr>
<td><code>GET /api/v1/notifications</code></td>
<td><code>api.v1.notifications.index</code></td>
<td>jwt.auth + <code>api.gates</code></td>
<td><code>throttle.light:60,1</code> (notifications)</td>
<td>A legutóbbi értesítések, legújabb elöl: <code>id</code>, <code>type</code>, <code>title</code>, <code>body</code>, <code>url</code>, <code>related_user_id</code>, <code>created_at</code>. <code>?limit=</code> (alap 20, legfeljebb 50) és <code>?cursor=</code> (a <code>meta.next_cursor</code>, egy értesítés-<code>id</code>; hibás: 422). Az olvasottnak jelölt értesítést a rendszer törli, ezért minden listaelem olvasatlan, olvasottsági mező nincs. A <code>url</code> webes útvonal (vagy teljes URL): az app a <code>type</code> és a <code>related_user_id</code> alapján vigye a usert a saját képernyőjére.</td>
</tr>
<tr>
<td><code>POST /api/v1/notifications/{id}/read</code></td>
<td><code>api.v1.notifications.read</code></td>
<td>strict + <code>api.gates</code></td>
<td><code>throttle.light:120,1</code> (notification-read)</td>
<td>Egy értesítés olvasottnak jelölése (törlése), 204. Idempotens; csak a hívó saját értesítését éri el. Az <code>id</code> <code>#</code>-et tartalmaz: az útvonalban <code>%23</code>-ként kell kódolni; az alakja <code>13 számjegy#uuid</code>, egyéb 404.</td>
</tr>
<tr>
<td><code>POST /api/v1/notifications/read-all</code></td>
<td><code>api.v1.notifications.read-all</code></td>
<td>strict + <code>api.gates</code></td>
<td><code>throttle.light:30,1</code> (notifications-read-all)</td>
<td>Az összes értesítés olvasottnak jelölése, 204.</td>
</tr>
<tr>
<td><code>GET /api/v1/unread-counts</code></td>
<td><code>api.v1.unread-counts</code></td>
<td>jwt.auth + csak a felfüggesztés kapuja</td>
<td><code>throttle.light:30,1</code> (unread-counts)</td>
<td><code>chat</code> és <code>notifications</code>: az olvasatlanok száma egy Redis-körrel (az értesítés-számláló legfeljebb 200-ig számol). Az app ikonjelvényéhez; websocket nélkül (polling) kb. 30 másodpercenként hívható.</td>
</tr>
<tr>
<td><code>POST /api/v1/presence/heartbeat</code></td>
<td><code>api.v1.presence.heartbeat</code></td>
<td>jwt.auth + csak a felfüggesztés kapuja</td>
<td><code>throttle.light:12,1</code> (presence)</td>
<td>"Élet jel" a presence-modellbe, 204. Csak akkor kell, ha az app websocket nélkül fut (kb. 90 másodpercenként, előtérben); élő kapcsolat mellett a booker-node maga követi a presence-t. Az app saját tagját (<code>laravel-heartbeat-app</code>) írja, így a push-döntés külön látja a webes pollozó klienstől: a heartbeatet küldő, de websocket nélküli app a mobil pusht, a webes lap a webes pusht fojtja el.</td>
</tr>
<tr>
<td><code>GET /api/v1/legal/region</code></td>
<td><code>api.v1.legal.region.show</code></td>
<td>strict (profil, aktiválás, régió- és jogi kapu nélkül)</td>
<td><code>throttle.light:30,1</code> (legal-region)</td>
<td>A régió-ellenőrzés állapota: <code>request_country</code> (a megbízható edge fejlécéből), <code>request_region</code>, <code>default_region_code</code>, <code>temp_region_code</code>, <code>check_required</code>, <code>default_available</code> (hamis, ha az ország nem adható meg tartósnak: ismeretlen vagy szöveg nélküli; ilyenkor a <code>default</code> választás 422). Igaz <code>check_required</code> esetén a funkció-végpontok 403 <code>region_check_required</code>-et adnak.</td>
</tr>
<tr>
<td><code>POST /api/v1/legal/region</code></td>
<td><code>api.v1.legal.region.store</code></td>
<td>strict (mint fent)</td>
<td><code>throttle.light:10,10</code> (legal-region-store)</td>
<td>Body: <code>location_type</code> = <code>default</code> (tartós költözés: az alapértelmezett ország és régió, valamint a regionális ÁSZF-elfogadás átáll; ismeretlen vagy szöveg nélküli országra 422) vagy <code>temp</code> (ideiglenes utazás). Válasz: az új állapot (mint a GET).</td>
</tr>
<tr>
<td><code>GET /api/v1/legal/pending</code></td>
<td><code>api.v1.legal.pending</code></td>
<td>strict (mint fent)</td>
<td><code>throttle.light:30,1</code> (legal-pending)</td>
<td>A még el nem fogadott dokumentumok a teljes szöveggel: <code>acceptance_mode</code>, <code>region</code>, <code>documents</code>[]: <code>type</code> (<code>privacy_policy</code>, <code>terms</code>, <code>marketing_consent</code>), <code>version</code>, <code>title</code>, <code>content</code> (a user országára szóló, megtisztított HTML), <code>url</code>, <code>consent</code>: <code>required</code> (az ÁSZF explicit elfogadása), <code>implicit</code> (az ÁSZF-et a beküldés elfogadja), <code>informational</code> (adatkezelési tájékoztató: csak a megjelenítést naplózzuk), <code>optional</code> (marketing hozzájárulás, sosem kötelező; csak annak, aki egy korábbi verzióhoz már hozzájárult). Üres lista: nincs teendő, a <code>legal_acceptance_required</code> kapu nyitva.</td>
</tr>
<tr>
<td><code>POST /api/v1/legal/accept</code></td>
<td><code>api.v1.legal.accept</code></td>
<td>strict (mint fent)</td>
<td><code>throttle.light:10,10</code> (legal-accept)</td>
<td>Body: <code>terms</code> (boolean, igaz kell, ha az ÁSZF <code>required</code>) + <code>terms_version</code> (a megjelenített verzió; eltérő: 422), <code>marketing_consent</code> + <code>marketing_consent_version</code> (nem kötelező). Ugyanazt a szabályt futtatja, mint a webes checkpoint (<code>LegalComplianceService::recordCheckpointAcceptance()</code>): naplózza az elfogadást (IP, nyelv, user agent). Válasz: a fennmaradó teendők (mint a <code>pending</code>). A már elfogadottra küldött kérés hatás nélküli.</td>
</tr>
<tr>
<td><code>GET /api/v1/legal/history</code></td>
<td><code>api.v1.legal.history</code></td>
<td>strict (mint fent)</td>
<td><code>throttle.light:30,1</code> (legal-history)</td>
<td>Az elfogadási előzmény, legújabb elöl: <code>type</code> (a marketing hozzájárulás visszavonása: <code>marketing_consent_withdrawal</code>), <code>version</code>, <code>country_code</code>, <code>region_code</code>, <code>locale</code>, <code>accepted_at</code>, <code>url</code> (a dokumentum szövege). Nincs lapozás: soronként kevés rekord van (dokumentumonként egy).</td>
</tr>
<tr>
<td><code>GET /api/v1/account</code></td>
<td><code>api.v1.account.show</code></td>
<td>strict (profil és aktiválás nélkül)</td>
<td><code>throttle.light:30,1</code> (account-show)</td>
<td>A fiók adatai: <code>id</code>, <code>name</code>, <code>email</code>, <code>pending_email</code>, <code>email_verified_at</code>, <code>locale</code>, <code>created_at</code>, <code>sign_in_methods</code> (<code>password</code>: boolean, <code>phone</code>: maszkolva vagy <code>null</code>, <code>social_accounts</code>: darabszám), <code>marketing_consent</code> (<code>granted</code>, <code>version</code>, <code>available</code>), <code>blocked_users_count</code>. Jelszót, hash-t nem ad.</td>
</tr>
<tr>
<td><code>POST /api/v1/account/export</code></td>
<td><code>api.v1.account.export.store</code></td>
<td>strict (mint fent)</td>
<td><code>throttle.light:3,60</code> (account-export)</td>
<td>GDPR 15., 20. cikk: az adatexport <strong>kérése</strong> (a jogi és a régió-kapu nem zárja, a függő elfogadás nem akadályozza). Az export aszinkron: a végpont <code>202</code>-t ad az export-erőforrással (<code>data.status: pending</code>), és a háttérben a <code>GenerateAccountExportJob</code> készíti el a fájlt; elkészültekor e-mail is megy. Ha már van függő vagy futó export, nem indul újabb, a válasz ugyanez a <code>202</code>. Auditja: <code>account_export_requested</code> a kérő IP-jével.</td>
</tr>
<tr>
<td><code>GET /api/v1/account/export</code></td>
<td><code>api.v1.account.export.show</code></td>
<td>strict (mint fent)</td>
<td><code>throttle.light:60,1</code> (account-export-status)</td>
<td>Az export aktuális állapota: <code>data.status</code> (<code>pending</code>, <code>processing</code>, <code>ready</code>, <code>failed</code>), <code>requested_at</code>, <code>completed_at</code>, <code>expires_at</code>, <code>size_bytes</code>, és kész, le nem járt fájlnál a <code>download_url</code> (különben <code>null</code>). <code>404</code> (<code>not_found</code>), ha a user még nem kért exportot. <strong>Törő változás:</strong> eddig ez a végpont szinkron adta a teljes JSON-fájlt; a projekt éles indulás előtti, ezért nincs átmeneti időszak, a mobil kliensnek a POST - lekérdezés - letöltés sorrendre kell váltania.</td>
</tr>
<tr>
<td><code>GET /api/v1/account/export/download</code></td>
<td><code>api.v1.account.export.download</code></td>
<td>strict (mint fent)</td>
<td><code>throttle.light:30,60</code> (account-export-download)</td>
<td>A kész, le nem járt exportfájl letöltése a Bearer-hitelesített tulajdonosnak (<code>Content-Disposition: attachment</code>, <code>Cache-Control: private, no-store</code>, a tartalom az S3-ról streamelve; a formátum a korábbi szinkron exporttal azonos). <code>404</code>, ha nincs kész vagy már lejárt a fájl (a letöltési határidő <code>config('account-export.retention_days')</code>, alapból 7 nap). Auditja: <code>account_exported</code> a letöltő IP-jével.</td>
</tr>
<tr>
<td><code>PATCH /api/v1/account/location-sharing</code></td>
<td><code>api.v1.account.location-sharing.update</code></td>
<td>strict (mint fent)</td>
<td><code>throttle.light:30,10</code> (location-sharing)</td>
<td>Body: <code>enabled</code> (boolean). Kikapcsoláskor törli a tárolt pozíciót (a user rögtön kiesik a Felfedezésből). Az "engedélyezve van-e" állapotot az app tárolja (a szerver nem jegyzi, mint a webes localStorage-flag); bekapcsoláskor az app a következő <code>POST /location</code>-nel küldi a pozíciót.</td>
</tr>
<tr>
<td><code>POST</code> / <code>DELETE /api/v1/account/marketing-consent</code></td>
<td><code>api.v1.account.marketing-consent.store</code> / <code>.destroy</code></td>
<td>strict (mint fent)</td>
<td><code>throttle.light:10,10</code> (marketing-consent)</td>
<td>Hozzájárulás a user országára publikált legfrissebb marketing nyilatkozathoz, illetve visszavonása (a visszavonás is az elfogadási naplóba kerül); 204, mindkettő idempotens. Publikált nyilatkozat nélkül a POST: 409 <code>marketing_consent_unavailable</code>. A DELETE-et a jogi és a régió-kapu nem zárja (GDPR 7. cikk (3)).</td>
</tr>
<tr>
<td><code>PATCH /api/v1/account/email</code></td>
<td><code>api.v1.account.email.update</code></td>
<td>strict + <code>api.confirmed</code> (profil és aktiválás nélkül)</td>
<td><code>throttle.light:5,10</code> (account-email)</td>
<td>Body: <code>email</code> (a webes szabályok: egyedi, nem eldobható cím, nincs tiltólistán). A cím a megerősítésig nem változik: a <code>pending_email</code>-be kerül, és az ÚJ címre megy a megerősítő levél (60 percig érvényes aláírt link). Ugyanarra a címre ismételt kérés nem küld új levelet.</td>
</tr>
<tr>
<td><code>POST /api/v1/account/email/confirm</code></td>
<td><code>api.v1.account.email.confirm</code></td>
<td>strict (profil és aktiválás nélkül)</td>
<td><code>throttle.light:6,1</code> (account-email-confirm)</td>
<td>Body: a levélbeli link paraméterei (<code>id</code>, <code>hash</code>, <code>expires</code>, <code>signature</code>). Az aláírást és a lejáratot a webes <code>signed</code> middleware módján ellenőrzi; a link csak a bejelentkezett user saját fiókjára szól. Hibás link: 403 <code>invalid_email_change_link</code>; az új címet közben másik fiók lefoglalta: 409 <code>email_change_taken</code> (a függő csere megszűnik). Siker: <code>status</code> = <code>email_changed</code>; a régi címre értesítő levél megy. A levélbeli link a webes <code>account.email.confirm</code> route-ra szól (böngészőből is működik); az app a 2. fázis mélylinkjével vagy a levél értelmezésével kapja meg a paramétereket.</td>
</tr>
<tr>
<td><code>DELETE /api/v1/account/email/pending</code></td>
<td><code>api.v1.account.email.cancel-pending</code></td>
<td>strict (mint fent)</td>
<td><code>throttle.light:10,10</code> (account-email-cancel)</td>
<td>A függő csere visszavonása, 204, idempotens.</td>
</tr>
<tr>
<td><code>PATCH /api/v1/account/password</code></td>
<td><code>api.v1.account.password.update</code></td>
<td>strict + <code>api.confirmed</code></td>
<td><code>throttle.light:5,10</code> (account-password)</td>
<td>Body: <code>password</code> (a webes <code>Password::defaults()</code> szabály). A jelenlegi jelszót nem kéri újra: az újra-azonosítást az <code>api.confirmed</code> adja (a megerősítés jelszóval vagy e-mailes kóddal történt). Jelszó nélküli fióknál ez az első jelszó (<code>status</code> = <code>password_set</code>). Cserénél a <strong>többi eszköz</strong> refresh tokenje törlődik (a kiadott access tokenek a lejáratukig élnek), a cserét végző eszköz bejelentkezve marad; a tulajdonos értesítő levelet kap. Az új jelszó a régivel azonos: nincs változás.</td>
</tr>
<tr>
<td><code>GET /api/v1/account/social</code></td>
<td><code>api.v1.account.social.index</code></td>
<td>strict (profil és aktiválás nélkül)</td>
<td><code>throttle.light:30,1</code> (account-social)</td>
<td>Az összekapcsolt közösségi fiókok: <code>id</code>, <code>provider</code> (<code>google</code>, <code>facebook</code>, <code>apple</code>), <code>linked_at</code>. A provider-oldali azonosítót és a tokeneket nem adja ki.</td>
</tr>
<tr>
<td><code>POST /api/v1/account/social/{provider}</code></td>
<td><code>api.v1.account.social.store</code></td>
<td>strict + <code>api.confirmed</code></td>
<td><code>throttle.light:10,10</code> (account-social-connect)</td>
<td>Közösségi fiók hozzákötése a Fiók oldalról (a webes <code>account.social.connect</code> natív megfelelője, közös <code>SocialAccountLinkService</code> mögött). A body a <code>POST /auth/social/{provider}</code> mezői (<code>id_token</code> / <code>access_token</code> / <code>identity_token</code> + <code>nonce</code> + <code>authorization_code</code>), ugyanazokkal az ellenőrzőkkel; az e-mail-címnek nem kell egyeznie. Válasz: a frissített lista (mint a <code>GET /account/social</code>). Kikapcsolt vagy ismeretlen provider: 404; érvénytelen token: <code>invalid_social_token</code> (401); a provider-fiók már másé: 409 <code>social_account_taken</code>; a usernek már van másik fiókja ennél a providernél: 409 <code>social_provider_already_linked</code>. Ugyanennek a usernek az ugyanilyen kötése idempotens (200). Az Apple refresh tokent a kötés eltárolja (a fióktörléskori visszavonáshoz).</td>
</tr>
<tr>
<td><code>DELETE /api/v1/account/social/{id}</code></td>
<td><code>api.v1.account.social.destroy</code></td>
<td>strict + <code>api.confirmed</code></td>
<td><code>throttle.light:10,10</code> (account-social-destroy)</td>
<td>Leválasztás, 204. Ha ez az utolsó belépési mód: 409 <code>last_sign_in_method</code>. Apple-kötésnél az Apple refresh tokent előbb vissza kell vonni; ha nem sikerül, 502 <code>apple_revocation_failed</code> és a kötés marad. Más user kötésére 404. A leválasztás után egy újabb belépés ugyanazzal a megerősített e-mail-címmel újra összeköti a fiókot.</td>
</tr>
<tr>
<td><code>GET /api/v1/faq</code></td>
<td><code>api.v1.faq.index</code></td>
<td>nincs (publikus)</td>
<td><code>throttle.light:60,1</code> (api-faq, IP szerint)</td>
<td>A GYIK kategóriánként (<code>key</code>, <code>title</code>, <code>guest_reportable</code>, <code>items</code>[] <code>question</code>/<code>answer</code>) az <code>Accept-Language</code> nyelvén (<code>FaqContentService</code>, cache-elt). Nyilvános (<code>max-age=300</code>, <code>Vary: Accept-Language</code>); a belépési problémáknál is kell. A <code>key</code> a jegy <code>category_key</code>-je.</td>
</tr>
<tr>
<td><code>GET /api/v1/support/tickets</code></td>
<td><code>api.v1.support.tickets.index</code></td>
<td>strict (profil és aktiválás nélkül)</td>
<td><code>throttle.light:30,1</code> (support-tickets)</td>
<td>A saját jegyek (és a megerősített e-mail-címről vendégként beküldöttek, <code>User::visibleSupportTickets()</code>), legújabb elöl, kurzoros lapozással. Összefoglaló: <code>id</code>, <code>subject</code>, <code>status</code> (<code>open</code>, <code>answered</code>, <code>closed</code>), <code>category</code> (<code>key</code>, <code>title</code>), <code>created_at</code>, <code>closed_at</code>.</td>
</tr>
<tr>
<td><code>GET /api/v1/support/tickets/{id}</code></td>
<td><code>api.v1.support.tickets.show</code></td>
<td>strict (mint fent)</td>
<td><code>throttle.light:60,1</code> (support-ticket-show)</td>
<td>Egy jegy az eredeti szöveggel (<code>body</code>) és az admin válaszaival (<code>replies</code>[]: <code>author</code>, <code>body</code>, <code>created_at</code>). A jegyben a user tovább nem ír (egyirányú csatorna, mint a weben). Más user jegyére 404.</td>
</tr>
<tr>
<td><code>POST /api/v1/support/tickets</code></td>
<td><code>api.v1.support.tickets.store</code></td>
<td>strict (mint fent)</td>
<td><code>throttle.light:5,60</code> (support-report)</td>
<td>Jegy / hibabejelentés beküldése (a weben ugyanaz az entitás, <code>SupportTicketService</code>). Body: <code>body</code> (kötelező, legfeljebb 4000), <code>subject</code>, <code>category_key</code> (a GYIK-kategóriák kulcsai; elhagyva "Egyéb"), <code>chat_transcript</code> (legfeljebb <code>config('support.ticket.transcript_max_messages')</code> = 40 elem: <code>role</code> user/assistant, <code>content</code> elemenként legfeljebb 2000 karakter, az összhossz legfeljebb 40000 karakter, mint a webes jegynél). A jegy nyelve az <code>Accept-Language</code>. 201. Vendég-jegy (belépés nélkül) az API-n nincs.</td>
</tr>
<tr>
<td><code>POST /api/v1/support/chat</code></td>
<td><code>api.v1.support.chat.message</code></td>
<td>strict (mint fent)</td>
<td><code>throttle.light:20,10</code> (support-chat)</td>
<td>A támogatási AI-chatbot. Body: <code>message</code> (legfeljebb 2000), <code>history</code> (legfeljebb 20 elem, az app minden kérésben visszaküldi), <code>category_key</code>. Válasz: <code>reply</code>; <code>null</code>, ha az AI nincs konfigurálva vagy hibázott - ilyenkor az app a jegy beküldését ajánlja fel.</td>
</tr>
<tr>
<td><code>GET /api/v1/subscription</code></td>
<td><code>api.v1.subscription.show</code></td>
<td>jwt.auth + <code>api.gates</code></td>
<td><code>throttle.light:30,1</code> (subscription-show)</td>
<td><strong>Csak olvasható</strong> csomag-nézet: <code>plan</code> (<code>key</code>: free/standard/premium/platinum, <code>label</code>), <code>status</code> (<code>none</code>, <code>active</code>, <code>ending</code>: lemondva, a számlázási időszak végéig él), <code>renews_at</code> (aktív előfizetésnél), <code>ends_at</code> (<code>ending</code> állapotban), <code>quotas</code>: <code>likes</code> (a <code>like_quota</code> alakja), <code>qr_invitations</code> (<code>daily</code>, <code>monthly</code>: <code>limit</code>, <code>used</code>, <code>remaining</code>), <code>can_change_location</code>; <code>event_invites</code> (csak ha a funkció be van kapcsolva vagy a usernek van ilyen előfizetése, különben <code>null</code>). <strong>Ár, checkout, számlázási portál vagy vásárlási link nincs a válaszban</strong> (teszt őrzi). A <code>renews_at</code> a Stripe-ból jön (<code>SubscriptionOverviewService</code>), előfizetésenként egy órára cache-elve; Stripe-hibánál <code>null</code> (a hiba jelentve, egy percig nem próbálja újra).</td>
</tr>
<tr>
<td><code>POST /api/v1/qr/invitations</code></td>
<td><code>api.v1.qr.invitations.store</code></td>
<td>strict + <code>api.gates</code></td>
<td><code>throttle.light:10,1</code> (qr-invite)</td>
<td>Új QR-meghívó kiállítása (a webes <code>GET /qr/invite</code> megfelelője, közös <code>QrInvitationIssuer</code>/<code>QrService</code> mögött: napi és havi keret csomagonként, a Free napi kerete 1). 201, <code>data</code>: <code>code</code> (32 karakter), <code>url</code> (a QR-ban kódolt elfogadó link, <code>qr.accept</code>; az app ebből rajzolja a QR-képet, és ez a deep link is), <code>expires_at</code> (ISO 8601, 60 perc), <code>quota</code> (<code>daily</code>, <code>monthly</code>: <code>limit</code>, <code>used</code>, <code>remaining</code>; <code>null</code> a korlátlan keret). Elfogyott keretnél 403 <code>qr_quota_exceeded</code> a <code>period</code> (<code>daily</code>/<code>monthly</code>) és a <code>qr_quota</code> mezővel; a sikertelen próba nem fogyaszt keretet, a túllépés a weben is használt <code>qr_daily_limit_exceeded</code> / <code>qr_monthly_limit_exceeded</code> audit-eseményt rögzíti.</td>
</tr>
<tr>
<td><code>GET /api/v1/qr/invitations/{code}</code></td>
<td><code>api.v1.qr.invitations.show</code></td>
<td>jwt.auth + <code>api.gates</code></td>
<td><code>throttle.light:30,1</code> (qr-show)</td>
<td>A QR-ban kódolt link utolsó szegmense (32 karakter) alapján megmutatja, ki hívta meg a usert: <code>inviter</code> (<code>id</code>, <code>name</code>, <code>avatar_url</code>), <code>is_own_code</code>. A megtekintés nem használja el a kódot. Ismeretlen, lejárt vagy felhasznált kód: 404 <code>invalid_qr_code</code>.</td>
</tr>
<tr>
<td><code>POST /api/v1/qr/invitations/{code}/accept</code></td>
<td><code>api.v1.qr.invitations.accept</code></td>
<td>strict + <code>api.gates</code></td>
<td><code>throttle.light:10,1</code> (qr-accept)</td>
<td>Match a meghívóval (<code>QrService::acceptQrCode()</code>, egy egységet fogyaszt az elfogadó havi lájk-keretéből). Válasz: <code>matched_user_id</code>, <code>like_quota</code>. Hibák: 404 <code>invalid_qr_code</code>, 422 <code>cannot_accept_own_qr_code</code>, 409 <code>already_matched</code>, 403 <code>like_quota_exceeded</code> (a <code>like_quota</code>-val, link nélkül), 403 <code>match_not_allowed</code> (letiltás vagy korlátozás). Hibánál a kód a meghívónál marad; siker után egyszer használatos.</td>
</tr>
</tbody>
</table></div>
<p><strong>Hibakódok.</strong> Az 5/f pont üzleti hibáit is az <code>App\Exceptions\ApiFeatureException</code> rendereli (<code>{message, error}</code>): <code>not_matched</code>, <code>user_blocked</code>, <code>invalid_qr_code</code>, <code>cannot_accept_own_qr_code</code>, <code>last_sign_in_method</code>, <code>marketing_consent_unavailable</code>, <code>invalid_email_change_link</code>, <code>email_change_taken</code>, <code>qr_quota_exceeded</code>, <code>social_account_taken</code>, <code>social_provider_already_linked</code> (+ a már meglévők: <code>already_matched</code>, <code>like_quota_exceeded</code>, <code>match_not_allowed</code>). Csomaghoz kötött hiba itt sem ad linket vagy árat.</p>
<p><strong>Szándékosan csak webes funkciók</strong> (nincs API-megfelelő): a fellebbezés (<code>appeal.*</code>: a felfüggesztett user nem kap tokent), a csomag vásárlása, lemondása, visszatérítése, az elállás és a Stripe-portál (az appban nincs fizetés), az admin MFA, a push-feliratkozás (<code>push.*</code>: web push; a natív megfelelő a <code>devices/push-token</code>), a nyilvános jogi dokumentumlista és az impresszum, a vendég-hibabejelentő, a CSRF-heartbeat, az impersonation és az admin. A hiányzó, de tervezett pontok a Teendők oldalon vannak.</p>

<h2>6. Környezeti változók (<code>config/mobile.php</code>)</h2>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Változó</th>
<th>Jelentés</th>
</tr>
</thead>
<tbody>
<tr><td><code>MOBILE_IOS_MINIMUM_VERSION</code>, <code>MOBILE_ANDROID_MINIMUM_VERSION</code></td><td>A kikényszerített minimum appverzió (semver). Üres: nincs kikényszerítés.</td></tr>
<tr><td><code>MOBILE_IOS_LATEST_VERSION</code>, <code>MOBILE_ANDROID_LATEST_VERSION</code></td><td>A legújabb kiadott verzió; csak tájékoztató (az app frissítést ajánlhat).</td></tr>
<tr><td><code>MOBILE_IOS_STORE_URL</code>, <code>MOBILE_ANDROID_STORE_URL</code></td><td>Az app tárhely-oldala (App Store, Google Play); a 426-os válaszban és a <code>GET /api/v1/app/config</code>-ban.</td></tr>
<tr><td><code>IOS_TEAM_ID</code>, <code>IOS_BUNDLE_ID</code></td><td>Az Apple Developer Team ID és az app Bundle ID-ja: az <code>apple-app-site-association</code> <code>appIDs</code> értéke. Bármelyik hiánya: a fájl 404.</td></tr>
<tr><td><code>ANDROID_PACKAGE_NAME</code>, <code>ANDROID_SHA256_CERT_FINGERPRINTS</code></td><td>Az Android csomagnév és az aláíró tanúsítvány SHA-256 ujjlenyomata(i), vesszővel elválasztva (a feltöltési és a Play App Signing kulcsé is). Bármelyik hiánya: az <code>assetlinks.json</code> 404.</td></tr>
<tr><td><code>FIREBASE_ANDROID_CHANNEL_CHAT</code>, <code>FIREBASE_ANDROID_CHANNEL_DEFAULT</code></td><td>Az Android notification channel azonosítók (alapérték: <code>chat</code>, <code>general</code>; az app hozza létre őket). <code>config/services.php</code>.</td></tr>
<tr><td><code>GOOGLE_IOS_CLIENT_ID</code>, <code>GOOGLE_ANDROID_CLIENT_ID</code></td><td>A natív Google-belépés OAuth kliens-azonosítói (az ID token <code>aud</code>-ja); a webes <code>GOOGLE_CLIENT_ID</code> is elfogadott. Üresen (és web kliens nélkül) a mobil Google-belépés kikapcsolt. <code>config/services.php</code>.</td></tr>
<tr><td><code>FACEBOOK_CLIENT_ID</code>, <code>FACEBOOK_CLIENT_SECRET</code></td><td>A Facebook app azonosítója és titka: a <code>debug_token</code> ellenőrzés (és a webes belépés) ezeket használja. Titok nélkül a mobil Facebook-belépés kikapcsolt.</td></tr>
<tr><td><code>APPLE_BUNDLE_IDS</code></td><td>Az iOS app Bundle ID-ja (vesszővel több is): az identity token <code>aud</code>-ja és a kód-beváltás/visszavonás <code>client_id</code>-ja. Alapérték: <code>IOS_BUNDLE_ID</code>.</td></tr>
<tr><td><code>APPLE_TEAM_ID</code>, <code>APPLE_KEY_ID</code>, <code>APPLE_PRIVATE_KEY</code> / <code>APPLE_PRIVATE_KEY_PATH</code></td><td>Az Apple kliens-titok (ES256 JWT) aláírásához: Team ID (alapérték: <code>IOS_TEAM_ID</code>), a "Sign in with Apple" kulcs azonosítója, és a .p8 kulcs tartalma (a sortörések <code>\n</code>-ként is jöhetnek) vagy a fájl útvonala. Kulcs nélkül sem a mobil, sem a webes Apple-belépés nem kapcsol be.</td></tr>
<tr><td><code>APPLE_CLIENT_ID</code>, <code>APPLE_REDIRECT_URI</code></td><td>Csak a webes Apple-belépéshez: az Apple Services ID és a POST visszatérési cím (alapérték: a <code>social.apple.callback</code> route URL-je; az Apple Developer fiókban is be kell jegyezni).</td></tr>
<tr><td><code>LOGIN_APPLE_ENABLED</code></td><td>Az Apple-belépés kapcsolója a weben és az API-n (alapérték: igaz; a fentiek nélkül úgyis kikapcsolt).</td></tr>
<tr><td><code>JWT_CONFIRMATION_TTL_SECONDS</code></td><td>A <code>POST /api/v1/auth/confirm</code> tokenjének élettartama másodpercben (alapérték: 600). <code>config/auth.php</code>.</td></tr>
<tr><td><code>LOGIN_SMS_ENABLED</code>, <code>SMS_DRIVER</code>, <code>LOGIN_SMS_ALLOWED_COUNTRIES</code>, <code>LOGIN_SMS_RECONFIRM_AFTER_DAYS</code></td><td>Az SMS-es belépés a weben és az API-n közös (alapból kikapcsolt; lásd az <a href="{{ route('admin.docs.aws-sms-setup') }}">SMS-beállítás</a> oldalt). <code>LOGIN_EMAIL_LINK_ENABLED</code>: a belépő link kapcsolója (alapérték: igaz). <code>config/login.php</code>.</td></tr>
<tr><td><code>MOBILE_APP_CHECK_MODE</code></td><td><code>off</code> (alap) | <code>report</code> | <code>enforce</code>: a Firebase App Check eszköz-hitelesítés módja (2/a. fejezet). <code>config/mobile.php</code>. Éles működéshez <code>FIREBASE_CREDENTIALS</code> kell.</td></tr>
<tr><td><code>MOBILE_APP_CHECK_APP_IDS</code></td><td>Az engedélyezett Firebase-alkalmazás azonosítók (pl. <code>1:123:android:abc</code>), vesszővel elválasztva. Üresen a projekt bármelyik appja jó.</td></tr>
<tr><td><code>MOBILE_APP_CHECK_TURNSTILE_FALLBACK</code></td><td>Igaz: az <code>X-Turnstile-Token</code> fejléc érvényes Turnstile-tokenje is elfogadott az App Check helyett (Play Integrity / App Attest nélküli eszközökhöz). <code>TURNSTILE_SECRET_KEY</code> is kell hozzá.</td></tr>
<tr><td><code>LOGIN_SMS_GLOBAL_HOURLY_LIMIT</code>, <code>LOGIN_SMS_GLOBAL_DAILY_LIMIT</code></td><td>A globális SMS-megszakító: az összes kiküldött SMS óránkénti (alapérték 300) és napi (alapérték 2000, UTC) felső korlátja a weben és az API-n. 0: az adott korlát kikapcsolva. <code>config/login.php</code>.</td></tr>
<tr><td><code>PUSH_MOBILE_WHEN_WEB_ACTIVE</code></td><td>Ha igaz (alapérték), az app tokenjeire akkor is megy push, amikor a usernek aktív webes klienseje van (nyitott böngészőlap). <code>config/chat.php</code>.</td></tr>
<tr><td><code>FIREBASE_IOS_BADGE</code></td><td>Az iOS-badge az olvasatlanok összegére (alapérték: igaz). <code>config/services.php</code>.</td></tr>
</tbody>
</table></div>
<p>Éles környezetben az <code>APP_EXTRA_ENV_JSON</code> átadás (lásd az <a href="{{ route('admin.docs.deploy') }}">{{ __('admin-docs.pages.deploy.title', [], 'hu') }}</a> oldalt) viszi be őket; az appok megjelenése előtt üresen maradhatnak.</p>

<h2>7. Új végpont: ellenőrzőlista</h2>
<ul class="list-unstyled">
<li><input disabled type="checkbox"> A route a <code>routes/api.php</code> <code>v1</code> csoportjában, <code>api.v1.*</code> névvel; a middleware a route-on (<code>jwt.auth</code> vagy <code>JwtAuthMiddleware::strict()</code> a kényes végpontokra, plusz <code>api.gates</code> a funkció-végpontokra); a throttle egyezik a megfelelő webes route-éval.</li>
<li><input disabled type="checkbox"> Név a <code>lang/*/route_names.php</code>-ban mind a 6 nyelven (<code>ErrorReporterRouteNamesTest</code>), és a <code>RouteAuthenticationTest</code> (vagy indokolt allowlist-bejegyzés).</li>
<li><input disabled type="checkbox"> API Resource a válaszra, ISO 8601 dátumok, kurzoros lapozás; a közös logika service-ben, nem a webes controllerből másolva.</li>
<li><input disabled type="checkbox"> Minden új szöveg <code>__()</code>-n át, mind a 6 nyelven; a végpont sora ide, a végpontok táblázatába.</li>
<li><input disabled type="checkbox"> Tesztek: a fő út, a 401, a 403-as kapuk, a validáció, a throttle.</li>
</ul>
