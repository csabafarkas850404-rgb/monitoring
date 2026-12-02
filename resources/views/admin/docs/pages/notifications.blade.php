@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb']])
<p>Perzisztens előzménnyel rendelkező felhasználói értesítések: adminok
küldhetnek üzenetet egy adott usernek vagy mindenkinek. Az értesítés a DynamoDB-ben
mentődik (előzmény), és ha az FCM be van állítva, push-ként is kimegy (a natív app tokenjeire
és a webes push-tokenekre). Real-time (websocket) réteg nincs: a weboldal és az app
a <code>GET /notifications</code>, illetve <code>GET /unread-counts</code> végpontokból frissül.</p>
<h2>1. Hogyan működik</h2>
<h3>1.1 Fájltérkép</h3>
<ul>
<li><code class="doc-ref" title="app/Models/DynamoUserNotification.php">app/Models/DynamoUserNotification.php</code> -
DynamoDB modell, a perzisztens előzmény.</li>
<li><code class="doc-ref" title="app/Services/UserNotificationService.php">app/Services/UserNotificationService.php</code> -
ment + push-job (<code>sendToUser</code>), broadcast egy user-chunkolt jobra
delegálva (<code>sendToAllUsers</code>), lekérdezés/olvasottság (<code>getForUser</code>,
<code>getUnreadCount</code>, <code>markAsRead</code>, <code>markAllAsRead</code>).</li>
<li><code class="doc-ref" title="app/Jobs/BroadcastNotificationJob.php">app/Jobs/BroadcastNotificationJob.php</code> -
<code>sendToAllUsers()</code> mögött, id szerint lapozva (lapként egy újabb job)
iterál az összes useren; egy lapot a <code>sendToUsers()</code> ír ki
(BatchWriteItem, kapcsolatonként egy DEL az olvasatlan-számlálókra).</li>
<li><code class="doc-ref" title="app/Http/Controllers/Admin/AdminNotificationController.php">app/Http/Controllers/Admin/AdminNotificationController.php</code> -
admin UI (<code>/admin/notifications</code>): user-keresés + küldés egy usernek,
vagy mindenkinek.</li>
<li><code class="doc-ref" title="app/Http/Controllers/NotificationController.php">app/Http/Controllers/NotificationController.php</code> -
user-oldali "Értesítéseim" (<code>/notifications</code>), olvasatlan-számláló,
olvasottá jelölés.</li>
<li><code class="doc-ref" title="app/Jobs/SendNotificationPushJob.php">app/Jobs/SendNotificationPushJob.php</code> -
az <code>external</code> queue-n küldi az FCM push-t a címzett regisztrált eszközeire
(<code>PushNotificationService::sendGenericNotification()</code>), lásd <a href="{{ route('admin.docs.api') }}">{{ __('admin-docs.pages.api.title', [], 'hu') }}</a> 5/a.</li>
</ul>
<h3>1.2 DynamoDB kulcsstruktúra</h3>
<p>Ugyanaz a minta, mint a <code>payments</code> és az <code>audit_logs</code> tábláknál (lásd
<a href="{{ route('admin.docs.databases') }}">{{ __('admin-docs.pages.databases.title', [], 'hu') }}</a> 4.1): hash key <code>user_id</code>, range key <code>sort_key</code> = zero-padded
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
<td>olvasatlan darabszám a harang jelvényéhez (JSON: <code>notifications</code>; az értesítés-szám <code>notifications.unread_count_cache_seconds</code>-ig, alapból 600 mp-ig cache-elt, küldéskor/olvasottá jelöléskor törlődik)</td>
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
</tbody>
</table></div>
<h3>1.4 Push-kézbesítés</h3>
<p>Minden mentett értesítés után (<code>UserNotificationService::dispatchPush()</code>), ha a
<code>PushNotificationService::isConfigured()</code> igaz (van FCM service account), a Laravel egy
<code>SendNotificationPushJob</code>-ot állít sorba (<code>external</code> queue). A job
<code>PushNotificationService::sendGenericNotification()</code>-nel küld FCM-et minden regisztrált tokenre,
platformonként a megfelelő csomagolással. Az <code>admin_message</code> típusú értesítésnek
saját <code>url</code>-je is lehet (a weben erre navigál a push). Ha nincs FCM beállítva, vagy a usernek nincs
tokenje, csak az előzmény marad meg (az "Értesítéseim" oldal mutatja).</p>
<h3>1.5 Perzisztencia és push</h3>
<p>A perzisztens előzményt <code>UserNotificationService::persist()</code> MINDIG elmenti
a DynamoDB-be, mielőtt a push-job sorba kerülne. Ha a push elveszne (pl.
nincs regisztrált device token), a bejelentkezés utáni "Értesítéseim"
oldal ekkor is mutatja az értesítést - csak a push marad el.</p>
<h2>2. Tesztelés helyi környezetben</h2>
<pre class="doc-code"><code class="language-bash">php artisan dynamodb:create-notifications-table
php artisan tinker
&gt;&gt;&gt; $user = App\Models\User::first();
&gt;&gt;&gt; app(App\Services\UserNotificationService::class)-&gt;sendToUser(
...     $user, 'admin_message', 'Teszt cím', 'Teszt szöveg', '/notifications'
... );
</code></pre>
<p>A teljes Laravel-oldali automatizált tesztlefedettség:
<code>tests/Feature/UserNotificationServiceTest.php</code>,
<code>tests/Feature/BroadcastNotificationJobTest.php</code>,
<code>tests/Feature/AdminNotificationControllerTest.php</code>,
<code>tests/Feature/NotificationControllerTest.php</code>.</p>
<h2>3. Éles (production) teendők</h2>
<p>A <code>NOTIFICATIONS_TTL_DAYS</code>/
<code>NOTIFICATIONS_BROADCAST_CHUNK_SIZE</code> env-ek átgondolása nagy usertáblánál.
A <code>sendToAllUsers()</code> már self-dispatching, lapozott job-láncra épül
(<code>BroadcastNotificationJob</code>, id szerinti kurzorral) - egy job-hiba legfeljebb
egy lap (alapból 200 user) értesítését duplázhatja, nem az egész userbázisét.</p>

