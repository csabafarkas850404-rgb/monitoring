@include('admin.docs.partials.aws-ref', ['services' => ['databases', 'redis', 'secrets']])
<p>Ez a dokumentum azt írja le, mit módosítottunk a kódban ahhoz, hogy a MySQL
kapcsolat olvasás/írás szerint két külön endpointra bontható legyen (előkészítve
az Amazon Aurora Serverless v2-re való átállást), hogyan tesztelhető ez
lokálban valódi MySQL replikációval, és mire érdemes figyelni élesítéskor.</p>
<h2>1. Mi változott a kódban</h2>
<ul>
<li><code class="doc-ref" title="config/database.php">config/database.php</code> - a <code>mysql</code> connection mostantól
<code>'read' =&gt; ['host' =&gt; [...]]</code> és <code>'write' =&gt; ['host' =&gt; [...]]</code> tömböket
használ a korábbi egyetlen <code>'host'</code> kulcs helyett, plusz <code>'sticky' =&gt; true</code>.
Ha a <code>DB_READ_HOST</code> env nincs beállítva, az olvasás is a <code>DB_HOST</code>-ra esik
vissza - tehát ez a változtatás <strong>konfiguráció nélkül teljesen no-op</strong>,
ugyanúgy viselkedik, mint korábban.</li>
<li><code class="doc-ref" title=".env">.env</code> / <code class="doc-ref" title=".env.example">.env.example</code> - új <code>DB_READ_HOST</code> változó.</li>
<li><code class="doc-ref" title="docker-compose.yml">docker-compose.yml</code> - a <code>base-saas-mysql</code> (primary)
GTID-módban indul (<code>--server-id=1 --gtid-mode=ON --enforce-gtid-consistency=ON</code>),
és van egy új <code>base-saas-mysql-replica</code> + <code>base-saas-mysql-replica-init</code> szolgáltatás,
ami valódi MySQL replikációt állít be lokálban - lásd lent.</li>
</ul>
<p><strong>Ami NEM változott/nem kellett hozzá:</strong> semmi az <code>app/</code> alatt. Az Eloquent
minden meglévő lekérdezése (<code>User::where(...)</code> stb.)
automatikusan a megfelelő (olvasó vagy - <code>sticky</code> miatt írás után az író)
kapcsolatot használja, nem kellett egyetlen Controller/Service/Model kódját
sem módosítani ehhez.</p>
<h2>2. Hogyan teszteld lokálban</h2>
<pre class="doc-code"><code class="language-bash">docker compose up -d base-saas-mysql base-saas-mysql-replica
# várd meg, amíg mindkettő healthy (docker ps), utána:
docker compose up -d base-saas-mysql-replica-init
docker logs -f base-saas-mysql-replica-init-container
</code></pre>
<p>A <code>base-saas-mysql-replica-init</code> egy egyszeri (nem újrainduló) job
(<code class="doc-ref" title="docker/mysql/setup-replica.sh">docker/mysql/setup-replica.sh</code>): dump-ot vesz
a primary-ról (GTID pozícióval együtt, a <strong>meglévő</strong> adatod törlése NÉLKÜL),
betölti a replicába, majd beállítja és elindítja a tényleges replikációt.
Idempotens - <code>docker compose up</code> bármikor újrafuttatható, ha a replikáció már
fut, nem csinál semmit.</p>
<p>Ellenőrzés, hogy tényleg működik:</p>
<pre class="doc-code"><code class="language-bash"># írás a primary-n
docker exec base-saas-mysql-container mysql -uroot -proot base-saas -e \
  "INSERT INTO users (name, email, password, created_at, updated_at) VALUES ('teszt', 'teszt&#64;example.com', 'x', NOW(), NOW());"

# pár másodperc múlva megjelenik a replicán is
docker exec base-saas-mysql-replica-container mysql -uroot -proot -e \
  "SELECT * FROM base_saas.users ORDER BY id DESC LIMIT 1;"

