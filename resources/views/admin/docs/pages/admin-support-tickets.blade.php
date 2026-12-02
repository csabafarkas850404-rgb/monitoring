@include('admin.docs.partials.aws-ref', ['services' => ['s3', 'dynamodb']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>Az Észrevételek/panaszok (támogatási jegyek) oldal a felhasználók és a vendégek által beküldött hibabejelentéseket gyűjti. Egy jegy akkor keletkezik, ha a felhasználó a hibabejelentő oldalon végigment a lépéseken (kategória-választás, GYIK-tételek, bejelentkezett felhasználónál az AI chatbot), és a probléma nem oldódott meg. Itt olvasod el a bejelentést, és innen válaszolsz neki e-mailben.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Rendszeresen, ahogy új jegy érkezik - a lista a megnyitott/megválaszolt jegyeket mutatja előbb, a legrégebbit legelöl, a lezártak a végén.</li>
<li>Amikor egy ügyfél újra jelentkezik egy korábbi ügyben (a jegyen látható a korábbi válaszok sora).</li>
<li>Amikor a jegyekből visszatérő kérdések rajzolódnak ki: ezeket érdemes a GYIK oldalra felvenni (lásd a GYIK oldalt).</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>A listában szűrhetsz állapotra (nyitott, megválaszolt, lezárt). Nyisd meg a legrégebbi nyitott jegyet.</li>
<li>A jegyen látod a beküldés idejét, az e-mail címet (vendégnél jelölve), a kategóriát, az eredeti szöveget a beküldő nyelvén, és ha volt, az AI chatbottal folytatott beszélgetést.</li>
<li>Ha a jegy nem magyar nyelvű, a <em>Fordítás magyarra</em> gombbal kérhetsz AI-fordítást; az eredeti szöveg megmarad mellette. A fordítás csak nektek szól, a felhasználó nem látja.</li>
<li>Írd meg a választ a szövegmezőbe (max. 4000 karakter). Két gomb van: a <em>Válasz küldése</em> megválaszoltra állítja a jegyet, a <em>Válasz küldése és lezárás</em> le is zárja. Válasz nélkül a <em>Lezárás</em> gombbal is lezárhatod.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>A válasz <strong>e-mailben megy ki</strong> a jegyhez tartozó címre: regisztrált felhasználónak a fiókja címére, vendégnek a bejelentésben megadott címre. A küldés a háttérben történik. Az e-mail keretének nyelve a felhasználó nyelve (vendégnél a bejelentés nyelve), de <strong>a válasz szövegét te írod meg</strong>, azt a rendszer nem fordítja.</li>
<li>A lezárt jegyre a felület nem enged új választ (a válasz-űrlap eltűnik).</li>
<li>A fordítás Anthropic API-hívás: az AI token-keretet fogyasztja, és az eredeti szöveg kikerül az Anthropic felé (lásd az AI használat oldalt).</li>
<li>Regisztrált felhasználó a saját jegyeit és a válaszokat a "Saját jegyeim" oldalon is látja.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>Fizetéssel, számlával, visszatérítéssel kapcsolatos jegynél a pénzügyi felelőssel (BillingAdmin).</li>
<li>Technikai hibánál (a felhasználó konkrét hibát ír le) a fejlesztővel; a Hibabejelentések oldalon megkereshető a hozzá tartozó hiba.</li>
<li>Jogi, adatvédelmi (pl. adatkérés, törlés) vagy moderációs tartalmú jegynél a megfelelő felelőssel válaszolás előtt.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>admin/support-tickets</code> (<code>admin.support-tickets.*</code>: <code>index</code>, <code>show</code>, <code>reply</code>, <code>close</code>, <code>translate</code>); kontroller: <code>App\Http\Controllers\Admin\AdminSupportTicketController</code>. Middleware: <code>auth</code> + <code>admin</code> - csak Superadmin.</li>
<li>A jegy beküldése: <code>App\Http\Controllers\SupportReportController::store()</code> (<code>POST /support/report</code>, <code>throttle.light:5,60,support-report</code>); vendég is küldhet jegyet (<code>guest_email</code>), vendégnél csak a <code>guest_reportable</code> GYIK-kategóriák és az "Egyéb" választható.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><strong>Lista:</strong> <code>SupportTicket</code> az opcionális <code>status</code> szűrővel, <code>ORDER BY status = 'closed'</code>, majd <code>created_at</code> növekvően, 20 soros lapozás.</li>
<li><strong>Válasz:</strong> <code>SupportTicketReply</code> (<code>author_type = admin</code>, <code>author_id</code>) létrehozása; a jegy <code>status</code> <code>answered</code> vagy (lezárással) <code>closed</code> + <code>closed_at</code>; ha van cím (<code>SupportTicket::recipientEmail()</code>), <code>Notification::locale(recipientLocale())->send(...)</code> a user modellnek vagy vendégnél <code>Notification::route('mail', $email)</code>-nek; <code>SupportTicketReplyNotification</code> (<code>ShouldQueue</code>, mail).</li>
<li><strong>Fordítás:</strong> <code>TranslateSupportTicketJob::dispatchSync()</code> az <code>external</code> queue jobja szinkron futtatva; <code>SupportTicketTranslator::translateToHungarian()</code> → <code>ClaudeClient</code> → <code>translated_body</code>. Hiba vagy nincs API kulcs esetén no-op (a gomb marad).</li>
<li>A <code>chat_transcript</code> (JSON) az AI chatbot beszélgetése (<code>SupportChatController</code>, <code>SupportChatbotService</code>), a beküldés pillanatában mentve. Csak bejelentkezett usernél lehet (a vendég nem csevegett: nála az átirat tiltott), és korlátos: legfeljebb 40 üzenet, üzenetenként 2000 karakter, összesen 40000 karakter (<code>config/support.php</code> <code>ticket</code>). A vendég-jegyen (<code>POST /support/report</code>) Turnstile-captcha és <code>bot-block</code> véd.</li>
<li>A <code>SupportTicket</code> modell a <code>HasQueuedAudits</code> trait miatt auditált (DynamoDB + S3).</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>MySQL: <code>support_tickets</code>, <code>support_ticket_replies</code> (+ <code>faq_categories</code>); Redis (queue); e-mail szolgáltató; Anthropic API (fordítás).</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Http/Controllers/Admin/AdminSupportTicketController.php</code>, <code>app/Models/SupportTicket.php</code>, <code>app/Notifications/SupportTicketReplyNotification.php</code>, <code>app/Jobs/TranslateSupportTicketJob.php</code>, <code>app/Services/SupportTicketTranslator.php</code>, <code>resources/views/admin/support-tickets/</code>.</li>
<li>Teszt: <code>tests/Feature/AdminSupportTicketControllerTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>A válaszod <strong>valódi e-mailben kimegy</strong>, visszavonni nem lehet; a „Válasz küldése és lezárás” után a jegyre nem lehet újra válaszolni.</li>
<li>A válasz szövegét <strong>a felhasználó nyelvén</strong> írd meg (az eredeti nyelv a jegyen látható) - a rendszer a válaszodat nem fordítja. Az AI-fordítás csak a bejövő szöveg magyarra fordítására való.</li>
<li>A jegy személyes adatot tartalmazhat (e-mail, szabad szöveg, az AI chat tartalma): ne oszd meg a jegy tartalmát jogalap nélkül, és ne másold külső eszközbe.</li>
<li>A vendégként beküldött jegy a „Saját hibabejelentéseim" oldalon is megjelenik annak a felhasználónak, akinek a <strong>megerősített</strong> e-mail-címe egyezik a jegy címével (<code>User::visibleSupportTickets()</code>); megerősítetlen címnél nem, mert a vendég által megadott cím nincs ellenőrizve.</li>
<li>Vendég jegyénél csak a megadott e-mail cím van meg: ellenőrizd, hogy a válasz nem tartalmaz olyan fiókadatot, amit nem szabad kiadni (a vendég személye nincs ellenőrizve).</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Futó queue worker és működő levélküldés (<code>MAIL_MAILER</code>), különben a válaszok nem jutnak el a felhasználóhoz.</li>
<li>A fordításhoz <code>ANTHROPIC_API_KEY</code> (és nem kimerült keret); nélküle a gomb hibaüzenetet ad.</li>
</ul>
