@include('admin.docs.partials.aws-ref', ['services' => ['sns']])
@include('admin.docs.partials.legal-disclaimer')
<p>Ez az oldal <strong>nyitott kérdések listája</strong> a jelszó nélküli belépési
módok (e-mailben kapott belépési link, SMS, social login) adatkezeléséről, amit <strong>ügyvéddel
érdemes átbeszélni, mielőtt</strong> ezeket élesben bekapcsolod. A refund-témájú párja:
<a href="{{ route('admin.docs.refund-prelaunch-legal-checklist') }}">{{ __('admin-docs.pages.refund-prelaunch-legal-checklist.title', [], 'hu') }}</a>.</p>
<h2>Háttér</h2>
<p>A még nem regisztrált látogató adatai csak ideiglenesen, Redisben élnek
(session + cache), a MySQL-be csak a regisztráció befejezésekor, a jogi
elfogadással együtt kerülnek. Erről a belépési oldalak alján egy rövid,
első rétegű tájékoztató szól
(<code class="doc-ref" title="app/View/Components/DataProcessingNotice.php">DataProcessingNotice.php</code>,
szövegek: <code>lang/*/auth.php</code> <code>data_notice</code>).</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Adat</th>
<th>Hol</th>
<th>Meddig</th>
</tr>
</thead>
<tbody>
<tr>
<td>Telefonszám / e-mail cím nyíltan</td>
<td>session (Redis, <code>SESSION_DRIVER=redis</code>)</td>
<td>a session lejártáig (<code>SESSION_LIFETIME</code>, ma 120 perc inaktivitás)</td>
</tr>
<tr>
<td>SMS: a kód hash-e, újraküldési időzítő</td>
<td>cache (Redis), a szám HMAC-lenyomatához és a kérő session véletlen azonosítójához kötve (az azonosító a sessionben él)</td>
<td>10 perc</td>
</tr>
<tr>
<td>E-mail link: a link véletlen tokenjének hash-e (regisztrált usernek)</td>
<td>cache (Redis)</td>
<td>15 perc</td>
</tr>
<tr>
<td>E-mail link: újraküldési időzítő</td>
<td>cache (Redis), a cím HMAC-lenyomatához kötve</td>
<td>15 perc</td>
</tr>
<tr>
<td>Napi SMS-számlálók (számonként, illetve szám + IP szerint)</td>
<td>cache (Redis), a szám HMAC-lenyomatához, illetve ahhoz és az IP SHA-1-lenyomatához kötve</td>
<td>24 óra</td>
</tr>
<tr>
<td>IP-alapú kérésszámláló</td>
<td>cache (Redis)</td>
<td>1-10 perc</td>
</tr>
<tr>
<td>Telefonszám + SMS szövege</td>
<td>AWS SNS (adatfeldolgozó)</td>
<td>az AWS szabályai szerint</td>
</tr>
</tbody>
</table></div>
<p>Kapcsolódó kód: <code class="doc-ref" title="config/login.php">config/login.php</code>,
<code class="doc-ref" title="app/Services/PhoneCodeService.php">PhoneCodeService.php</code>,
<code class="doc-ref" title="app/Services/LoginLinkService.php">LoginLinkService.php</code>,
<code class="doc-ref" title="app/Support/PhoneNumber.php">PhoneNumber.php</code>.</p>
<hr>
<h2>Egyeztetendő pontok</h2>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Téma</th>
<th>Miért fontos</th>
<th>Kapcsolódó kód/dok</th>
<th>Állapot</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td><strong>Jogi átnézés: a jogalap-hivatkozások és a tájékoztató megfogalmazása</strong></td>
<td>A belépési oldalak tájékoztatója konkrét jogalapokra hivatkozik (GDPR 6. cikk (1) b) a kód/link küldésére, f) a visszaélés-védelemre) - ezek jogi állítások, amiket jogásznak kell jóváhagynia, ahogy a korhatár-configban is jelezve van</td>
<td><code>lang/*/auth.php</code> <code>data_notice</code>, <code class="doc-ref" title="config/adult-age.php">config/adult-age.php</code></td>
<td>Nyitott</td>
</tr>
<tr>
<td>2</td>
<td><strong>Az adatkezelési tájékoztató kiegészítése: AWS mint adatfeldolgozó, és az USA-ba irányuló adattovábbítás alapja</strong> (EU-USA adatvédelmi keretrendszer, DPF)</td>
<td>Az SMS-t az AWS SNS kézbesíti, tehát látja a telefonszámot és az üzenetet. Ugyanide tartozik a telefonszám kezelésének célja (kizárólag belépés), tárolása (titkosítva) és törlése (Fiók oldalon bármikor, fióktörléskor automatikusan)</td>
<td>Admin felületen szerkesztett jogi dokumentumok (<code>privacy_policy</code>), <code class="doc-ref" title="app/Services/Sms/SnsSmsSender.php">SnsSmsSender.php</code></td>
<td>Nyitott</td>
</tr>
<tr>
<td>3</td>
<td><strong>Session-titkosítás</strong></td>
<td>A <code>SESSION_ENCRYPT=false</code> miatt a session tartalma, köztük a nyílt telefonszám, titkosítatlanul van a Redisben. A <code>true</code> erősebb lenne, de minden sessiont érint (minden kérésnél titkosítás/visszafejtés), ezért nem lett magától átállítva</td>
<td><code>.env</code> <code>SESSION_ENCRYPT</code>, <code class="doc-ref" title="config/session.php">config/session.php</code></td>
<td>Nyitott</td>
</tr>
<tr>
<td>4</td>
<td><strong>Cloudflare Turnstile tájékoztatás</strong></td>
<td>A már meglévő robotszűrő is adatot kezel, és a login és regisztráció oldalakon eddig sem volt róla tájékoztatás. A belépési oldalak új tájékoztatójába ez nem került be</td>
<td><code class="doc-ref" title="resources/views/components/turnstile.blade.php">turnstile.blade.php</code>, <code class="doc-ref" title="config/services.php">config/services.php</code> <code>turnstile</code></td>
<td>Egyeztetésre vár</td>
</tr>
</tbody>
</table></div>
<hr>
<h2>Javasolt következő lépés</h2>
@include('admin.docs.partials.legal-followup')
<p>Bekötendő változtatások: a tájékoztató szövege, az adatkezelési tájékoztató, a <code>SESSION_ENCRYPT</code> és a Turnstile-tájékoztatás.</p>

