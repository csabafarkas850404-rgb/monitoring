@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>Az Értesítés küldése oldalon az adminisztrátor közvetlenül szólhat a felhasználókhoz az alkalmazáson belül: egyetlen felhasználónak (e-mail cím vagy azonosító alapján) vagy <strong>minden felhasználónak</strong>. Az üzenet a felhasználó "Értesítéseim" oldalán marad (180 napig), és ha éppen az alkalmazásban van, azonnal felugró értesítésként megjelenik; ha nincs bent, de engedélyezte a böngésző-értesítéseket, push értesítést kap.</p>

<h3>Mikor kell használni</h3>
<ul>
<li><strong>Egy felhasználónak:</strong> ügyfélszolgálati egyeztetés, tájékoztatás egy konkrét ügyről, ahol az e-mail nem elég gyors vagy nincs szükség levélre.</li>
<li><strong>Mindenkinek:</strong> fontos, mindenkit érintő közlemény (karbantartás, szolgáltatás-változás, biztonsági figyelmeztetés). Ritkán, indokolt esetben.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li><strong>Egy felhasználónak:</strong> keresd meg a felhasználót a pontos e-mail címével vagy azonosítójával. A találat alatt töltsd ki a címet (max. 255 karakter), a szöveget (max. 2000 karakter) és opcionálisan egy hivatkozást (pl. <code>/chat</code>), majd küldd el.</li>
<li><strong>Mindenkinek:</strong> a piros keretes részen töltsd ki ugyanezeket a mezőket, és a megerősítő kérdés után küldd el. A kiküldés a háttérben, lapokban történik.</li>
<li>A hivatkozás mezőbe <strong>csak az alkalmazáson belüli útvonalat</strong> írj (pl. <code>/chat</code>, <code>/matches</code>): erre kattintva a felhasználó oda jut.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Az értesítés <strong>visszavonhatatlan</strong>, utólag nem lehet törölni vagy módosítani; a felhasználó olvasottra jelölheti.</li>
<li>Minden címzett ugyanazt a szöveget kapja, <strong>nincs nyelvenkénti változat</strong> - többnyelvű felhasználói bázisnál olyan szöveget írj, amit az érintettek értenek.</li>
<li>Minden küldés audit-eseményt rögzít (<code>admin_notification_sent</code> / <code>admin_broadcast_sent</code>, a címmel, a szöveggel és a linkkel, a küldő admin az aktor) - maga az értesítés olvasáskor vagy lejáratkor törlődik.</li>
<li>A "mindenkinek" üzenet minden nem törölt felhasználóhoz eljut (a felfüggesztettekhez és a nem megerősített e-mailűekhez is), a felhasználók számával arányos DynamoDB-írást és Redis-eseményt jelent.</li>
<li>A push-értesítés csak annak a felhasználónak megy, aki regisztrálta az eszközét (böngésző-engedély); a többinek csak az "Értesítéseim" oldalon és az oldalbetöltéskor látszik.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>Mindenkinek szóló közlemény előtt a termék/üzleti felelőssel (a szöveg és az időzítés), jogi/adatvédelmi tartalmú közleménynél a jogásszal.</li>
<li>Karbantartási közleménynél az üzemeltetéssel/fejlesztővel (pontos időablak).</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>admin/notifications</code> (<code>admin.notifications.create</code>, <code>send-to-user</code>, <code>send-to-all</code>); kontroller: <code>App\Http\Controllers\Admin\AdminNotificationController</code>. Middleware: <code>auth</code> + <code>admin</code> - csak Superadmin.</li>
<li>A felhasználó-keresés <code>User::findByEmailOrId()</code>: pontos e-mail vagy azonosító (a Felhasználók oldal keresésével ellentétben nem részleges).</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><strong>Egy felhasználónak:</strong> <code>UserNotificationService::sendToUser()</code> (<code>TYPE_ADMIN_MESSAGE</code>): <code>persist()</code> a DynamoDB <code>notifications</code> táblába (<code>user_id</code> + időrendi <code>sort_key</code>, <code>expires_at</code> = <code>NOTIFICATIONS_TTL_DAYS</code>, alapból 180 nap), az olvasatlan-számláló cache eldobása, majd <code>publishLiveEvent()</code>: Redis <code>PUBLISH notify:user:{id}</code> a címzett régiójának pub/sub kapcsolatán.</li>
<li><strong>Élő kézbesítés:</strong> a <code>booker-node</code> csak a nála csatlakozott userek csatornájára iratkozik fel, és websocketen kézbesít. Az esemény a user mindkét kliens-osztályának (web / app) csatornájára megy (<code>RealtimeClient::publishToUsers()</code>); ha egy osztályt senki nem kapott meg és az osztály a presence szerint sem online, a Laravel (<code>OfflinePushDispatcher</code>) az osztály platformjaira <code>SendNotificationPushJob</code>-ot indít (<code>external</code> queue), ami <code>PushNotificationService::sendGenericNotification()</code> → Firebase FCM push az eszköz-tokenekre.</li>
<li><strong>Mindenkinek:</strong> <code>UserNotificationService::sendToAllUsers()</code> → <code>BroadcastNotificationJob::dispatch()</code>: önmagát újradispatchelő, lapozott job (id szerinti kurzor, <code>NOTIFICATIONS_BROADCAST_CHUNK_SIZE</code> = 200 user/lap, <code>$tries = 3</code>, <code>$timeout = 120</code>); egy lap <code>sendToUsers()</code>: <code>DynamoBatchWrite</code> (25 elem/hívás), a számlálók kapcsolatonként egy <code>DEL</code>-lel, az élő események régiónként egy pipeline-ban (userenként két <code>PUBLISH</code>, osztályonként egy), majd az élőben el nem ért osztályok heartbeat-ellenőrzése egy pipeline-ban, és nekik egy-egy push-job a platformlistával. Egy elhasalt lap legfeljebb a saját 200 userének duplázhatja az értesítést.</li>
<li>A kliens oldalon a <code>url</code> a toast linkje és a kattintás célja (<code>resources/js/app.js</code>, <code>realtime.js</code>, <code>firebase-messaging-sw.js</code>) - a mentéskor ellenőrzött értékkel (lásd Vigyázat).</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>DynamoDB <code>notifications</code> (TTL), Redis (pub/sub, számláló-cache, queue), <code>booker-node</code> (websocket relay), Firebase FCM (push; <code>FIREBASE_CREDENTIALS</code>), MySQL <code>users</code> (a broadcast lapozásához).</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Http/Controllers/Admin/AdminNotificationController.php</code>, <code>app/Services/UserNotificationService.php</code>, <code>app/Jobs/BroadcastNotificationJob.php</code>, <code>app/Models/DynamoUserNotification.php</code>, <code>config/notifications.php</code>.</li>
<li>Tesztek: <code>tests/Feature/AdminNotificationControllerTest.php</code>, <code>BroadcastNotificationJobTest.php</code>, <code>UserNotificationServiceTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>A <strong>"mindenkinek" küldés minden felhasználót elér</strong> és nem vonható vissza; egy elírás is mindenkinél megjelenik. Olvasd át kétszer, mielőtt megerősíted.</li>
<li>A <strong>hivatkozás mezőt a kliens közvetlenül használja</strong> (az átirányítás és a push-kattintás célja): a mező csak alkalmazáson belüli útvonalat (pl. <code>/chat</code>) vagy <code>https://</code> címet fogad el (<code>javascript:</code>, <code>http://</code>, <code>//host</code> értéket a mentés elutasítja). Külső https cím is adathalászatra használható, ezért belső útvonalat adj meg, ha lehet.</li>
<li>Ugyanaz a "mindenkinek" üzenet (azonos cím, szöveg és link) <strong>10 percen belül nem küldhető ki újra</strong> (dupla kattintás elleni védelem); szándékos újraküldéshez módosítsd a szöveget, vagy várj.</li>
<li>A szöveg egynyelvű; ne küldj személyes adatot tartalmazó üzenetet "mindenkinek".</li>
<li>Nagy felhasználószámnál a kiküldés percekig tart (lapozott job); közben ne indítsd el ugyanazt még egyszer, mert duplán megy ki.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Futó queue worker (a "mindenkinek" kiküldéshez és a push-jobokhoz), elérhető DynamoDB és Redis.</li>
<li>Az azonnali (élő) megjelenéshez a <code>booker-node</code> real-time szolgáltatás; nélküle az értesítés az oldalbetöltéskor/frissítéskor jelenik meg az "Értesítéseim" oldalon.</li>
<li>Push-értesítéshez Firebase beállítás (<code>FIREBASE_CREDENTIALS</code>, <code>VITE_FIREBASE_*</code>) és a felhasználó böngésző-engedélye.</li>
</ul>
