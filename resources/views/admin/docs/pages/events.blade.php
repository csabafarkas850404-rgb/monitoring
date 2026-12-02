<p>Ez a dokumentum azt írja le, mely <code>event()</code>/<code>::dispatch()</code> hívásoknak van
feldolgozója (listener), és melyeknek <strong>nincs</strong> - utóbbiaknál a hívás lefut,
de a végén nem történik semmi. Az aktuális állapotot a
<code>php artisan event:list</code> mutatja; ha ez a lista eltér tőle, a parancs az
irányadó.</p>
<p>Nincs <code>app/Events/</code> mappa a projektben: nincs saját, egyedi esemény, csak a
keretrendszer (auth-eventek) és a használt csomagok (Cashier) eseményei.
A queue jobok nem szerepelnek itt (azok <code>ShouldQueue</code> osztályok, nem
események).</p>
<p>A listenerek regisztrációja kétféle:</p>
<ul>
<li><strong>auto-discovery</strong>: az <code>app/Listeners/</code> osztályai a <code>handle(EventClass $event)</code>
aláírás alapján, a <code>bootstrap/app.php</code>-beli <code>-&gt;withEvents()</code> miatt - nincs
<code>App\Providers\EventServiceProvider</code>, és nem is kell: a keretrendszer saját
<code>Illuminate\Foundation\Support\Providers\EventServiceProvider</code> alaposztálya
is bekötődik, ami feltétel nélkül regisztrálja a <code>Registered → Illuminate\Auth\Listeners\SendEmailVerificationNotification</code> listenert
(ezért megy ki a regisztráció utáni megerősítő email külön app-listener
nélkül is);</li>
<li><strong>explicit</strong> <code>Event::listen()</code> az <code>AppServiceProvider</code>-ben és az
<code>ExternalApiLogServiceProvider</code>-ben (request/queue/parancs életciklus - az
audit- és külső-API-napló környezete).</li>
</ul>
<hr>
<h2>1. Az auth-eventeknek van feldolgozójuk</h2>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Esemény</th>
<th>Feldolgozó</th>
<th>Mit csinál</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>Illuminate\Auth\Events\Login</code></td>
<td><code>LogSuccessfulLogin</code></td>
<td>audit-bejegyzés a sikeres belépésről</td>
</tr>
<tr>
<td><code>Illuminate\Auth\Events\Login</code></td>
<td><code>HandleUserTempRegionListener</code></td>
<td>a belépéskori ideiglenes-régió visszaállítás (<code>LegalComplianceService::resetTempRegionIfBackHome()</code>)</td>
</tr>
<tr>
<td><code>Illuminate\Auth\Events\Login</code></td>
<td><code>App\Listeners\CacheUserOnLogin</code></td>
<td>a belépett user cache-be tétele</td>
</tr>
<tr>
<td><code>Illuminate\Auth\Events\Login</code></td>
<td><code>RecordSessionLoginTime</code></td>
<td>a webes session megjegyzi a belépés idejét (<code>auth.logged_in_at</code>) - az <code>EnsureSessionIsCurrent</code> ezzel lépteti ki az érvénytelenített sessionöket</td>
</tr>
<tr>
<td><code>Illuminate\Auth\Events\Failed</code></td>
<td><code>LogFailedLoginAttempt</code></td>
<td>audit a sikertelen belépésről</td>
</tr>
<tr>
<td><code>Illuminate\Auth\Events\Lockout</code></td>
<td><code>LogLoginLockout</code></td>
<td>audit a belépés-zárolásról</td>
</tr>
<tr>
<td><code>Illuminate\Auth\Events\Logout</code></td>
<td><code>LogUserLogout</code></td>
<td>audit a kijelentkezésről</td>
</tr>
<tr>
<td><code>Illuminate\Auth\Events\Logout</code></td>
<td><code>App\Listeners\RemoveUserFromCacheOnLogout</code></td>
<td>a user cache-ből törlése</td>
</tr>
<tr>
<td><code>Illuminate\Auth\Events\PasswordReset</code></td>
<td><code>LogPasswordReset</code></td>
<td>audit a jelszó-visszaállításról</td>
</tr>
<tr>
<td><code>Illuminate\Auth\Events\PasswordReset</code></td>
<td><code>RevokeRefreshTokensOnPasswordReset</code></td>
<td>a user API-s (mobil) refresh tokenjeinek visszavonása</td>
</tr>
<tr>
<td><code>Illuminate\Auth\Events\PasswordResetLinkSent</code></td>
<td><code>LogPasswordResetLinkSent</code></td>
<td>audit az elfelejtett-jelszó link kiküldéséről</td>
</tr>
<tr>
<td><code>Illuminate\Auth\Events\Registered</code></td>
<td><code>MarkRegistrationLogin</code></td>
<td>a regisztráció utáni automatikus belépést <code>registration</code> belépési móddal jelöli az auditban (a jelszavas, a social és a telefonos regisztrációnál is - utóbbiak a közös <code>CreatesRegisteredUser</code>-ből küldik az eseményt)</td>
</tr>
<tr>
<td><code>Illuminate\Auth\Events\Registered</code></td>
<td><code>Illuminate\Auth\Listeners\SendEmailVerificationNotification</code></td>
<td>megerősítő email (keretrendszer)</td>
</tr>
</tbody>
</table></div>
<p>Az audit-listenerek közös segédje: <code>App\Listeners\Concerns\DispatchesAuthAudit</code>
(a <code>RecordHybridAuditLogJob</code>-ot az <code>audit-logs</code> queue-ra küldi). Az API
(<code>Api\AuthController</code>, <code>ApiLoginRequest</code>) is ugyanezeket az eseményeket
váltja ki <code>jwt</code> guard-névvel, ezért a mobil belépések is ugyanabba az
audit-naplóba kerülnek.</p>
<hr>
<h2>2. Valódi hiányosság - a funkció csonka nélküle</h2>
<h3>2.1 <code>Laravel\Cashier\Events\WebhookReceived</code></h3>
<p><strong>Hol váltódik ki:</strong> <code>vendor/laravel/cashier/src/Http/Controllers/WebhookController.php</code>
<code>handleWebhook()</code>-ban, <strong>minden</strong> <code>/stripe/webhook</code>-ra beérkező payload-nál,
MÉG AZELŐTT, hogy eldőlne, van-e hozzá kezelőnk.</p>
<p><strong>Mi hiányzik:</strong> nincs listener. Hasznos lenne pl. minden beérkező Stripe
eseményt naplózni (monitorozás/audit célra), függetlenül attól, hogy a
<code>StripeWebhookController</code> ténylegesen kezeli-e azt az eseménytípust.</p>
<h3>2.2 <code>Laravel\Cashier\Events\WebhookHandled</code></h3>
<p><strong>Hol váltódik ki:</strong> ugyanott, csak <strong>sikeresen lekezelt</strong> (van hozzá
<code>handle*</code> metódus) eseménynél, a metódus visszatérése UTÁN.</p>
<p><strong>Mi hiányzik:</strong> nincs listener. Hasznos lenne pl. egy "sikeresen feldolgozott
webhook" metrika/számláló növelésére, vagy annak észlelésére, ha egy
eseménytípus rendszeresen <code>missingMethod()</code>-ba fut (mert az sosem váltja ki
ezt az eventet).</p>
<hr>
<h2>3. Laravel beépített auth-eventek - tüzelnek, de nincs rájuk feliratkozva</h2>
<p>Ezek ténylegesen kiváltódnak a meglévő bejelentkezés/jelszó-visszaállítás
folyamatokban, csak alacsonyabb prioritásúak, mint a 2. pontbeliek - inkább
"erre is fel lehetne iratkozni, ha kell" jellegűek, nem hiányzó alapfunkciók.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Esemény</th>
<th>Mikor tüzel</th>
<th>Mire lenne jó feliratkozni</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>Illuminate\Auth\Events\Verified</code></td>
<td>Amikor a user email-címe megerősítetté válik: a belépő linkkel való belépéskor (<code>LoginLinkController</code>) és a jelszó-visszaállításkor (<code>ResetPasswordController</code>), ha az email-cím addig nem volt megerősítve (mindkettő az <code>UnverifiedAccountClaimService::claim()</code>-on át)</td>
<td>Üdvözlő email, "email megerősítve" audit-bejegyzés</td>
</tr>
<tr>
<td><code>Illuminate\Auth\Events\Attempting</code></td>
<td>Minden <code>Auth::attempt()</code> hívás ELŐTT (sikertől függetlenül)</td>
<td>Rate-limiting/anomália-detektálás bejelentkezési kísérleteken</td>
</tr>
<tr>
<td><code>Illuminate\Auth\Events\Authenticated</code></td>
<td>Gyakorlatilag minden authentikált requestnél (a guard user-resolve-jakor) - <strong>nagyon gyakori</strong>, óvatosan bánj vele</td>
<td>"last seen" időbélyeg frissítése - de erre van jobb hely is (middleware)</td>
</tr>
<tr>
<td><code>Illuminate\Auth\Events\Validated</code></td>
<td><code>Auth::attempt()</code> belső lépéseként, sikeres hitelesítő-adat ellenőrzéskor (login ELŐTT)</td>
<td>Ritkán hasznos, inkább <code>Login</code>/<code>Failed</code> (amikre MÁR VAN listener) fedi le a gyakorlati eseteket</td>
</tr>
</tbody>
</table></div>
<p><strong>Nem szerepel a listán</strong> (mert a jelenlegi funkciókészlettel valószínűleg
SOSEM tüzelnek): <code>Illuminate\Auth\Events\CurrentDeviceLogout</code>,
<code>Illuminate\Auth\Events\OtherDeviceLogout</code> - ezek az <code>Auth::logoutOtherDevices()</code>
híváshoz kötődnek, amit az app sehol nem hív ("kijelentkeztetés az összes
többi eszközön" funkció nincs implementálva).</p>

