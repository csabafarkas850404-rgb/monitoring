<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Hibabejelentő teszt egy <strong>fejlesztői és tesztelői eszköz</strong>: szándékosan hibát dob, hogy a hibabejelentő csomag teljes láncát valódi hiba nélkül ki lehessen próbálni: a hiba rögzítése, a felhasználó által látott barátságos hibaoldal, a "értesítést kérek a javításról" feliratkozás, végül a megoldottnak jelölés és az értesítő e-mail.</p>
<p><strong>Éles környezetben nem érhető el</strong> (404), és a menüből is eltűnik.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>A hibabejelentő csomag, a feliratkozó form vagy az értesítő levél módosítása után.</li>
<li>Új környezet átvételekor: rögzíti-e a hibákat, és kimegy-e az értesítő levél (a <code>mail</code> sor feldolgozásával).</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Nyomd meg a <em>Weboldal hiba</em> gombot: a hibaoldalon add meg az e-mail címed és iratkozz fel.</li>
<li>Az oldal alján a legutóbbi teszt-hibák listájában látod az állapotot és a feliratkozók számát; a <em>Megnyitás / megoldás</em> gombbal a csomag admin oldalára jutsz.</li>
<li>Ott jelöld megoldottnak az értesítés küldésével (nyelvenként megadott üzenettel), és ellenőrizd a beérkező levelet.</li>
<li>A <em>JSON hiba</em> gomb azt mutatja, mit kap egy API-kérés: nyers JSON hibaválaszt, hibaoldal és feliratkozás nélkül.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>A hiba a valódi <code>reported_errors</code> táblába kerül, és megjelenik a <a href="{{ route('admin.docs.admin-error-reporter') }}">hibabejelentő admin oldalán</a> is.</li>
<li>Ugyanaz a hiba újra kiváltva a meglévő tételt növeli; megoldott állapotból regresszióként újranyitja.</li>
<li>A teszt-hibák osztálya a Claude automatikus javításból kizárt (<code>GITHUB_DISPATCH_EXCLUDE_EXCEPTIONS</code>), így nem indul miattuk PR-készítés.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>GET /admin/test/error-reporter</code> (<code>.index</code>), <code>/web</code> és <code>/json</code> (a hibát dobó végpontok); kontroller: <code>AdminTestErrorReporterController</code>. Middleware: <code>non-production</code> (<code>EnsureNotProduction</code>, az <code>auth</code> előtt, így productionben vendégnek is 404) + <code>auth</code> + <code>admin</code> (csak Superadmin). Korábban a konstruktorban volt <code>abort_if()</code>, amitől productionben a <code>php artisan route:list</code> is elszállt.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li>Mindkét végpont egy <code>ErrorReporterTestException</code>-t dob külön sorból (külön signature). A rögzítést a csomag exception handler-hookja végzi, a weboldalas válaszban az <code>InterceptInternalErrors</code> middleware cseréli a barátságos oldalra; JSON-t váró kérésnél a nyers hibaválasz marad.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li><code>reported_errors</code>, <code>error_subscriptions</code>; az értesítő levél a <code>NotifySubscribersJob</code>-bal, a <code>mail</code> soron megy.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Http/Controllers/Admin/AdminTestErrorReporterController.php</code>, <code>app/Exceptions/ErrorReporterTestException.php</code>, <code>resources/views/admin/test/error-reporter.blade.php</code>; teszt: <code>tests/Feature/AdminTestErrorReporterControllerTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>A feliratkozás után a "vissza" átirányítás ugyanazt a hibát dobja újra (a hibaoldal címe a kiváltó végpont); a teszt-oldalra a böngészővel térj vissza.</li>
<li>Az értesítő levélhez a <code>mail</code> sort feldolgozó queue worker kell.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Nem éles környezet, Superadmin szerepkör (+ MFA, ha be van kapcsolva); <code>ERROR_REPORTER_ENABLED</code> bekapcsolva.</li>
</ul>
