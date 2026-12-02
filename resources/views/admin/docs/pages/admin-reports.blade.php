@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Felhasználó bejelentések oldal a moderáció központja. Három fülön dolgozik:</p>
<ul>
<li><strong>Jelentések:</strong> a felhasználók által más felhasználókról beküldött bejelentések (spam, zaklatás, hamis profil, nem megfelelő tartalom, kiskorú felhasználó, egyéb). Itt hozod meg a döntést: <em>elutasítás</em> (nincs szabályszegés) vagy <em>intézkedés</em> (a jelentett fiók felfüggesztése).</li>
<li><strong>Fellebbezések:</strong> a felfüggesztett felhasználók fellebbezései. Itt döntesz arról, hogy a felfüggesztés feloldódik-e, és erről a felhasználó e-mailben értesítést kap.</li>
<li><strong>Jel-egyezések:</strong> olyan <em>korlátozott</em> fiókok, amelyek bankkártyája vagy igazolt telefonszáma egy korábban felfüggesztett fiókéval egyezik. A rendszer ilyenkor nem tilt, csak korlátoz, és te döntesz: hamis találat (feloldás) vagy jogos (felfüggesztés). Részletek: <a href="{{ route('admin.docs.account-deletion') }}">{{ __('admin-docs.pages.account-deletion.title', [], 'hu') }}</a>.</li>
</ul>
<p>A rendszer segít a sorrendezésben: a <strong>kiskorúságra utaló jelentések mindig legfelül</strong> vannak (sürgős jelölés), utánuk az AI által adott sürgősség (kritikus, magas, közepes, alacsony), végül a beérkezés ideje szerint. Az AI csak támpontot ad, a döntést mindig te hozod.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Rendszeresen, ahogy új bejelentés érkezik - a kiskorúsággal kapcsolatos jelentést soron kívül kezeld.</li>
<li>Amikor egy felfüggesztett felhasználó fellebbezést nyújt be (a fellebbezés a felfüggesztés után egyetlen, függőben lévő darabig nyújtható be egyszerre).</li>
<li>Rendszeresen a <em>Jel-egyezések</em> fület is: itt ül a korlátozva várakozó, gyanús új fiók.</li>
<li>Amikor egy felhasználó azt panaszolja, hogy "korlátozva" van (nem tud új matchet kötni): ez az automatikus korlátozás lehet, amit a függő jelentések okoznak.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Nyisd meg a <em>Jelentések</em> fület, és a legfelső jelentést nézd meg a <em>Részletek</em> gombbal.</li>
<li>A részletek oldalon látod a jelentőt, a jelentettet, az okot, a leírást, a korábbi jelentések számát a jelentett ellen, a <strong>bizonyítékot</strong> (a jelentés pillanatában mentett beszélgetés, ha volt match) és - ha elindítottad - az AI sürgősséget és összegzést. Az AI-elemzést az <em>AI-elemzés indítása</em> gombbal te indítod; nem fut automatikusan.</li>
<li><strong>Intézkedés:</strong> írd be a kötelező döntési megjegyzést (belső indoklás, max. 2000 karakter), és nyomd meg az intézkedés gombot. A jelentett fiók felfüggesztésre kerül, a jelentő és a jelentett is e-mailt kap.</li>
<li><strong>Elutasítás:</strong> az elutasítás gombbal a jelentés lezárul (indoklás nélkül is), a jelentő értesítést kap.</li>
<li>A <em>Fellebbezések</em> fülön olvasd el a felhasználó üzenetét. A válaszhoz kérhetsz <em>AI-javaslatot</em> (elfogadó vagy elutasító irányban), és <em>lefordíttathatod</em> a felhasználó nyelvére; a szöveget mindig átnézheted és átírhatod. Végül <em>jóváhagyod</em> (a felfüggesztés feloldódik - kivéve, ha a fiókot időközben egy <em>másik</em> bejelentés alapján függesztették fel: ilyenkor a fellebbezett döntés visszavonódik, de a felfüggesztés marad, erről sárga figyelmeztetést látsz) vagy <em>elutasítod</em> a fellebbezést; a felhasználó e-mailben megkapja a döntést és a válaszodat.</li>
<li><strong>Jel-egyezések fül:</strong> minden sorban látod a felhasználót (a nevére kattintva a Felhasználók oldalra jutsz), az egyező jel fajtáját (bankkártya / telefonszám), a regisztráció idejét és egy opcionális belső megjegyzés mezőt.
<ul>
<li><em>Hamis találat (feloldás):</em> a fiók jelei többé nem korlátoznak (pl. kölcsönkért kártya, újraosztott telefonszám), a korlátozás feloldódik, ha nincs más elbírálatlan jelentés ellene.</li>
<li><em>Felfüggesztés:</em> a fiók felfüggesztésre kerül (a megjegyzés a döntési indoklás), a felhasználó e-mailt kap és fellebbezhet. Az admin nevében egy "Egyéb" okú, azonnal intézkedettnek jelölt jelentés készül, hogy a fellebbezési folyamat ugyanúgy működjön.</li>
</ul></li>
</ol>

