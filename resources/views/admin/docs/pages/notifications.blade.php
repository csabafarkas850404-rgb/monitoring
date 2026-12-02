@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb']])
<p>Perzisztens előzménnyel rendelkező felhasználói értesítések: adminok
küldhetnek üzenetet egy adott usernek vagy mindenkinek, illetve a rendszer
automatikusan küld értesítést új match esetén. A <code>booker-node</code> real-time
rétegen keresztül azonnal (websocket) is megjelenik, ha a címzett éppen
csatlakozva van, egyébként FCM web push-csal (<a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a> 3.5 mintája
szerint).</p>
<h2>1. Hogyan működik</h2>
<h3>1.1 Fájltérkép</h3>
<ul>
<li><code class="doc-ref" title="app/Models/DynamoUserNotification.php">app/Models/DynamoUserNotification.php</code> -
DynamoDB modell, a perzisztens előzmény.</li>
<li><code class="doc-ref" title="app/Services/UserNotificationService.php">app/Services/UserNotificationService.php</code> -
ment + publikál (<code>sendToUser</code>), broadcast egy user-chunkolt jobra
delegálva (<code>sendToAllUsers</code>), lekérdezés/olvasottság (<code>getForUser</code>,
<code>getUnreadCount</code>, <code>markAsRead</code>, <code>markAllAsRead</code>).</li>
<li><code class="doc-ref" title="app/Jobs/BroadcastNotificationJob.php">app/Jobs/BroadcastNotificationJob.php</code> -
<code>sendToAllUsers()</code> mögött, id szerint lapozva (lapként egy újabb job)
iterál az összes useren; egy lapot a <code>sendToUsers()</code> ír ki
(BatchWriteItem, kapcsolatonként egy DEL és egy PUBLISH-pipeline).</li>
<li><code class="doc-ref" title="app/Http/Controllers/Admin/AdminNotificationController.php">app/Http/Controllers/Admin/AdminNotificationController.php</code> -
admin UI (<code>/admin/notifications</code>): user-keresés + küldés egy usernek,
vagy mindenkinek.</li>
<li><code class="doc-ref" title="app/Http/Controllers/NotificationController.php">app/Http/Controllers/NotificationController.php</code> -
user-oldali "Értesítéseim" (<code>/notifications</code>), olvasatlan-számláló,
olvasottá jelölés.</li>
<li><code class="doc-ref" title="app/Http/Controllers/Internal/NotificationPushController.php">app/Http/Controllers/Internal/NotificationPushController.php</code> -
a booker-node hívja vissza ide (<code>internal.secret</code> middleware-rel védve),
ha a websocket kézbesítés sikertelen.</li>
<li><code class="doc-ref" title="app/Services/MatchesService.php">app/Services/MatchesService.php</code> -
<code>createMatch()</code> mindkét félnek küld egy <code>new_match</code> értesítést (két címzettnél egy kötegben:
<code>UserNotificationService::sendEach()</code> - egy <code>BatchWriteItem</code>, egy <code>DEL</code> és egy
<code>PUBLISH</code>-pipeline, ugyanaz a kézbesítés, mint a <code>sendToUsers()</code>-é).</li>
<li>Node oldal: <code class="doc-ref" title="booker-node/src/notifications/notificationRelay.js">../booker-node/src/notifications/notificationRelay.js</code>
és <code class="doc-ref" title="booker-node/src/laravel/notificationPushFallback.js">../booker-node/src/laravel/notificationPushFallback.js</code> -
lásd <code class="doc-ref" title="booker-node/README.md">../booker-node/README.md</code> "Admin/rendszer-értesítés relay".</li>
</ul>
<h3>1.2 DynamoDB kulcsstruktúra</h3>
<p>Ugyanaz a minta, mint a <code>messages</code>/<code>payments</code>/<code>matches</code> táblák (lásd
<a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a> 1.2): hash key <code>user_id</code>, range key <code>sort_key</code> = zero-padded
epoch-millis + <code>#</code> + uuid, hogy natívan (<code>ScanIndexForward=false</code>) a
legújabb legyen elöl. <code>expires_at</code> attribútumon DynamoDB TTL takarítja a
régi rekordokat (<code>config('notifications.ttl_days')</code>, alapból 180 nap).</p>
<p>Tábla létrehozása helyi DynamoDB-n:</p>
<pre class="doc-code"><code class="language-bash">php artisan dynamodb:create-notifications-table
</code></pre>
<h3>1.3 Route-ok</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Route</th>
<th>Jogosultság</th>
<th>Leírás</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>GET /admin/notifications</code></td>
<td>admin</td>
<td>user-keresés + küldés-űrlapok</td>
</tr>
<tr>
<td><code>POST /admin/notifications/user</code></td>
<td>admin</td>
<td>értesítés küldése egy usernek</td>
</tr>
<tr>
<td><code>POST /admin/notifications/all</code></td>
<td>admin</td>
<td>értesítés küldése mindenkinek (job-ra delegálva)</td>
</tr>
<tr>
<td><code>GET /notifications</code></td>
<td>auth</td>
<td>saját értesítés-előzmény</td>
</tr>
<tr>
<td><code>GET /unread-counts</code></td>
<td>auth</td>
<td>olvasatlan darabszám a harang és az Üzenetek jelvényéhez egy kérésben (JSON: <code>notifications</code>, <code>chat</code>; az értesítés-szám <code>notifications.unread_count_cache_seconds</code>-ig, alapból 600 mp-ig cache-elt, küldéskor/olvasottá jelöléskor törlődik)</td>
</tr>
<tr>
<td><code>GET /notifications/recent</code></td>
<td>auth</td>
<td>a legutóbbi (olvasatlan) értesítések a nav lenyílójához</td>
</tr>
<tr>
<td><code>POST /notifications/{sortKey}/read</code></td>
<td>auth</td>
<td>egy értesítés olvasottá jelölése (csak sajátot)</td>
</tr>
<tr>
<td><code>POST /notifications/read-all</code></td>
<td>auth</td>
<td>összes olvasottá jelölése</td>
</tr>
<tr>
<td><code>POST /api/internal/notifications/push-fallback</code></td>
<td><code>internal.secret</code></td>
<td>átmeneti: csak a régi booker-node-példányok hívják egy gördülő deploy alatt (lásd 1.4)</td>
</tr>
</tbody>
</table></div>
<h3>1.4 Real-time integráció (Redis pub/sub → booker-node)</h3>
<p><code>UserNotificationService::publishLiveEvent()</code> minden mentett értesítéshez
publikál egy eseményt a <code>notify:user:{recipient_id}</code> csatornára (dedikált,
prefix nélküli <code>pubsub</code> Redis kapcsolat, ugyanaz, amit a chat is használ -
lásd <a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a> 3.1 a döntés indoklásáról). A booker-node
<code>notificationRelay.js</code>-je azon a példányon kapja meg, ahol a címzett csatlakozva
van (a node csak a nála csatlakozott userek <code>notify:user:{id}</code> csatornájára
iratkozik fel, lásd <code>booker-node/src/ws/userChannels.js</code>):</p>
<ol>
<li>ha a címzett éppen csatlakozva van - websocketen kézbesíti
(<code>{ type: "notification", notification_id, notification_type, title, body, url, created_at }</code>),</li>
<li>ha a <code>PUBLISH</code>-t senki nem kapta meg (0 feliratkozó) és a címzett a
presence szerint sem online, a Laravel maga állít sorba
<code>SendNotificationPushJob</code>-ot (<code>App\Services\OfflinePushDispatcher</code>), ami
<code>PushNotificationService::sendGenericNotification()</code>-nel küld FCM web push-t.
Egy broadcast-lapnál a <code>PUBLISH</code>-ok és a presence-lekérdezések egy-egy
pipeline-ban mennek.</li>
</ol>
<p>A csatorna-prefix mindkét oldalon (Laravel <code>config('notifications.notify_channel_prefix')</code>
és Node <code>NOTIFICATIONS_NOTIFY_CHANNEL_PREFIX</code>) alapból <code>notify:user:</code>, és
a kettőnek egyeznie kell.</p>
<p><strong>Fontos, szándékos eltérés a chat-tól</strong>: a <code>new_message</code> eseménynek
nincs saját <code>type</code> mezője a domain-adatban, így a <code>{ type: "new_message", ...event }</code> spread ártalmatlan a chat-relayben. A notifikációknak
VAN saját domain-típusuk (<code>admin_message</code>/<code>new_match</code>), ami ütközne a
ws-boríték <code>type</code> mezőjével - ezért a relay explicit mezőkkel építi a
payloadot, és a domain-típust <code>notification_type</code> néven küldi tovább (lásd
<code>notificationRelay.js</code> docblockja).</p>
<h3>1.5 Perzisztencia vs. relay - felelősség-megosztás</h3>
<p>A perzisztens előzményt <code>UserNotificationService::persist()</code> MINDIG elmenti
a DynamoDB-be, MIELŐTT publikálná az élő eseményt - a <code>notificationRelay.js</code>
kizárólag az azonnali kézbesítésért felel (a push-ról a Laravel dönt), a
history-t soha nem írja. Ha a user offline VOLT és a push is elveszne (pl.
nincs regisztrált device tokene), a bejelentkezés utáni "Értesítéseim"
oldal ekkor is mutatja az értesítést - csak a real-time toast/push marad
el.</p>
<h2>2. Tesztelés helyi környezetben</h2>
<pre class="doc-code"><code class="language-bash">php artisan dynamodb:create-notifications-table
php artisan tinker
&gt;&gt;&gt; $user = App\Models\User::first();
&gt;&gt;&gt; app(App\Services\UserNotificationService::class)-&gt;sendToUser(
...     $user, 'admin_message', 'Teszt cím', 'Teszt szöveg', '/chat'
... );
</code></pre>
<p><a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a> 2.4</code> szerint a <code>redis-cli</code> SUBSCRIBE-bal ellenőrizhető a
publikáció (<code>SUBSCRIBE notify:user:&lt;user_id&gt;</code>) - amíg a redis-cli feliratkozva van, a Laravel a címzettet élőben elértnek tekinti, és nem küld push-t.</p>
<p>A teljes Laravel-oldali automatizált tesztlefedettség:
<code>tests/Feature/UserNotificationServiceTest.php</code>,
<code>tests/Feature/BroadcastNotificationJobTest.php</code>,
<code>tests/Feature/AdminNotificationControllerTest.php</code>,
<code>tests/Feature/NotificationControllerTest.php</code>,
<code>tests/Feature/Internal/NotificationPushControllerTest.php</code>, valamint a
<code>MatchesServiceTest.php</code>-ban a <code>new_match</code> hook. A booker-node oldali
tesztek: <code>test/notificationRelay.test.js</code>,
<code>test/notificationPushFallback.test.js</code>.</p>
<h2>3. Éles (production) teendők</h2>
<p>Ugyanazok, mint a chat modulnál (<a href="{{ route('admin.docs.chat') }}">{{ __('admin-docs.pages.chat.title', [], 'hu') }}</a> 4.): <code>NOTIFICATIONS_TTL_DAYS</code>/
<code>NOTIFICATIONS_BROADCAST_CHUNK_SIZE</code> env-ek átgondolása nagy usertáblánál.
A <code>sendToAllUsers()</code> már self-dispatching, lapozott job-láncra épül
(<code>BroadcastNotificationJob</code>, id szerinti kurzorral) - egy job-hiba legfeljebb
egy lap (alapból 200 user) értesítését duplázhatja, nem az egész userbázisét.</p>

