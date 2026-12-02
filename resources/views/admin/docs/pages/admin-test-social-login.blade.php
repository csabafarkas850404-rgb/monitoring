<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Social login teszt (Google / Facebook belépés szimulátor) egy <strong>fejlesztői és tesztelői eszköz</strong>: a külső szolgáltató (Google, Facebook) valódi bejelentkezési folyamata nélkül kipróbálható, mi történik az alkalmazásban, amikor valaki közösségi fiókkal lép be. Úgy működik, mintha a szolgáltató visszairányította volna a felhasználót, de az azonosítót és az e-mail címet te adod meg kézzel.</p>
<p><strong>Éles környezetben nem érhető el</strong> (404), és a menüből is eltűnik.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Új környezet (fejlesztői, staging) átvételekor: a belépési és regisztrációs ágak működésének gyors ellenőrzése, külső fiók nélkül.</li>
<li>A fiók-összekötési és regisztrációs szabályok kipróbálásához (új fiók, meglévő fiókhoz kötés, sikertelen belépés).</li>
<li>Hibakereséshez, ha egy felhasználó azt jelzi, hogy közösségi belépésnél hibaüzenetet kapott: a hibaág szimulálható.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Válaszd ki a szolgáltatót (Google vagy Facebook).</li>
<li>Add meg a szolgáltatói felhasználó-azonosítót. Az űrlap minden betöltéskor egyedi javaslatot ad - hagyd meg, ha <em>új</em> felhasználót szeretnél kipróbálni.</li>
<li>Opcionálisan add meg az e-mail címet, és jelöld, hogy a szolgáltató megerősítettként adta-e.</li>
<li><strong>Sikeres belépés szimulálása</strong>: lefut a valódi összekötő/regisztrációs logika. <strong>Sikertelen belépés szimulálása</strong>: a hibaág (a felhasználó a hibaüzenettel a belépő oldalra kerül).</li>
</ol>
<p>A sikeres szimuláció lehetséges kimenetei:</p>
<ul>
<li>Ha ehhez a szolgáltatóhoz és azonosítóhoz már van összekötött fiók: <strong>belépsz ennek a fiókodnak a felhasználójaként</strong>.</li>
<li>Google: ha az e-mail megerősítettként érkezik, és van már ilyen e-mailű, <em>megerősített</em> fiók: a szimulátor összeköti a közösségi azonosítót a fiókkal, és belépteti a felhasználót.</li>
<li>Facebook: ha van már ilyen e-mailű fiók, nem lép be és nem köt össze: a fiók címére belépő link megy, és a szimulátor <strong>kijelentkeztet az admin fiókodból</strong>. Az összekötés akkor jön létre, ha a linket ugyanebben a böngészőben nyitod meg (lásd <a href="{{ route('admin.docs.auth') }}">{{ __('admin-docs.pages.auth.title', [], 'hu') }}</a>).</li>
<li>Egyébként új felhasználó regisztrációja indul (a folytatás a regisztráció befejező oldala): a szimulátor <strong>kijelentkeztet az admin fiókodból</strong>, hogy a regisztrációt vendégként folytathasd.</li>
</ul>

<h3>Függőségek és következmények</h3>
<ul>
<li>A szimuláció <strong>valós adatokat hoz létre vagy módosít</strong> a környezetben: új közösségi összekötés (<code>social_accounts</code>), új felhasználó a regisztráció befejezésekor, naplóbejegyzések (audit napló).</li>
<li>A sikeres szimuláció <strong>más felhasználó nevében léptet be</strong> (ha ismert az azonosítója vagy e-mailje). Ezért van korlátozva nem éles környezetre és Superadminra.</li>
<li>A szimulátor a valódi OAuth-folyamatot nem teszteli (átirányítás, jóváhagyás a szolgáltatónál, a szolgáltató visszahívási címei) - csak az alkalmazás oldali logikát.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A fejlesztővel, ha a szimuláció hibás eredményt ad. A valódi szolgáltatói beállításokról (visszahívási URL-ek, alkalmazás-jóváhagyás) az infrastruktúra-felelőssel.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>GET /admin/test/social-login</code> (<code>admin.test.social-login.index</code>), <code>POST .../success</code> (<code>.success</code>), <code>POST .../failure</code> (<code>.failure</code>); kontroller: <code>AdminTestSocialLoginController</code>. Middleware: <code>non-production</code> (<code>EnsureNotProduction</code>, az <code>auth</code> előtt, így productionben vendégnek is 404) + <code>auth</code> + <code>admin</code> (csak Superadmin). Korábban a konstruktorban volt <code>abort_if()</code>, amitől productionben a <code>php artisan route:list</code> is elszállt.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><code>simulateSuccess</code>: validáció (<code>provider</code> google|facebook, <code>provider_user_id</code>, opcionális <code>email</code>, <code>email_verified</code>) → <code>SocialiteUser::fake([...])</code> (csak id + e-mail, mint a valódi folyamat) → <code>SocialLoginController::handleSocialiteUser()</code>: (1) létező <code>social_accounts</code> sor → <code>Auth::login()</code>; (2) megerősített e-mail + létező, e-mailben megerősített fiók → összekötés + belépés; (3) egyébként a <code>social_pending_registration</code> session-adat és átirányítás a <code>social.complete</code>-re. A 3. ágban az admin <code>Auth::logout()</code>-ot kap (a <code>guest</code> middleware miatt), a session-adat megmarad.</li>
<li><code>simulateFailure</code>: <code>SocialLoginController::socialLoginFailed()</code> egy <code>RuntimeException</code>-nel.</li>
<li>Az űrlap <code>no-store</code> cache-fejlécekkel jön, és minden betöltéskor egy <code>test-…</code> véletlen azonosítót javasol (az azonos azonosító újrahasználata a korábbi összekötéssel lépne be).</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>MySQL <code>users</code>, <code>social_accounts</code>; session; audit napló. A Google/Facebook API-t <strong>nem</strong> hívja.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Http/Controllers/Admin/AdminTestSocialLoginController.php</code>, <code>app/Http/Controllers/Auth/SocialLoginController.php</code>, <code>resources/views/admin/test/social-login.blade.php</code>; teszt: <code>tests/Feature/AdminTestSocialLoginControllerTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li><strong>Soha ne kapcsold be élesen.</strong> A védelem az <code>APP_ENV</code> értékén múlik: ha egy éles-szerű környezetet nem <code>production</code> névvel indítanak (pl. <code>staging</code> valódi felhasználói adatokkal), az eszköz elérhető, és bárki nevében beléphetsz. Valós felhasználói adatot tartalmazó környezetben tilos használni.</li>
<li>A "Sikeres" gomb után ne lepődj meg, ha kijelentkezel: új felhasználónál ez a szándékolt működés.</li>
<li>A szimulátorral létrehozott fiókok és összekötések a környezetben maradnak - teszt után takaríts, vagy használj egyedi azonosítókat/teszt e-mail címeket.</li>
<li>A szimuláció a valódi e-mail címeket is használhatja; ne add meg olyan embernek az e-mailjét, aki nem járult hozzá, mert a rendszer a regisztrációs folyamatban levelet küldhet neki.</li>
<li>A "Sikertelen" ág csak a hibaüzenetet és az átirányítást teszteli, nem a szolgáltató valódi hibáit.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Nem éles környezet (<code>APP_ENV</code> ≠ <code>production</code>), Superadmin szerepkör (+ MFA).</li>
<li>Regisztrációs ághoz: legalább egy jogi ország és publikált jogi dokumentum (lásd Megfelelőség), különben a regisztráció nem fejezhető be.</li>
</ul>
