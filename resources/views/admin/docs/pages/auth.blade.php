<p>A belépési és regisztrációs módok, a fiók kötelező aktiválása, a jelszó-újramegerősítés, az adminok kétlépcsős
azonosítása (MFA) és az állapotmentes API-hitelesítés (JWT). A jogi és adatvédelmi szempontokat a
<a href="{{ route('admin.docs.login-privacy-checklist') }}">{{ __('admin-docs.pages.login-privacy-checklist.title', [], 'hu') }}</a> oldal tárgyalja,
a kulcsok beszerzését a <a href="{{ route('admin.docs.fcm-social-login') }}">{{ __('admin-docs.pages.fcm-social-login.title', [], 'hu') }}</a>.</p>
<hr>
<h2>1. Belépési módok</h2>
<p>Az e-mail + jelszó mindig elérhető; a többi mód a <code>config/login.php</code> kapcsolóival (<code>LOGIN_*_ENABLED</code>) kapcsolható,
egy kikapcsolt mód gombja és végpontjai is eltűnnek (<code>App\Support\LoginMethods</code>).</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Mód</th>
<th>Controller / service</th>
<th>Szabályok</th>
</tr>
</thead>
<tbody>
<tr>
<td>E-mail + jelszó</td>
<td><code>LoginController</code> (laravel/ui)</td>
<td>Rossz jelszónál a keretrendszer belépés-zárolása; a sikertelen kísérlet és a zárolás audit-eseményt ír (lásd <a href="{{ route('admin.docs.events') }}">{{ __('admin-docs.pages.events.title', [], 'hu') }}</a>)</td>
</tr>
<tr>
<td>Belépési link e-mailben</td>
<td><code>LoginLinkController</code>, <code>LoginLinkService</code></td>
<td>Egyszer használatos, 15 percig érvényes link, újraküldés 60 mp után. A link megnyitása (GET) csak megerősítő oldalt mutat, a belépés egy gombnyomás (POST) - egy levelező-előnézet így nem léptetheti be a usert. Ismeretlen címre is ugyanaz a válasz (nem derül ki, létezik-e a fiók)</td>
</tr>
<tr>
<td>Telefonszám + SMS-kód</td>
<td><code>PhoneLoginController</code>, <code>PhoneCodeService</code></td>
<td>Alapból kikapcsolva (költség). 10 percig érvényes kód, 5 próbálkozás, csak a <code>LOGIN_SMS_ALLOWED_COUNTRIES</code> országaiba. A kód a kérőhöz kötődik (<code>PhoneCodeService</code>): telefonszámonként, kötésenként (a weben a session, a mobil API-n a <code>challenge_id</code>) és célonként (belépés, ill. Fiók oldali hozzáadás) külön kód él, saját próbálkozás-számlálóval és 60 mp-es újraküldési várakozással, így aki egy idegen számára kér kódot, az a tulajdonos kódját nem írja felül, és a hibás tippjeivel sem égeti el. Napi limit: telefonszám + IP szerint 5 SMS (ez állítja meg az egy helyről jövő küldözgetést, így egy idegen nem zárhatja ki a tulajdonost az SMS-es belépésből), telefonszámonként összesen 15 (költségvédelem; csak több IP-ről, SMS-enként captchával meríthető ki). A belépésnél a limit üzenete az e-mail-címes belépést és az „Elfelejtett jelszó” oldalt ajánlja. Az országhívó nélküli (pl. „06 30 …") számot előbb a látogató országa (CloudFront-fejléc), ha ott nem érvényes mobilszám, az engedélyezett országok szerint értelmezi (<code>PhoneNumber::normalizeWithFallback()</code>); ha a látogató országában is érvényes, az ottani olvasat marad, és a hibaüzenet az országhívós megadást javasolja. Az SMS-küldés közös <code>sms</code> throttle-t használ (5 / 10 perc). A napi limiteket és az újraküldési várakozást a küldés atomian ellenőrzi (a számláló előbb nő, és a megnövelt értéket veti össze a limittel; az újraküldést <code>Cache::add()</code> foglalja), így párhuzamos kérésekkel sem léphető túl; az elutasított küldés nem fogyaszt a keretből. Új számnál a regisztráció a <code>/register/phone/complete</code> oldalon fejeződik be. <strong>Újrakiosztott szám elleni védelem</strong> (<code>App\Services\PhoneLoginStepUpService</code>): ha a fiók számát több mint <code>LOGIN_SMS_RECONFIRM_AFTER_DAYS</code> napja (alapból 90, 0: kikapcsolva) nem igazolta senki (<code>phone_verified_at</code>: regisztráció, Fiók oldali hozzáadás vagy SMS-es belépés), az SMS-kód nem léptet be, hanem a fiók e-mail-címére belépő link megy. A címet az oldal nem mutatja meg, hogy a szám új tulajdonosa ne tudja meg. A belépés akkor sikeres, és a szám igazolása akkor frissül, ha a linket <strong>ugyanabban a böngészőben</strong> nyitják meg; ilyenkor aktiválatlan címnél ez nem átvétel (a session a számot és a címet is igazolta), csak aktiválás. Más böngészőben a link csak beléptet, a szám igazolása nem frissül. Minden sikeres SMS-es belépés frissíti a <code>phone_verified_at</code>-et (az auditból kimarad), így az aktív SMS-es belépőket ez nem érinti. Kikapcsolt belépő linknél az e-mail-címes belépést kéri. A Fiók oldalon a szám friss megerősítés után törölhető, ha marad más belépési mód (ugyanaz a szabály, mint a Google/Facebook leválasztásánál: <code>User::hasSignInMethodBesides()</code>); kikapcsolt SMS-belépésnél mindig törölhető</td>
</tr>
<tr>
<td>Google / Facebook / Apple</td>
<td><code>SocialLoginController</code>, <code>AppleSocialiteProvider</code></td>
<td>Socialite; új fióknál a név, a születési dátum, az ország és a jogi elfogadás (és ha a provider nem adott, az e-mail-cím) a <code>/register/social/complete</code> oldalon pótolható. Ha a provider által igazolt cím már egy fiókhoz tartozik, ahhoz kötjük: aktivált fióknál egyszerűen, aktiválatlannál átvételként (lásd 2. pont). Ez az automatikus összekötés <strong>csak a Google-nál</strong> van, mert az a válaszában kifejezetten igazolja a címet (<code>email_verified</code>). A Facebook ilyen jelzést nem ad (csak a dokumentációja szerint megerősített a cím), ezért ha a Facebook-fiók címe egy meglévő fiókhoz tartozik, nem lépünk be: a cím tulajdonosa belépő linket kap, és a Facebook-fiók csak akkor kötődik a fiókhoz, ha a linket <strong>ugyanabban a böngészőben</strong> használja fel, amelyikben a Facebook-belépést indította (<code>App\Services\PendingSocialLinkService</code>, legfeljebb a link élettartamáig). Más böngészőben a link csak beléptet: így egy idegen Facebook-fiókkal indított kísérlet a cím tulajdonosának kattintásával sem kötődik a fiókhoz. Kikapcsolt belépő linknél a belépés oldala azt kéri, hogy a user a korábbi módjával lépjen be, és a Fiók oldalon kösse össze a fiókokat. Ha a cím foglalt, de a provider nem igazolta, vagy a cím tiltott, a hiba már a visszatéréskor a belépés oldalán jelenik meg, nem a kiegészítő űrlap kitöltése után. A Fiók oldalon friss megerősítés után új Google/Facebook-fiók köthető a fiókhoz (eltérő vagy hiányzó e-mail-címmel is, providerenként egy; <code>POST /account/social/{provider}</code>, <code>SocialLoginController::connect()</code>): ugyanazt a callback URL-t használja, mint a belépés, a sessionben jelölt összekötéssel, ezért a <code>/login/{provider}/callback</code> nem csak vendégeknek szól - belépett usernek csak a saját összekötését folytatja, minden mást a főoldalra irányít. Más userhez tartozó provider-fiók nem köthető át. A kapcsolat friss megerősítés után leválasztható, ha marad más belépési mód (jelszó, másik social fiók, telefonszám bekapcsolt SMS-belépéssel, vagy - megerősített címmel - a belépési link)</td>
</tr>
<tr>
<td>Sign in with Apple</td>
<td><code>AppleSocialiteProvider</code> (saját Socialite provider, csomag nélkül), <code>AppleClientSecret</code>, <code>AppleAuthService</code></td>
<td>Az App Store 4.8 előírása miatt kell (van más közösségi belépés), és mert aki iOS-en Apple-lel regisztrált, annak a weben is be kell tudnia lépni. A webes kör <code>response_mode=form_post</code>-ot használ: az Apple a <code>POST /login/apple/callback</code>-re (<code>social.apple.callback</code>) küldi a kódot, ami <strong>session és süti nélkül</strong> fut (a cross-site POST-ot a Lax session-süti nem kíséri, egy <code>web</code> csoportbeli route pedig új sessiont indítana és felülírná a user valódi sütijét), és a kódot/state-et átirányítja a <code>GET /login/apple/callback</code>-re. A user az Apple <code>id_token</code>-jéből áll elő (JWKS-aláírás, <code>aud</code> = a Services ID, nonce a sessionből); a cím az <code>email_verified</code> claim szerint igazolt (a privát relay cím is), ezért a Google-höz hasonlóan automatikusan kötődik a meglévő fiókhoz (aktiválatlannál átvétel). Az Apple refresh tokenjét titkosítva tároljuk (<code>social_accounts.refresh_token</code> és <code>refresh_token_client_id</code>), mert fióktörléskor vissza kell vonni (<code>AppleAuthService::revokeRefreshToken()</code>; a fióktörlés a törlés előtt, a Fiók oldali leválasztás a kötés törlése előtt visszavonja; ha az Apple nem érhető el, a kötés marad, és a user később újrapróbálhatja). Az env-változók és a mobil (natív) ág: <a href="{{ route('admin.docs.api') }}">{{ __('admin-docs.pages.api.title', [], 'hu') }}</a> 5/c.</td>
</tr>
</tbody>
</table></div>
<p>A vendég-űrlapok (belépés, regisztráció, jelszó-emlékeztető, link- és SMS-küldés) a route-on <code>guest</code> middleware-t,
a küldő végpontok emellett <code>bot-block</code>-ot (nem böngésző HTTP-kliensek kiszűrése) és throttle-t kapnak. A belépés, a
regisztráció, a jelszó-emlékeztető, a link- és az SMS-küldés Cloudflare Turnstile captchát kér (<code>App\Rules\Turnstile</code>; az SMS
újraküldése és a Fiók oldali telefonszám-hozzáadás kódküldése is, <code>bot-block</code>-kal együtt, így minden kiküldött SMS egy captchába kerül),
a regisztráció ezen felül honeypot mezőt is (<code>App\Rules\Honeypot</code>). Kulcs nélkül (<code>TURNSTILE_SECRET_KEY</code>) a captcha csendben
kikapcsol - élesben ezt a szabály óránként egyszer jelzi a hibajelentőn át (a kérést nem utasítja el, hogy egy hiányzó kulcs ne
zárjon ki minden usert). A jelszavas belépés (<code>POST /login</code>) az e-mail+IP alapú <code>ThrottlesLogins</code> zár mellett route-szintű, IP-nkénti korlátot is kap (30 próbálkozás / perc, <code>throttle.light:30,1,login-ip</code>, minden e-mail-címre együtt), így egy IP nem próbálgathat korlátlan számú különböző címet. A social és a telefonos regisztráció befejező űrlapja (<code>POST /register/social/complete</code>,
<code>/register/phone/complete</code>) saját throttle-t kap (5 / perc IP-nként): a foglalt e-mail-címre adott hiba miatt
különben egyetlen igazolt sessionnel korlátlanul ki lehetne próbálni, hogy egy cím regisztrálva van-e. A Fiók oldali
telefonszám-hozzáadás csak a kód igazolása után jelzi, ha a szám egy másik fiókhoz tartozik (a szám birtokosának), így
SMS nélkül nem deríthető ki, kinek van fiókja egy számmal.</p>
<h2>2. Regisztráció és kötelező aktiválás</h2>
<ul>
<li>A regisztráció (<code>RegisterController</code>, közös rész: <code>Auth\Concerns\CreatesRegisteredUser</code>) a jogi dokumentumok elfogadását és - minden kézzel beírt címnél (jelszavas, telefonos, e-mail nélküli Facebookos regisztráció és e-mail-csere) - nem eldobható, nem tiltott e-mail-címet kér
(<code>NotDisposableEmail</code>, <code>EmailNotBlocklisted</code>, lásd <a href="{{ route('admin.docs.account-deletion') }}">{{ __('admin-docs.pages.account-deletion.title', [], 'hu') }}</a>).
A fiók <strong>egy tranzakcióban</strong> jön létre: a user, a profil (social/telefonos útnál), a jogi elfogadások naplója, a
social kötés, illetve a telefonszám visszaélés-jele (tiltott számnál a korlátozás) - ha bármelyik elhasal, nem marad félig
létrejött fiók (elfogadási napló, belépési mód vagy korlátozás nélkül); korábban a user sor megmaradt. A DynamoDB-be már beírt
elfogadást a visszagörgetés nem törli, az nem létező userre mutat. Minden regisztrációs út
egyformán zárul (a sikeres tranzakció után): <code>Registered</code> esemény (megerősítő levél, ha a cím nincs igazolva; audit), a GA4 <code>sign_up</code> jelzése
(<code>ga_sign_up</code>), és a belépés auditja <code>registration</code> móddal - a social és a telefonos regisztrációnál a
<code>provider</code> mezőben a <code>google</code>/<code>facebook</code>, illetve az <code>sms</code>. A telefonos regisztráció a kód-lépés
„maradjak bejelentkezve" választását követi; a social regisztráció és belépés mindig emlékszik (a social gomboknál nincs ilyen
választás). Jelszó nélküli fióknál a remember süti jelenleg hatástalan, lásd <a href="{{ route('admin.docs.todo') }}#maradjak-bejelentkezve-jelszo-nelkuli-fiokok-2026-11-11">{{ __('admin-docs.pages.todo.title', [], 'hu') }}</a>. Közben kikapcsolt provider (vagy SMS-belépés) függő regisztrációja nem fejezhető be (404).</li>
<li>A <strong>jelszavas (e-mailes) regisztrációs űrlap</strong> csak az e-mail-címet, a jelszót, az országot és a jogi elfogadást kéri. Az országválasztó (a jogi dokumentumok verziója) a social/telefonos gombok és az „vagy e-maillel" elválasztó alatt, az e-mailes blokkban áll: a social és a telefonos folyamat az országot nem viszi át, azt a saját kiegészítő oldalán kérdezi újra. A becenevet, a születési dátumot és a nemet az <strong>onboarding</strong> első lépése kéri (<code>GET /onboarding/details</code>, <code>OnboardingController</code>), a profilképet a második (<code>GET /onboarding/avatar</code>): ez a két, a <code>/profile</code> oldaltól különálló aloldal. A regisztráció a usert profil nélkül hozza létre, a becenév helyén addig az e-mail-cím helyi része áll (a <code>users.name</code> nem lehet üres). A születési dátumra a nagykorúság-ellenőrzés (<code>AdultBirthdate</code>) az onboardingban fut. A social és a telefonos regisztrációs űrlap továbbra is a nevet, a születési dátumot és a <strong>nemet</strong> kéri a regisztrációkor: ezek azonnal a <code>Profile</code>-ba kerülnek, így az onboarding első lépése náluk kimarad, és csak a profilkép marad hátra. A nem és a születési dátum később nem módosítható. A belépési és regisztrációs oldalon a social (és telefonos) gombok alatt egymondatos adatkezelési tájékoztató áll (<code>&lt;x-data-processing-notice compact&gt;</code>), a teljes szöveg a social/telefonos kiegészítő oldalon.</li>
<li>Az onboarding <strong>kötelező</strong>: amíg a személyes adatok (nem és születési dátum) vagy a profilkép (feltöltött fotó vagy illusztrált avatar) hiányzik (<code>Profile::isComplete()</code>), az <code>EnsureProfileIsComplete</code> minden más oldalról ide irányít, előbb az első, aztán a második lépésre. Kivétel az <code>onboarding.*</code> és a <code>profile.*</code> útvonalak (a <code>/profile</code> oldal változatlanul elérhető marad, a képválasztó is a profilkép mentő végpontjait hívja). A profilképet ugyanaz az <code>avatar-manager</code> komponens menti, mint a <code>/profile</code> oldalon (az eltávolítás gombja nélkül); a „Tovább" gomb a mentésig inaktív. Ez a social és a telefonos regisztrációval érkező, valamint a már meglévő, profilkép nélküli usereket is érinti.</li>
<li>Az e-mail-cím megerősítése <strong>kötelező</strong> (<code>EnsureEmailIsVerified</code>, nincs kapcsoló): amíg nincs megerősítve,
minden bejelentkezett oldal az <code>/email/verify</code>-ra irányít. Kivétel a megerősítés és az újraküldés, a kijelentkezés, a
fiókbeállítások (elírt cím javítása, export, törlés), a saját hibajegyek, a jogi oldalak és a fellebbezés. A megerősítő
link <strong>csak a linkben szereplő fiókkal belépve</strong> aktivál (<code>VerificationController::verify()</code>):
kijelentkezve a belépés oldalára visz (tájékoztató üzenettel), és bármelyik belépési mód után visszahoz a linkre; másik
fiókkal belépve nem aktivál, és a belépett fiókot sem váltja át. Ok: ha valaki idegen e-mail-címmel regisztrál (jelszóval,
SMS-sel vagy e-mail nélküli Facebookkal), a cím tulajdonosa korábban egy kattintással aktiválta a más által létrehozott
fiókot, amihez utána a Google/Facebook-belépése is automatikusan hozzákötődött. A jelszó-visszaállítás és a belépő link is
aktivál (a levél megérkezése igazolja a címet), de ez <strong>átvétel</strong> (lásd lent). Az API-belépés aktiválatlan usernek 403-at ad.</li>
<li><strong>Aktiválatlan fiók átvétele</strong> (<code>UnverifiedAccountClaimService</code>): ha valaki belépő linkkel,
jelszó-visszaállítással, vagy a címet igazoló Google/Facebook-fiókkal lép be egy még nem aktivált fiókba (social esetén a
Google/Facebook-kötés az átvétel után jön létre), igazolta ugyan, hogy övé a postafiók, de azt nem, hogy ő hozta
létre a fiókot - a regisztráló lehetett egy idegen is, aki a saját belépési módjával (jelszó, SMS, e-mail nélküli Facebook)
továbbra is belépne. Ezért az átvétel aktiválja a fiókot, és törli a többi belépési módját: a jelszót (visszaállításnál
csak az új marad), a telefonszámot, a Google/Facebook-kötéseket és a függőben lévő e-mail-cserét; kilépteti a fiók többi
webes sessionjét (<code>users.sessions_invalidated_at</code>, lásd 5. pont), érvényteleníti a „remember me" sütiket
(<code>remember_token</code> csere) és a mobil refresh tokeneket. A törlések egy tranzakcióban futnak (félúton elhasaló átvétel
után sem marad meg a regisztráló belépési módjainak egy része). Egy épp ekkor futó API-belépés a token beírása után az írási
kapcsolatról újra megnézi a jelszót, és ha az közben eltűnt, visszavonja a friss tokent (<code>Api\AuthController::login()</code>).
Számlázási adat (Billingo-partnerrel) és Stripe-ügyfél nem öröklődhet át: aktiválatlan fiók nem érheti el a számlázási, a
fizetési és az előfizetési oldalakat (<code>EnsureEmailIsVerified</code>), a mobil API-ba pedig be sem léphet - ezt az
<code>EmailVerificationRequiredTest</code> rögzíti. Ha ez a gát megnyílna, az átvételnek ezeket is le kellene választania.
A webes belépésnél egy ugyanabban a másodpercben induló session elvileg túlélheti a kiléptetést (a
<code>sessions_invalidated_at</code> másodperc pontosságú). Audit-esemény: <code>unverified_account_claimed</code>
(<code>via</code>, <code>removed_sign_in_methods</code>). Ha volt mit törölni (visszaállításnál a régi jelszón kívül), az első
kirajzolt oldalon figyelmeztetés jelenik meg (a session <code>persistent_warning</code> kulcsa, a köztes átirányításokat is
túléli). A belépő link levele és oldalai, valamint az elfelejtett jelszó oldala ezt előre jelzik. Ugyanígy jár a jóhiszemű
regisztráló is, ha az aktiváló levél helyett belépő linkkel vagy jelszó-visszaállítással aktivál (a kettő itt nem
különböztethető meg): a telefonszámot és a Google/Facebook-kötést újra hozzá kell adnia. Az aktiváló link a saját
sessionben nem átvétel, minden belépési mód marad. A személyes adatok (becenév, nem, születési dátum) nem törlődnek.</li>
<li><strong>Aktiválatlan fiókok törlése</strong>: a 3 napnál (<code>config/auth.php</code>
<code>verification.delete_unverified_after_days</code>) régebben regisztrált, soha nem aktivált, nem admin fiókokat a napi
<code>users:delete-unverified</code> parancs (<code>DeleteUnverifiedAccountsCommand</code>) a user saját fióktörlésével
azonos módon törli (<code>AccountDeletionService</code>: anonimizálás + soft delete), így az e-mail-cím és a telefonszám
újra szabad. Egy idegen címre létrehozott fiók így legfeljebb ennyi ideig foglalja a címet. A határidőt az aktiváló levél és
az <code>/email/verify</code> oldal is jelzi. Az admin által létrehozott fiók eleve aktivált, ezt nem érinti.</li>
</ul>
<h2>3. Jelszó-újramegerősítés</h2>
<p>A kényes fiókműveletek (e-mail- és jelszócsere, TOTP kikapcsolása, valamint a belépési módok módosítása: a telefonszám
hozzáadása és törlése, a Google/Facebook-fiók összekötése és leválasztása) a <code>password.confirm</code> middleware
mögött vannak, hogy egy ellopott, nem friss session ne tudjon saját belépési módot felvenni, vagy a tulajdonosét leválasztani: 3 órán belül egyszer újra meg kell adni a jelszót (<code>AUTH_PASSWORD_TIMEOUT</code>). A fióktörlés szándékosan nem tartozik ide (lásd a Fiók törlése oldalt). Jelszó nélküli fióknak
(social vagy SMS-regisztráció) e-mailben küldött kód jár helyette (<code>IdentityConfirmationCodeService</code>: 10 perc, 5 próbálkozás,
utána 15 perc zárolás); jelszóval rendelkező user kóddal nem erősíthet meg. A megerősítő végpont (<code>POST /password/confirm</code>)
throttle-t kap (6 kérés / 10 perc userenként) - korábban nem volt, és egy ellopott sessionnel a jelszó korlátlanul próbálgatható
volt. A kódnál (és az admin MFA e-mail/TOTP kódjánál, <code>MfaService</code>) a próbálkozás az ellenőrzés <strong>előtt</strong> számít (atomi
Redis INCR), a kereten túli kérés a kódot meg sem nézi - korábban csak a hibás kód után nőtt a számláló, így párhuzamos
kérésekkel több tipp is leadható volt. <strong>Biztonsági értesítők:</strong> az e-mail-csere megerősítése után a <strong>régi</strong> címre megy
levél (<code>EmailChangedNotification</code>, az új cím maszkolva, ügyfélszolgálati linkkel), a jelszócseréről, a jelszó-visszaállításról
és egy jelszó nélküli fiók első jelszavának beállításáról a fiók címére (<code>PasswordChangedNotification</code>, jelszó-visszaállító
linkkel) - korábban egyikről sem ment értesítés. A megerősítés a sessionhez kötődik (kijelentkezéskor elvész), de egy <strong>friss, explicit belépés</strong> (jelszó, belépő link, SMS, social, regisztráció, jelszó-visszaállítás) maga is megerősítésnek számít, és ugyanazt a 3 órás ablakot nyitja (<code>ConfirmIdentityOnFreshLogin</code>). Nem számít annak a „remember me" sütiből visszaléptetett session és az admin átjelentkezése egy user nevében (az átjelentkezés elején és végén a jelző törlődik).</p>
<h2>4. Kétlépcsős azonosítás (MFA) - csak adminoknak</h2>
<ul>
<li>Minden nem Regular szerepkörű user (Superadmin, UserAdmin, BillingAdmin) számára kötelező, ha <code>MFA_ENABLED=true</code>
(<code>MfaService::isRequiredFor()</code>). A módok: e-mailben küldött kód és TOTP-alkalmazás (<code>MFA_METHODS</code>).</li>
<li>Az <code>EnsureMfaVerified</code> a globális middleware-lánc első kapuja: amíg az admin nem igazolta a második faktort, csak az
<code>/mfa</code> oldalak és a kijelentkezés érhetők el.</li>
<li>E-mail-kód: 10 percig érvényes, 60 mp-es újraküldés; 5 hibás kísérlet után 15 perc zárolás. A TOTP-titok titkosítva tárolódik
(<code>mfa_totp_secret</code>), kikapcsolása jelszó-megerősítést kér. Elveszett eszköznél: <code>php artisan mfa:reset {email}</code>.</li>
</ul>
<h2>5. A web-kérések middleware-lánca</h2>
<p>A hitelesítést a route kéri (<code>auth</code>, <code>guest</code>, <code>admin</code>, <code>admin.permission:*</code>) - a controller konstruktorában nem
(kivétel a laravel/ui <code>Auth::routes()</code> scaffolding). Ezt a <code>tests/Feature/RouteAuthenticationTest</code> őrzi: minden
alkalmazás-route route-szintű hitelesítést kér, vagy szerepel a szándékosan publikus route-ok listáján - új publikus
route-ot oda kell felvenni. A bejelentkezett kérésen ezután a globális kapuk sorrendje (<code>bootstrap/app.php</code>):</p>
<ol>
<li><code>EnsureSessionIsCurrent</code> - kilépteti azt a sessiont, amelyik a <code>users.sessions_invalidated_at</code> előtt lépett
be (a belépés idejét a <code>RecordSessionLoginTime</code> listener írja a sessionbe, <code>auth.logged_in_at</code>; a
„remember me" sütis visszaléptetés és az átjelentkezés is belépésnek számít). Kiléptetés után a belépésre irányít
(<code>AuthenticationException</code>, JSON-kérésre 401), mert az útvonal <code>auth</code> middleware-je már előtte lefutott. A háttér
poll-/heartbeat-végpontokon is fut. Nincs plusz I/O (a user a session-feloldáskor amúgy is betöltődik). Állítja az
aktiválatlan fiók átvétele (lásd 2. pont), a jelszó-visszaállítás (aktivált fióknál is; az itteni belépés utána jön, így ez
a session marad) és a Fiók oldali jelszócsere (<code>AccountController::updatePassword()</code>: az aktuális session belépési
idejét az érvénytelenítéshez igazítja, így csak a többi lép ki). Az első jelszó beállítása (jelszó nélküli fióknál) nem
léptet ki senkit. A „remember me" sütiket jelszócserénél a Laravel maga érvényteleníti (a sütiben a jelszó-hash is
benne van), a mobil refresh tokenek mindkét esetben törlődnek;</li>
<li><code>EnsureMfaVerified</code> - adminnál a második faktor;</li>
<li><code>EnsureAccountNotSuspended</code> - a felfüggesztett user a fellebbezési oldalra kerül;</li>
<li><code>EnsureEmailIsVerified</code> - kötelező aktiválás;</li>
<li><code>EnsureRegionSwitchCooldown</code> - túl gyors régióváltás (csak többrégiós üzemben);</li>
<li><code>EnsureLegalCompliance</code> - régió-ellenőrzés és a jogi dokumentumok új verzióinak elfogadása;</li>
<li><code>EnsureProfileIsComplete</code> - kitöltetlen profilnál (személyes adatok vagy profilkép hiányzik) az onboarding megfelelő lépése.</li>
</ol>
<p><strong>AJAX-kérések és a kapuk.</strong> A felfüggesztés, a régiózár, a jogi elfogadás és a profil-kapu normál oldalkérésre átirányít. Az oldalakról
hívott JSON-kérésre (axios: lájk, chat, letiltás...) 403 + <code>{"message", "redirect"}</code> JSON a válasz
(<code>App\Support\GateResponse</code>): egy átirányítást az axios követne, és a céloldal HTML-jét „sikerként” kapná vissza, pl. egy lájk
„elküldve” lenne, pedig a kapu miatt sosem rögzült. A kliens (<code>resources/js/bootstrap.js</code>, axios-interceptor) a <code>redirect</code> címre
navigál, a hívó oldali hibakezelés lefutása nélkül. Ugyanitt: 401-re (a munkamenet közben lejárt) az oldal újratöltődik, ami a belépő oldalra visz, és
belépés után ide tér vissza (sessionStorage-védelem a végtelen újratöltés ellen); 419-re egyszer friss CSRF-tokennel újrapróbál. A <code>cookie-consent.*</code>
és a <code>language.update</code> útvonal az MFA, a felfüggesztés, a jogi, a régiózár és a profil-kapu alól is kivétel, különben kapu mögött a süti-hozzájárulás sosem állna be, és a láblécben látszó nyelvválasztó sem működne (a user nem tudna a saját nyelvére váltani az ÁSZF elfogadása előtt).
<strong>A felület nyelve.</strong> A választott nyelv az <code>app_locale</code> sütiben él; a böngésző nyelvéből kitalált nyelv is oda kerül (<code>ApplyWebLocale</code>), de a <code>users.locale</code>-t (ezen megy az e-mail) kizárólag a nyelvválasztó beküldése írja (<code>SwitchLanguageController</code>; admin átjelentkezése alatt a megszemélyesített user nyelve érintetlen). Belépéskor, "remember me" visszaléptetéskor és átjelentkezéskor a <strong>mentett</strong> nyelv kerül a sütibe (<code>ApplySavedLocaleOnLogin</code>), vagyis a vendégként választott nyelv a belépéskor a mentettre vált.
A <code>throttle.light</code> 429-es JSON-válasza a user nyelvén adja az üzenetet (<code>errors.429.text</code>), a kliens ezt mutatja
(<code>resources/js/http-errors.js</code>: csak a 403, 409, 422 és 429 üzenetét használja, a keretrendszer 404/5xx üzenetét sosem).</p>
<h2>6. API-hitelesítés (JWT + forgatott refresh token)</h2>
<p>A <code>/api/v1/auth/*</code> végpontok (<code>Api\AuthController</code>) állapotmentes tokeneket adnak egy jövőbeli mobilalkalmazásnak:</p>
<ul>
<li><strong>Belépés</strong> (<code>POST /api/v1/auth/login</code>, <code>throttle:api-login</code>): e-mail + jelszó. Aktiválatlan, felfüggesztett és MFA-köteles
(admin) user nem kap tokent (403, géppel olvasható <code>error</code> kóddal).</li>
<li><strong>Regisztráció, aktiválás, jelszó-visszaállítás, közösségi belépés</strong> (3. fázis; <code>POST /api/v1/auth/register</code>, <code>/auth/email/resend</code>,
<code>/auth/email/verify</code>, <code>/auth/password/forgot</code>, <code>/auth/password/reset</code>, <code>/auth/social/{provider}</code>, <code>/auth/social/complete</code>): ugyanazokat a szabályokat követik, mint a
webes megfelelőik, a közös részek service-ben vannak (<code>UserRegistrationService</code>, <code>PasswordResetService</code>, <code>ApiAuthSessionService</code>, <code>MobileSocialLoginService</code>); ahol a web sessiont
használ, ott az API aláírt linket (aktiválás) vagy rövid életű, titkosítva tárolt tokent (<code>registration_token</code>, 15 perc) használ. Aktiválatlan user nem kap tokent. Turnstile az API-n nincs, helyette az eszköz-hitelesítés (Firebase App Check, <code>api.app-check</code>, opcionális Turnstile-tartalékkal) véd, lásd az api oldal 2/a. fejezetét. A login, a
regisztráció, az aktiválás-újraküldés és a jelszó-visszaállítás e-mail-címenkénti, IP-független korlátot is kap (lásd lent). Részletek, mezők, hibakódok:
<a href="{{ route('admin.docs.api') }}">{{ __('admin-docs.pages.api.title', [], 'hu') }}</a> 5/c.</li>
<li><strong>SMS-es és linkes belépés, megerősítés kényes művelethez, fióktörlés, telefonszám</strong> (4. fázis; <code>POST /api/v1/auth/phone/{send,resend,verify,complete}</code>, <code>/auth/link/{send,consume}</code>,
<code>/auth/confirm</code>, <code>/auth/confirm/code</code>, <code>DELETE /api/v1/account</code>, <code>/api/v1/account/phone*</code>): a webes szabályok és limitek ugyanazokból a service-ekből (<code>PhoneCodeService</code>, <code>PhoneLoginService</code>,
<code>PhoneLoginStepUpService</code>, <code>AccountPhoneService</code>, <code>IdentityConfirmationCodeService</code>, <code>AccountDeletionService</code>). A web sessionje helyett a <strong>kötési kulcs</strong> a szerver által kiadott <code>challenge_id</code>: az SMS-kód, az újraküldési várakozás, a próbálkozás-számláló
és a régóta nem igazolt szám e-mailes megerősítése is ehhez kötődik (az "ugyanabban a böngészőben" szabály az API-n "ugyanazzal a <code>challenge_id</code>-vel"). A webes <code>password.confirm</code> megfelelője a <code>confirmation_token</code> (a userhez és a JWT <code>sid</code>-jéhez kötött, 10 perces; az
<code>X-Confirmation-Token</code> fejlécben, <code>api.confirmed</code> middleware): jelszavas usernél jelszóval, jelszó nélkülinél e-mailes kóddal kapható. A fióktörlés az API-n megerősítést kér (a weben tulajdonosi döntésre nem), és visszavonja az Apple-tokent is. Aktiválás a regisztráló eszközén: az <code>activation_token</code> miatt a saját
jelszó nélküli regisztráció aktiválása nem számít átvételnek. Részletek: <a href="{{ route('admin.docs.api') }}">{{ __('admin-docs.pages.api.title', [], 'hu') }}</a> 5/d.</li>
<li><strong>Profil, onboarding és a funkció-végpontok kapui</strong> (5. fázis; <code>/api/v1/profile*</code>, <code>/onboarding*</code>, <code>/discover*</code>, <code>/matches*</code>, <code>/location*</code>, <code>/users/*</code>): nincs új hitelesítési mechanizmus, a bejelentkezés után a meglévő kapuk (<code>api.gates</code>) döntenek. A regisztrációval érkező app-user profil nélkül lép be, és az
<code>onboarding_step</code> (<code>details</code> -> <code>avatar</code> -> <code>complete</code>) vezeti végig a webes onboardinggal azonos lépéseken; az onboarding, a profil, a profilkép és a koordináta-beküldés a <code>profile_incomplete</code> kaput kihagyja (mint a webes <code>onboarding.*</code>, <code>profile.*</code> útvonalak és a <code>/location</code>), a többi funkció-végpont 403 <code>profile_incomplete</code>-et ad a profil kitöltéséig. A személyes adatot kezelő és az író végpontok <code>strict()</code> tokent kapnak (kijelentkezés után a token nem módosíthat). Részletek:
<a href="{{ route('admin.docs.api') }}">{{ __('admin-docs.pages.api.title', [], 'hu') }}</a> 5/e.</li>
<li><strong>Chat, értesítések, jogi elfogadás, fiók, támogatás, csomag, QR</strong> (6. fázis; <code>/api/v1/chat*</code>, <code>/notifications*</code>, <code>/unread-counts</code>, <code>/presence/heartbeat</code>, <code>/legal/*</code>, <code>/account*</code>, <code>/faq</code>, <code>/support/*</code>, <code>/subscription</code>, <code>/qr/invitations/*</code>): nincs új hitelesítési mechanizmus. A <code>/legal/*</code> végpontokkal oldható fel az <code>api.gates</code> <code>region_check_required</code> és <code>legal_acceptance_required</code> kapuja (az aktiválás, a profil, a régió- és a jogi kapu nélkül, mint a webes <code>legal-compliance::*</code>; a felfüggesztés él). Az <strong>e-mail- és jelszócsere</strong> és a <strong>közösségi fiók leválasztása</strong> a weben a <code>password.confirm</code>, az API-n az <code>api.confirmed</code> mögött van (a jelszavas fióknál a megerősítés maga a jelenlegi jelszó, ezért a webes <code>current_password</code> mező elmarad). Az e-mail-csere a megerősítésig a <code>pending_email</code>-ben él; a megerősítő levél aláírt linkjének paramétereit az app az <code>POST /api/v1/account/email/confirm</code>-nak adja (a bejelentkezett user saját fiókjára szól). A jelszócsere a <em>többi</em> eszköz refresh tokenjét törli, a cserét végző eszköz bejelentkezve marad (<code>RefreshTokenService::revokeAllForUserExceptFamily()</code>). A chat, a jogi és a támogatás végpontjai <code>strict()</code> tokent kérnek. Részletek: <a href="{{ route('admin.docs.api') }}">{{ __('admin-docs.pages.api.title', [], 'hu') }}</a> 5/f.</li>
<li><strong>Címenkénti korlát (L6):</strong> az email+IP szerinti belépés-zár (5 hibás próba / perc) IP-nként külön számol, ezért egy sok IP-ről érkező jelszópróbálgatást nem fog meg. Ezért a belépés
a címre összesen 20 hibás próbát enged 15 percen belül, bárhonnan (<code>ApiLoginRequest</code>), a regisztráció, az aktiválás-újraküldés és a jelszó-visszaállítás route-jai a <code>throttle.email</code>
middleware-t (<code>ThrottleByEmail</code>: a kérés e-mail-címe a kulcs). Kompromisszum: a cím ismerője a fiók API-s belépését ideiglenesen zárolhatja (a webes belépést nem érinti); a magas küszöb ezt nehezíti.</li>
<li><strong>Access token:</strong> aláírt JWT, <code>JWT_ACCESS_TOKEN_TTL_SECONDS</code> (300) mp élettartam, <code>iss</code>/<code>aud</code> ellenőrzéssel. A
<code>jwt.auth</code> middleware adatbázis és Redis nélkül fogadja el; a kényesebb végpontok a <code>JwtAuthMiddleware::strict()</code>-et kapják,
ami a kijelentkezett tokenek feketelistáját is megnézi (+1 Redis EXISTS).</li>
<li><strong>Refresh token</strong> (<code>POST /api/v1/auth/refresh</code>): <code>AUTH_REFRESH_TOKEN_TTL_DAYS</code> (30) nap, minden használatkor új tokenre
cserélődik (családonként egy sor, <code>RefreshTokenService::rotate()</code>). Egy már lecserélt token <code>AUTH_REFRESH_GRACE_PERIOD_SECONDS</code>
(20) mp-ig még ugyanazt az utódot adja (párhuzamos kérések); később felhasználva lopásnak számít, és az egész család
visszavonódik. Jelszó-visszaállításkor a user összes refresh tokenje visszavonódik.</li>
<li><strong>Kijelentkezés</strong> (<code>POST /api/v1/auth/logout</code>): a refresh token-család törlődik, az access token a lejártáig feketelistára kerül. A kérésben
küldhető <code>push_token</code> (az eszköz FCM-tokenje) a push-értesítések leállításához is törlődik, ha a useré; <code>all_devices</code> esetén a user összes iOS/Android
push-tokenje törlődik (a webes böngészők tokenjei nem). A token-takarítás best-effort: a DynamoDB hibája nem buktatja a kijelentkezést.</li>
<li><strong>Mélylinkek:</strong> az e-mailes linkek (aktiválás <code>/email/verify/*</code>, jelszó-visszaállítás <code>/password/reset/*</code>, belépő link
<code>/login/link/*</code>, e-mail-csere megerősítése <code>/account/email/confirm/*</code>, QR-meghívó <code>/qr/accept/*</code>) iOS-en Universal Linkként, Androidon App Linkként
az appban is megnyílhatnak: ezt a <code>/.well-known/apple-app-site-association</code> és <code>/.well-known/assetlinks.json</code> igazolja (session, süti és webes kapuk nélkül;
lásd az <a href="{{ route('admin.docs.api') }}">{{ __('admin-docs.pages.api.title', [], 'hu') }}</a> oldalt). Az app a linkből kapott tokeneket a megfelelő webes vagy API-végpontnak
adja tovább; a böngészős működés változatlan (az app nélküli eszközön ugyanazok az oldalak nyílnak).</li>
</ul>
<p>A <code>/api/v1</code> verziós előtag, az egységes hibaformátum (<code>{"message", "error"}</code>), az <code>Accept-Language</code> alapú nyelv-beállítás, az
<code>X-App-Platform</code>/<code>X-App-Version</code> alapú minimum appverzió (426) és az <code>api.gates</code> hozzáférési kapuk leírása a
<a href="{{ route('admin.docs.api') }}">{{ __('admin-docs.pages.api.title', [], 'hu') }}</a> oldalon van. A kapuk (felfüggesztés, e-mail-aktiválás, régiózár, jogi
elfogadás, profil) döntési logikája az <code>App\Services\AccessGateService</code>-ben van: ugyanezt hívják az 5. pont webes middleware-ei és az API (a webes
viselkedés nem változott). A JWT-ből épített user részleges (csak id, name, email, role, locale, email_verified_at), ezért az API-kapuk a user friss modelljét
töltik be; a belépéskor az aktiválatlan fiók <code>403 email_not_verified</code>, a felfüggesztett <code>403 account_suspended</code>, a túl sok sikertelen próbálkozás
<code>429 too_many_requests</code> (<code>Retry-After</code> fejléccel) kódot kap, szöveges <code>message</code>-dzsel a kérés nyelvén.</p>