# a replica NEM fogad írást közvetlenül (super_read_only)
docker exec base-saas-mysql-replica-container mysql -uroot -proot base-saas -e \
  "INSERT INTO users (name, email, password, created_at, updated_at) VALUES ('x','x&#64;x.hu','x',NOW(),NOW());"
# -&gt; ERROR 1290: --super-read-only

# Laravel oldalról: friss olvasás a replicáról, írás utáni olvasás (sticky) a primary-ról
docker exec base-saas-php-container php artisan tinker --execute="
  echo DB::selectOne('select &#64;&#64;server_id as id')-&gt;id . PHP_EOL; // 2 (replica)
  DB::insert(\"insert into users (name, email, password, created_at, updated_at) values ('x', 'x&#64;x.hu', 'x', now(), now())\");
  echo DB::selectOne('select &#64;&#64;server_id as id')-&gt;id . PHP_EOL; // 1 (primary, sticky miatt)
"
</code></pre>
<p>A funkció bevezetésekor a teljes automata teszt-suite (akkor még ~206
teszt, azóta jóval több - a pontos darabszámot a <code>php artisan test</code> mutatja)
lezöldült a valódi replikációval szemben is, nem csak a fenti manuális
ellenőrzés.</p>
<p><strong>Fontos:</strong> a lokális replikáció csak arra való, hogy a Laravel-oldali
routing logikát (melyik connection melyik hostra megy, <code>sticky</code> helyesen
működik-e) tesztelni lehessen - NEM szimulálja Aurora tényleges viselkedését
(pl. a replikációs késés Aurora-n jellemzően &lt; 100ms, itt lokálban ez
változó lehet a gép terhelésétől függően).</p>
<h2>3. Élesítéskor (Aurora Serverless v2) - erre figyelj</h2>
<ul>
<li><input disabled type="checkbox"> <strong><code>DB_HOST</code></strong> az Aurora cluster <strong>writer endpoint</strong>-jára, <strong><code>DB_READ_HOST</code></strong>
a <strong>reader endpoint</strong>-re álljon. Ha nincs Aurora Replica a cluster-ben
(csak 1 writer node van), a reader endpoint ugyanoda mutat, mint a
writer - ez esetben a split ártalmatlan, de értelmetlen is (nincs mit
elosztani), amíg nem raksz mellé legalább 1 replica node-ot.</li>
<li><input disabled type="checkbox"> <strong><code>MYSQL_ATTR_SSL_CA</code></strong> - a kód már kezeli (<code class="doc-ref" title="config/database.php">config/database.php</code>
sorai), csak az env-et kell beállítani az RDS/Aurora CA bundle elérési
útjára, és a bundle-t bele kell tenni a container image-be (pl. Amazon
RDS globális CA: <code>global-bundle.pem</code>).</li>
<li><input disabled type="checkbox"> <strong>Secrets Manager</strong>, ne raw <code>.env</code> a jelszóhoz éles környezetben.</li>
<li><input disabled type="checkbox"> <strong>RDS Proxy</strong> - erősen ajánlott Aurora Serverless v2 mellé. Sok, rövid
életű Fargate-kapcsolatot pool-oz kevesebb backend-kapcsolatba, ÉS
failover alatt életben tartja az app felőli kapcsolatot (a proxy maga
észleli a failover-t, nem az app-nak kell újracsatlakoznia). Ha
bekötöd, a <code>DB_HOST</code>/<code>DB_READ_HOST</code> a proxy endpointokra mutasson, nem
közvetlenül a cluster endpointokra.</li>
<li><input disabled type="checkbox"> <strong>ACU (Aurora Capacity Unit) tartomány</strong> - állíts be minimum ACU-t
(min. 0.5, de gyakorlati okokból inkább 1-2 a folyamatosan aktív
chat/valós idejű forgalom miatt - egy 0-ról induló scale-up néhány
másodperces késést okozhat, ami real-time chatnél érezhető). Ha
bekapcsolod az újabb "scale to zero" funkciót, ezzel a cold-start
késéssel számolni kell.</li>
<li><input disabled type="checkbox"> <strong>Failover-tűrés a queue worker-eknél.</strong> A PHP-FPM modellben minden
request új DB-kapcsolatot nyit, tehát egy Aurora failover (~30-60mp)
alatt indított request legfeljebb egyszer hibázik, utána magától
helyreáll. A <strong>hosszan futó <code>queue:work</code> worker-ek</strong> viszont egy
kapcsolatot sokáig nyitva tartanak - ezeket érdemes <code>--max-time</code> (pl.
3600) vagy <code>--max-jobs</code> korláttal rendszeresen újraindítani (supervisor/
ECS task restart policy), hogy ne ragadjanak be egy halott kapcsolatra.</li>
<li><input disabled type="checkbox"> <strong>Migráció (<code>php artisan migrate</code>)</strong> mindig a write connection-t
használja (Laravel Schema builder ezt automatikusan biztosítja) - ezt
nem kell külön kezelni, de deploy pipeline-ban győződj meg róla, hogy a
migrációs lépés ténylegesen a writer endpointot éri el (ne fusson
véletlenül olyan hálózati környezetben, ahonnan csak a reader
elérhető).</li>
<li><input disabled type="checkbox"> <strong>Monitoring</strong>: CloudWatch-on érdemes figyelni az <code>ACUUtilization</code>,
<code>DatabaseConnections</code>, <code>ReplicaLag</code> (ha van reader), és
<code>ServerlessDatabaseCapacity</code> metrikákat - ezek jelzik előre, ha közelít
a kapacitás-plafon, vagy ha a replica lemarad.</li>
</ul>
<h2>4. Amúgy is érdemes figyelni rá (skálázás/megbízhatóság, nem Aurora-specifikus)</h2>
<ul>
<li><strong>Cross-process read-after-write.</strong> A <code>sticky =&gt; true</code> csak EGY PHP
request/kapcsolat élettartamán belül garantálja, hogy írás után saját
magad a friss adatot lásd vissza. Egy queue job-ban (pl. <code>CreateInvoiceJob</code>,
ami egy MÁSIK processzben, a webes requesttől függetlenül fut) ez nem
véd - ha egy job elindítás után szinte azonnal olvasna vissza egy épp az
imént írt sort, elméletileg replikációs késés miatt még nem biztos, hogy
látja. A jelenlegi kódban nem találtam ilyen mintát (a jobok jellemzően a
saját paraméterükben kapott ID-t olvassák vissza, nem egy másik folyamat
írását), de új kód írásakor érdemes erre figyelni; ha valahol kritikus,
explicit <code>DB::connection('mysql')-&gt;getPdo()</code> (write PDO) kényszeríthető ki
helyette az adott lekérdezésre.</li>
<li><strong>A queue worker-flotta külön skálázási egység.</strong> Nincs Horizon a
projektben - ha a <code>queue:work</code> worker-eket egy fix méretű ECS/Fargate
service futtatja, az NEM skálázódik automatikusan a webes taskok
számával. Élesben (SQS-sel, lásd <code>.env.example</code>) érdemes egy queue-depth
alapú (<code>ApproximateNumberOfMessagesVisible</code>) autoscaling policy-t rátenni.</li>
<li><strong>A real-time réteg (booker-node)</strong> külön szolgáltatás, nincs ebben a
repóban - ha több instance-ban fut, a WebSocket-kapcsolatok
instance-hoz-kötöttsége (sticky routing / instance-ok közti koordináció)
külön átgondolást igényel, ezt innen nem lehet ellenőrizni.</li>
<li><strong>DynamoDB/S3 oldal</strong> (chat, matches, audit log archívum) már eleve jól
skálázódik (partícionált kulcsstruktúra, <code>PAY_PER_REQUEST</code>, batch-elt audit
log írás) - ez a migráció ezen nem változtat, és nem is kell hozzá
hozzányúlni.</li>
</ul>