<h3>Példák a Jel-egyezések fülre</h3>
<ul>
<li><strong>Jogos találat (kártya):</strong> a fül "Béla2" nevű, néhány órája regisztrált fiókot mutat <em>bankkártya</em> jelöléssel, a profilja szinte azonos a korábban felfüggesztett Bélával. Felfüggesztés gomb, megjegyzés: "Ugyanaz a kártya, azonos profil." Eredmény: felfüggesztve, a felhasználó e-mailt kap és fellebbezhet.</li>
<li><strong>Hamis találat (újraosztott telefonszám):</strong> "Dani" korlátozott <em>telefonszám</em> jelöléssel, de a profilja, a kora és a nyelve is más, mint a korábban felfüggesztett Cilié, és a regisztrációja fél évvel később van: a szolgáltató valószínűleg újra kiadta a számot. Hamis találat (feloldás). Eredmény: a korlátozás megszűnik, és ez a jel Danit többé nem korlátozza.</li>
<li><strong>Mindkét jel egyszerre:</strong> ha egy fiók kártyája <em>és</em> telefonszáma is egyezik, az egybeesés erős bizonyíték. Egyetlen jel (főleg az újraosztható telefonszám) gyengébb: nézd meg a regisztráció idejét és a profilt, mielőtt felfüggesztesz.</li>
</ul>
<p>További példák (visszatérési kísérletek, közös jel két tiltott fióknál): <a href="{{ route('admin.docs.account-deletion') }}#s4-3">{{ __('admin-docs.pages.account-deletion.title', [], 'hu') }} 4.3-4.4</a>.</p>

<h3>Felfüggesztés és előfizetés</h3>
<p>Ha a felfüggesztett felhasználónak előfizetése van, a rendszer így kezeli (üzleti döntés, 2026-10-13):</p>
<ul>
<li><strong>Felfüggesztés alatt:</strong> az előfizetés számlázása <strong>szünetel</strong> (Stripe <code>pause_collection</code>, a kimaradó számlák elvetve). A felhasználót nem terheljük olyan szolgáltatásért, amit nem használhat. A fellebbezési oldalon és a felfüggesztési e-mailben tájékoztatjuk erről.</li>
<li><strong>Fellebbezés jóváhagyása:</strong> a hozzáférés és a számlázás folytatódik.</li>
<li><strong>Fellebbezés elutasítása:</strong> az előfizetés <strong>azonnal lemondásra kerül</strong>, a már kifizetett időszak díját <strong>nem térítjük vissza</strong>. A döntésről szóló e-mail ezt is közli.</li>
<li><strong>Hosszú felfüggesztés:</strong> ha a felfüggesztés <code>MODERATION_SUSPENSION_CANCEL_AFTER_DAYS</code> (alapból 30) napnál tovább tart, és nincs elbírálandó fellebbezés, a napi <code>suspensions:cancel-subscriptions</code> parancs lemondja az előfizetést, szintén visszatérítés nélkül.</li>
<li><strong>Törvényi elállás:</strong> a 14 napon belüli elállási jogot (EU) a felfüggesztés nem érinti: a felfüggesztett felhasználó a fellebbezési oldalról elérheti az <em>Elállok</em> gombot, és a visszajáró összeg (arányos rész) visszajár (kivéve az ismételt vásárlót, akinél az admin dönt).</li>
</ul>
<p><strong>Példák.</strong> (1) Béla Premium előfizető, felfüggesztik. A Stripe-on az előfizetése "Fizetések szüneteltetve" állapotba kerül, a következő hónapban nem terhelik. Béla fellebbez, az admin jóváhagyja: a hozzáférése visszajön, a számlázás folytatódik. (2) Ugyanez, de az admin elutasítja a fellebbezést: az előfizetés azonnal lemondásra kerül, Béla e-mailben megkapja, hogy a kifizetett időszak díját nem térítjük vissza. (3) Cili felfüggesztett, nem fellebbez; a 31. napon az éjszakai parancs lemondja az előfizetését, visszatérítés nélkül. (4) Dani 5 napja fizetett elő, majd felfüggesztették. A fellebbezési oldalon látja az <em>Elállás indítása</em> linket; az elállással a visszajáró összeget (az 5 napnyi használat arányos díját levonva) visszakapja, mert a törvényi elállási jog a felfüggesztés alatt is megmarad.</p>
<p>Az ÁSZF-nek ezzel egyeznie kell: a teendőt lásd a <a href="{{ route('admin.docs.todo') }}#felfuggesztett-felhasznalo-elofizetese-es-az-aszf-2026-10-13">Nyitott teendők</a> között.</p>

