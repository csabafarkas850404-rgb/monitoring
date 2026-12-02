@include('admin.docs.partials.aws-ref', ['services' => ['sqs', 'redis']])
<p>A <code>ShouldQueue</code> jelölésű Mail/Notification/Job osztályok (pl.
<code>App\Mail\InvoiceReconciliationAlert</code>, <code>App\Jobs\RecordHybridAuditLogJob</code>)
nem azonnal futnak le, hanem egy queue-ba kerülnek (jellemzően Redis - lásd
lent) - ezeket a
<code class="doc-ref" title="docker-compose.yml">docker-compose.yml</code>-ben definiált
<code>base-saas-queue-worker</code> szolgáltatás dolgozza fel a háttérben
(<code>php artisan queue:work --queue=mail,default,audit-logs,cross-region-messages,external --sleep=3 --tries=3 --timeout=120</code>).
Ugyanazt a PHP image-et használja, mint a <code>base-saas-php</code>, csak ezt a parancsot
futtatja php-fpm helyett - lásd <code class="doc-ref" title="start-docker.sh">start-docker.sh</code> 4.
lépését.</p>
<p>Öt queue-ja van (a nevek egy helyen: <code class="doc-ref" title="app/Support/Queues.php">App\Support\Queues</code>):</p>
<ul>
<li><code>mail</code> - a levelek, amikre a user a képernyő előtt vár: belépési link, MFA- és
azonosító kód, email-aktiválás, jelszó-visszaállítás, email-csere
(<code>App\Notifications\Concerns\SendsOnMailQueue</code>: titkosított payload, 6 próbálkozás
rövid várakozásokkal, hogy egy SES-fojtás után is percen belül kimenjen). Korábban a
belépési link és a kódok a webkérésben, szinkron mentek ki: egy SES-fojtás a belépést
akasztotta meg.</li>
<li><code>default</code> - minden általános job/mail/notification (az <code>onQueue()</code> nélküli
jobok ide kerülnek). Itt fut a <code>GenerateAccountExportJob</code> is (GDPR adatexport, lásd a Fióktörlés oldal 1.2 szakaszát):
a user azonosítóját viszi, a JSON-t helyi ideiglenes fájlba írja (az üzeneteket oldalanként olvasva a DynamoDB-ből), majd
streamként tölti fel az <code>s3_exports</code> diszkre. Beállításai a <code>config/account-export.php</code>-ból jönnek:
<code>ACCOUNT_EXPORT_JOB_TRIES</code> (3), <code>ACCOUNT_EXPORT_JOB_TIMEOUT</code> (120 mp, nem lehet nagyobb a worker <code>--timeout</code>-jánál
és kisebb kell legyen az SQS visibility timeoutnál), backoff 60 és 300 mp. Az utolsó sikertelen próbálkozás után az export <code>failed</code>
állapotba kerül, és nem marad fájl; a kész exportról a <code>AccountExportReadyNotification</code> (mail-queue) értesít.</li>
<li><code>audit-logs</code> - a <code class="doc-ref" title="app/Traits/HasQueuedAudits.php">HasQueuedAudits</code>
trait és az auth-listenerek által indított <code>RecordHybridAuditLogJob</code>,
külön queue-ban, hogy egy esetleges audit-log torlódás ne lassítsa a többi
jobot.</li>
<li><code>cross-region-messages</code> - a multi-region üzenetküldés címzett-oldali írása
(<code>WriteCrossRegionMessageJob</code>).</li>
<li><code>external</code> - a lassú külső API-t hívó jobok (Billingo-számlázás, Claude,
push-küldés, a visszatérítés utáni Stripe-lemondás újrapróbálása - <code>CancelSubscriptionJob</code> -, az appon kívüli
visszatérítések helyesbítése - <code>DocumentExternalRefundsJob</code>): egy-egy job másodpercekig is futhat, és újrapróbálkozik.</li>
</ul>
<p>@include('admin.docs.partials.queue-groups') Lásd még: <a href="{{ route('admin.docs.deploy-production') }}#s3">{{ __('admin-docs.pages.deploy-production.title', [], 'hu') }}</a> 3. pont.</p>
<h2>Fut-e, feldolgozza-e a sort?</h2>
<p><strong>Élő log-folyam</strong> (a legegyszerűbb - minden feldolgozott jobot mutat
RUNNING/DONE párral, ahogy megérkeznek):</p>
<pre class="doc-code"><code class="language-bash">docker logs -f base-saas-queue-worker-container
</code></pre>
<p><strong>Gyors állapot-ellenőrzés</strong> (fut-e a konténer, hányszor indult újra):</p>
<pre class="doc-code"><code class="language-bash">docker ps --filter "name=base-saas-queue-worker"
</code></pre>
<p>Ha ez <code>Restarting</code> státuszt mutatna, vagy magas restart-számot, az azt
jelzi, hogy a worker folyamatosan elszáll.</p>
<p><strong>Bentről, ha bementél a konténerbe</strong> (<code>docker exec -it base-saas-queue-worker-container bash</code>):</p>
<pre class="doc-code"><code class="language-bash">ps aux | grep artisan
</code></pre>
<p>Ez mutatja, hogy ténylegesen fut-e a <code>php artisan queue:work</code> process.</p>
<p><strong>Mennyi vár feldolgozásra</strong> (ha ez folyamatosan nő, a worker nem tartja a
lépést, vagy le van állva):</p>
<pre class="doc-code"><code class="language-bash">docker exec base-saas-redis-container redis-cli LLEN bk:queues:mail
docker exec base-saas-redis-container redis-cli LLEN bk:queues:default
docker exec base-saas-redis-container redis-cli LLEN bk:queues:audit-logs
docker exec base-saas-redis-container redis-cli LLEN bk:queues:cross-region-messages
docker exec base-saas-redis-container redis-cli LLEN bk:queues:external
</code></pre>
<p>A leghasznosabb a <code>docker logs -f</code> - ha nyitva hagyod egy terminálban
munka közben, valós időben látod, ahogy a jobok érkeznek és lefutnak.</p>
<h2>Miért külön konténer, nem a base-saas-php-ba építve?</h2>
<ul>
<li><strong>Egy konténer = egy fő folyamat</strong> a Docker idiomatikus mintája. A
<code>base-saas-php</code> CMD-je a php-fpm masterfolyamat; ha emellé egy háttérben
futó <code>queue:work</code>-öt is beraknánk (pl. <code>&amp;</code>-fal egy entrypoint script
végén), az a folyamat semmilyen felügyelet alatt nem lenne - ha elszáll,
a konténer maga életben marad, a <code>docker ps</code>/healthcheck semmit nem venne
észre.</li>
<li><strong>Eltérő élettartam-igény</strong>: a php-fpm gyors, stateless kérés-válasz
folyamat, egy restart ártalmatlan. A queue worker hosszan futó - ha épp
egy job közepén állítanád le (pl. kód-deploy miatt restartolva a
<code>base-saas-php</code>-t), az a job félbeszakadna. Külön konténerben a kettő
függetlenül újraindítható.</li>
<li><strong>Log-elkülönítés</strong>: a <code>docker logs base-saas-queue-worker-container</code> tisztán
a job-feldolgozást mutatja, nem keveredik a nginx/php-fpm
access/error logokkal.</li>
</ul>
<p>Extra build-költsége nincs, mert ugyanazt a Dockerfile-t/image-et
használja, amit a <code>base-saas-php</code> már úgyis buildel - csak a <code>command:</code> más.</p>
<h2>Melyik queue connection-t használja?</h2>
<p>A <code>QUEUE_CONNECTION</code> <strong>keretrendszer-alapértelmezése <code>database</code></strong>
(<code class="doc-ref" title="config/queue.php">config/queue.php</code>, <code>.env.example</code>) - a fenti
<code>redis-cli LLEN bk:queues:*</code> alapú ellenőrzés csak akkor ad
értelmes eredményt, ha a konkrét környezet <code>.env</code>-je ezt felülírja
<code>QUEUE_CONNECTION=redis</code>-re (ez a projekt lokál/dev <code>.env</code>-jében jelenleg
így van beállítva). Ha <code>database</code>-en maradsz, a várakozó jobok a <code>jobs</code>
MySQL táblában vannak, nem Redisben - ellenőrzésükhöz
<code>SELECT COUNT(*) FROM jobs WHERE queue = 'default';</code> (ill. a többi queue
nevével).
Élesben <code>QUEUE_CONNECTION=sqs</code> az alapértelmezett (booker-infra
<code>queue_connection</code>, a production workflow <code>QUEUE_CONNECTION</code> változója, üresen
<code>sqs</code>) - ez az egész queue-t érinti, a <code>queue:work</code> parancsokat viszont
nem, csak azt, melyik backendről olvasnak. Mind az öt sor külön SQS-sor
<code>&lt;sor&gt;&lt;SQS_SUFFIX&gt;</code> néven (pl. <code>mail-booker-production</code>): a Laravel az
<code>SQS_PREFIX</code> URL-hez fűzi a sornevet és az <code>SQS_SUFFIX</code>-et
(<code class="doc-ref" title="config/queue.php">config/queue.php</code> <code>sqs</code>), az <code>SQS_QUEUE</code> (<code>default</code>)
a sor nélküli jobok sora. A várakozó üzenetek száma az SQS konzolon vagy
<code>aws sqs get-queue-attributes --attribute-names ApproximateNumberOfMessages</code>-szel
látható; a queue-worker service ennek taskonkénti értékére skálázódik. Az SQS
legfeljebb 15 perces késleltetett küldést enged (<code>-&gt;delay()</code>), a jobok
<code>backoff()</code>-ja (<code>release()</code>, láthatósági idő) legfeljebb 12 órát.</p>

