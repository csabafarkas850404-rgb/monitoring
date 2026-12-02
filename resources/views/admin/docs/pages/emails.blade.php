<p>Minden e-mail, amit az alkalmazás küld: mi indítja, ki kapja, és melyik queue-n megy ki. Minden levél queue-n
keresztül megy (a webkérés sosem vár az SMTP/SES-re). A sorok leírása: <a href="{{ route('admin.docs.queue') }}">{{ __('admin-docs.pages.queue.title', [], 'hu') }}</a>.
Az alkalmazáson belüli (harang) értesítések nem itt, hanem az <a href="{{ route('admin.docs.notifications') }}">{{ __('admin-docs.pages.notifications.title', [], 'hu') }}</a> oldalon szerepelnek.</p>
<p>A <strong>mail</strong> sor azoké a leveleké, amikre a user a képernyő előtt vár. Ezek az
<code>App\Notifications\Concerns\SendsOnMailQueue</code>-t használják: titkosított payload, gyors újrapróbálkozás SES-fojtásnál.
A többi levél a <strong>default</strong> sorra kerül. A levelek a címzett tárolt nyelvén készülnek.</p>
<hr>
<h2>1. Felhasználóknak szóló levelek</h2>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Osztály</th>
<th>Mikor</th>
<th>Címzett</th>
<th>Sor</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>VerifyEmailQueued</code></td>
<td>Regisztráció után és az "újraküldés" gombra (kötelező aktiválás, lásd <a href="{{ route('admin.docs.auth') }}">{{ __('admin-docs.pages.auth.title', [], 'hu') }}</a>)</td>
<td>a user</td>
<td>mail</td>
</tr>
<tr>
<td><code>ResetPasswordQueued</code></td>
<td>Jelszó-emlékeztető kérése</td>
<td>a user</td>
<td>mail</td>
</tr>
<tr>
<td><code>LoginLinkNotification</code></td>
<td>Belépés e-mailes linkkel (<code>LoginLinkService</code>)</td>
<td>a user (ismeretlen címre nem megy levél)</td>
<td>mail</td>
</tr>
<tr>
<td><code>MfaEmailCodeNotification</code></td>
<td>Admin kétlépcsős azonosítás e-mail-kóddal (<code>MfaService</code>)</td>
<td>az admin</td>
<td>mail</td>
</tr>
<tr>
<td><code>IdentityConfirmationCodeNotification</code></td>
<td>Jelszó nélküli fiók jelszó-újramegerősítése kóddal (<code>IdentityConfirmationCodeService</code>)</td>
<td>a user</td>
<td>mail</td>
</tr>
<tr>
<td><code>ConfirmEmailChangeNotification</code></td>
<td>E-mail-cím cseréje a Fiók oldalon (<code>AccountController::updateEmail()</code>)</td>
<td>az <strong>új</strong> cím (on-demand routing)</td>
<td>mail</td>
</tr>
<tr>
<td><code>PaymentFailedNotification</code></td>
<td>Sikertelen előfizetés-megújítás (<code>invoice.payment_failed</code> webhook)</td>
<td>a user</td>
<td>default</td>
</tr>
<tr>
<td><code>PaymentActionRequiredNotification</code></td>
<td>A fizetéshez további megerősítés (SCA/3DS) kell - a Cashier küldi (<code>config/cashier.php</code> <code>payment_notification</code>)</td>
<td>a user</td>
<td>default</td>
</tr>
<tr>
<td><code>ImmediatePerformanceConfirmationNotification</code></td>
<td>Sikeres fizetés után, ha a user a checkoutnál kérte az azonnali teljesítést (EU-s, <code>checkout.session.completed</code> webhook vagy csomagváltás); a nyilatkozat szövegét, az időpontot és az elállási jogot tartalmazza, tartós adathordozón. Rekordonként egyszer (<code>immediate_performance_confirmation_sent_at</code>).</td>
<td>a user</td>
<td>default</td>
</tr>
<tr>
<td><code>WithdrawalReceivedNotification</code></td>
<td>Az <em>Elállok</em> nyilatkozat beadása (visszatérítve vagy függőben változattal, <code>WithdrawalRequestService</code>)</td>
<td>a user</td>
<td>default</td>
</tr>
<tr>
<td><code>AccountSuspendedNotification</code></td>
<td>Felfüggesztés jelentés vagy jel-egyezés alapján (<code>AdminReportController</code>)</td>
<td>a felfüggesztett user</td>
<td>default</td>
</tr>
<tr>
<td><code>AppealDecisionNotification</code></td>
<td>A fellebbezés jóváhagyása vagy elutasítása (elutasításnál az előfizetés lemondásáról is szól)</td>
<td>a fellebbező user</td>
<td>default</td>
</tr>
<tr>
<td><code>ReportOutcomeNotification</code></td>
<td>Egy jelentés elutasítása vagy intézkedés utáni lezárása</td>
<td>a jelentő user</td>
<td>default</td>
</tr>
<tr>
<td><code>SupportTicketReplyNotification</code></td>
<td>Admin válasz egy hibajegyre (<code>AdminSupportTicketController</code>)</td>
<td>a jegy beküldője (vendégnél a megadott cím)</td>
<td>default</td>
</tr>
</tbody>
</table></div>
<h2>2. Üzemeltetési levelek</h2>
<p>Ezek címzettjei a <code>MAIL_ERROR_ADDRESSES</code> (üzemeltetés/admin) és az <code>ACCOUNTANT_ADDRESSES</code> (könyvelő) listák - üres
lista mellett a levél csendben elmarad. Az ütemezett parancsokhoz futnia kell a schedulernek.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Osztály</th>
<th>Mikor</th>
<th>Címzett</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>WithdrawalRequestedAdminNotification</code></td>
<td>Minden beérkezett elállási nyilatkozat (automatikusan visszatérítve vagy admin döntésre várva: ismételt vásárló, nincs visszatéríthető számla, Stripe-hiba)</td>
<td><code>MAIL_ERROR_ADDRESSES</code></td>
</tr>
<tr>
<td><code>App\Mail\OpsDailyDigest</code></td>
<td><code>ops:daily-digest</code>, naponta 08:00 - napi üzemeltetési összefoglaló (AI-összegzéssel, ha be van kapcsolva); a függő elállási kérelmek számával és a legrégebbi korával is (14 napos törvényi határidő), és ha van, az ismeretlen price ID-n futó aktív előfizetések számával (fizetnek, de Free csomagot kapnak, lásd <a href="{{ route('admin.docs.payment') }}">{{ __('admin-docs.pages.payment.title', [], 'hu') }}</a>)</td>
<td><code>MAIL_ERROR_ADDRESSES</code></td>
</tr>
<tr>
<td><code>App\Mail\InvoiceReconciliationAlert</code></td>
<td><code>invoices:reconcile</code>, naponta - csak ha a számla-egyeztetés eltérést talált</td>
<td><code>MAIL_ERROR_ADDRESSES</code></td>
</tr>
<tr>
<td><code>App\Mail\AiTokenUsageAlert</code></td>
<td><code>ai-usage:check-budget</code>, naponta 08:05 - ha az AI-tokenfelhasználás átlépte a keret küszöbét</td>
<td><code>MAIL_ERROR_ADDRESSES</code></td>
</tr>
<tr>
<td><code>App\Mail\ExpirationReminder</code></td>
<td><code>expirations:check</code>, naponta 07:00 - a Lejáratok admin oldalon felvett, közelgő lejáratok (tanúsítvány, domain, API-kulcs, előfizetés, szerződés)</td>
<td><code>MAIL_ERROR_ADDRESSES</code></td>
</tr>
<tr>
<td><code>App\Mail\InvoiceSummary</code></td>
<td><code>invoices:daily-summary</code> (08:30), <code>invoices:weekly-summary</code> (hétfő 08:45), <code>invoices:monthly-summary</code> (hónap 1., 09:00) - budapesti idő szerint, az időszak is budapesti nap/hét/hónap</td>
<td><code>ACCOUNTANT_ADDRESSES</code></td>
</tr>
</tbody>
</table></div>
<p>A hibabejelentő csomag (error-reporter) saját értesítőit a <a href="{{ route('admin.docs.admin-error-reporter') }}">{{ __('admin-docs.pages.admin-error-reporter.title', [], 'hu') }}</a> oldal írja le.</p>
<h2>3. Új levél felvételekor</h2>
<ul>
<li>Ha a user a képernyő előtt vár rá (kód, link), használja a <code>SendsOnMailQueue</code> concernt; egyébként elég a <code>ShouldQueue</code>.</li>
<li>A szövegek fordítási kulcsokból jönnek mind az öt aktív nyelven; a renderelést és a név-escape-elést teszt ellenőrzi
(<code>tests/Feature/NotificationMailRenderTest.php</code>).</li>
<li>Vegye fel ebbe a táblázatba is.</li>
</ul>