<h3>Függőségek és következmények</h3>
<ul>
<li><strong>Intézkedés és előfizetés:</strong> a felfüggesztés a felhasználó előfizetését <em>nem mondja le</em>, csak a számlázását szünetelteti; a lemondás a fellebbezés elutasításakor vagy 30 nap után történik (lásd "Felfüggesztés és előfizetés" fent). Admin nem tud kézzel lemondani, ha a Stripe-hívás elhasalt (hibánál a felfüggesztés attól még érvényes, a hiba naplózódik); ilyenkor a Stripe Dashboardon kell kezelni.</li>
<li><strong>Intézkedés (felfüggesztés):</strong> a felfüggesztett felhasználó minden oldalról a fellebbezési oldalra kerül, nem tud az alkalmazásban semmit csinálni (csak fellebbezni és kijelentkezni). A felfüggesztés oka (a jelentés okának kategóriája) megjelenik neki, a jelentő kiléte nem. A korábbi "korlátozás" megszűnik, a felfüggesztés felülírja. A partnerei számára láthatatlanná válik: nem szerepel a matchek és a chat listájában, a beszélgetés nem nyitható meg, és a tőle kapott olvasatlan üzenetek sem számítanak a badge-be. A match megmarad, a fellebbezés jóváhagyása után minden visszaáll (lásd <a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a>, Jogosultság).</li>
<li><strong>Automatikus korlátozás:</strong> egy jelentés beérkezésekor a rendszer automatikusan "korlátozza" a jelentett felhasználót (csak új matchet nem köthet, a meglévő beszélgetések mennek tovább): kiskorú jelzésnél azonnal, más oknál akkor, ha az elmúlt 7 napban legalább 3 különböző felhasználó jelentette (alapértékek). Az <strong>elutasítás feloldja</strong> a korlátozást, de csak ha nincs más elbírálatlan jelentés ugyanaz ellen a felhasználó ellen.</li>
<li><strong>Jel-egyezés és korlátozás:</strong> a korlátozott fiók nem köthet új matchet. A korlátozás oka lehet jelentés-küszöb vagy jel-egyezés; az <em>elutasított jelentés feloldja</em> a korlátozást, ha nincs más függő jelentés, akkor is, ha az ok eredetileg jel-egyezés volt (a fiók ilyenkor a Jel-egyezések fülről is eltűnik, mert már nem korlátozott).</li>
<li><strong>Fellebbezés jóváhagyása:</strong> azonnal visszaadja a hozzáférést, ha a fiók még a fellebbezett bejelentés miatt van felfüggesztve. Ha közben egy másik bejelentés miatt is felfüggesztették (a felfüggesztés mindig a legutóbbi intézkedett bejelentéshez kötött), a felfüggesztés marad, a felhasználó e-mailje ezt külön elmondja, és a másik bejelentés ellen újra fellebbezhet. <strong>Törölt fiók:</strong> a fióktörlés a fiók elleni függő bejelentéseket admin nélkül, "Elutasítva" státusszal lezárja (megjegyzés nélkül: a törölt fiók jelentésében nem maradhat szöveg) (a bejelentő nem kap értesítést, mert abból kiderülne a törlés), a fiók függő fellebbezését pedig elutasítottként; ha egy régebbi sor mégis maradt, az <em>Intézkedés</em> és a fellebbezési döntés hibaüzenetet ad, állapotváltozás nélkül. Törölt <em>bejelentő</em> jelentése ugyanúgy elbírálható, csak értesítés nem megy neki; elutasításnál a felfüggesztés marad, és a felhasználó újabb fellebbezést csak a jelenlegi eldöntése után küldhet.</li>
<li>Minden döntés e-mail értesítést indít (a háttérben, a queue-n), a döntés rögzíti az elbíráló admint és az időpontot.</li>
<li><strong>AI használat:</strong> az AI-elemzés és az AI-válaszjavaslat Anthropic API-hívás, ami az AI token-keretet fogyasztja (lásd az AI használat oldalt). Az AI-nak csak a jelentés oka, a leírása és a korábbi jelentések száma (illetve a fellebbezés szövege) megy át - a chat-bizonyíték nem.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li><strong>Kiskorúsági jelentés:</strong> jogi képviselővel/az adatvédelmi felelőssel, különösen ha a felhasználó adatait kell zárolni vagy hatóságnak jelenteni.</li>
<li><strong>Fellebbezés elutasítása vagy vitatott felfüggesztés:</strong> a moderációs szabályzat felelősével vagy jogásszal.</li>
<li>A döntési megjegyzés tartalmáról (mit rögzítünk a felhasználóról) az adatvédelmi felelőssel.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>admin/reports</code> csoport (<code>admin.reports.*</code>): <code>index</code> (<code>?tab=reports|appeals|signals</code>), <code>show</code>, <code>dismiss</code>, <code>action</code>, <code>triage</code>, <code>signals.clear</code>, <code>signals.suspend</code>, <code>appeals.approve</code>, <code>appeals.deny</code>, <code>appeals.draft</code>, <code>appeals.translate</code>; kontroller: <code>App\Http\Controllers\Admin\AdminReportController</code>.</li>
<li>Middleware: <code>auth</code> + <code>admin</code> - csak Superadmin. A felhasználói oldal: <code>AppealController</code> (<code>/appeal</code>), a felfüggesztettek átirányítása: <code>EnsureAccountNotSuspended</code>.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><strong>Bejelentés létrehozása (<code>UserSafetyService::report()</code>, a felhasználói oldalról):</strong> <code>mayReport()</code> ellenőrzi, hogy a jelentő találkozhatott-e a jelentettel (match vagy Discover-körzet); <code>UserReport::create()</code> szinkron <code>evidence_snapshot</code>-tal (<code>ModerationEvidenceService</code>: a beszélgetés legfeljebb <code>MODERATION_EVIDENCE_SNAPSHOT_LIMIT</code> = 200 utolsó üzenete a DynamoDB-ből - a chat TTL miatt a jelentés pillanatában kell menteni); <code>maybeAutoRestrict()</code>: <code>Underage</code> azonnal, egyébként <code>MODERATION_AUTO_RESTRICT_THRESHOLD</code> (3) különböző jelentő <code>MODERATION_AUTO_RESTRICT_WINDOW_DAYS</code> (7) napon belül; az elutasított jelentések nem számítanak.</li>
<li><strong>Lista:</strong> <code>UserReport</code> <code>pending</code>/<code>reviewed</code> státuszúak, rendezés: <code>reason = 'underage'</code> elöl, majd <code>ai_priority</code> (critical, high, medium, low, null), majd <code>created_at</code>; 20 soros lapozás (<code>reports_page</code>/<code>appeals_page</code>).</li>
<li><strong>Triázs:</strong> <code>TriageUserReportJob::dispatchSync()</code> (az admin gombnyomására, szinkron): <code>ClaudeClient</code> → JSON <code>priority</code> + <code>summary</code> (max. 500 karakter) az <code>ai_priority</code>/<code>ai_summary</code> mezőkbe; hibánál no-op.</li>
<li><strong>Dupla döntés elleni védelem:</strong> a jelentés/fellebbezés elbírálása zárolt tranzakcióban, csak függő (jelentésnél pending/reviewed) állapotból megy; ha már eldöntötték (másik admin, dupla kattintás), a második kísérlet hibaüzenetet kap, és nem küld újabb értesítést / felfüggesztést (<code>decideReport()</code>, <code>decideAppeal()</code>).</li>
<li><strong>Elutasítás:</strong> státusz <code>dismissed</code>, <code>reviewed_by/at</code>, <code>liftRestrictionIfNoPendingReports()</code>, <code>ReportOutcomeNotification</code> a jelentőnek.</li>
<li><strong>Intézkedés:</strong> <code>actioned</code> + <code>resolution_note</code>, <code>UserSafetyService::suspend()</code> (<code>suspended_at</code>, <code>suspension_reason</code>, <code>suspended_by_report_id</code>, <code>restricted_at</code> törlése), <code>ReportOutcomeNotification</code> + <code>AccountSuspendedNotification</code> (queue, e-mail). A <code>User</code> mezők <code>forceFill()</code>-lel íródnak, hogy a cache-invalidáló hook lefusson.</li>
<li><strong>Jel-egyezések fül:</strong> <code>AbuseSignalService::usersAwaitingSignalReview()</code> a lista (az egyező jelfajtákat egy lapra két lekérdezéssel adja a <code>matchedBannedKindsFor()</code> + <code>AbuseBlocklistService::activeKindHashKeys()</code>, korábban userenként és jelenként külön): korlátozott (<code>restricted_at</code>), nem felfüggesztett userek, akiknek legalább egy, nem <code>cleared_at</code>-es <code>user_abuse_signals</code> sora egyezik egy aktív <code>banned</code> <code>abuse_blocklist_entries</code> sorral; 20 soros lapozás (<code>signals_page</code>); az egyező fajták: <code>matchedBannedKinds()</code>. <code>clearSignalMatch()</code> → <code>clearSignalReview()</code> (<code>cleared_at</code> beállítása + <code>liftRestrictionIfNoPendingReports()</code>). <code>suspendSignalMatch()</code> → admin-szerzős, <code>actioned</code> státuszú <code>UserReport</code> (ok: <code>Other</code>) + <code>UserSafetyService::suspend()</code> + <code>AccountSuspendedNotification</code>. Ha a user közben már nem vár ellenőrzésre (másik admin döntött), hibaüzenet, nincs mellékhatás. A felfüggesztés a user e-mailjét és jeleit a blocklistre másolja (lásd a Fióktörlés oldalt).</li>
<li><strong>Felfüggesztés és előfizetés:</strong> <code>SuspensionBillingService</code>: <code>suspend()</code> → <code>pauseBilling()</code> (Stripe <code>subscriptions-&gt;update(..., ['pause_collection' =&gt; ['behavior' =&gt; 'void']])</code> minden érvényes előfizetésre), <code>unsuspend()</code> → <code>resumeBilling()</code> (<code>pause_collection = ''</code>), <code>denyAppeal()</code> → <code>cancelSubscriptions()</code> (<code>noProrate()-&gt;cancelNow()</code>, jóváírás és visszatérítés nélkül), és a <code>suspensions:cancel-subscriptions</code> parancs (<code>CancelLongSuspendedSubscriptionsCommand</code>, naponta, <code>cancelLongSuspended()</code>: <code>suspended_at</code> régebbi, mint a határidő, nincs függő fellebbezés). A Stripe-hiba (<code>ApiErrorException</code>) csak naplózódik, a döntést nem akasztja meg. A <code>EnsureAccountNotSuspended</code> kivétele: <code>subscription.withdrawal.*</code> (törvényi elállás).</li>
<li><strong>Fellebbezés:</strong> <code>approveAppeal()</code> → <code>unsuspend()</code> + <code>AppealDecisionNotification(true)</code>, de csak ha <code>users.suspended_by_report_id</code> = a fellebbezés <code>user_report_id</code>-je; eltérésnél a fiók felfüggesztve marad, <code>AppealDecisionNotification(true, stillSuspended: true)</code> és <code>warning</code> flash. Törölt (soft-delete-elt) fellebbezőnél <code>denyIfAppellantDeleted()</code>, törölt bejelentettnél az <code>action()</code> eleji ellenőrzés ad hibaüzenetet; a lezárást a fióktörlés végzi (<code>AccountDeletionService::anonymizeModerationRecords()</code>). A bejelentő értesítése null-biztos (<code>reporter?-&gt;notify()</code>); <code>denyAppeal()</code> → <code>AppealDecisionNotification(false)</code>; <code>admin_response</code> max. 2000 karakter. <code>draftAppealResponse()</code>/<code>translateAppealResponse()</code>: <code>AppealResponseDrafter</code> (Claude), az eredmény a session flash-en át a textarea-ba kerül, nem küld semmit.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>MySQL: <code>user_reports</code>, <code>user_report_appeals</code>, <code>user_abuse_signals</code>, <code>abuse_blocklist_entries</code>, <code>users</code> (<code>restricted_at</code>, <code>suspended_at</code>, <code>suspension_reason</code>, <code>suspended_by_report_id</code>); DynamoDB <code>messages</code>/<code>matches</code> (bizonyíték); Anthropic API; e-mail szolgáltató; Redis (queue, a user-cache).</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Services/UserSafetyService.php</code>, <code>ModerationEvidenceService.php</code>, <code>AppealResponseDrafter.php</code>, <code>app/Jobs/TriageUserReportJob.php</code>, <code>app/Http/Controllers/AppealController.php</code>, <code>app/Http/Middleware/EnsureAccountNotSuspended.php</code>, <code>config/moderation.php</code>, <code>app/Services/AbuseSignalService.php</code>, <code>AbuseBlocklistService.php</code>.</li>
<li>Tesztek: <code>tests/Feature/AdminReportControllerTest.php</code>, <code>AppealControllerTest.php</code>, <code>AppealResponseDrafterTest.php</code>, <code>SuspensionBillingTest.php</code> (felfüggesztés és előfizetés), <code>PhoneSignalTest.php</code> (Jel-egyezések fül, telefon-jel), <code>AbuseBlocklistTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>Az <strong>intézkedés azonnal felfüggeszti a fiókot</strong>, és a felhasználó e-mailt kap. Legyél biztos a döntésedben; a feloldás csak fellebbezés jóváhagyásával történik (nincs "feloldás" gomb a jelentésen).</li>
<li>Az <strong>AI sürgősség és összegzés csak támpont</strong>, tévedhet - mindig olvasd el a jelentést és a bizonyítékot. Az AI-válaszjavaslatot és -fordítást a küldés előtt mindig nézd át.</li>
<li>A bizonyíték a jelentés pillanatában mentett beszélgetés; a chat-üzenetek egyébként rövid idő (alapból 1 óra) után törlődnek, tehát később már nem rekonstruálható. Ha nem volt match a két fél között, a bizonyíték üres.</li>
<li>A jelentő kiléte a jelentettnek nem derülhet ki: a felfüggesztési e-mail szándékosan csak a jelentés okának kategóriáját (pl. "Zaklatás") tartalmazza. A <em>döntési megjegyzés</em> belső, a felhasználóknak nem megy ki - de a rendszerben tartósan megmarad (jogvitában hivatkozási alap lehet), ezért légy tárgyilagos benne.</li>
<li>A <strong>jel-egyezés nem bizonyíték</strong>: egy újraosztott telefonszám vagy egy kölcsönkért kártya miatt ártatlan felhasználó is a listára kerülhet. Felfüggesztés előtt nézd meg a fiókot (regisztráció ideje, profil), az eszköz-egyezés gyengébb jel, mint a kártya. Hamis találatnál a "feloldás" véglegesen kiveszi azokat a jeleket a számításból az adott usernél.</li>
<li>A kiskorú-jelzés azonnali korlátozást vált ki egyetlen jelentésre is - visszaélés elleni védelem a <code>mayReport()</code> (csak akkor jelenthető be valaki, ha a jelentő találkozhatott vele).</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Futó queue worker és működő levélküldés: az értesítések a háttérben mennek ki; nélkülük a felhasználók nem kapnak döntési e-mailt.</li>
<li>AI-funkciókhoz <code>ANTHROPIC_API_KEY</code>; nélküle (vagy kimerült keret esetén) az AI gombok hibaüzenetet adnak, a moderáció kézzel folytatható.</li>
<li>DynamoDB elérhető (a bizonyíték mentéséhez a bejelentés pillanatában).</li>
</ul>
