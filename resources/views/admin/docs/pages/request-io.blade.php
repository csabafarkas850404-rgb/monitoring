@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb', 's3', 'redis']])
<p>Melyik nem admin útvonal milyen MySQL-, PostgreSQL-, Redis- és DynamoDB-műveletet futtat, a middleware-ekkel és a sorba állított jobokkal együtt, <strong>ágakra bontva</strong> (az útvonal minden mért, eltérő műveletsorú változata külön), <strong>cache-miss</strong> és <strong>cache-találat</strong> esetén külön számolva. Az oldal célja a szűk keresztmetszetek megtalálása: a „Terhelési rangsor” és a „Mért mintázatok” szakasz a csökkentési/optimalizálási vizsgálat kiindulópontja. Állapot: 2026-10-26, a <code>7f40d1a</code> utáni kód a „B” optimalizálással együtt (az előtte/utána összevetés lent); 149 nem admin útvonal, ebből 148 mért.</p>
<h2>Változások a mérés óta</h2>
<p>A lenti számok a B-optimalizálás utáni kódot mérik. Ha egy útvonal I/O-ja változik, ide kerül egy sor (mi változott, mennyivel), amíg nincs újramérve.</p>
<ul>
<li><strong>Heartbeat, karbantartási ablak, jelvények (2026-12-12)</strong> (számolt, nem újramért): új <code>GET|HEAD|POST /ping/{token}</code>: <strong>1 MySQL <code>SELECT monitors</code> + 1 <code>UPDATE monitors</code></strong> (a <code>last_ping_at</code>), ha a monitor nem "up", plusz 1 Redis sorba állítás (<code>RunMonitorCheckJob</code>); session, süti, Redis-session és CSRF nincs (a <code>web</code> csoport nélkül fut). Új <code>GET /status/{slug}/badge.svg</code> és <code>/uptime.svg</code>: 1 MySQL <code>SELECT status_pages</code> + a státuszoldal cache-e (1 Redis <code>GET</code>, lejáratkor ugyanaz a MySQL-lekérdezés-készlet, mint a <code>GET /status/{slug}</code>-nál); session nélkül. Új <code>GET /maintenance</code> (2 MySQL <code>SELECT</code>), <code>POST /maintenance</code> (1 <code>SELECT monitors</code> az érvényesítéshez, 1 <code>COUNT</code>, 1 <code>INSERT</code>, 1 Redis <code>DEL</code>), <code>DELETE /maintenance/{window}</code> (1 <code>SELECT</code>, 1 <code>DELETE</code>, 1 Redis <code>DEL</code>). A <code>RunMonitorCheckJob</code> és minden oldal, ami a monitor állapotát kirajzolja (<code>GET /monitors</code>, <code>GET /monitors/{monitor}</code>, a státuszoldal építése), <strong>+1 Redis <code>GET</code></strong>-et kap kérésenként/jobonként a felhasználó karbantartási ablakairól (cache-miss esetén +1 MySQL <code>SELECT maintenance_windows</code>, 5 percre cache-elve); a státuszoldalon ez az építéskor, tulajdonosonként fut.</li>
<li><strong>Egyedi ellenőrzések (2026-12-12)</strong> (számolt, nem újramért): a <code>GET /monitors/{monitor}</code> HTTP-típusú monitornál <strong>+1 MySQL <code>SELECT monitor_checks</code></strong>. Új útvonalak (<code>POST /monitors/{monitor}/checks</code>, <code>GET|PATCH|DELETE /monitors/{monitor}/checks/{check}</code>, <code>POST .../token</code>, <code>POST .../run</code>): 1 monitor-lekérdezés + 1 ellenőrzés-lekérdezés + írás (a <code>run</code> 1 kimenő HTTP-kérést és 1 <code>UPDATE monitor_checks</code>-et is). A <code>RunMonitorCheckJob</code> elérhető oldalnál ellenőrzésenként <strong>+1 kimenő HTTP-kérés és +1 <code>UPDATE monitor_checks</code></strong> (a csomag korlátjáig, 1-25 monitoronként), plusz 1 <code>SELECT monitor_checks</code>.</li>
<li><strong>Profil mentés, regisztráció és időzóna (2026-12-11)</strong> (számolt, nem újramért): a születési dátum kivezetése miatt a <code>POST /register/social/complete</code> és a <code>POST /register/phone/complete</code> már <strong>nem ír profilsort</strong> (−1 MySQL <code>INSERT profiles</code> és −1 audit-job; a sor az első profilmentéskor jön létre). A <code>PATCH /profile</code> a profilmezőket (weboldal, cégméret, beosztás, felhasználási cél, időzóna) is menti ugyanabban az 1 <code>INSERT/UPDATE profiles</code>-ban. A <code>GET /billing</code> számlázási fiók nélkül eleinte 1 profil-cache-olvasást végzett (<code>Profile::cachedByUserId()</code>); a fióktípus kivezetése (2026-12-12) óta a profilból semmit nem tölt elő, így már nem olvas profilt. A megjelenített időpontok időzónájához (<code>User::displayTimezone()</code>) a <code>GET /monitors/{monitor}</code>, a nyilvános státuszoldal (a tulajdonos profilja) és a leállás/SSL/domain riasztások (a monitor tulajdonosa) 1-1 profil-cache-olvasást (Redis) tesznek hozzá; cache-találatnál nincs SQL. Az üzenet-szövegű oldalak (<code>/notifications</code>, <code>/monitors</code>, <code>/alert-channels</code>, <code>/status-pages</code>) I/O-ja nem változott.</li>
<li><strong>Az API profilkapu és az onboarding megszűnése (2026-12-10)</strong> (számolt, nem újramért): az <code>AccessGate::ProfileIncomplete</code> kiértékelése (<code>Profile::cachedByUserId()</code>, 1 cache-olvasás) kikerült az <code>api.gates</code> middleware-ből, a <code>GET /api/v1/onboarding</code> és a <code>POST /api/v1/onboarding/details</code> megszűnt, a <code>/api/v1/profile</code> válasza már nem tartalmazza az <code>onboarding_step</code> és a <code>profile_complete</code> mezőt. A kapuval védett API-útvonalak kérésenként eggyel kevesebb cache-olvasást végeznek.</li>
<li><strong>A webes profilkapu és az onboarding megszűnése (2026-12-10)</strong> (számolt, nem újramért): az <code>EnsureProfileIsComplete</code> middleware, a <code>GET /onboarding/details</code> és a <code>POST /onboarding/details</code> megszűnt (a lenti sorok már nem léteznek; a <code>/onboarding/avatar</code> és a <code>POST /profile/avatar/illustrated</code> az illusztrált avatarral együtt korábban került ki), a <code>PATCH /profile</code> már nem kér születési dátumot. A profil-gyorsítótár (<code>profile:{id}</code>) olvasása változatlanul egy MGET-ben történik, de most minden teljes oldalas, jogi kapuval védett útvonalon (a navbar-avatar miatt), nem csak a profilkapun.</li>
<li><strong>Forrás-mérés a publikus belépő oldalakon (<code>GET /</code>, <code>GET /tools/{tool}</code>, <code>GET /r/{code}</code>, <code>GET /partners</code>; regisztráció, 2026-12-09)</strong> (számolt, nem újramért): a <code>capture-attribution</code> middleware vendég GET-kérésen a sessionbe ír (a session-tároló meglévő írása, új hálózati kör nincs; ha már van első érintés, nem ír). A regisztráció <strong>+1 <code>INSERT signup_attributions</code></strong>-et ad (szinkron listener). A <code>GET /partners</code> új, throttle-os (<code>throttle.light:60,1</code>, +1 Redis-kör) publikus oldal, adatbázis-olvasás nélkül; <code>GET /admin/marketing</code> új admin oldal: <strong>1 MySQL <code>SELECT</code></strong> (csoportosított összesítő, korrelált alkérdéssel a <code>subscriptions</code> táblára).</li>
<li><strong>Monitoring váz: a QR/match/felfedezés/chat/hely/presence modulok eltávolítása (2026-12-02)</strong> (számolt, nem újramért): a lenti mérések még tartalmazzák a megszűnt útvonalakat és műveleteket - ezeket kihagyva kell olvasni. Megszűnt útvonalak: <code>/discover*</code>, <code>/matches*</code>, <code>/qr/*</code>, <code>/chat/*</code>, <code>/location/*</code>, <code>/presence/heartbeat</code>, <code>/chat/realtime-token</code>, az eseménymeghívó-csomagok checkoutja (<code>/payment/event-invite-subscription</code>), az API megfelelőik (<code>/api/v1/discover*</code>, <code>matches*</code>, <code>chat/*</code>, <code>location*</code>, <code>qr/*</code>, <code>presence/*</code>, <code>realtime/token</code>, <code>profile/avatars</code>, <code>profile/avatar/illustrated</code>, <code>account/location-sharing</code>) és a belső <code>/api/internal/*/push-fallback</code> végpontok. A megmaradó útvonalak I/O-ja ettől csökken: nincs PostgreSQL-kapcsolat (a <code>locations</code> connection megszűnt, ezért a PostgreSQL-oszlopok minden sora 0), a <code>UserNotificationService</code> nem publikál Redis pub/sub-ra (az értesítés-küldésnél a <code>PUBLISH</code>-ok és a presence-olvasások elmaradnak; helyettük az FCM-push job indul), az <code>UnreadCountsService</code> csak az értesítés-számlálót olvassa (a <code>chat</code> számláló MGET-je elmarad), a profil/onboarding útvonalakon nincs avatar-lépés, a <code>cross-region-messages</code> queue megszűnt. Az újramérés nyitott.</li>
<li><strong>Belépéskor a frissen létrehozott user újratöltése (2026-11-29)</strong> (számolt, nem újramért): a <code>CacheUserOnLogin</code> a regisztráció, a közösségi és a telefonos első belépés után (csak ha a modellen hiányzik egy adatbázis-oszlop, azaz a user most jött létre) <strong>+1 MySQL <code>SELECT users</code></strong>-et futtat, hogy az <code>auth_user:{id}</code> cache-bejegyzés teljes legyen; a többi belépésnél nincs változás. A nem production környezetben a szigorú Eloquent (<code>Model::shouldBeStrict()</code>) tiltja a lazy loadingot, a hiányzó attribútum olvasását és a csendben eldobott mass assignmentet; az éles I/O-t ez nem érinti.</li>
<li><strong>Adatbázis-indexek, 1:1 táblák kulcsa, jogi elfogadások GSI-je (2026-11-29)</strong> (számolt, nem újramért): a <code>POST /compliance/region</code> és a <code>POST /api/v1/legal/region</code> (<code>default</code> mód) <code>getAcceptanceForUser()</code> hívása DynamoDB-s driverrel a <code>type_region_index</code> GSI <code>Query</code>-je (1 elem) helyett a <code>legal_acceptances</code> <strong>táblakulcs <code>Query</code>-je</strong> (<code>user_id</code>, szűrve; a user összes elfogadás-sorát olvassa, jellemzően 1 lap, néhány RCU), a <code>logAcceptance()</code> <code>PutItem</code>-je pedig <strong>fél írás-költség</strong> (nincs GSI-írás). Az adatexport és a fióktörlés hibaoldali feliratkozás-lekérdezése <code>LOWER(email) = ?</code> helyett <code>email = ?</code> (ugyanannyi lekérdezés, indexelt). A <code>GET /account/blocked-users</code> és <code>GET /api/v1/users/blocked</code> rendezése <code>created_at</code>, <code>blocked_id</code> (ugyanannyi lekérdezés).</li>
<li><strong>Aszinkron GDPR adatexport (2026-11-29)</strong> (számolt, nem újramért): a <code>GET /account/export</code> megszűnt, helyette <code>POST /account/export</code> (<code>account.export</code>, <code>throttle.light:3,60,account-export</code>) és <code>GET /account/export/download</code> (<code>account.export.download</code>, <code>throttle.light:30,60,account-export-download</code>); az API-n <code>POST</code>, <code>GET /api/v1/account/export</code> (állapot) és <code>GET /api/v1/account/export/download</code>. A kérés <strong>+1 MySQL tranzakció</strong> (<code>SELECT account_exports ... FOR UPDATE</code>, <code>INSERT</code> vagy <code>UPDATE</code>), <strong>+1 audit-job</strong> (<code>account_export_requested</code>) és <strong>+1 default-queue job</strong> (<code>GenerateAccountExportJob</code>); a régi szinkron exportban futó összes lekérdezés (MySQL, DynamoDB <code>matches</code>/<code>messages</code>/<code>payments</code>/<code>likes</code>/<code>audit_logs</code>) innen a queue-workerbe került, a webkérés a 60 mp-es korlát alól kikerült. A job a <code>messages</code> táblát matchenként lapozva (<code>Query</code>, <code>Limit</code> = <code>ACCOUNT_EXPORT_MESSAGE_PAGE_SIZE</code>, alapból 500) olvassa, <strong>+1 S3 <code>PutObject</code></strong> (<code>writeStream</code>), újrakérésnél +1 <code>DeleteObject</code>, és +1 mail-queue job (<code>AccountExportReadyNotification</code>). A letöltés <strong>+1 MySQL <code>SELECT account_exports</code></strong>, +1 S3 <code>GetObject</code> (streamelve) és +1 audit-job (<code>account_exported</code>); az API állapot-lekérdezése +1 MySQL <code>SELECT account_exports</code>. A fiók oldal (<code>GET /account</code>) <strong>+1 MySQL <code>SELECT account_exports</code></strong>. A napi <code>account-exports:prune</code> és a fióktörlés (+1 <code>DELETE account_exports</code>, +1 S3 <code>DeleteObject</code> commit után) is új. Az alábbi <code>GET /account/export</code> szakasz az eredeti mérés szinkron útvonalát mutatja.</li>
<li><strong>Vendég hibabejelentés, Turnstile; SMS-küldés élesben, <code>log</code> driverrel; könyvelői összesítők (2026-11-29)</strong> (számolt, nem újramért): a vendég <code>POST /support/report</code> (belépés nélkül) beállított <code>TURNSTILE_SECRET_KEY</code> mellett <strong>+1 kimenő HTTPS-hívást</strong> kap (Cloudflare siteverify, mint a belépésnél és a regisztrációnál), a <code>bot-block</code> middleware I/O nélküli; a bejelentkezett user kérése nem változott. A <code>POST /login/phone</code>, <code>/login/phone/resend</code>, <code>/account/phone</code> és a mobil <code>/api/v1/auth/phone/*</code> küldő végpontjai élesben <code>SMS_DRIVER=log</code> mellett a küldés előtt visszatérnek (<strong>nincs Redis-számláló, kód-cache vagy SMS</strong>, óránként egyszer egy <code>Cache::add</code>). A <code>invoices:*-summary</code> parancsok lekérdezése nem változott (ugyanaz a <code>issued_at</code> tartomány, budapesti nap/hét/hónap határokkal).</li>
<li><strong>Throttle-ok egy Redis-körre, tömör throttle-kulcsok (2026-11-28)</strong> (számolt, nem újramért): a számmal megadott <code>throttle:N,M,előtag</code> korlátok <code>throttle.light:N,M,előtag</code>-ra álltak át: a mobil API <code>POST /api/v1/auth/register</code>, <code>email/resend</code>, <code>email/verify</code>, <code>password/forgot</code> és <code>password/reset</code> útvonalán, valamint a webes <code>POST /admin/aws-cost/refresh</code>, <code>/admin/aws-monitoring/refresh</code> és <code>/ask</code> útvonalán. Útvonalanként <strong>−4 Redis-kör</strong> (a standard throttle 5 köre helyett 1 <code>EVAL</code>, és nincs <code>X-RateLimit-*</code> fejléc). A névvel hivatkozott limiterek (<code>api-login</code>, <code>api-refresh</code>, <code>api-social</code>, <code>error-subscribe</code>) a standard throttle-on maradtak. A számláló-kulcs alakja is megváltozott: <code>throttle:{előtag}:u{user-id}</code> / <code>throttle:{előtag}:ip{ip}</code> (korábban <code>light-throttle:{előtag}{sha1}</code>, 40 karakteres hash), az e-mail-címenkénti <code>throttle.email</code> kulcsa <code>throttle:email:{előtag}:{sha1(e-mail)}</code>: kérésenként ugyanannyi művelet, kisebb kulcsok.</li>
<li><strong>Összefoglaló parancsok watermarkja (2026-11-28)</strong> (számolt, nem újramért): az <code>error-reporter:send-summary</code> futásonként <strong>+2 MySQL <code>SELECT scheduler_watermarks</code> + 2 <code>INSERT ... ON DUPLICATE KEY UPDATE</code></strong> (az új és az újranyílt hibák külön ablaka), az <code>error-reporter:send-sub-summary</code> <strong>+1 <code>SELECT</code> + 1 upsert</strong>; a két <code>COUNT</code> és a levelenkénti SQS <code>SendMessage</code> változatlan. A watermark csak a levél sorba állítása után lép, így egy kimaradt futás sorai a következő összefoglalóba kerülnek (a visszanézés felső korlátja <code>error-reporter.summary_max_lookback_minutes</code>).</li>
<li><strong>Audit S3-puffer figyelése (2026-11-28)</strong> (számolt, nem újramért): az <code>audit-logs:flush-s3</code> a kiírás UTÁN (hibával megszakadva is) <strong>+1 Redis <code>LLEN audit_logs:s3_buffer</code></strong>-t futtat (a <code>audit.s3_buffer_alert_length</code> küszöb felett óránként egyszer <strong>+1 <code>SET audit_s3_buffer_reported</code></strong> a cache-be, és egy hibajelentés); az <code>ops:daily-digest</code> naponta <strong>+1 Redis <code>LLEN</code></strong>-t kér az összefoglaló levélhez. Kérés-útvonalat nem érint.</li>
<li><strong>Audit: sikertelen API-s közösségi belépés, admin értesítésküldés, admin naplótörlések (2026-11-28, b7887a0)</strong> (számolt, nem újramért): a <code>POST /api/v1/auth/social/{provider}</code> elutasított provider-tokennél (<code>invalid_social_token</code>) <strong>+1 audit-job</strong> (<code>RecordHybridAuditLogJob</code>: +1 SQS <code>SendMessage</code> a kérésben, a workerben +1 DynamoDB <code>PutItem audit_logs</code> + 1 Redis <code>RPUSH audit_logs:s3_buffer</code>); a sikeres belépés I/O-ja nem változik. A <code>POST /admin/notifications</code> egyedi küldésnél <strong>+1 audit-job</strong> (<code>admin_notification_sent</code>), a mindenkinek szóló körüzenetnél <strong>+1 audit-job</strong> (<code>admin_broadcast_sent</code>, a körüzenet kulcsa az audit-azonosító). A kérés-, DB-, cache-, DynamoDB- és külső API-napló ürítése (<code>admin_log_cleared</code>) ürítésenként <strong>+1 audit-job</strong>.</li>
<li><strong>Redis/cache-kulcsok átnevezése (2026-11-28)</strong>: a kulcsok egységes <code>snake_case:szegmens</code> alakot kaptak (pl. <code>auth_user_{id}</code> &rarr; <code>auth_user:{id}</code>, <code>QR:{token}</code> &rarr; <code>qr:{token}</code>, <code>MATCHES_COUNT:</code> &rarr; <code>matches_count:</code>, <code>phone-challenge:</code> &rarr; <code>phone_challenge:</code>); a lenti táblák és szövegek az új neveket használják, a műveletszámok nem változtak. A teljes lista: Adatbázisok oldal, 5.3 pont.</li>
<li><strong>Mobil API: App Check, JSON-törzs, globális SMS-megszakító (2026-11-28)</strong> (számolt, nem újramért): az <code>api.app-check</code> middleware a vendég <code>/api/v1/auth/*</code> végpontokon (login, register, email/resend|verify, password/forgot|reset, social/*, phone/*, link/*) és a <code>POST /api/v1/account/phone</code>, <code>/account/phone/resend</code>, <code>/auth/confirm/code</code>, <code>/support/chat</code>, <code>/support/tickets</code> útvonalakon fut. <strong><code>off</code> (alap): 0 I/O.</strong> <code>report</code> / <code>enforce</code>: normál esetben <strong>nincs hálózati hívás</strong>: a token helyi JWT-ellenőrzés, a Google kulcsai (JWKS) 6 órára a <code>storage/framework/cache/firebase-app-check</code> fájl-cache-ben (kérésenként 1 fájlolvasás, kulcs-lejáratkor 1 HTTP <code>GET</code> a Google felé). <strong><code>consume</code></strong> (<code>register</code>, <code>phone/send</code>, <code>phone/resend</code>, <code>account/phone</code>, <code>account/phone/resend</code>): <strong>+1 HTTP-hívás a Firebase felé</strong> kérésenként (<code>verifyReplayProtection</code>, a <code>FIREBASE_HTTP_TIMEOUT</code> korláttal). Elutasított vagy jelentett kérésnél (<code>report</code> módban minden hibás kérésnél, <code>enforce</code> módban csak infrastruktúra-hibánál) <strong>+1 Redis <code>SET NX EX</code></strong> (az óránkénti jelentés-zár, <code>app_check_reported:*</code>), a jelentés maga a hibajelentő rögzítése. Turnstile-tartaléknál <strong>+1 HTTP-hívás a Cloudflare felé</strong> (siteverify), csak ha az App Check sikertelen és van <code>X-Turnstile-Token</code>. A <code>RequireJsonBody</code> (<code>api</code> csoport) I/O nélküli (a kérés fejlécét és törzsét nézi). A globális SMS-megszakító (<code>PhoneCodeService::sendCode()</code>, web és API): SMS-küldésenként <strong>+1 Redis-kör</strong> (egy <code>EVAL</code>, ami az óránkénti és a napi számlálót együtt növeli, az első növelés lejáratot is állít); elutasításnál a számlálók visszaállítása (+1 <code>DECRBY</code> kulcsonként, legfeljebb 2, hogy az elutasított kísérlet ne fogyassza a keretet), +1 audit-job és óránként ablakonként 1 <code>SET NX EX</code> a riasztáshoz. Az IP-nkénti throttle az App Check előtt fut (a middleware-prioritás miatt), az e-mail-címenkénti <code>throttle.email</code> utána. A <code>config/cors.php</code> üres <code>paths</code>-szal a CORS-middleware kérésenként nem csinál semmit.</li>
<li><strong>Hibabejelentő összesítő levelek a queue-n, rövid Redis-előtag (2026-11-28)</strong> (számolt, nem újramért): az <code>error-reporter:send-summary</code> és <code>error-reporter:send-sub-summary</code> ütemezett parancs az <code>ErrorAdminSummaryMail</code>-t a közvetlen küldés helyett a <code>mail</code> sorra teszi: levelenként <strong>+1 SQS <code>SendMessage</code></strong> az ütemező taskon (a tényleges kiküldés a queue-workerre kerül, ott +1 <code>ReceiveMessage</code>/<code>DeleteMessage</code>), webes útvonal I/O-ja nem változik. A <code>REDIS_PREFIX</code> <code>bk:</code>, a <code>CACHE_PREFIX</code> <code>c:</code> lett (korábban <code>laravel-database-laravel-cache-</code>): a Redis-műveletek <strong>száma</strong> nem változik, de minden kulcs 26 bájttal rövidebb (31 helyett 5 bájt előtag) (a kulcs- és a hálózati adatmennyiség kisebb).</li>
<li><strong>Mobil API: QR-meghívó kiállítása, közösségi fiók összekötése, régióváltási várakozás (2026-11-28)</strong> (számolt, nem újramért): új <code>POST /api/v1/qr/invitations</code>: a JWT-s alapköltség és az <code>api.gates</code> mellett a webes <code>GET /qr/invite</code> számlálóival azonos Redis-munka (a napi és a havi <code>INCRBY</code>, a csomag cache-olvasása, <strong>1 <code>SETEX</code></strong> a kódnak), QR-kép renderelés <strong>nincs</strong> (az app rajzolja); keret-túllépésnél a két számláló visszavonása és 1 audit-job az <code>audit-logs</code> sorba, mint a weben. Új <code>POST /api/v1/account/social/{provider}</code> (<code>api.confirmed</code> mögött): <strong>1 Redis <code>GET</code></strong> a megerősítésre, a token ellenőrzése a belépéssel azonos (Google/Apple: JWKS cache-olvasás, Facebook: 2 HTTP-hívás, Apple: +1 kód-beváltás), 2 MySQL <code>SELECT social_accounts</code> + 1 <code>INSERT</code> (idempotens újrahívásnál csak az 1. <code>SELECT</code>), majd a lista <code>SELECT</code>-je. A <code>region_switch_cooldown</code> 403-as válasza legfeljebb <strong>+1 Redis <code>GET</code></strong> (<code>UserRegion::cached()</code> második olvasása a <code>retry_at</code> számításához; a sikeres kéréseket nem érinti). A <code>GET /api/v1/app/config</code> I/O-ja nem változik (három új <code>route()</code> URL).</li>
<li><strong>Hibabejelentő: DB-kiesés és hibaoldal (2026-11-27)</strong> (számolt, nem újramért): a rögzítő (<code>ExceptionRecorder</code>) a sikertelen vagy adatbázis-kapcsolati hibából származó kivétel-példányt megjegyzi: az <code>InterceptInternalErrors</code> ugyanarra a példányra többé nem indít második <code>reported_errors</code>-kört, adatbázis-kapcsolati hibánál (<code>LostConnectionException</code>, SQLSTATE 08, MySQL 2002/2006/2013) pedig <strong>0 MySQL-művelet</strong> fut (korábban kérésenként 2 próbálkozás, egyenként akár <code>DB_CONNECT_TIMEOUT</code> várakozással), és a <code>DatabaseLogHandler</code> a <code>logged_events</code> írást is kihagyja. A 500-as hibaoldal feliratkozás-ellenőrzése <code>hasUserSubscribed()</code>: ugyanaz az 1 MySQL <code>SELECT error_subscriptions</code>, de a feltétel <code>reported_error_id = ? AND (user_id = ? OR email = ?)</code> (dátum nélkül; korábban csak <code>user_id</code> és a mai nap). A <code>POST /error-reporter/subscribe</code> sikeres válasza a <code>back()</code> helyett fix átirányítás (bejelentkezettnek <code>GET /error-reporter/my-subscriptions</code>, vendégnek <code>GET /</code>): az átirányítás utáni kérés a célútvonal I/O-ja, extra műveletet a feliratkozás nem ad. A 10 perces összefoglaló parancsok (<code>error-reporter:send-summary</code>, <code>:send-sub-summary</code>) <code>withoutOverlapping()</code> miatt <strong>+1 cache-zár</strong> ütemezésenként (<code>onOneServer()</code>: + 1 cache-zár), az ablak-lekérdezés ugyanúgy 1-2 <code>SELECT COUNT</code>. A <code>reported_errors</code>/<code>logged_events</code> írások CPU-költsége a maszkolás (reguláris kifejezések), I/O-ja nem változik.</li>
<li><strong>Stripe-oldali egyeztetés, <code>refund.failed</code>, sztornó-helyreállítás (2026-11-27)</strong> (számolt, nem újramért): a <code>GET /admin/reconciliation</code> <strong>+1 Redis <code>GET</code></strong> (a cache-elt Stripe-oldali eredmény, Stripe-hívás nélkül) és +1 MySQL <code>SELECT refunds</code> (<code>failed_refunds</code>). A <code>POST /stripe/webhook</code> <code>refund.failed</code> eseménynél +1 <code>SELECT refunds</code> + legfeljebb 1 <code>UPDATE</code>. A napi <code>invoices:reconcile</code> elején a Stripe utolsó N napjának terhelései/visszatérítései (100 elem/oldal Stripe-hívás, nagy forgalomnál sok), PaymentIntent-enként +1 refunds-lekérdezés, +1 Redis <code>SETEX</code>; request-útvonalat nem érint. A számla sztornózása (<code>CancelInvoiceJob</code>) +1 Billingo <code>GET /documents/{id}</code> (és kézzel sztornózott számlánál +1 <code>GET /documents</code>) a sztornó hívás előtt.</li>
<li><strong>Számla helybizonyíték (<code>POST /stripe/webhook</code>, checkout-útvonalak, <code>GET /admin/reconciliation</code>, 2026-11-27)</strong> (számolt, nem újramért): a checkout-útvonalak (<code>POST /payment/one-time</code>, az előfizetés indítása és váltása) I/O-ja nem változik (a felismert ország a fizetési rekord meglévő írásába kerül). A <code>CreatePendingInvoiceJob</code> (queue) előfizetés-megújításnál <strong>+1 MySQL <code>SELECT</code></strong> (az előfizetés korábbi számlájának <code>ip_country</code>-ja, <code>stripe_subscription_id</code> indexen), és minden PaymentIntentes számla után egy <strong>új <code>RecordInvoiceCardCountryJob</code></strong> (<code>external</code> queue: 1 Stripe <code>GET /v1/payment_intents/{id}</code> + 1 MySQL <code>UPDATE invoices</code>). A <code>GET /admin/reconciliation</code> és a napi egyeztetés <strong>+1 MySQL <code>SELECT</code></strong> (<code>location_evidence_mismatches</code>, <code>NOT EXISTS</code> allekérdezéssel) + a <code>billingAccount.user</code> eager load, ha van találat. Új útvonal: <code>POST /admin/reconciliation/invoices/{invoice}/location-evidence-reviewed</code> (1 <code>SELECT invoices</code> + 1 <code>UPDATE</code> + a queue-zott audit).</li>
<li><strong>Régiók közti működés előkészítése (2026-11-27)</strong> (számolt, nem újramért): a <code>POST /stripe/webhook</code> esemény-jelölése és zára a Redis helyett a <strong>közös MySQL <code>stripe_webhook_events</code></strong> táblára került: eseményenként <strong>1 <code>INSERT IGNORE</code></strong> (foglalás; ismételt kézbesítésnél +1 <code>UPDATE</code> a lejárt zár átvételére, majd 1 <code>SELECT</code> a feldolgozott-állapotra), sikeres feldolgozás után <strong>1 <code>UPDATE</code></strong> (jelölés), hibánál <strong>1 <code>DELETE</code></strong> (feloldás), és a korábbi 3 Redis-művelet (<code>GET</code>, zár <code>SET NX EX</code> + feloldás, <code>GET</code>, <code>SETEX</code>) megszűnik; az alábbi táblázatok Redis <code>stripe_webhook_event:{id}</code> sorai ezért elavultak. Több régiónál (<code>CACHE_INVALIDATION_REPLICATE_TO</code> kitöltve) a user mentése/törlése, a jogi régió/dokumentum és a GYIK cache-törlése kulcsonként <strong>+1 Redis <code>DEL</code> a másik régióba</strong> (egyetlen DEL az összes kulcsra); egyrégiós működésben nincs változás. Az ütemezett feladatok egy része csak az elsődleges régióban fut, a kérésekre nincs hatása. (számolt, nem újramért): a <code>LegalDocument::getLatestVersions()</code> már nem tart folyamaton belüli statikus réteget (konténer-lokális cache + <code>Cache::memo()</code> maradt), a <code>?country_code=</code> csak ismert országkódra olvas DB-t/cache-t (ismeretlenre 0 I/O). <code>POST /compliance/accept</code>: <strong>+1 tranzakció és +1 MySQL <code>SELECT ... FOR UPDATE users</code></strong> (a dupla beküldés ellen), az elutasított marketing-megújítás a visszavonás naplósorát írja. <code>POST /compliance/region</code>: <code>throttle.light:10,10</code> (+1 Redis-kör), tartós költözésnél <code>default_country_code</code> is az <code>UPDATE users</code>-ben. Regisztráció és <code>GET /compliance/region-check</code>: +2 cache-olvasás (a lefedettség-ellenőrzés a globális és az országos publikált listát olvassa). Az adatexport, a fióktörlés, a marketing-visszavonás, a lemondás és az elállás útvonalain a jogi kapu elmarad (-1 cache-olvasás).</li>
<li><strong>Süti-hozzájárulás és nyelvválasztó átvizsgálása (2026-11-27)</strong> (számolt, nem újramért): a kérésenként futó <code>SyncUserLocale</code> megszűnt, így a bejelentkezett kérések <strong>nem írnak többé <code>users.locale</code>-t</strong> (korábban nyelv-süti eltérésnél <code>UPDATE users SET locale</code> + audit-job + 3 Redis <code>DEL</code>). A <code>POST /language-selector/switch</code> bejelentkezett usernél, tényleges nyelvváltásnál ugyanezt kapja (<code>UPDATE users SET locale</code> + audit-job + 3 Redis <code>DEL</code>); a belépés (<code>Login</code> esemény) I/O-ja nem változik, csak egy süti kerül a válaszba. A két süti-POST (<code>/cookie-consent/cookie-consent</code>, <code>/language-selector/switch</code>) <code>throttle.light:30,1</code> alá került: <strong>+1 Redis kör</strong> kérésenként.</li>
<li><strong>Hibabejelentő átvizsgálása (2026-11-27)</strong> (számolt, nem újramért): egy jelentett kivétel ismétlődésekor a <code>reported_errors</code> írás <strong>1 MySQL <code>SELECT</code> (signature) + legfeljebb 1 <code>UPDATE</code></strong> (<code>occurrences + 1</code>, <code>last_seen_at</code>, <code>trace_id</code>, újranyitásnál a státusz is ugyanabban) a korábbi <code>firstOrCreate</code> + feltételes <code>UPDATE</code>-ek helyett; az <code>UPDATE</code> aláírásonként <code>logging.db_write_throttle_seconds</code>-onként egyszer fut, az ablakon belüli előfordulásokért <strong>1 cache <code>add</code> + 1 számláló-növelés</strong> megy (<code>SignatureWriteThrottle</code>), az első előforduláskor <strong>+1 cache <code>add</code></strong>. Új hibánál az <code>INSERT</code> tranzakció nélkül fut (a <code>BEGIN</code>/<code>COMMIT</code> kimaradt). A <code>logged_events</code> ismétlődő írása <strong>1 <code>UPDATE</code></strong> 2 helyett (újranyitásnál is). A 500-as hibaoldal az <code>error_token</code>-t titkosítja (nincs I/O). <code>POST /error-reporter/subscribe</code>: <strong>+1 MySQL <code>SELECT</code></strong> (a hiba létezése), <strong>+1 <code>SELECT</code></strong> (meglévő feliratkozás), +1 throttle-számláló (2 cache-kör: percenkénti és óránkénti). <code>GET /admin/error-reporter</code>: rendezés <code>last_seen_at</code> szerint (új index), új oszlopok, I/O-szám változatlan.</li>
<li><strong>Admin apróságok (2026-11-26)</strong> (számolt, nem újramért): <code>GET /admin/reports?tab=signals</code> a soronkénti (user &times; jel) lekérdezések helyett <strong>2 MySQL <code>SELECT</code></strong> egy lapra (<code>user_abuse_signals</code>, <code>abuse_blocklist_entries</code>). <code>GET /admin/reconciliation</code>: <strong>+1 cache-írás</strong> (a vezérlőpult egyeztetési számai), cserébe a következő <code>GET /admin</code> nem futtatja újra az egyeztetést. <code>POST /admin/aws-monitoring/refresh</code>: <strong>+1 Redis-kör</strong> (throttle). A teszt-eszközök route-jai (<code>/admin/test/*</code>) a környezet-ellenőrzést route-middleware-ben végzik (I/O-változás nincs). Napi <code>model:prune</code>: +2 <code>DELETE</code> (<code>reported_errors</code>, <code>logged_events</code>).</li>
<li><strong>Admin-átnézés javításai (2026-11-26)</strong> (számolt, nem újramért): <code>GET /admin/users</code> szöveges keresésnél <strong>+1 MySQL <code>SELECT</code></strong>, ha nincs pontos e-mail-egyezés (előbb pontos e-mail, utána <code>LIKE %...% ORDER BY email LIMIT 21</code>). <code>GET /admin/daily-stats</code> perc/óra egységnél a mai napnál régebbi teljes napokra a napi és shardonkénti DynamoDB Query-k (bejelentkezés, fizetés, match) helyett <strong>1 MySQL <code>SELECT</code></strong> a <code>daily_stats</code>-ra, plusz a kezdő töredéknap élő számolása (egy nap). <code>GET /admin/transactions</code> e-mail nélkül legfeljebb 367 napi DynamoDB Query (366 napos korlát). <code>GET /admin</code>: az egyeztetés hibájánál <strong>+1 cache-írás</strong> (2 perces hibajelző). <code>POST /admin/reports/{id}/action</code> és <code>POST /admin/reports/appeals/{id}/approve|deny</code>: <strong>+1 MySQL <code>SELECT</code></strong> (törölt fiók ellenőrzése). Fióktörlés (<code>DELETE /account</code>, <code>DELETE /api/v1/account</code>, admin törlés): <strong>+2 MySQL <code>UPDATE</code></strong> (a függő bejelentések és fellebbezés lezárása), és <strong>+1 MySQL <code>DELETE</code></strong> (<code>error_subscriptions</code>). <code>GET /admin</code>: <strong>+1 MySQL <code>SELECT COUNT</code></strong> (<code>logged_events</code>, nyitott job-hibák). <code>GET /admin/error-reporter</code> és <code>GET /admin/error-reporter/logs</code>: lapozva (50 sor + 1 <code>COUNT</code>) a korábbi teljes lista helyett. <code>POST /admin/error-reporter/{id}/resolve</code> és <code>.../logs/{id}/resolve</code>: a lezárás feltételes <code>UPDATE</code>, +1 audit-job (DynamoDB <code>PutItem</code> a queue-n). Adatexport (web és API): <strong>+2 MySQL <code>SELECT</code></strong> (<code>error_subscriptions</code> és a hozzájuk tartozó <code>reported_errors</code>).</li>
<li><strong>A <code>csafa/admin</code>, <code>csafa/error-reporter</code>, <code>csafa/cache-auth-user</code>, <code>csafa/language-selector</code> és <code>csafa/cookie-consent</code> csomag kódja az <code>app/</code> alá került (2026-11-25)</strong> (I/O-változás nincs, szerkezeti átrendezés): a forrásfájl-hivatkozások az új helyre mutatnak (<code>app/Repositories/*</code>, <code>app/Listeners/*</code>, <code>app/Support/PrefetchingUserProvider.php</code>, a sorszámok a mérés kódjához képest eltolódhatnak), a route-nevek változtak: <code>csafa.admin.*</code> &rarr; <code>admin.dashboard</code>, <code>admin.db-log.*</code>, <code>admin.cache-log.*</code>; <code>error-reporter::admin.*</code> &rarr; <code>admin.error-reporter.*</code> és <code>admin.logged-events.*</code>; <code>error-reporter::subscribe</code>/<code>user.*</code> &rarr; <code>error-reporter.subscribe</code>, <code>error-reporter.subscriptions.*</code>. <code>cookie-consent::default.cookie-consent.store</code> &rarr; <code>cookie-consent.store</code>, <code>language-selector::update</code> &rarr; <code>language.update</code>. A <code>/admin</code> vezérlőpult adatait a kontroller adja át (a korábbi <code>View::composer</code> megszűnt, ugyanazok a lekérdezések futnak).</li>
<li><strong>Fizetés és számla egyeztetése (<code>POST /stripe/webhook</code>, <code>GET /admin/reconciliation</code>, admin dashboard, 2026-11-22)</strong> (számolt, nem újramért): az <code>invoice.payment_succeeded</code> esemény a megújításon, csomagváltáson és az első előfizetés-számlán kívüli <code>billing_reason</code>-nél (pl. <code>manual</code>) <strong>+1 Stripe-hívás</strong> (<code>invoicePayments-&gt;all</code>) és <strong>+1 DynamoDB <code>PutItem</code></strong> (<code>payments</code>); a többi eseménynél nincs változás. A számla-egyeztetés (<code>reconcile()</code>: admin oldal, a dashboard 15 perces cache-e mögött, napi parancs) <strong>+2 MySQL <code>SELECT</code></strong> (<code>refunds</code>, <code>invoices</code>), és a számla nélküli fizetések keresése 3 helyett <strong>31 DynamoDB Query</strong> (30 napos ablak, napi bucketenként).</li>
<li><strong>I/O-átvizsgálás: lájk, előfizetés-áttekintő, match-lista, tiltás/bontás, throttle-ok, saját támogatási jegyek (2026-11-16)</strong> (a változtatás előtt újramérve, utána számolt): a 234 nem admin útvonal újramérése (nyers adat: <code>storage/logs/request-io-probe/data/run6.jsonl</code>) alapján:
<ul>
<li><code>POST /match/{user}</code>, <code>POST /api/v1/matches/{user}</code>: a kvóta-számláló növelése <strong>1 Redis-kör</strong> 2 helyett (<code>AtomicCounter</code>: <code>INCRBY</code>, a lejárat csak az időszak első növelésénél megy külön); a válasz kerete a növeléskor kapott értékből jön (<strong>−1 <code>GET</code></strong>); a megmutatott jelöltek, a tiltások, a matchek és a csomag cache-e <strong>1 <code>MGET</code></strong> 4 <code>GET</code> helyett; a jelölt- és a korlátozás-ellenőrzés <strong>1 MySQL-lekérdezés</strong> 2 helyett (<code>DiscoverService::likeEligibility()</code>).</li>
<li><code>GET /api/v1/subscription</code>: a két csomag, a lájk-, QR- és esemény-meghívó számlálók és a megújulási dátumok <strong>1 <code>MGET</code></strong> (korábban 7 <code>GET</code> + 1 <code>MGET</code>).</li>
<li>Read-through cache-feltöltés (profil, régió, név, felfüggesztés-jelző): egy kulcs írása <strong>1 <code>SETEX</code></strong> a <code>MULTI</code> + <code>SETEX</code> + <code>EXEC</code> három köre helyett, több kulcsé egy pipeline (<code>BatchedCachePut</code>).</li>
<li><code>GET /matches/list</code>, <code>GET /chat/overview</code>, <code>GET /api/v1/matches</code>, <code>/api/v1/chat/overview</code>, hideg cache: a felfüggesztés és a név <strong>1 <code>SELECT users</code></strong> 2 helyett.</li>
<li>Az <code>api.gates</code> utáni API-útvonalakon a <code>User::findCached()</code> a már betöltött usert adja vissza (<strong>−1 <code>GET auth_user:{id}</code></strong> a lájknál, a QR-meghívónál és az <code>/unread-counts</code> hideg ágán).</li>
<li>Tiltás és match-bontás: a két match-sor <strong>1 <code>BatchGetItem</code></strong> 2 <code>GetItem</code> helyett; a match- és a lájk-listák cache-törlése <strong>1 pipeline</strong> 2 helyett.</li>
<li><code>throttle.email</code> és a webes <code>POST /register</code>, <code>POST /password/email</code>, <code>POST /email/resend</code>, <code>GET /email/verify/{id}/{hash}</code>: <strong>1 Redis-kör</strong> (<code>FixedWindowCounter</code>) a <code>RateLimiter</code> 4-5 köre helyett. A mobil API <code>throttle:</code> korlátai a fejlécek miatt változatlanok.</li>
<li><code>GET /support/my-tickets</code>, <code>/support/my-tickets/{id}</code>, <code>GET /api/v1/support/tickets*</code>: a vendégként beadott jegyek keresése a <code>guest_email</code> indexen megy (a cím kisbetűsítve tárolódik), a korábbi <code>LOWER(guest_email)</code> feltétel a teljes táblát olvasta.</li>
<li>Ritka útvonalak: a jelentés nem olvassa be kétszer a match-sort (<strong>−1 <code>GetItem</code></strong>); a <code>DELETE /api/v1/account</code> nem törli kétszer a refresh tokeneket; a Stripe webhook a törölt fiókot 1 lekérdezéssel találja meg; a belépő link és a megerősítő kód küldése nem olvassa vissza az épp beírt <code>sent_at</code> értéket; a közösségi és a telefonos belépés megerősítő linkje nem keresi újra a usert a címe alapján.</li>
</ul>
</li>
<li><strong>Push több eszközre: chat-üzenet küldése és értesítés kézbesítése (<code>ChatService</code>, <code>UserNotificationService</code>, <code>OfflinePushDispatcher</code>) (7. fázis, 2026-11-14)</strong> (számolt, nem újramért): az élő esemény <strong>userenként 2 <code>PUBLISH</code></strong> (a webes és az <code>:app</code> csatornára) 1 helyett, ugyanabban a pipeline-ban, így nincs plusz Redis-kör (a broadcast-lapnál 2×200 parancs 200 helyett, egy pipeline-ban). A push-döntés: ha minden osztály fogadott, I/O nélkül kész (mint eddig); ha valamelyik osztálynak 0 a fogadószáma, <strong>egyetlen Redis pipeline <code>ZSCORE</code>-ok</strong> (osztályonként 1) a websocket nélküli kliensek heartbeatjére (eddig 1 <code>ZCOUNT</code> felhasználónként), és push-jobból továbbra is legfeljebb 1 esemény/címzett, platformlistával. Az idle webes lap ezért már nem nyomja el a telefon pushát (több push-job, nem több Redis). A <code>PushNotificationService</code> a beszélgetés-összevonásnál osztályonként 1 <code>Cache::add</code>-ot futtat (web, app), 1 helyett. A <code>GET /api/v1/realtime/token</code> és a <code>POST /api/v1/presence/heartbeat</code> I/O-ja változatlan (a heartbeat az app saját tagját írja).</li>
    <li><strong>Mobil API, 6. fázis: <code>/api/v1/chat/*</code>, <code>/notifications*</code>, <code>/unread-counts</code>, <code>/presence/heartbeat</code>, <code>/legal/*</code>, <code>/account*</code> (új végpontok), <code>/faq</code>, <code>/support/*</code>, <code>/subscription</code>, <code>/qr/invitations/*</code> (új, 2026-11-14)</strong> (számolt, nem újramért): ugyanaz a JWT-s alapköltség, mint az 5. fázisnál (<code>jwt.auth</code> 0 I/O, <code>strict()</code> +1 Redis <code>EXISTS</code>, <code>api.gates</code> 1 Redis <code>MGET</code> a user/profil cache-ből + a jogi kapu cache-olvasásai; a <code>/unread-counts</code> és a <code>/presence/heartbeat</code> csak a felfüggesztés kapuját futtatja a user-cache olvasásával). <strong>Chat:</strong> a webes <code>/chat/*</code> JSON-végpontok I/O-ja (közös <code>ChatService</code>: <code>GET /chat/{user}/messages</code> 1 eventually consistent <code>GetItem</code> a match-sorra + 1 <code>Query</code> az üzenetekre; <code>POST</code> küldés: erős konzisztenciájú <code>GetItem</code>, <code>PutItem</code>, a match előnézet <code>UpdateItem</code>-je, a címzett badge-e és PUBLISH-a; <code>/read</code>, <code>/unread</code> a webessel azonos; <code>/chat/overview</code> a <code>GET /matches</code> I/O-ja). <strong>Értesítések:</strong> <code>GET /notifications</code> 1 DynamoDB <code>Query</code> (<code>limit + 1</code> elem, fordított sorrend; a webes <code>/notifications/recent</code> 8 elemével szemben legfeljebb 51); <code>POST .../read</code> 1 <code>BatchWriteItem</code> (törlés) + 1 Redis <code>DEL</code>; <code>read-all</code> 1 <code>Query</code> (200 elemig) + <code>BatchWriteItem</code> + <code>DEL</code>. <strong><code>GET /unread-counts</code>:</strong> a webessel azonos (1 Redis <code>MGET</code>, hiányzó számlálónál újraszámolás). <strong><code>POST /presence/heartbeat</code>:</strong> a webessel azonos (1 Redis Lua-szkript, első jelzésnél +1 <code>PUBLISH</code>). <strong>Jogi végpontok:</strong> <code>GET /legal/region</code> 1 cache-olvasás (régió-térkép); <code>POST /legal/region</code> <code>UPDATE users</code> + a tartós váltásnál az elfogadási tárból (MySQL vagy DynamoDB, <code>LEGAL_COMPLIANCE_ACCEPTANCE_DRIVER</code>) dokumentumtípusonként 1 olvasás; <code>GET /legal/pending</code> a cache-elt publikált verziók + <strong>1 MySQL <code>SELECT legal_document_countries</code></strong> a szövegekhez (csak ha van esedékes dokumentum); <code>POST /legal/accept</code> a webes <code>POST /compliance/accept</code> I/O-ja (elfogadásonként 1 napló-írás, <code>UPDATE users</code>); <code>GET /legal/history</code> a webes előzmény-oldal I/O-ja (az elfogadási tár olvasása + 1 <code>SELECT legal_document_countries</code>). <strong>Fiók:</strong> <code>GET /account</code> 2 <code>SELECT COUNT</code> (<code>social_accounts</code>, <code>user_blocks</code>) + a publikált jogi dokumentumok cache-olvasása; <code>GET /account/export</code> a webes export I/O-ja (<code>AccountExportService</code>, throttle 3/óra); <code>PATCH /account/email</code> <code>UPDATE users</code> + 1 sorba tett levél, <code>POST /account/email/confirm</code> 1 <code>SELECT users</code> (<code>withTrashed</code>, foglalt cím), <code>UPDATE users</code> + 1 levél; <code>PATCH /account/password</code> <code>UPDATE users</code> + <code>DELETE refresh_tokens</code> (a többi eszközé) + 1 levél; <code>GET /account/social</code> 1 <code>SELECT social_accounts</code>; <code>DELETE /account/social/{id}</code> 2 <code>SELECT</code> (a kötés és a többi belépési mód) + <code>DELETE</code>, Apple-kötésnél <strong>+1 külső HTTP (Apple <code>/auth/revoke</code>)</strong>; <code>PATCH /account/location-sharing</code> kikapcsoláskor 1 Postgres <code>DELETE</code>; a marketing-hozzájárulás a webessel azonos (<code>UPDATE users</code> + naplóírás). Minden <code>api.confirmed</code> végpont +1 Redis <code>GET</code>. <strong>Támogatás:</strong> <code>GET /faq</code> 1 cache-olvasás (<code>faq.content</code>; miss: 2 <code>SELECT</code>), nyilvános, a válasz max-age=300; <code>GET /support/tickets</code> 1 <code>SELECT support_tickets</code> (<code>limit + 1</code>) + a kategóriák (1 <code>SELECT</code>, eager load); <code>GET /support/tickets/{id}</code> 3 <code>SELECT</code> (jegy, kategória, válaszok); <code>POST /support/tickets</code> 1 <code>SELECT faq_categories</code> (kategória-kulcs) + <code>INSERT support_tickets</code> + audit-job; <code>POST /support/chat</code> a webessel azonos (<strong>1 külső HTTP az Anthropic API-ra</strong>, ha az AI be van kapcsolva). <strong>Csomag:</strong> <code>GET /subscription</code> 2 <code>SELECT subscriptions</code> (default és event_invites), 1 Redis <code>MGET</code> a keretszámlálókra + <strong>aktív előfizetésnél 1 Stripe API-hívás</strong> (<code>subscriptionItems.retrieve</code>) a megújulás dátumára, előfizetésenként 1 óráig cache-elve (Stripe-hiba: 60 mp-es negatív cache); a Free csomagnál nincs külső hívás. <strong>QR:</strong> <code>GET /qr/invitations/{code}</code> 1 Redis <code>GET</code> (a kód) + a meghívó user és profilja cache-ből; <code>POST .../accept</code> a webes <code>POST /qr/accept/{code}</code> I/O-ja (Redis zár, match-írás DynamoDB-ben, lájk-keret számláló) + 1 Redis <code>GET</code> a válasz keretéhez.</li>
<li><strong>Mobil API, 5. fázis: <code>/api/v1/profile*</code>, <code>/onboarding*</code>, <code>/discover*</code>, <code>/matches*</code>, <code>/location*</code>, <code>/users/*</code> (új, 2026-11-14)</strong> (számolt, nem újramért): minden végpontra rákerül a JWT-s kapuk alapköltsége: a <code>jwt.auth</code> 0 I/O, a <code>strict()</code> <strong>+1 Redis <code>EXISTS</code></strong> (a kijelentkezett tokenek listája), az <code>api.gates</code> pedig a user betöltése a webes guarddal azonos <code>PrefetchingUserProvider</code>-ből (<strong>1 Redis <code>MGET auth_user:{id}, profile:{id}[, user_region:{id}]</code></strong>, miss esetén <code>SELECT users</code>/<code>profiles</code> + <code>SETEX</code>) és a jogi kapu cache-olvasásai - ez a webes bejelentkezett kérés +1 Redis GET-jével azonos. A lenti végpontok ezen felül: <strong><code>GET /profile</code>, <code>GET /onboarding</code>, <code>GET /profile/avatars</code>, <code>GET /discover/filter</code></strong>: a profil a már betöltött cache-ből jön, <strong>0 külön SQL</strong>. <strong><code>PATCH /profile</code>, <code>POST /onboarding/details</code>, az avatar-végpontok, <code>PUT /discover/filter</code></strong>: a webes megfelelő I/O-ja (<code>SELECT profiles</code>, <code>UPDATE</code>/<code>INSERT profiles</code>, a név módosításánál <code>UPDATE users</code>, a profil cache törlése és az audit-job), a válaszhoz <strong>+1 <code>SELECT profiles</code></strong> a friss profilért. <strong><code>GET /discover</code></strong>: a webes <code>/discover/list</code> I/O-ja (Postgres <code>nearbyUserIds</code>, MySQL <code>SELECT users JOIN profiles</code>, a kizáró listák egy <code>MGET</code>-je, a megmutatott jelöltek cache-írása) + a lájk-keret állapota: <strong>+1 Redis <code>GET matches_count:{id}:{hónap}</code></strong> és a csomag <strong>+1 cache-olvasás</strong> (<code>SubscriptionPlan::cachedForUser()</code>; miss: <code>SELECT subscriptions</code>). <strong><code>POST /matches/{user}</code></strong>: a webes <code>POST /match/{user}</code> I/O-ja (a <code>DiscoverLikeService</code> ugyanazt az <code>isCandidate()</code>-et és <code>likeUser()</code>-t hívja) + a válasz kerete: <strong>+1 Redis <code>GET</code></strong> (számláló) és a csomag cache-olvasása. <strong><code>GET /matches</code></strong>: a webes <code>/matches/list</code> DynamoDB-olvasása (<code>Query</code> a teljes matchlistára minden lapnál: a rendezés és a kurzor PHP-ban történik), de a partnerek cache-olvasása (<code>MGET</code>) és a nevek/avatarok csak az adott lapra futnak - kisebb lap, kevesebb cache-kulcs. <strong><code>POST /matches/mark-seen</code>, <code>POST /matches/{user}/unmatch</code></strong>: a webes megfelelő I/O-ja. <strong><code>POST /location</code></strong>: a webes <code>POST /location</code>-éval azonos (a küszöbök miatt a legtöbb küldés Postgres nélkül lefut). <strong><code>GET /location</code></strong>: 1 cache-olvasás (<code>user_location:last</code>; miss: <code>SELECT user_locations</code>) + a csomag cache-olvasása. <strong><code>GET /location/cities</code></strong>: OPcache-elt PHP-fájl, I/O nélkül. <strong><code>POST</code>/<code>DELETE /location/manual</code></strong>: a webes megfelelő I/O-ja (Platinum-ellenőrzés <code>SELECT subscriptions</code>, Postgres <code>UPSERT</code>/<code>DELETE</code>, cache-írás). <strong><code>GET /users/blocked</code></strong>: <strong>1 MySQL <code>SELECT user_blocks</code></strong> (kurzor szerinti, <code>LIMIT n+1</code>, <code>EXISTS users</code>) + a partnerek és profiljaik betöltése (2 <code>SELECT</code>); <strong><code>GET /users/report-reasons</code></strong>: I/O nélkül. <strong><code>POST</code>/<code>DELETE /users/{user}/block</code>, <code>POST /users/{user}/report</code></strong>: a webes megfelelő I/O-ja (a route model binding <code>SELECT users</code>-e, mint a weben), JSON-válasszal.</li>
<li><strong>Webes <code>POST /match/{user}</code>, <code>PATCH /profile</code>, <code>POST /onboarding/details</code>, <code>GET /discover/list</code>, <code>GET /account/blocked-users</code> (2026-11-14)</strong> (számolt, nem újramért): a logika service-be költözött (<code>DiscoverLikeService</code>, <code>ProfileService</code>, <code>DiscoverService::candidateCards()</code>, <code>UserSafetyService::blockedUsersQuery()</code>), a lekérdezések és a műveletek sorrendje változatlan. Két apró eltérés: a letiltottak oldala <code>id</code> szerint rendez (<code>created_at</code> helyett: ugyanaz a sorrend, de az API kurzorához egyértelmű), és a <code>PATCH /profile</code> csak akkor ír, ha a nem vagy a születési dátum ténylegesen változik (korábban egy változatlan <code>UPDATE</code>, amit az Eloquent úgysem küldött ki).</li>
<li><strong>Mobil API: <code>PUT /api/v1/account/locale</code> (új), <code>POST /api/v1/auth/social/facebook</code>, <code>POST /api/v1/auth/link/consume</code>, webes <code>DELETE /account/social/{id}</code> (2026-11-14)</strong> (számolt, nem újramért): a <code>PUT /account/locale</code> a webes <code>SwitchLanguageController</code> feltételes ágával azonos I/O (<code>SELECT users</code> a friss modellhez, eltérő nyelvnél <code>UPDATE users SET locale</code> + audit-job + 3 Redis <code>DEL</code>), a jwt strict miatt +1 Redis <code>EXISTS</code>. A Facebook-belépés meglévő címnél: <strong>+1 Redis <code>SETEX social_link_pending:{hash}</code></strong> és a belépő link küldése (mint a <code>POST /auth/link/send</code>); a <code>link/consume</code> <code>challenge_id</code>-vel <strong>+1 Redis <code>GET</code> + <code>DEL</code></strong>, összekötésnél <code>SELECT social_accounts</code> x2 + <code>INSERT</code>. A webes Apple-leválasztás tárolt tokennél <strong>+1 külső HTTP (Apple <code>/auth/revoke</code>)</strong>.</li>
<li><strong>Mobil API, 4. fázis: <code>POST /api/v1/auth/phone/send</code>, <code>/phone/resend</code>, <code>/phone/verify</code>, <code>/phone/complete</code>, <code>/link/send</code>, <code>/link/consume</code>, <code>/confirm</code>, <code>/confirm/code</code>, <code>DELETE /api/v1/account</code>, <code>POST</code>/<code>DELETE /api/v1/account/phone*</code> (új), <code>POST /api/v1/auth/email/verify</code>, <code>DELETE /account</code> (web) (2026-11-14)</strong> (számolt, nem újramért): az SMS-küldés és az ellenőrzés Redis-műveletei a webes <code>POST /login/phone</code>, <code>/login/phone/verify</code> megfelelőivel azonosak (<code>PhoneCodeService</code>, a kötés a session helyett a <code>challenge_id</code>); a session-olvasás/írás helyett <strong>+1 Redis <code>SETEX phone_challenge:{hash}</code></strong> a küldésnél (újraküldésnél <code>SETEX</code> a TTL megújítására) és <strong>+1 <code>GET</code></strong> az újraküldésnél/ellenőrzésnél, az ellenőrzés után <strong>+1 <code>DEL</code></strong>; a régóta nem igazolt szám megerősítése <strong>+1 Redis <code>SETEX phone_login_step_up:{hash}</code></strong>, a <code>link/consume</code> <code>challenge_id</code>-vel <strong>+1 <code>GET</code> + <code>DEL</code></strong>. A <code>link/send</code> és <code>link/consume</code> I/O-ja a webes <code>POST /login/link</code>, <code>POST /login/link/{token}</code>-é (token-pár kiadása +1 MySQL <code>INSERT refresh_tokens</code>), a <code>phone/complete</code> a webes <code>POST /register/phone/complete</code>-é (+1 Redis <code>GET</code> a regisztrációs tokenre, <code>DEL</code> siker után; +1 <code>SETEX</code> az <code>activation_token</code> hash-ére). A <code>confirm</code>: jelszavasnál +1 throttle-kör, +1 Redis <code>SETEX api_confirmation:{hash}</code>; minden <code>api.confirmed</code> végpont <strong>+1 Redis <code>GET api_confirmation:{hash}</code></strong> (plusz az <code>api.gates</code> user-olvasása, mint a többi API-funkció). A <code>POST /api/v1/auth/email/verify</code> jelszó nélküli fióknál <strong>+1 Redis <code>GET</code></strong> az <code>activation_token</code> ellenőrzésére (egyezésnél <code>DEL</code>). A <code>DELETE /api/v1/account</code> a webes <code>DELETE /account</code> I/O-ja + Apple refresh tokenes fióknál <strong>+1 külső HTTP (Apple <code>/auth/revoke</code>) tokenenként</strong> (ez a webes törlésnél is új), + a Redis blacklist-írás (<code>SETEX</code>), + a mobil push-tokenek DynamoDB-törlése (<code>Query</code> a <code>user_id-index</code>-en + <code>BatchWriteItem</code>).</li>
<li><strong>Mobil API, 3. fázis: <code>POST /api/v1/auth/register</code>, <code>/auth/email/resend</code>, <code>/auth/email/verify</code>, <code>/auth/password/forgot</code>, <code>/auth/password/reset</code>, <code>/auth/social/{provider}</code>, <code>/auth/social/complete</code> (új), <code>POST /api/v1/auth/login</code>, webes <code>POST /login/apple/callback</code> (2026-11-14)</strong> (számolt, nem újramért): a vendég-végpontok (nincs <code>jwt.auth</code>/<code>api.gates</code>) a webes megfelelőjük I/O-ját viszik, plusz az <strong>e-mail-címenkénti korlát</strong> (<code>throttle.email</code>, <code>RateLimiter</code>): <strong>legfeljebb +4 Redis-kör</strong> (attempts <code>GET</code>, timer <code>ADD</code>, számláló <code>ADD</code> + <code>INCRBY</code>) a regisztráció, az aktiválás-újraküldés, az elfelejtett jelszó és a jelszó-visszaállítás route-ján. <strong>Regisztráció:</strong> a webes <code>POST /register</code> I/O-ja (<code>unique:users</code> <code>SELECT</code>, a tiltólista, a jogi dokumentumok cache-e, tranzakcióban <code>INSERT users</code> + jogi elfogadás-naplók, audit-job) Turnstile-hívás nélkül, a levél a mail queue-ra megy. <strong>Aktiválás-újraküldés:</strong> +1 <code>SELECT users WHERE email</code>, aktiválatlan fióknál +1 queue-olt levél. <strong>Aktiválás:</strong> +1 <code>SELECT users</code> id szerint; jelszavas fióknál +1 Redis <code>GET</code> (próbálkozás-számláló), hibás jelszónál +3 (<code>hit</code>), sikernél +1 <code>DEL</code>, majd <code>UPDATE users</code> (<code>email_verified_at</code>, audit-job, cache-törlés); az aláírás-ellenőrzés I/O nélküli. <strong>Elfelejtett jelszó / visszaállítás:</strong> a webes broker I/O-ja (<code>SELECT users</code>, <code>password_reset_tokens</code>), a visszaállítás <code>UPDATE users</code> + refresh tokenek visszavonása (<code>UPDATE refresh_tokens</code>). <strong>Közösségi belépés:</strong> a Google/Apple JWKS <code>Cache::remember</code> (1 Redis <code>GET</code>, miss esetén 1 HTTP-lekérés és <code>SET</code>, 6 óránként), ismeretlen <code>kid</code>-nél +1 újralekérés; Apple: +1 Redis <code>ADD</code> (nonce-replay) és <strong>1 HTTP POST az Apple token-végpontjára</strong> (kód-beváltás, lassú külső hívás); Facebook: <strong>2 HTTP-hívás</strong> (<code>debug_token</code> + a Graph <code>/me</code>); mindhárom: <code>SELECT social_accounts</code>, <code>SELECT users</code> e-mail szerint, ismert fióknál <code>INSERT refresh_tokens</code> + 1 <code>SELECT</code> az írási kapcsolatról (a fiókátvétel-védelem), új usernél 1 Redis <code>SETEX</code> (a titkosított <code>registration_token</code>). A befejezés: 1 Redis <code>GET</code> (kétszer olvassa a token-ellenőrzés és a validáció), a regisztráció tranzakciója (<code>users</code>, <code>profiles</code>, <code>social_accounts</code>, jogi napló) és 1 <code>DEL</code>. <strong><code>POST /api/v1/auth/login</code>:</strong> hibás próbálkozásonként +1 Redis számláló-írás (a címenkénti, IP-független zár), a próbálkozás előtt +1 <code>GET</code>. <strong>Webes <code>POST /login/apple/callback</code>:</strong> I/O nélküli (a <code>web</code> csoport, így a session és a süti is lemarad), csak a <code>throttle.light</code> egy Redis-köre. A <code>GET /app/config</code> I/O-ja változatlan.</li>
<li><strong>Mobil API, 2. fázis: <code>GET /api/v1/realtime/token</code>, <code>POST</code>/<code>DELETE /api/v1/devices/push-token</code> (új), <code>POST /api/v1/auth/logout</code>, a push-küldés (2026-11-14)</strong> (számolt, nem újramért): a <code>GET /api/v1/realtime/token</code> I/O-ja a webes <code>GET /chat/realtime-token</code>-é (közös <code>RealtimeSessionService</code>: HMAC-aláírás I/O nélkül, a matchelt userek <code>DynamoUserMatch</code> Query-je és a presence-lista Redis-írása), azzal a különbséggel, hogy a session-feloldás helyett a <code>JwtAuthMiddleware::strict()</code> <strong>+1 Redis <code>EXISTS</code></strong>-et (feketelista), az <code>api.gates</code> pedig a user cache-elt betöltését (<code>auth_user:{id}</code>, <code>Cache::memo()</code>) és a kapuk cache-olvasásait futtatja (profil-kapu nélkül), plusz 1 throttle-kör. A <code>POST /api/v1/devices/push-token</code>: strict + kapuk + throttle, majd <strong>1 DynamoDB <code>PutItem</code></strong> (<code>fcm_tokens</code>); a <code>DELETE</code> kapu nélkül: strict + throttle, <strong>1 <code>GetItem</code> + (ha a tokené) 1 <code>DeleteItem</code></strong>. A <code>POST /api/v1/auth/logout</code> új, opcionális ágai: <code>push_token</code> esetén <strong>+1 <code>GetItem</code> + 1 <code>DeleteItem</code></strong>, <code>all_devices</code> esetén <strong>+1 <code>Query</code> (<code>user_id-index</code>) + <code>BatchWriteItem</code></strong> (a nélkül a logout I/O-ja változatlan). A <code>GET /.well-known/*</code> fájlok <strong>I/O nélküliek</strong>: nincs session, süti, adatbázis vagy Redis (a <code>web</code> middleware-csoport lemarad róluk). A push-küldő job (<code>SendChatPushJob</code>/<code>SendNotificationPushJob</code>) a tokeneket platformonként külön multicasttal küldi: <strong>legfeljebb 3 FCM-hívás 1 helyett</strong> (web, Android, iOS; csak ahol van token). iOS-tokennel rendelkező címzettnél <strong>+1 Redis <code>MGET</code></strong> (chat- és értesítés-olvasatlan, <code>UnreadCountsService</code>, a badge-hez), és ha az értesítés-számláló nincs cache-ben, <strong>+1 DynamoDB <code>Query</code></strong> (újraszámolás + cache). A <code>GET /unread-counts</code> I/O-ja nem változott (a logika a <code>UnreadCountsService</code>-be költözött). Az <code>OfflinePushDispatcher</code> push-kérése egy mezővel (<code>notification_id</code>) bővült, I/O nélkül.</li>
<li><strong>Mobil API-alapok: <code>/api/auth/*</code> &rarr; <code>/api/v1/auth/*</code>, <code>GET /api/v1/app/config</code> (új), <code>api</code> middleware-csoport és hozzáférési kapuk (2026-11-14)</strong> (számolt, nem újramért): az <code>/api/auth/*</code> útvonalak a <code>/api/v1/auth/*</code> alá költöztek (az alábbi mért sorok címe már az új útvonal), I/O-juk változatlan. Az <code>api</code> csoport két új middleware-e (nyelv: <code>Accept-Language</code> / JWT claim; appverzió: <code>X-App-Version</code>) <strong>0 I/O</strong>. A <code>GET /api/v1/app/config</code> <strong>0 MySQL / Redis-olvasás a konfiguráción kívül</strong>, csak a <code>throttle.light:60,1</code> egy Redis-köre. Az <code>api.gates</code> (jelenleg egyetlen valódi route sem használja, a későbbi funkció-végpontok kapják) kérésenként: <strong>+1 Redis <code>GET auth_user:{id}</code></strong> (miss: + <code>SELECT users</code> + <code>SETEX</code>), a profil- és régió-bejegyzés (<code>profile:{id}</code>, <code>user_region:{id}</code>) ugyanabban a <code>MGET</code>-ben, mint a weben; a jogi kapu a publikált dokumentumok cache-éből dolgozik (a miss/hit ágak megegyeznek a webes <code>EnsureLegalCompliance</code>-éval). Az <code>api/*</code> hibaformátum-renderelés I/O-t nem végez.</li>
<li><strong><code>POST /users/{user}/block</code>, <code>DELETE /users/{user}/block</code>, <code>POST /users/{user}/report</code>, <code>POST /match/{user}/unmatch</code>, AJAX-hívásra (2026-11-14)</strong> (számolt, nem újramért): JSON-választ adnak átirányítás helyett, így elmarad az axios által követett <strong><code>GET</code> a hivatkozó oldalra</strong> (Matchek vagy Chat oldal teljes renderelése: <code>auth</code>, a kapu-middleware-ek és a nézet). A művelet saját I/O-ja nem változik, a nem AJAX-hívás (űrlap) is a régi. A kapu-middleware-ek JSON-kérésre 403-at adnak átirányítás helyett: I/O-változás nincs.</li>
<li><strong><code>POST /location</code>, háttér-heartbeat (2026-11-14)</strong> (kliens-oldali változás): rejtett (háttérben lévő) lapról nem megy kérés (és nem fut a böngésző GPS-lekérdezése); a lapra visszatéréskor, ha az utolsó küldés óta eltelt az intervallum, azonnal elmegy egy.</li>
<li><strong><code>POST /stripe/webhook</code>, fizetés-feldolgozás (2026-11-13)</strong> (számolt, nem újramért): előfizetéses <code>checkout.session.completed</code> és a megújítás/csomagváltás <code>invoice.payment_succeeded</code> eseménynél <strong>+1 Stripe API-hívás</strong> (<code>GET /v1/invoice_payments</code>, a PaymentIntent lekérése); a megújítás és a csomagváltás rekordja feltételes DynamoDB-írással (<code>PutItem ... attribute_not_exists</code>, ütközésnél <strong>+1 <code>GetItem</code> +1 <code>UpdateItem</code></strong>) készül; a <code>charge.refunded</code> <strong>+1 késleltetett job</strong> (<code>DocumentExternalRefundsJob</code>: <code>GET /v1/refunds</code>, MySQL); a <code>customer.subscription.updated</code> <strong>+1 MySQL <code>SELECT subscriptions</code></strong> (dupla előfizetés jelzése).</li>
<li><strong><code>POST /payment/subscription</code>, <code>POST /payment/event-invite-subscription</code> (2026-11-13)</strong> (számolt, nem újramért): csomagváltásnál <strong>+1 Stripe-hívás</strong> (<code>GET /v1/subscriptions/{id}?expand=latest_invoice</code>), lemondott előfizetésnél <strong>+1</strong> (<code>cancel_at_period_end=false</code>), függő váltásnál <strong>+1-2</strong> (<code>latestPayment()</code>); a fizetési rekord feltételes DynamoDB-írással készül. Új előfizetésnél csak lejárt fizetésű (<code>past_due</code>/<code>unpaid</code>/<code>incomplete</code>) előfizetés mellett <strong>+1 lemondás, +1 számlalista, számlánként +1 érvénytelenítés</strong>.</li>
<li><strong><code>POST /register</code>, <code>POST /register/social/complete</code>, <code>POST /register/phone/complete</code> (2026-11-13)</strong> (számolt, nem újramért): a fiók létrehozása (user, profil, jogi elfogadások, social kötés, illetve a telefonszám visszaélés-jele) egy tranzakcióban fut: <strong>+1 MySQL <code>BEGIN</code>, +1 <code>COMMIT</code></strong>. A <code>Registered</code> esemény (megerősítő levél, audit) social regisztrációnál a social kötés, telefonosnál a visszaélés-jel után jön, nem előtte.</li>
<li><strong><code>POST /subscription/refund</code> (2026-11-13)</strong> (számolt, nem újramért): a legutóbbi kifizetés lekérése (<code>GET /v1/subscriptions/{id}?expand=latest_invoice.payments</code> + <code>GET /v1/payment_intents/{id}</code>) és az időszak végének lekérése (<code>GET /v1/subscription_items/{id}</code>) helyett <strong>1 Stripe-hívás</strong> (<code>GET /v1/invoices?subscription=...&amp;status=paid&amp;expand[]=data.payments</code>), összesen <strong>−2 Stripe-hívás</strong>. Az időszak minden kifizetéséből visszatérít: csomagváltásonként <strong>+1</strong> visszautalás (<code>POST /v1/refunds</code>), és a visszatérített kifizetésenként <strong>+1 <code>SELECT invoices</code>, +1 <code>INSERT refunds</code>, +1 DynamoDB <code>PutItem</code></strong>, valamint helyesbítő számla.</li>
<li><strong><code>DELETE /account</code> (2026-11-13)</strong> (számolt, nem újramért): Stripe-ügyfélnél <strong>+1 Stripe-hívás</strong> (<code>GET /v1/subscriptions?customer=...</code>), élő előfizetésenként egy lemondás.</li>
<li><strong><code>POST /password/confirm</code>, <code>POST /mfa/verify</code> (2026-11-13)</strong> (számolt, nem újramért): a jelszó-megerősítés <strong>+1 throttle-kör</strong> (Redis); a kódos megerősítésnél és az MFA-nál a próbálkozás-számláló <code>INCR</code>-je az ellenőrzés elé került (a sikeres ágon +1 <code>INCR</code>, a műveletek száma egyébként nem változik). Az e-mail-csere megerősítése (<code>GET /account/email/confirm/{id}/{hash}</code>), a jelszócsere (<code>PATCH /account/password</code>) és a jelszó-visszaállítás (<code>POST /password/reset</code>) <strong>+1 queue-job</strong> (biztonsági értesítő).</li>
<li><strong>Fióktörlés (<code>DELETE /account</code>)</strong> (számolt, nem újramért): <strong>+1 MySQL <code>DELETE password_reset_tokens WHERE email = ?</code></strong> a tranzakcióban.</li>
<li><strong><code>POST /login/phone/verify</code></strong> (számolt, nem újramért): meglévő fióknál <strong>+1 MySQL <code>UPDATE users SET phone_verified_at</code></strong> (+ a user-cache törlése); ha a szám igazolása régebbi, mint <code>LOGIN_SMS_RECONFIRM_AFTER_DAYS</code>, belépés helyett a belépő link küldése (mint a <code>POST /login/link</code>). A <strong><code>POST /login/link/{token}</code></strong> ilyenkor (ugyanabban a sessionben) szintén <strong>+1 <code>UPDATE users</code></strong>, aktiválatlan címnél az aktiválással.</li>
<li><strong><code>GET /login/{provider}/callback</code> (Facebook)</strong> (számolt, nem újramért): ha a cím egy meglévő fiókhoz tartozik, a <code>social_accounts</code> beírása és a belépés helyett a belépő link küldése (Redis + értesítés, mint a <code>POST /login/link</code>); az összekötés a <code>POST /login/link/{token}</code>-ben jön létre (+1 <code>SELECT</code>, +1 <code>INSERT social_accounts</code>).</li>
<li><strong><code>POST /stripe/webhook</code>, eseményjelölés</strong> (számolt, nem újramért; 2026-11-27 óta MySQL-ben, lásd a lista elejét): az esemény-id egyetlen <code>Cache::add()</code>-ja (Redis <code>SET NX</code>) helyett korábban <strong>Redis <code>GET stripe_webhook_event:{id}</code></strong>, <strong>zár</strong> (<code>stripe_webhook_event_lock:{id}</code>: <code>SET NX EX</code> + feloldás), a zár alatt még egy <strong><code>GET</code></strong>, és sikeres feldolgozás után <strong><code>SETEX</code></strong> volt: eseményenként +3 Redis-művelet, ma ugyanez 1 <code>INSERT IGNORE</code> + 1 <code>UPDATE</code> a közös MySQL-ben. A <code>checkout.session.completed</code> <code>payment_status=unpaid</code> esetén nem ír DynamoDB-t és nem indít számla-jobot.</li>
<li><strong><code>POST /payment/subscription</code>, <code>POST /payment/event-invite-subscription</code></strong> (számolt, nem újramért): <strong>+1 Redis zár</strong> (<code>checkout_plan:{id}:{típus}</code>) és <strong>+1 MySQL <code>SELECT subscriptions</code></strong> az írási kapcsolaton (a zár alatt újraolvasott előfizetések); új előfizetésnél <strong>+1 Redis <code>GET open_checkout_session:{id}:{típus}</code></strong>, a session indítása után <strong>+1 <code>SETEX</code></strong>, nyitott session esetén <strong>+1 Stripe <code>checkout.sessions.retrieve</code></strong> (másik csomagnál + <code>expire</code>). A <code>POST /stripe/webhook</code> checkout-eseményei +1 Redis <code>GET</code> (+ <code>DEL</code>), a <code>customer.subscription.created</code> +1 MySQL <code>SELECT subscriptions</code>.</li>
<li><strong><code>POST /login/phone</code>, <code>POST /login/phone/resend</code>, <code>POST /account/phone</code></strong> (számolt, nem újramért): az SMS-küldés <strong>+1 Redis <code>SET … NX EX</code></strong> (újraküldési foglalás); a napi limit ellenőrzése a korábbi „olvasás, majd növelés” helyett „növelés, és elutasításnál visszacsökkentés”, a sikeres ág Redis-műveleteinek száma nem változik.</li>
<li><strong>Fióktörlés (<code>DELETE /account</code>), fiókátvétel és <code>POST /api/v1/auth/login</code></strong> (számolt, nem újramért): a fióktörlés és az aktiválatlan fiók átvétele a MySQL-írásait egy tranzakcióban végzi (<strong>+<code>BEGIN</code>/<code>COMMIT</code></strong>, a műveletek száma nem változik); az auditált modellek jobjai tranzakción belül a commit után kerülnek a queue-ra. Az API-belépés a refresh token beírása után <strong>+1 MySQL <code>SELECT users.password WHERE id = ?</code></strong> (írási kapcsolaton) nézi, hogy a jelszó közben nem tűnt-e el.</li>
<li><strong><code>POST /stripe/webhook</code></strong> (számolt, nem újramért): a fizetési napló írásának hibájánál a válasz 200 helyett 500, és a Stripe újraküldése még egyszer lefuttatja a handlert. A sikeres ág I/O-ja nem változik.</li>
<li><strong><code>POST /subscription/refund</code> és <code>POST /subscription/withdrawal</code>, dupla beküldés elleni védelem</strong> (számolt, nem újramért): az önkéntes visszatérítés userenkénti zár alatt fut (<strong>+1 Redis <code>SET voluntary_refund:{id} NX EX</code></strong> és a feloldás), és a Stripe-visszautalás előtt <strong>+1 MySQL <code>SELECT EXISTS refunds WHERE stripe_payment_intent_id = ?</code></strong> nézi, volt-e már visszatérítés erre a kifizetésre; a <code>Refund</code> sor <code>INSERT</code>-je a helyesbítő számla és a lemondás elé került. Az elállásnál csak az egyidejű második beküldés ága új: az <code>INSERT withdrawal_requests</code> a <code>(user_id, stripe_subscription_id)</code> unique megszorításon elbukik, és <strong>+1 MySQL <code>SELECT withdrawal_requests</code></strong> (írási kapcsolaton) adja vissza a már rögzített nyilatkozatot, lemondás, visszautalás és értesítés nélkül.</li>
<li><strong>Bejelentkezett user + profil (+ régió) egy Redis-körben</strong> (<code>App\Support\PrefetchingUserProvider</code>, számolt, nem újramért): a session-ből feloldott user betöltésekor a provider egyetlen <code>MGET auth_user:{id}, profile:{id}[, user_region:{id}]</code>-et futtat, és az eredményt a <code>Cache::memo()</code>-ba teszi; az <code>EnsureProfileIsComplete</code>, az <code>EnsureRegionSwitchCooldown</code> és a navbar-avatar innen olvas. A kulcsokat csak akkor olvassa előre, ha az adott middleware az útvonalon lefut (a háttér poll-/heartbeat-végpontokon marad az egyetlen <code>GET auth_user:{id}</code>). Hatás élesben minden profil-kapus, bejelentkezett webes kérésen: <strong>−1 Redis-kör</strong> (meleg cache: 4 helyett 3; ha az <code>APP_REGION</code> be van állítva: 5 helyett 3). A lenti útvonal-táblák még a régi műveletsort mutatják (külön <code>GET auth_user:{id}</code> és <code>MGET profile:{id}</code>), ezért az „Össz. I/O” az érintett útvonalakon élesben 1-gyel kevesebb.</li>
<li><strong><code>POST /location</code>, kattintásra induló küldés</strong> (Discover „Helyzet megosztása" gomb, a kapcsoló bekapcsolása; <code>explicit=1</code>, számolt, nem újramért): a cache helyett <strong>+1 PostgreSQL <code>SELECT user_locations</code></strong> a writeren, hogy egy elavult cache-bejegyzés ne nyelje el a küldést. A háttér-heartbeat (<code>explicit</code> nélkül) változatlan: meleg cache mellett 0 Postgres.</li>
<li><strong>Regisztráció (<code>POST /register/social/complete</code>, <code>POST /register/phone/complete</code>)</strong> (számolt, nem újramért): a nem és a születési dátum a regisztrációkor azonnal a <code>Profile</code>-ba kerül: <strong>+1 MySQL <code>INSERT profiles</code></strong> és a profil audit-jobja, a session-be írt születési dátum helyett. A regisztráció utáni első oldalbetöltés így nem a profil-oldalra irányít, hanem a kért oldalra (ott még nincs profil-cache: a profil-kapu 1 <code>SELECT profiles</code> + cache-írás), kivéve ha a profilkép még hiányzik (lásd a következő pontot). A jelszavas <code>POST /register</code> ezzel szemben <strong>nem ír profilt</strong>: a user profil nélkül jön létre (−1 MySQL <code>INSERT profiles</code> és −1 audit-job a korábbihoz képest), a profil az onboarding első lépésén keletkezik.</li>
<li><strong>Onboarding (<code>GET /onboarding/details</code>, <code>POST /onboarding/details</code>, <code>GET /onboarding/avatar</code>, új útvonalak; az <code>EnsureProfileIsComplete</code> változása)</strong> (számolt, nem újramért): a három <code>GET</code> a profilt az <code>$user->profile</code> kapcsolaton át tölti (a profil-cache csak olvasásra szánt, nyers példány): <strong>+1 MySQL <code>SELECT profiles</code></strong> oldalanként, a kapu cache-olvasásán felül. Ez csak az onboarding alatt (és az avatar-oldal egyszeri megnyitásakor) fut. A <code>POST /onboarding/details</code> <strong>+1 MySQL <code>UPDATE users</code></strong> (becenév) és <strong>+1 <code>INSERT profiles</code></strong> (nem, születési dátum) a profil audit-jobjával és a profil-cache törlésével (<code>DEL profile:{id}</code>); saját throttle-számlálót kap (<code>throttle.light:30,10,onboarding-details</code>). A profilkép mentése a meglévő <code>POST /profile/avatar</code> és <code>/profile/avatar/illustrated</code> végpontokon megy, azok I/O-ja nem változott. Az <code>EnsureProfileIsComplete</code> a profilképet is ellenőrzi (<code>Profile::hasAvatar()</code>), de ugyanabból a profil-cache-ből: új olvasás nincs.</li>
<li><strong>Felfedezés szűrő (<code>PUT /discover/filter</code>, új útvonal; <code>GET /discover/list</code> és <code>GET /discover</code> változása)</strong> (számolt, nem újramért): a szűrő mentése 1 MySQL <code>SELECT profiles</code> + <code>UPDATE profiles</code>, a profil audit-jobja és a profil-cache törlése (<code>DEL profile:{id}</code>). A <code>GET /discover/list</code> és a <code>GET /discover</code> a szűrőt a profil-cache-ből olvassa, amit amúgy is olvasnak: <strong>új Redis- vagy MySQL-művelet nincs</strong>. A kor-szűrő a meglévő MySQL-lekérdezés <code>WHERE</code> feltétele, a távolság-szűrő a meglévő PostgreSQL-lekérdezésé (minimális távolságnál egy extra <code>NOT ST_DWithin</code> feltétel).</li>
<li><strong><code>GET /payment</code> és a checkout végpontok</strong> (számolt, nem újramért): a csomagválasztó eldönti, kérni kell-e az azonnali teljesítést (<code>WithdrawalRefundService::requiresImmediatePerformanceConsent()</code>). Ehhez nincs új lekérdezés: a user <code>billingAccount</code> kapcsolatát az ár-lokalizáció (<code>LocalizedPriceService::currencyForUser()</code>) már betölti, az ország->régió feloldás pedig a cache-elt <code>LegalCountry::getRegionsForCountries()</code>-ből jön. A <code>POST /payment/subscription</code> és <code>/payment/event-invite-subscription</code> fizetési rekordja (DynamoDB <code>PutItem</code>) két új mezőt kap, de ugyanazt az egy írást. A <code>checkout.session.completed</code> webhook rögzített kérésnél egy queue-olt levelet indít (<code>ImmediatePerformanceConfirmationNotification</code>), és a küldés jelölését (<code>immediate_performance_confirmation_sent_at</code>) a rekordra írja: <strong>+1 DynamoDB <code>PutItem</code></strong> csak azoknál a fizetéseknél, ahol van kérés (EU).</li>
<li><strong>Fióktörlés (<code>DELETE /account</code>, admin törlés)</strong> (számolt, nem újramért): a törlés kiegészült: <code>DELETE refresh_tokens</code>, <code>DELETE user_regions</code>, <code>SELECT + DELETE user_blocks</code> (és a tiltási lista cache-ek ürítése), <code>SELECT support_tickets</code> + <code>DELETE support_ticket_replies</code> + <code>DELETE support_tickets</code> (ha van jegy), a profil további mezőinek nullázása ugyanabban a <code>UPDATE profiles</code>-ban, a bejelentések és fellebbezések kitakarása (<code>SELECT user_reports</code> a bejelentői sorokra, soronként <code>UPDATE</code>, majd egy-egy <code>UPDATE user_reports</code>/<code>user_report_appeals</code>), a végén a <code>UserCacheClearingService::clear()</code> Redis-törlései. A háttérjob (<code>DeleteUserDynamoDataJob</code>) a push-tokeneket és az értesítéseket is törli (DynamoDB <code>Query</code> + <code>BatchWriteItem</code>). Ritka, egyszeri művelet.</li>
<li><strong><code>POST /profile/avatar/illustrated</code></strong> (számolt, nem újramért): saját throttle-számlálót kapott (<code>throttle.light:40,10,avatar-illustrated</code>, korábban a feltöltéssel/törléssel közös <code>avatar</code>, 10/10 perc), a Redis-kulcs <code>throttle:avatar-illustrated:{u|ip}{id}</code>. A tiltott (429) kérés <strong>+1 Redis <code>TTL</code></strong>-t futtat a <code>Retry-After</code> fejléc miatt (ez minden <code>throttle.light</code> végpontra igaz, csak a tiltott kérésnél).</li>
<li><strong><code>DELETE /account</code></strong> (számolt, nem újramért): kikerült a <code>password.confirm</code> middleware mögül, ezért a friss megerősítés nélküli kérés már nem 302 &rarr; <code>/password/confirm</code>, hanem lefut a törlés (302 &rarr; <code>/login</code>); a middleware session-olvasása is elmarad. A lenti útvonal-leírás Middleware sora és a 302 &rarr; <code>/password/confirm</code> ága a mérés idejét tükrözi.</li>
<li><strong><code>GET /email/verify/{id}/{hash}</code></strong> (számolt, nem újramért): a link csak a linkben szereplő fiókkal belépve aktivál. A linkbeli usert már nem tölti be: <strong>−1 MySQL <code>SELECT users</code></strong> (a belépett user a session-ből jön). Az 1. ág (vendég, 302 &rarr; <code>/login</code>) <strong>nem ír</strong>: elmarad az <code>UPDATE users</code>, az audit-job és a user-cache törlései, a session-be a visszatérési cím (<code>url.intended</code>) kerül. Új ág: másik fiókkal belépve 302 &rarr; <code>/home</code> írás nélkül. A belépett tulajdonos ága a régi 1. ág írásait futtatja.</li>
<li><strong>Session-érvénytelenítés (<code>EnsureSessionIsCurrent</code>, minden webes kérés; <code>RecordSessionLoginTime</code>, minden belépés)</strong> (számolt, nem újramért): a middleware a session-ből már betöltött user <code>sessions_invalidated_at</code> mezőjét veti össze a session <code>auth.logged_in_at</code> értékével: <strong>új I/O nincs</strong>. Érvénytelenített sessionnél kiléptet (session-csere, a „remember me" süti törlése), és a belépésre irányít (JSON-kérésre 401). A listener belépéskor egy session-kulcsot ír; a session a belépéskor amúgy is íródik.</li>
<li><strong>Aktiválatlan fiók átvétele (<code>POST /login/link/{token}</code>, <code>POST /password/reset</code>)</strong> (számolt, nem újramért): csak aktiválatlan fióknál, a régi aktiválás (<code>UPDATE users</code> + <code>Verified</code>) helyett <code>UnverifiedAccountClaimService::claim()</code>: <strong>+1 MySQL <code>SELECT social_accounts</code></strong> (provider-lista) és <strong>+1 <code>DELETE social_accounts</code></strong>, az <code>UPDATE users</code> több mezővel (jelszó, telefonszám, <code>pending_email</code>, <code>remember_token</code>, <code>sessions_invalidated_at</code>, <code>email_verified_at</code>), <strong>+1 <code>DELETE refresh_tokens</code></strong> és <strong>+1 audit-job</strong> (<code>unverified_account_claimed</code>). A jelszó-visszaállításnál az új jelszó egy második <code>UPDATE users</code>-ben kerül be. Aktivált fióknál nincs változás.</li>
<li><strong><code>GET /login/{provider}/callback</code></strong> (számolt, nem újramért): a meglévő fiók keresése (<code>SELECT users WHERE email = ?</code>) már akkor is lefut, ha a provider nem igazolta a címet; új címnél <strong>+1 MySQL <code>SELECT abuse_blocklist_entries</code></strong> (tiltólista); foglalt vagy tiltott címnél a válasz 302 &rarr; <code>/login</code>, a függő regisztráció session-írása nélkül. Aktiválatlan fióknál az átvétel írásai (lásd fent) is lefutnak.</li>
<li><strong><code>users:delete-unverified</code></strong> (új napi parancs, nem útvonal): egy MySQL <code>SELECT users</code> (aktiválatlan, 3 napnál régebbi, nem admin; <code>lazyById</code>), fiókonként egy <code>SELECT users</code> (frissítés) és a fióktörlés teljes műveletsora (lásd a <code>DELETE /account</code> sort).</li>
<li><strong><code>GET /account/phone</code>, <code>POST /account/phone</code>, <code>POST /account/phone/verify</code>, <code>DELETE /account/phone</code>, <code>DELETE /account/social/{socialAccount}</code></strong> (számolt, nem újramért): <code>password.confirm</code> middleware mögé kerültek. Új I/O nincs (a megerősítés ideje a sessionben van); friss megerősítés nélkül 302 &rarr; <code>/password/confirm</code>, a művelet nem fut le.</li>
<li><strong><code>POST /register/social/complete</code>, <code>POST /register/phone/complete</code></strong> (számolt, nem újramért): saját throttle-t kaptak (<code>throttle.light:5,1,social-complete</code> / <code>phone-complete</code>): <strong>+1 Redis-kör</strong> (a <code>throttle:…</code> számláló), a tiltott (429) kérésnél +1 <code>TTL</code>.</li>
<li><strong><code>POST /account/phone</code></strong> (számolt, nem újramért): a küldés előtt már nem keresi a számot más fióknál: <strong>−1 MySQL <code>SELECT users WHERE phone_hash = ?</code></strong>, és foglalt számra is kimegy az SMS; a foglaltságot a <code>POST /account/phone/verify</code> ellenőrzi (változatlanul).</li>
<li><strong><code>POST /register/social/complete</code>, <code>POST /register/phone/complete</code>: <code>Registered</code> esemény</strong> (számolt, nem újramért): a megerősítő levelet a keretrendszer listenere küldi (ugyanaz az egy queue-olt levél, mint eddig a közvetlen hívás), a session egy <code>ga_sign_up</code> kulccsal bővül. Új I/O nincs.</li>
<li><strong><code>POST /account/social/{provider}</code></strong> (új útvonal, nem mért): <code>password.confirm</code>, egy session-írás (az összekötés jelzése), majd 302 a providerhez - adatbázis-művelet nincs. <strong><code>GET /login/{provider}/callback</code></strong>: nincs többé <code>guest</code> middleware-je; belépett usernél az összekötés ága fut: a provider HTTP-hívásai (mint belépésnél), <code>SELECT social_accounts</code> (provider + azonosító), szükség esetén <code>SELECT</code> a user ugyanilyen providerű fiókjára és <code>INSERT social_accounts</code> az audit-jobbal.</li>
<li><strong>SMS-kód (<code>POST /login/phone</code>, <code>/login/phone/resend</code>, <code>/login/phone/verify</code>, <code>POST /account/phone</code>, <code>/account/phone/verify</code>; <code>GET /login/phone</code>)</strong> (számolt, nem újramért): a <code>phone_code:</code>, <code>phone_code_sent_at:</code> és <code>phone_code_attempts:</code> kulcsok a szám hash-e mellett a kérő azonosítóját is tartalmazzák (cél + a sessionben tárolt véletlen érték; az első kéréskor egy session-kulcs íródik, a session amúgy is íródik): a műveletek száma ugyanannyi. A küldés a telefonszám + IP szerinti napi limitet is nézi: <strong>+1 Redis <code>GET phone_code_daily_ip:{hash}:{ip-hash}</code></strong>, kiküldéskor <strong>+3</strong> (a <code>RateLimiter::hit()</code> két <code>EVAL</code>-ja és <code>INCRBY</code>-ja). Az újraküldés és a Fiók oldali küldés captchát kér (a beállított Turnstile-kulcsnál <strong>+1 HTTP-hívás</strong> a Cloudflare-hez) és <code>bot-block</code>-ot kapott.</li>
<li><strong><code>GET /compliance/history</code></strong> (számolt, nem újramért): az elfogadott dokumentumok &bdquo;Megnyitás&rdquo; linkjeihez <strong>+1 MySQL <code>SELECT legal_document_countries JOIN legal_countries</code></strong> (egyetlen <code>whereIn</code> a sorok dokumentum-azonosítóira, cache nélkül); a dokumentum nélküli előzményben nem fut le.</li>
</ul>
<h2>Hogyan készült a mérés</h2>
<ul>
<li><strong>Forrás:</strong> a teljes PHPUnit Feature-suite (1874 teszt; a nem admin útvonalakon 1010 mért HTTP-kérés) egy ideiglenes mérővel futott, ami kérésenként sorrendben rögzített minden SQL-t (MySQL és a <code>locations</code> PostgreSQL-kapcsolat, a tranzakciókkal), minden Redis-parancsot (kapcsolatonként, a pipeline-okat és a MULTI/EXEC-et egy körként), minden DynamoDB-hívást (táblával, indexszel, feltétellel, párhuzamossággal) és minden sorba állított jobot a job saját műveleteivel, a hívás forrásával (<code>fájl:sor</code>) és a futtató réteggel (middleware, controller, nézet, válasz utáni szakasz).</li>
<li><strong>Élethű tárolók:</strong> a mérés idejére a cache és a session a valódi Redis volt (mint élesben, nem a tesztek <code>array</code> store-ja), így a Redis-parancsok, a throttle Lua-szkriptjei, a zárak és a <code>MULTI/EXEC</code> pontosan látszanak. A DynamoDB a DynamoDB Local <code>_test</code> tábláival, a PostgreSQL a teszt-táblával futott. A MySQL helyén a tesztekben SQLite van: a lekérdezések száma és sorrendje ugyanaz, a szintaxis kicsit más.</li>
<li><strong>Kizárt kérések:</strong> 7 teszt a valódi Redis miatt elbukott (időutazós TTL-tesztek, pl. lejárt kód/link: a Redis a valós órát nézi), ezek kéréseit kihagytuk, hogy ne kerüljön félrecímkézett ág a táblázatba. A lejárt kódos/linkes ágak ezért nem szerepelnek; a többi ág (a sikeres is) mérve van.</li>
<li><strong>Fake-elt queue, levél, értesítés:</strong> ahol a teszt <code>Queue::fake()</code>/<code>Bus::fake()</code>/<code>Mail::fake()</code>/<code>Notification::fake()</code>-et használ, a fake-be került jobot/levelet/értesítést a mérő queue-pushként rögzítette (élesben ezek is a queue-ra mennek), de a workerben futó műveleteiket nem. Ahol egy ág csak azért rövidebb, mert a teszt fake-el (és van ugyanolyan kimenetelű teljesebb ág), azt az ágat nem mutatjuk.</li>
<li><strong>Kiegészítő mérés:</strong> a suite által nem hívott 4 útvonal (<code>GET /api</code>, <code>GET /up</code>, a süti-beleegyezés és a nyelvváltás) egy ideiglenes kiegészítő teszttel (6 teszt) lett mérve. A <code>GET /stripe/payment/{id}</code> (Cashier) nem mért, mert valódi Stripe API-hívást indítana; kódból: 1 Stripe API-hívás és 1 MySQL (<code>SELECT users WHERE stripe_id = ?</code>) a közös rétegeken túl.</li>
<li><strong>Újramérés:</strong> I/O-érintő változtatás (új lekérdezés, cache, middleware, job) után a számok elavulnak; amíg nincs újramérve, a változás a „Változások a mérés óta” listába kerül. Újraméréskor ugyanígy, a teljes Feature-suite-tal és valódi Redis cache/session mellett kell mérni, hogy az ágak és a miss/találat számok összevethetők maradjanak.</li>
</ul>
<h2>Hogyan olvasd</h2>
<ul>
<li><strong>Ág:</strong> egy útvonal mért kéréseit a futtatott műveletsoruk szerint csoportosítjuk; ahol eltér (pl. sikeres, validációs hiba, nincs match, más csomag), az külön ág. Minden ágnál egy példa-teszt neve jelzi, milyen helyzetet fed le. Az <strong>1. ág</strong> a legteljesebb sikeres ág (a legtöbb útvonal-specifikus műveletet futtató, nem 4xx/5xx válasz); ennek a teljes műveletsora szerepel, a többi ágnál az eltérés és az ág saját műveletei.</li>
<li><strong>Miss / találat:</strong> a számok <code>miss esetén / találat esetén</code> alakúak. A <strong>miss</strong> a hideg cache: a hiányzó adat lekérdezése az adatbázisból és visszaírása (SELECT + <code>SETEX</code>), és a memo-s kódnál a második olvasás is (a cache-írás törli a memót). A <strong>találat</strong> a meleg cache: csak a cache-olvasás fut. Egyetlen szám: a cache-állapot nem változtat rajta; <code>–</code> = nincs ilyen művelet. A konténer-lokális cache (<code>App\Support\NodeLocalCache</code>: a jogi kulcsok) hiánya külön jelölést kap: ez taszkonként legfeljebb 30 mp-enként fordul elő, a meleg számok ezt nem tartalmazzák.</li>
<li><strong>Tár-oszlopok:</strong> az útvonal-specifikus műveletek (a controller, a service-ek, a route model binding és a nézet műveletei), a közös rétegek és a throttle nélkül. A <strong>Queue</strong> a kérésben sorba állított jobok száma (élesben jobonként egy SQS <code>SendMessage</code>). A job saját műveletei a workerben futnak: a műveletsorban a job alatt, behúzva szerepelnek, a tár-oszlopokban nem.</li>
<li><strong>Össz. I/O:</strong> a kérés összes, a webfolyamatban futó I/O-köre: útvonal-specifikus műveletek + közös rétegek (session, bejelentkezett user, profil) + throttle + queue-pushok + tranzakció-körök (<code>BEGIN</code>/<code>COMMIT</code>), meleg cache-sel. A Redis pipeline és a <code>MULTI/EXEC</code> egy körnek számít. Ez a „B” vizsgálat fő mérőszáma.</li>
<li><strong>Írás:</strong> az útvonal-specifikus írások száma (INSERT/UPDATE/DELETE, Redis-írás, DynamoDB-írás). A <strong>reader/writer</strong> sor a MySQL és a PostgreSQL olvasásait bontja: a kapcsolatok <code>sticky</code> módban futnak, vagyis a kérés első írása után (és tranzakcióban) az olvasás is a writerre megy.</li>
<li><strong>Jelölések a műveletsorban:</strong> <em>(miss esetén)</em> csak cache-hiánykor fut; <em>(útvonal-paraméter)</em> route model binding; <em>(nézet)</em> a Blade-nézet renderelése közben fut; <em>(válasz után)</em> a válasz elküldése után, még a webfolyamatban; <em>(párhuzamosan az előzővel)</em> egyidejű DynamoDB-hívás; <em>(fő Redis)</em> / <em>(realtime Redis)</em> a nem cache Redis-kapcsolat (élesben külön ElastiCache-csoport). Zárójelben a hívás forrása (<code>fájl:sor</code>).</li>
<li><strong>Dinamikus kulcsok:</strong> <code>{id}</code>, <code>{hash}</code>, <code>{token}</code>, <code>{uuid}</code>, <code>{nap}</code>, <code>{hónap}</code>, <code>{session_id}</code> stb. A Redis-kulcsok a Laravel-előtag (<code>…-cache-</code>, <code>…-database-</code>) nélkül szerepelnek.</li>
</ul>
<h2>Éles és teszt közti eltérések</h2>
<p>Ezek a részek nem mérhetők a tesztkörnyezetben, ezért a számokba számítva (vagy külön jelölve) kerültek:</p>
<ul>
<li><strong>Bejelentkezett user:</strong> a tesztek többsége <code>actingAs()</code>-szal lép be, ilyenkor a user-cache (<code>PrefetchingUserProvider</code>) nem olvas. Élesben minden bejelentkezett webes kérés elején <strong>+1 Redis <code>GET auth_user:{id}</code></strong> (miss esetén + <code>SELECT users</code> + <code>SETEX</code>); a profil-kapus útvonalakon ez a profil <code>MGET</code>-jével egy körré olvad (lásd „Változások a mérés óta”). Az „Össz. I/O” az előbbit hozzászámolja, az összevonást még nem.</li>
<li><strong>Régió-ellenőrzés:</strong> a helyi <code>.env</code>-ben <code>APP_REGION=EU</code>, ezért a tesztekben futott; élesben az <code>APP_REGION</code> üres, a middleware nem csinál semmit. Az útvonalak számaiban és az „Össz. I/O”-ban nem szerepel (a közös rétegek táblázatában igen).</li>
<li><strong>Jogi elfogadások tárolója:</strong> a suite <code>LEGAL_COMPLIANCE_ACCEPTANCE_DRIVER=eloquent</code>-tel fut (MySQL <code>legal_acceptances</code>), élesben <code>dynamodb</code>. Az érintett útvonalakon (regisztrációk, <code>POST /compliance/accept</code>, <code>GET /compliance/history</code>, marketing-hozzájárulás) a <code>DynamoLegalAcceptanceFlowTest</code> a DynamoDB-s ágat is mérte, ezek külön ágként szerepelnek (<code>PutItem</code>/<code>Query legal_acceptances</code>); élesben ezek érvényesek a MySQL-es <code>INSERT</code>/<code>SELECT legal_acceptances</code> helyett.</li>
<li><strong>Külső API-napló:</strong> élesben a Stripe/Billingo-hívást indító kérés végén <strong>+1 DynamoDB <code>BatchWriteItem external_api_logs</code></strong> (25 bejegyzésenként), a <code>POST /stripe/webhook</code> minden kérésén is. A tesztekben ki van kapcsolva.</li>
<li><strong>Push:</strong> a tesztekben a <code>FIREBASE_CREDENTIALS</code> üres, ezért offline címzettnél a push-job csak a push-tesztek ágaiban látszik. Élesben offline címzettnek a chat-üzenet és az értesítés +1 presence-ellenőrzést és +1 queue-jobot jelent (lásd „booker-node: fut / nem fut”).</li>
<li><strong>Helyi cache és perzisztens kapcsolat:</strong> élesben a <code>local</code> store a konténer fájlrendszere (a tesztben array, tesztenként hideg), a Redis-kapcsolatok perzisztensek (<code>REDIS_PERSISTENT</code>), a Redis három csoportra oszlik (fő: session, számlálók, audit-puffer, zárak; cache: cache és throttle; realtime: presence és pub/sub).</li>
<li><strong>Queue:</strong> a tesztben <code>sync</code>, a job a kérésen belül fut le; élesben SQS, a job a workerben. A <code>dispatchSync()</code>-kal indított jobok élesben is a kérésben futnak, ezeket <em>(szinkron, a kérésben)</em> jelöli.</li>
</ul>
<h2>Közös rétegek</h2>
<p>Ezek minden kérésen futnak, az útvonal-specifikus számokon felül. Mért értékek (a tesztsuite összes webes kérésén).</p>
<h3>Web-csoport (<code>routes/web.php</code>)</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Réteg</th>
<th>Meleg cache (találat)</th>
<th>Hideg cache (miss)</th>
</tr>
</thead>
<tbody>
<tr>
<td>Session (<code>SESSION_DRIVER=redis</code>, fő Redis)</td>
<td>Redis 2: <code>GET {session_id}</code> a kérés elején, <code>SETEX</code> a végén (minden webes kérésen, vendégnél is)</td>
<td>ugyanaz; belépéskor/kilépéskor +1 <code>DEL</code> (session-azonosító csere)</td>
</tr>
<tr>
<td>Bejelentkezett user (user-cache)</td>
<td>Redis 1: <code>MGET auth_user:{id}, profile:{id}[, user_region:{id}]</code> (<code>PrefetchingUserProvider</code>: a profil- és a régió-kapu ebből a memóból olvas, ezért külön Redis-kört nem futtat). Ahol a profil-kapu nem fut (háttér-végpontok), csak <code>GET auth_user:{id}</code></td>
<td>Redis 2 + MySQL 1: az összevont <code>MGET</code>, <code>SELECT users</code>, <code>SETEX</code>. Vendégnél nincs</td>
</tr>
<tr>
<td>Jogi megfelelőség (<code>EnsureLegalCompliance</code>)</td>
<td>0: a két kulcs (<code>regions_for_countries</code>, <code>published_legal_document_versions:{ország}</code>) a konténer-lokális cache-ből jön</td>
<td>helyi cache-miss (taszkonként legfeljebb 30 mp-enként): Redis 2 <code>GET</code>; ha a Redisben sincs: + MySQL 2-3 (<code>legal_countries</code>, <code>legal_regions</code>, <code>legal_documents ⨝ …</code>) + Redis 2 <code>SETEX</code></td>
</tr>
<tr>
<td>Profil-teljesség (<code>EnsureProfileIsComplete</code>, navbar-avatar)</td>
<td>0 külön Redis: a profil az auth-user <code>MGET</code>-jéből jön (a navbar ugyanazt a memóból kapja). A háttér-végpontokon (jelvények, jelenlét, CSRF) és a chat JSON-végpontjain, valamint a <code>POST /location</code>-ön nem fut</td>
<td>Redis 1 + MySQL 1: <code>SELECT profiles</code>, <code>MULTI/EXEC SETEX</code> (az <code>MGET</code> az auth-user sorában van); utána a navbar még egy <code>MGET</code>-et futtat (a cache-írás törli a memót)</td>
</tr>
<tr>
<td>Régió-ellenőrzés (<code>EnsureRegionSwitchCooldown</code>)</td>
<td>0 külön Redis: a <code>user_region:{id}</code> az auth-user <code>MGET</code>-jében jön, csak ha az <code>APP_REGION</code> be van állítva (élesben ma üres: 0)</td>
<td>Redis 1 + MySQL 1: <code>SELECT user_regions</code> + <code>MULTI/EXEC SETEX</code>. A user első kérésén még <code>BEGIN</code>, <code>INSERT user_regions</code>, audit-job, <code>DEL</code>, <code>COMMIT</code></td>
</tr>
<tr>
<td>MFA-, felfüggesztés-, aktiválás-kapu</td>
<td>0 (a már betöltött user mezőit nézik)</td>
<td>0</td>
</tr>
<tr>
<td><strong>Összesen, bejelentkezve</strong></td>
<td><strong>Redis 3</strong> (az <code>APP_REGION</code> beállítva is 3), MySQL 0</td>
<td><strong>Redis 5</strong> + MySQL 2 (user és profil); helyi cache-miss esetén + Redis 2, Redis-miss esetén + MySQL 2-3 és Redis 2</td>
</tr>
<tr>
<td><strong>Összesen, vendég</strong></td>
<td>Redis 2 (session)</td>
<td>Redis 2 (session)</td>
</tr>
</tbody>
</table></div>
<p>Feltételesen futó extra műveletek (mért): ha a user hazatért az ideiglenes régióból (<code>EnsureLegalCompliance</code>): <code>UPDATE users SET temp_region_code</code> + audit-job + ugyanez a 3 <code>DEL</code>; hibánál/figyelmeztetésnél (<code>InterceptInternalErrors</code>, hibanapló-fék): Redis <code>GET</code>/<code>DEL error_reporter:log:skipped:{hash}</code>, <code>SELECT logged_events</code> + <code>INSERT</code>/<code>UPDATE</code>. A <code>/admin/*</code> kérések ugyanezeket a rétegeket kapják.</p>
<h3>Throttle</h3>
<p>Minden nem admin webes végpont a <code>throttle.light:X,Y,előtag</code>-ot használja: kérésenként <strong>1 Redis-kör</strong> (cache-csoport), egy Lua <code>EVAL</code> (<code>INCR</code>, az első találatnál <code>EXPIRE</code>), válasz-fejlécek nélkül; a middleware-prioritási listában a standard throttle mellett fut. A klasszikus, a Laravel <code>RateLimiter</code>-ével számoló throttle (<strong>5 Redis-kör</strong>: <code>GET</code> számláló, <code>EVAL</code> timer-kulcs, <code>EVAL</code> számláló-kulcs, <code>INCRBY</code>, a válasz után még egy <code>GET</code> az <code>X-RateLimit-Remaining</code> fejléchez) csak a mobil API named limiterein (<code>api-login</code>, <code>api-refresh</code>) és két admin végponton maradt. A belépés-zárolás, az MFA- és SMS-kísérletek kézi <code>RateLimiter</code>-hívásai ettől függetlenek. Minden throttle saját számlálót kap (lásd a <code>routes/web.php</code> kommentjét), kivéve a szándékosan közös <code>sms</code> és <code>login-link-send</code> csoportokat.</p>
<h3>Mobil API (<code>routes/api.php</code>)</h3>
<p>Nincs session. A <code>jwt.auth</code> a tokent memóriában ellenőrzi (<strong>0 MySQL, 0 Redis</strong>), a <code>jwt.auth:strict</code> (<code>logout</code>, <code>me</code>) ezen felül <strong>1 Redis <code>EXISTS jwt:blacklist:{uuid}</code></strong>-et futtat. A <code>/api/internal/*</code> végpontok közös titkot ellenőriznek (nincs I/O), a bejelentkezett-user rétegek nem futnak.</p>
<h2>booker-node: fut / nem fut</h2>
<p>A websocket a négy fő oldalon él (<code>/home</code>, <code>/discover</code>, <code>/chat</code>, <code>/matches</code>). Ha a websocket él, a böngésző nem polloz: a jelvényeket, a chatet és a jelenlétet a node eseményei frissítik. Ha nem él (a node nem fut, vagy a kapcsolat még nem jött létre), a kliens 45 mp-en belül, szórt késleltetéssel pollozásra vált. A pollozó végpontok óránkénti terhelését a „Terhelési rangsor” táblázata számolja.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th></th>
<th>Node fut, a websocket él</th>
<th>Node nem fut (vagy a websocket nem él)</th>
</tr>
</thead>
<tbody>
<tr>
<td>Jelenlét</td>
<td><code>POST /presence/heartbeat</code> nem hívódik, a node frissíti a Redis-tagot</td>
<td>90 mp-enként <code>POST /presence/heartbeat</code>: Redis <code>EVAL</code> (presence Lua), az első online-jelzéskor <code>PUBLISH</code></td>
</tr>
<tr>
<td>Olvasatlan-jelvények</td>
<td>lapbetöltéskor egyszer <code>GET /unread-counts</code> (mindkét jelvény), utána a node eseményei frissítik</td>
<td>30 mp-enként, látható lapon <code>GET /unread-counts</code>: a két számláló egy Redis <code>MGET</code>-tel, miss esetén DynamoDB-számolás + <code>SETEX</code> (a chat-számláló a legrégebbi olvasatlan üzenet lejártáig él)</td>
</tr>
<tr>
<td>Chat-oldal</td>
<td>oldalbetöltéskor <code>GET /chat/overview</code>, eseményre <code>GET /chat/{user}/messages</code></td>
<td>20 mp-enként <code>GET /chat/overview</code> és a nyitott beszélgetésre <code>GET /chat/{user}/messages?after=…</code></td>
</tr>
<tr>
<td>Üzenetküldés</td>
<td>2 <code>PUBLISH</code> (web- és app-csatorna) a címzett régiójának realtime Redisére egy pipeline-ban; ha mindkét osztály csatlakozva van, a node élőben továbbítja (mindkét <code>PUBLISH</code> ≥ 1), nincs push-job. Ha valamelyik osztály nincs csatlakozva (0): <code>ZSCORE</code>-pipeline a heartbeatekre, és a nem élő osztály platformjaira <code>SendChatPushJob</code></td>
<td>a <code>PUBLISH</code>-ek 0-t adnak; <code>ZSCORE</code>: a pollozó (HTTP-heartbeates) kliens osztálya élőnek számít, az nem kap push-t; a többi osztálynak <code>SendChatPushJob</code> (<code>external</code> queue, platformlistával)</td>
</tr>
<tr>
<td>Értesítések (új match, admin üzenet)</td>
<td>2 <code>PUBLISH</code> (web- és app-csatorna) → a node élőben kézbesíti; ahol egy osztály nincs csatlakozva (0), heartbeat-ellenőrzés után <code>SendNotificationPushJob</code> a nem élő osztály platformjaira</td>
<td>a <code>PUBLISH</code>-ek 0-t adnak; a nem pollozó osztály push-t kap, a pollozó a következő jelvény-lekérdezéskor látja</td>
</tr>
<tr>
<td>Websocket-csatlakozás</td>
<td><code>GET /chat/realtime-token</code> (a 15 perces token újrahasznosul): throttle, a matchelt ID-k cache-olvasása, a <code>presence:watchable:{id}</code> halmaz újraírása</td>
<td>nem hívódik</td>
</tr>
<tr>
<td>Belső végpontok</td>
<td>a node hívja: <code>/api/internal/errors/report</code> (a két <code>push-fallback</code> végpontot csak a régi node-verzió hívja, átmenetileg)</td>
<td>nem hívódnak</td>
</tr>
</tbody>
</table></div>
<h2 id="b-hatas">A „B” optimalizálás hatása</h2>
<p>A 2026-10-26-i első mérés (a <code>7f40d1a</code> kód) és a B-optimalizálás utáni újramérés összevetése, ugyanazzal a módszerrel. A változtatások: a két jelvény-poll egy végpontba vonása (<code>GET /unread-counts</code>), a profil-kapu elhagyása a chat JSON-végpontjain és a helyzet-heartbeaten, a chat-áttekintés és a Discover lista csoportos cache-olvasása, a chat olvasatlan-számláló élettartama a legrégebbi olvasatlan üzenet lejártáig, a lájk route model bindingjének és csomag-lekérdezésének elhagyása (csomag-cache), a páros műveletek kötegelése (presence-pipeline, egykörös kulcstörlés, kötegelt új-match értesítés), a csak <code>remember_token</code>-t cserélő mentés auditjának elhagyása, a klasszikus throttle-ok <code>throttle.light</code>-ra cserélése és néhány ritka útvonal duplikált olvasása.</p>
<h3 id="b-hatas-ora">Háttér-pollozás óránként (egy user, egy nyitott lap)</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Helyzet</th>
<th>Előtte: I/O-kör / óra</th>
<th>Utána: I/O-kör / óra</th>
<th>Változás</th>
</tr>
</thead>
<tbody>
<tr>
<td>booker-node nem fut (pollozás)</td>
<td>4206</td>
<td>2814</td>
<td>-1392 (-33%)</td>
</tr>
<tr>
<td>booker-node fut</td>
<td>154</td>
<td>138</td>
<td>-16 (-10%)</td>
</tr>
</tbody>
</table></div>
<p>A pollozó végpontok legdrágább sikeres ágával, meleg cache-sel számolva (lásd „Terhelési rangsor”). Ehhez jön még, hogy a chat olvasatlan-számlálója a pollozás alatt már nem jár le percenként (előtte kb. minden második jelvény-poll egy DynamoDB GSI-Query-t is futtatott).</p>
<h3 id="b-hatas-utvonal">Útvonalanként (1. ág, a kérés összes I/O-köre)</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Előtte (miss / találat)</th>
<th>Utána (miss / találat)</th>
<th>Változás (találat)</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-post-register-phone-complete"><code>POST /register/phone/complete</code></a></td>
<td>52 / 45</td>
<td>44 / 37</td>
<td>-8</td>
</tr>
<tr>
<td><a href="#r-post-subscription-withdrawal"><code>POST /subscription/withdrawal</code></a></td>
<td>42 / 37</td>
<td>36 / 31</td>
<td>-6</td>
</tr>
<tr>
<td><a href="#r-post-qr-accept-qrcode"><code>POST /qr/accept/{qrCode}</code></a></td>
<td>47 / 28</td>
<td>40 / 23</td>
<td>-5</td>
</tr>
<tr>
<td><a href="#r-post-users-user-block"><code>POST /users/{user}/block</code></a></td>
<td>32 / 24</td>
<td>27 / 19</td>
<td>-5</td>
</tr>
<tr>
<td><a href="#r-get-account-email-confirm-id-hash"><code>GET /account/email/confirm/{id}/{hash}</code></a></td>
<td>15</td>
<td>11</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-get-chat-overview"><code>GET /chat/overview</code></a></td>
<td>25 / 9</td>
<td>19 / 5</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-get-login-link-token"><code>GET /login/link/{token}</code></a></td>
<td>9</td>
<td>5</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-get-subscription-portal"><code>GET /subscription/portal</code></a></td>
<td>17 / 9</td>
<td>13 / 5</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-account-phone"><code>POST /account/phone</code></a></td>
<td>28 / 20</td>
<td>24 / 16</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-account-phone-verify"><code>POST /account/phone/verify</code></a></td>
<td>34</td>
<td>30</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-login-link"><code>POST /login/link</code></a></td>
<td>16</td>
<td>12</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-login-link-resend"><code>POST /login/link/resend</code></a></td>
<td>16</td>
<td>12</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-login-link-token"><code>POST /login/link/{token}</code></a></td>
<td>20</td>
<td>16</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-login-phone"><code>POST /login/phone</code></a></td>
<td>17</td>
<td>13</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-login-phone-resend"><code>POST /login/phone/resend</code></a></td>
<td>17</td>
<td>13</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-login-phone-verify"><code>POST /login/phone/verify</code></a></td>
<td>20</td>
<td>16</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-match-matcheduser-unmatch"><code>POST /match/{matchedUser}/unmatch</code></a></td>
<td>30 / 22</td>
<td>26 / 18</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-mfa-email"><code>POST /mfa/email</code></a></td>
<td>16 / 12</td>
<td>12 / 8</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-mfa-totp"><code>POST /mfa/totp</code></a></td>
<td>19 / 18</td>
<td>15 / 14</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-mfa-verify"><code>POST /mfa/verify</code></a></td>
<td>16</td>
<td>12</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-password-confirm-code"><code>POST /password/confirm/code</code></a></td>
<td>22 / 12</td>
<td>18 / 8</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-payment-event-invite-subscription"><code>POST /payment/event-invite-subscription</code></a></td>
<td>20 / 12</td>
<td>16 / 8</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-payment-one-time"><code>POST /payment/one-time</code></a></td>
<td>18 / 10</td>
<td>14 / 6</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-support-chat"><code>POST /support/chat</code></a></td>
<td>34 / 26</td>
<td>30 / 22</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-support-report"><code>POST /support/report</code></a></td>
<td>21 / 13</td>
<td>17 / 9</td>
<td>-4</td>
</tr>
<tr>
<td><a href="#r-post-match-matcheduser"><code>POST /match/{matchedUser}</code></a></td>
<td>41 / 28</td>
<td>39 / 25</td>
<td>-3</td>
</tr>
<tr>
<td><a href="#r-post-register-social-complete"><code>POST /register/social/complete</code></a></td>
<td>37 / 30</td>
<td>34 / 27</td>
<td>-3</td>
</tr>
<tr>
<td><a href="#r-get-appeal"><code>GET /appeal</code></a></td>
<td>15 / 12</td>
<td>13 / 10</td>
<td>-2</td>
</tr>
<tr>
<td><a href="#r-get-chat-unread"><code>GET /chat/unread</code></a></td>
<td>16 / 8</td>
<td>12 / 6</td>
<td>-2</td>
</tr>
<tr>
<td><a href="#r-get-discover-list"><code>GET /discover/list</code></a></td>
<td>26 / 11</td>
<td>24 / 9</td>
<td>-2</td>
</tr>
<tr>
<td><a href="#r-get-matches-list"><code>GET /matches/list</code></a></td>
<td>22 / 8</td>
<td>20 / 6</td>
<td>-2</td>
</tr>
<tr>
<td><a href="#r-post-payment-subscription"><code>POST /payment/subscription</code></a></td>
<td>29 / 21</td>
<td>27 / 19</td>
<td>-2</td>
</tr>
<tr>
<td><a href="#r-post-subscription-cancel"><code>POST /subscription/cancel</code></a></td>
<td>23 / 15</td>
<td>21 / 13</td>
<td>-2</td>
</tr>
<tr>
<td><a href="#r-post-subscription-refund"><code>POST /subscription/refund</code></a></td>
<td>39 / 31</td>
<td>37 / 29</td>
<td>-2</td>
</tr>
<tr>
<td><a href="#r-delete-users-user-block"><code>DELETE /users/{user}/block</code></a></td>
<td>9</td>
<td>8</td>
<td>-1</td>
</tr>
<tr>
<td><a href="#r-get-chat-realtime-token"><code>GET /chat/realtime-token</code></a></td>
<td>17 / 7</td>
<td>14 / 6</td>
<td>-1</td>
</tr>
<tr>
<td><a href="#r-get-chat-otheruserid-messages"><code>GET /chat/{otherUserId}/messages</code></a></td>
<td>9 / 7</td>
<td>6</td>
<td>-1</td>
</tr>
<tr>
<td><a href="#r-post-chat-otheruserid-read"><code>POST /chat/{otherUserId}/read</code></a></td>
<td>19 / 11</td>
<td>16 / 10</td>
<td>-1</td>
</tr>
<tr>
<td><a href="#r-post-location"><code>POST /location</code></a></td>
<td>17 / 9</td>
<td>14 / 8</td>
<td>-1</td>
</tr>
<tr>
<td><a href="#r-post-logout"><code>POST /logout</code></a></td>
<td>11</td>
<td>10</td>
<td>-1</td>
</tr>
<tr>
<td><a href="#r-get-notifications"><code>GET /notifications</code></a></td>
<td>16 / 7</td>
<td>18 / 7</td>
<td>+0</td>
</tr>
<tr>
<td><a href="#r-post-chat-otheruserid-messages"><code>POST /chat/{otherUserId}/messages</code></a></td>
<td>31 / 16</td>
<td>29 / 16</td>
<td>+0</td>
</tr>
</tbody>
</table></div>
<p>Megszűnt útvonal: <code>GET /chat/unread/count</code>, <code>GET /notifications/unread/count</code>. Új útvonal: <a href="#r-get-unread-counts"><code>GET /unread-counts</code></a>.</p>
<p>A két +0 sor: a <code>GET /notifications</code> a csomagot már cache-ből olvassa (melegen egy Redis GET a <code>subscriptions</code>-SELECT helyett, a körök száma azonos, de olcsóbb; hidegen +2 a feltöltés). A <code>POST /chat/{otherUserId}/messages</code> utána-mérésében a címzett régiójának olvasása (1 MGET, <code>RegionalRedis</code>) is szerepel, amit az előtte-mérésben a teszt előkészítése már a memóba töltött; azonos alapon −1 (elmaradt a profil-kapu).</p>
<h2 id="terheles">Terhelési rangsor (a „B” optimalizáláshoz)</h2>
<p>Ez a szakasz a mért számokból rangsorol, javaslat nélkül: hol a legtöbb I/O-kör kérésenként, és mely háttér-végpontok szorozzák fel ezt a hívásaik gyakoriságával. Az „I/O-kör” itt a webfolyamatban futó összes MySQL-, PostgreSQL-, Redis- és DynamoDB-hívás (pipeline/MULTI egy körnek számít) plusz a queue-pushok, a közös rétegekkel együtt; a workerben futó jobok műveletei nélkül.</p>
<h3 id="terheles-hatter">Háttérben, időzítve hívott végpontok</h3>
<p>A böngésző a felhasználó kattintása nélkül, időzítve hívja őket (lásd a „booker-node: fut / nem fut” szakaszt). Az óránkénti szám egy folyamatosan nyitott lappal számol; több lap esetén a lapok számával szorzódik. Meleg cache-sel számolva.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Mikor hívódik</th>
<th>I/O-kör / kérés</th>
<th>Ebből MySQL / PG / Redis / DynamoDB / Queue (legdrágább ág)</th>
<th>Hívás / óra / user (node fut)</th>
<th>Hívás / óra / user (node nem fut)</th>
<th>I/O-kör / óra / user (fut / nem fut)</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-get-chat-otheruserid-messages"><code>GET /chat/{otherUserId}/messages</code></a></td>
<td>beszélgetés megnyitásakor, eseményre, és 20 mp-enként a nyitott beszélgetésre, ha a websocket nem él</td>
<td>5–6</td>
<td>0 / 0 / 4 / 2 / 0</td>
<td>0</td>
<td>180</td>
<td>0 / 900–1080</td>
</tr>
<tr>
<td><a href="#r-get-chat-overview"><code>GET /chat/overview</code></a></td>
<td>a /chat oldalon betöltéskor, és 20 mp-enként, ha a websocket nem él</td>
<td>4–5</td>
<td>0 / 0 / 4 / 1 / 0</td>
<td>0</td>
<td>180</td>
<td>0 / 720–900</td>
</tr>
<tr>
<td><a href="#r-get-unread-counts"><code>GET /unread-counts</code></a></td>
<td>lapbetöltéskor, és 30 mp-enként látható lapon, ha a websocket nem él (mindkét navbar-jelvény egy kérésben)</td>
<td>4</td>
<td>0 / 0 / 4 / 0 / 0</td>
<td>0</td>
<td>120</td>
<td>0 / 480</td>
</tr>
<tr>
<td><a href="#r-post-presence-heartbeat"><code>POST /presence/heartbeat</code></a></td>
<td>90 mp-enként, minden nyitott lapon, ha a websocket nem él</td>
<td>5–6</td>
<td>0 / 0 / 6 / 0 / 0</td>
<td>0</td>
<td>40</td>
<td>0 / 200–240</td>
</tr>
<tr>
<td><a href="#r-post-location"><code>POST /location</code></a></td>
<td>5 percenként, helymeghatározási engedéllyel, bejelentkezett oldalakon</td>
<td>5–8</td>
<td>0 / 2 / 6 / 0 / 0</td>
<td>12</td>
<td>12</td>
<td>60–96 / 60–96</td>
</tr>
<tr>
<td><a href="#r-get-csrf-heartbeat"><code>GET /csrf-heartbeat</code></a></td>
<td>10 percenként, minden nyitott lapon</td>
<td>3</td>
<td>0 / 0 / 3 / 0 / 0</td>
<td>6</td>
<td>6</td>
<td>18 / 18</td>
</tr>
<tr>
<td><a href="#r-get-chat-realtime-token"><code>GET /chat/realtime-token</code></a></td>
<td>websocket-csatlakozáskor a 4 fő oldalon (a 15 perces token újrahasznosul)</td>
<td>6</td>
<td>0 / 0 / 6 / 0 / 0</td>
<td>4</td>
<td>0</td>
<td>24 / 0</td>
</tr>
<tr>
<td><a href="#r-get-payment-status"><code>GET /payment/status</code></a></td>
<td>2 mp-enként a fizetés-sikeres oldalon, amíg a fizetés függőben van</td>
<td>5</td>
<td>0 / 0 / 4 / 1 / 0</td>
<td>–</td>
<td>–</td>
<td>– / –</td>
</tr>
<tr>
<td><a href="#r-get-up"><code>GET /up</code></a></td>
<td>a load balancer health-checkje, taszkonként néhány mp-enként (nem userhez kötött)</td>
<td>0</td>
<td>0 / 0 / 0 / 0 / 0</td>
<td>–</td>
<td>–</td>
<td>– / –</td>
</tr>
</tbody>
</table></div>
<p>Ahol az I/O-kör tartomány (pl. <code>4–9</code>), ott a sikeres ágak eltérnek: az alsó érték a legolcsóbb (pl. helyzet-heartbeat írás nélkül), a felső a legdrágább sikeres ág (pl. pozíció-írással).</p>
<h3 id="terheles-top">A legtöbb I/O-kört futtató kérések</h3>
<p>Útvonalanként a legdrágább mért ág (bármelyik ág, nem csak a sikeres), a közös rétegekkel. A tár-oszlopok itt a közös rétegeket és a throttle-t is tartalmazzák.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Ág</th>
<th>Össz. I/O (miss / találat)</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Workerben</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-post-subscription-withdrawal"><code>POST /subscription/withdrawal</code></a></td>
<td>#2 átirányítás (302) → <code>/subscription</code> <em>(hibaág: a tesztben hiba naplózódott)</em></td>
<td>44 / 39</td>
<td>21 / 19</td>
<td>–</td>
<td>9 / 6</td>
<td>1</td>
<td>8</td>
<td>30</td>
</tr>
<tr>
<td><a href="#r-post-register-phone-complete"><code>POST /register/phone/complete</code></a></td>
<td>#1 átirányítás (302) → <code>/home</code></td>
<td>44 / 37</td>
<td>16 / 13</td>
<td>–</td>
<td>20 / 16</td>
<td>–</td>
<td>6</td>
<td>11</td>
</tr>
<tr>
<td><a href="#r-delete-account"><code>DELETE /account</code></a></td>
<td>#3 átirányítás (302) → <code>/login</code></td>
<td>40 / 32</td>
<td>21 / 18</td>
<td>1</td>
<td>15 / 10</td>
<td>–</td>
<td>2</td>
<td>–</td>
</tr>
<tr>
<td><a href="#r-get-account-export"><code>GET /account/export</code></a></td>
<td>#1 sikeres (200)</td>
<td>40 / 30</td>
<td>17 / 13</td>
<td>–</td>
<td>11 / 5</td>
<td>10</td>
<td>1</td>
<td>2</td>
</tr>
<tr>
<td><a href="#r-post-qr-accept-qrcode"><code>POST /qr/accept/{qrCode}</code></a></td>
<td>#1 átirányítás (302) → <code>/matches</code></td>
<td>40 / 23</td>
<td>8 / 1</td>
<td>–</td>
<td>29 / 19</td>
<td>2</td>
<td>–</td>
<td>–</td>
</tr>
<tr>
<td><a href="#r-post-billing"><code>POST /billing</code></a></td>
<td>#2 átirányítás (302) → <code>/payment</code> <em>(hibaág: a tesztben hiba naplózódott)</em></td>
<td>39 / 34</td>
<td>14 / 12</td>
<td>–</td>
<td>14 / 11</td>
<td>1</td>
<td>3</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-post-match-matcheduser"><code>POST /match/{matchedUser}</code></a></td>
<td>#1 sikeres (200), átirányítás (302) → <code>/chat</code></td>
<td>39 / 25</td>
<td>7 / 2</td>
<td>1</td>
<td>25 / 17</td>
<td>5 / 4</td>
<td>–</td>
<td>–</td>
</tr>
<tr>
<td><a href="#r-post-subscription-refund"><code>POST /subscription/refund</code></a></td>
<td>#1 átirányítás (302) → <code>/subscription</code></td>
<td>37 / 29</td>
<td>16 / 13</td>
<td>–</td>
<td>11 / 6</td>
<td>1</td>
<td>6</td>
<td>10</td>
</tr>
<tr>
<td><a href="#r-post-register-social-complete"><code>POST /register/social/complete</code></a></td>
<td>#1 átirányítás (302) → <code>/home</code></td>
<td>34 / 27</td>
<td>11 / 8</td>
<td>–</td>
<td>17 / 13</td>
<td>–</td>
<td>6</td>
<td>10</td>
</tr>
<tr>
<td><a href="#r-post-register"><code>POST /register</code></a></td>
<td>#1 átirányítás (302) → <code>/home</code></td>
<td>33 / 26</td>
<td>9 / 6</td>
<td>–</td>
<td>19 / 15</td>
<td>–</td>
<td>5</td>
<td>9</td>
</tr>
<tr>
<td><a href="#r-post-account-phone-verify"><code>POST /account/phone/verify</code></a></td>
<td>#1 átirányítás (302) → <code>/account</code></td>
<td>30</td>
<td>7</td>
<td>–</td>
<td>18</td>
<td>–</td>
<td>2</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-post-support-chat"><code>POST /support/chat</code></a></td>
<td>#1 sikeres (200) <em>(hibaág: a tesztben hiba naplózódott)</em></td>
<td>30 / 22</td>
<td>10 / 7</td>
<td>–</td>
<td>15 / 10</td>
<td>–</td>
<td>–</td>
<td>–</td>
</tr>
<tr>
<td><a href="#r-post-chat-otheruserid-messages"><code>POST /chat/{otherUserId}/messages</code></a></td>
<td>#1 sikeres (201)</td>
<td>29 / 16</td>
<td>4 / 0</td>
<td>–</td>
<td>18 / 10</td>
<td>6 / 5</td>
<td>–</td>
<td>–</td>
</tr>
<tr>
<td><a href="#r-delete-account-marketing-consent"><code>DELETE /account/marketing-consent</code></a></td>
<td>#1 átirányítás (302) → <code>/account</code></td>
<td>28 / 19</td>
<td>8 / 4</td>
<td>–</td>
<td>16 / 11</td>
<td>–</td>
<td>3</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-get-subscription"><code>GET /subscription</code></a></td>
<td>#2 sikeres (200) <em>(hibaág: a tesztben hiba naplózódott)</em></td>
<td>28 / 19</td>
<td>11 / 8</td>
<td>–</td>
<td>12 / 6</td>
<td>–</td>
<td>–</td>
<td>–</td>
</tr>
<tr>
<td><a href="#r-post-payment-subscription"><code>POST /payment/subscription</code></a></td>
<td>#1 átirányítás (302) → <code>/payment</code></td>
<td>27 / 19</td>
<td>10 / 7</td>
<td>–</td>
<td>11 / 6</td>
<td>1</td>
<td>2</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-post-users-user-block"><code>POST /users/{user}/block</code></a></td>
<td>#1 átirányítás (302) → <code>/home</code></td>
<td>27 / 19</td>
<td>6 / 3</td>
<td>–</td>
<td>13 / 8</td>
<td>4</td>
<td>1</td>
<td>2</td>
</tr>
<tr>
<td><a href="#r-post-match-matcheduser-unmatch"><code>POST /match/{matchedUser}/unmatch</code></a></td>
<td>#1 átirányítás (302) → <code>/matches</code></td>
<td>26 / 18</td>
<td>4 / 1</td>
<td>–</td>
<td>12 / 7</td>
<td>7</td>
<td>2</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-post-subscription-cancel"><code>POST /subscription/cancel</code></a></td>
<td>#2 átirányítás (302) → <code>/subscription</code> <em>(hibaág: a tesztben hiba naplózódott)</em></td>
<td>25 / 17</td>
<td>9 / 6</td>
<td>–</td>
<td>11 / 6</td>
<td>–</td>
<td>–</td>
<td>–</td>
</tr>
<tr>
<td><a href="#r-post-account-phone"><code>POST /account/phone</code></a></td>
<td>#1 átirányítás (302) → <code>/account/phone</code></td>
<td>24 / 16</td>
<td>4 / 1</td>
<td>–</td>
<td>18 / 13</td>
<td>–</td>
<td>1</td>
<td>2</td>
</tr>
<tr>
<td><a href="#r-get-discover-list"><code>GET /discover/list</code></a></td>
<td>#1 sikeres (200)</td>
<td>24 / 9</td>
<td>5 / 1</td>
<td>1</td>
<td>15 / 6</td>
<td>2 / 0</td>
<td>–</td>
<td>–</td>
</tr>
<tr>
<td><a href="#r-patch-profile"><code>PATCH /profile</code></a></td>
<td>#1 átirányítás (302) → <code>/profile</code></td>
<td>22 / 14</td>
<td>6 / 3</td>
<td>–</td>
<td>13 / 8</td>
<td>–</td>
<td>2</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-get-qr-invite"><code>GET /qr/invite</code></a></td>
<td>#1 sikeres (200)</td>
<td>22 / 10</td>
<td>4 / 0</td>
<td>–</td>
<td>17 / 9</td>
<td>–</td>
<td>–</td>
<td>–</td>
</tr>
<tr>
<td><a href="#r-post-api-v1-auth-refresh"><code>POST /api/v1/auth/refresh</code></a></td>
<td>#2 nincs hitelesítve (401) <em>(hibaág: a tesztben hiba naplózódott)</em></td>
<td>20</td>
<td>7</td>
<td>–</td>
<td>7</td>
<td>–</td>
<td>–</td>
<td>–</td>
</tr>
<tr>
<td><a href="#r-post-compliance-accept"><code>POST /compliance/accept</code></a></td>
<td>#1 átirányítás (302) → <code>/home</code></td>
<td>20 / 15</td>
<td>5 / 3</td>
<td>–</td>
<td>11 / 8</td>
<td>–</td>
<td>3</td>
<td>6</td>
</tr>
</tbody>
</table></div>
<h2 id="mintazatok">Mért mintázatok (a „B” optimalizáláshoz)</h2>
<p>Automatikusan kigyűjtött jellemzők a mért nyomvonalakból. Nem minősítenek: egy ismétlés lehet szándékos, egy GET-beli írás lehet szükséges. A „B” vizsgálat innen indulhat.</p>
<h3 id="minta-ismetles">Ugyanaz a művelet többször egy kérésen belül</h3>
<p>A kérés (meleg cache, worker és session nélkül) ugyanazt a normalizált lekérdezést/parancsot legalább kétszer futtatja. Ez lehet szándékos (pl. írás utáni újraolvasás, más paraméterrel futó azonos alakú lekérdezés), vagy megspórolható ismétlés.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Ág</th>
<th>Művelet</th>
<th>Hányszor</th>
<th>Forrás</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-get-account-export"><code>GET /account/export</code></a></td>
<td>#1</td>
<td>DynamoDB <code>Query audit_logs</code></td>
<td>7</td>
<td>app/Services/AuditLogService.php:44</td>
</tr>
<tr>
<td><a href="#r-post-register-phone-complete"><code>POST /register/phone/complete</code></a></td>
<td>#1</td>
<td>Redis <code>DEL auth_user:{id}</code></td>
<td>3</td>
<td>app/Models/User.php:327</td>
</tr>
<tr>
<td><a href="#r-post-register-phone-complete"><code>POST /register/phone/complete</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_name_cache:{id}</code></td>
<td>3</td>
<td>app/Models/User.php:328</td>
</tr>
<tr>
<td><a href="#r-post-register-phone-complete"><code>POST /register/phone/complete</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_suspended_cache:{id}</code></td>
<td>3</td>
<td>app/Models/User.php:329</td>
</tr>
<tr>
<td><a href="#r-delete-account"><code>DELETE /account</code></a></td>
<td>#3</td>
<td>Redis <code>DEL auth_user:{id}</code></td>
<td>2</td>
<td>app/Models/User.php:327<br>app/Listeners/RemoveUserFromCacheOnLogout.php:25</td>
</tr>
<tr>
<td><a href="#r-delete-account-marketing-consent"><code>DELETE /account/marketing-consent</code></a></td>
<td>#1</td>
<td>Redis <code>DEL auth_user:{id}</code></td>
<td>2</td>
<td>app/Models/User.php:327</td>
</tr>
<tr>
<td><a href="#r-delete-account-marketing-consent"><code>DELETE /account/marketing-consent</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_name_cache:{id}</code></td>
<td>2</td>
<td>app/Models/User.php:328</td>
</tr>
<tr>
<td><a href="#r-delete-account-marketing-consent"><code>DELETE /account/marketing-consent</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_suspended_cache:{id}</code></td>
<td>2</td>
<td>app/Models/User.php:329</td>
</tr>
<tr>
<td><a href="#r-get-email-verify-id-hash"><code>GET /email/verify/{id}/{hash}</code></a></td>
<td>#1</td>
<td>Redis <code>GET email-verification-verify{hash}</code></td>
<td>2</td>
<td></td>
</tr>
<tr>
<td><a href="#r-get-qr-accept-qrcode"><code>GET /qr/accept/{qrCode}</code></a></td>
<td>#1</td>
<td>Redis <code>MGET profile:{id}</code></td>
<td>2</td>
<td>app/Models/Concerns/CachedByUserId.php:62</td>
</tr>
<tr>
<td><a href="#r-post-account-phone-verify"><code>POST /account/phone/verify</code></a></td>
<td>#1</td>
<td>Redis <code>DEL auth_user:{id}</code></td>
<td>2</td>
<td>app/Models/User.php:327</td>
</tr>
<tr>
<td><a href="#r-post-account-phone-verify"><code>POST /account/phone/verify</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_name_cache:{id}</code></td>
<td>2</td>
<td>app/Models/User.php:328</td>
</tr>
<tr>
<td><a href="#r-post-account-phone-verify"><code>POST /account/phone/verify</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_suspended_cache:{id}</code></td>
<td>2</td>
<td>app/Models/User.php:329</td>
</tr>
<tr>
<td><a href="#r-post-api-v1-auth-login"><code>POST /api/v1/auth/login</code></a></td>
<td>#1</td>
<td>Redis <code>GET {hash}</code></td>
<td>2</td>
<td></td>
</tr>
<tr>
<td><a href="#r-post-api-v1-auth-login"><code>POST /api/v1/auth/login</code></a></td>
<td>#4</td>
<td>Redis <code>GET api_login:{email}|{ip}:timer</code></td>
<td>2</td>
<td>app/Http/Requests/ApiLoginRequest.php:101<br>app/Http/Requests/ApiLoginRequest.php:108</td>
</tr>
<tr>
<td><a href="#r-post-api-v1-auth-refresh"><code>POST /api/v1/auth/refresh</code></a></td>
<td>#1</td>
<td>Redis <code>GET {hash}</code></td>
<td>2</td>
<td></td>
</tr>
<tr>
<td><a href="#r-post-api-v1-auth-refresh"><code>POST /api/v1/auth/refresh</code></a></td>
<td>#8</td>
<td>Redis <code>GET {hash}:timer</code></td>
<td>2</td>
<td></td>
</tr>
<tr>
<td><a href="#r-post-api-internal-chat-push-fallback"><code>POST /api/internal/chat/push-fallback</code></a></td>
<td>#1</td>
<td>Redis <code>GET auth_user:{id}</code></td>
<td>2</td>
<td>app/Models/User.php:253</td>
</tr>
<tr>
<td><a href="#r-post-chat-otheruserid-messages"><code>POST /chat/{otherUserId}/messages</code></a></td>
<td>#1</td>
<td>Redis <code>MGET user_region:{id}</code></td>
<td>2</td>
<td>app/Models/Concerns/CachedByUserId.php:62</td>
</tr>
<tr>
<td><a href="#r-post-chat-otheruserid-messages"><code>POST /chat/{otherUserId}/messages</code></a></td>
<td>#1</td>
<td>DynamoDB <code>UpdateItem matches (feltételes)</code></td>
<td>2</td>
<td>app/Models/DynamoUserMatch.php:284<br>app/Models/DynamoUserMatch.php:285</td>
</tr>
<tr>
<td><a href="#r-post-chat-otheruserid-read"><code>POST /chat/{otherUserId}/read</code></a></td>
<td>#1</td>
<td>DynamoDB <code>UpdateItem matches (feltételes)</code></td>
<td>2</td>
<td>app/Models/DynamoUserMatch.php:284<br>app/Models/DynamoUserMatch.php:285</td>
</tr>
<tr>
<td><a href="#r-post-compliance-accept"><code>POST /compliance/accept</code></a></td>
<td>#1</td>
<td>MySQL <code>INSERT legal_acceptances</code></td>
<td>2</td>
<td>app/Repositories/EloquentLegalAcceptanceRepository.php:93</td>
</tr>
<tr>
<td><a href="#r-post-compliance-accept"><code>POST /compliance/accept</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_acceptance:{id}</code></td>
<td>2</td>
<td>app/Repositories/EloquentLegalAcceptanceRepository.php:98</td>
</tr>
<tr>
<td><a href="#r-post-compliance-accept"><code>POST /compliance/accept</code></a></td>
<td>#2</td>
<td>DynamoDB <code>PutItem legal_acceptances</code></td>
<td>2</td>
<td>app/Repositories/DynamoLegalAcceptanceRepository.php:59</td>
</tr>
<tr>
<td><a href="#r-post-email-resend"><code>POST /email/resend</code></a></td>
<td>#1</td>
<td>Redis <code>GET email-verification-resend{hash}</code></td>
<td>2</td>
<td></td>
</tr>
<tr>
<td><a href="#r-post-login"><code>POST /login</code></a></td>
<td>#4</td>
<td>Redis <code>GET {email}|{ip}:timer</code></td>
<td>2</td>
<td></td>
</tr>
<tr>
<td><a href="#r-post-login-phone-resend"><code>POST /login/phone/resend</code></a></td>
<td>#2</td>
<td>Redis <code>GET phone_code_sent_at:{hash}{hash}</code></td>
<td>2</td>
<td>app/Services/PhoneCodeService.php:87</td>
</tr>
<tr>
<td><a href="#r-post-logout"><code>POST /logout</code></a></td>
<td>#1</td>
<td>Redis <code>DEL auth_user:{id}</code></td>
<td>2</td>
<td>app/Models/User.php:327<br>app/Listeners/RemoveUserFromCacheOnLogout.php:25</td>
</tr>
<tr>
<td><a href="#r-post-match-matcheduser"><code>POST /match/{matchedUser}</code></a></td>
<td>#1</td>
<td>Redis <code>MGET user_region:{id}</code></td>
<td>2</td>
<td>app/Models/Concerns/CachedByUserId.php:62</td>
</tr>
<tr>
<td><a href="#r-post-match-matcheduser-unmatch"><code>POST /match/{matchedUser}/unmatch</code></a></td>
<td>#1</td>
<td>DynamoDB <code>GetItem matches (erősen konzisztens)</code></td>
<td>2</td>
<td>app/Models/DynamoUserMatch.php:144<br>app/Models/DynamoUserMatch.php:151</td>
</tr>
<tr>
<td><a href="#r-post-match-matcheduser-unmatch"><code>POST /match/{matchedUser}/unmatch</code></a></td>
<td>#1</td>
<td>DynamoDB <code>DeleteItem matches</code></td>
<td>2</td>
<td>app/Models/DynamoUserMatch.php:148<br>app/Models/DynamoUserMatch.php:151</td>
</tr>
<tr>
<td><a href="#r-post-match-matcheduser-unmatch"><code>POST /match/{matchedUser}/unmatch</code></a></td>
<td>#1</td>
<td>DynamoDB <code>DeleteItem likes</code></td>
<td>2</td>
<td>app/Models/DynamoUserLike.php:204<br>app/Models/DynamoUserLike.php:205</td>
</tr>
<tr>
<td><a href="#r-post-mfa-verify"><code>POST /mfa/verify</code></a></td>
<td>#4</td>
<td>Redis <code>GET mfa:attempts:{id}:timer</code></td>
<td>2</td>
<td>app/Services/MfaService.php:91<br>app/Services/MfaService.php:96</td>
</tr>
<tr>
<td><a href="#r-post-password-confirm"><code>POST /password/confirm</code></a></td>
<td>#3</td>
<td>Redis <code>GET identity_confirmation:attempts:{id}:timer</code></td>
<td>2</td>
<td>app/Services/IdentityConfirmationCodeService.php:54<br>app/Services/IdentityConfirmationCodeService.php:59</td>
</tr>
<tr>
<td><a href="#r-post-password-email"><code>POST /password/email</code></a></td>
<td>#1</td>
<td>Redis <code>GET password-email{hash}</code></td>
<td>2</td>
<td></td>
</tr>
<tr>
<td><a href="#r-post-password-email"><code>POST /password/email</code></a></td>
<td>#4</td>
<td>Redis <code>GET password-email{hash}:timer</code></td>
<td>2</td>
<td></td>
</tr>
<tr>
<td><a href="#r-post-qr-accept-qrcode"><code>POST /qr/accept/{qrCode}</code></a></td>
<td>#1</td>
<td>Redis <code>PIPELINE [PUBLISH notify:user:{id}]</code></td>
<td>2</td>
<td>app/Services/UserNotificationService.php:142</td>
</tr>
<tr>
<td><a href="#r-post-register"><code>POST /register</code></a></td>
<td>#1</td>
<td>Redis <code>GET register{hash}</code></td>
<td>2</td>
<td></td>
</tr>
<tr>
<td><a href="#r-post-register"><code>POST /register</code></a></td>
<td>#1</td>
<td>MySQL <code>INSERT legal_acceptances</code></td>
<td>2</td>
<td>app/Repositories/EloquentLegalAcceptanceRepository.php:93</td>
</tr>
<tr>
<td><a href="#r-post-register"><code>POST /register</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_acceptance:{id}</code></td>
<td>2</td>
<td>app/Repositories/EloquentLegalAcceptanceRepository.php:98</td>
</tr>
<tr>
<td><a href="#r-post-register"><code>POST /register</code></a></td>
<td>#5</td>
<td>Redis <code>GET register{hash}:timer</code></td>
<td>2</td>
<td></td>
</tr>
<tr>
<td><a href="#r-post-register-phone-complete"><code>POST /register/phone/complete</code></a></td>
<td>#1</td>
<td>MySQL <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR expires_at &gt; ?) AND ki…</code></td>
<td>2</td>
<td>app/Services/AbuseBlocklistService.php:143</td>
</tr>
<tr>
<td><a href="#r-post-register-phone-complete"><code>POST /register/phone/complete</code></a></td>
<td>#1</td>
<td>MySQL <code>INSERT legal_acceptances</code></td>
<td>2</td>
<td>app/Repositories/EloquentLegalAcceptanceRepository.php:93</td>
</tr>
<tr>
<td><a href="#r-post-register-phone-complete"><code>POST /register/phone/complete</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_acceptance:{id}</code></td>
<td>2</td>
<td>app/Repositories/EloquentLegalAcceptanceRepository.php:98</td>
</tr>
<tr>
<td><a href="#r-post-register-social-complete"><code>POST /register/social/complete</code></a></td>
<td>#1</td>
<td>Redis <code>DEL auth_user:{id}</code></td>
<td>2</td>
<td>app/Models/User.php:327</td>
</tr>
<tr>
<td><a href="#r-post-register-social-complete"><code>POST /register/social/complete</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_name_cache:{id}</code></td>
<td>2</td>
<td>app/Models/User.php:328</td>
</tr>
<tr>
<td><a href="#r-post-register-social-complete"><code>POST /register/social/complete</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_suspended_cache:{id}</code></td>
<td>2</td>
<td>app/Models/User.php:329</td>
</tr>
<tr>
<td><a href="#r-post-register-social-complete"><code>POST /register/social/complete</code></a></td>
<td>#1</td>
<td>MySQL <code>INSERT legal_acceptances</code></td>
<td>2</td>
<td>app/Repositories/EloquentLegalAcceptanceRepository.php:93</td>
</tr>
<tr>
<td><a href="#r-post-register-social-complete"><code>POST /register/social/complete</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_acceptance:{id}</code></td>
<td>2</td>
<td>app/Repositories/EloquentLegalAcceptanceRepository.php:98</td>
</tr>
<tr>
<td><a href="#r-post-stripe-webhook"><code>POST /stripe/webhook</code></a></td>
<td>#2</td>
<td>Redis <code>DEL subscription_plan:default:{id}</code></td>
<td>2</td>
<td>app/Enums/Concerns/TieredPlan.php:121</td>
</tr>
<tr>
<td><a href="#r-post-stripe-webhook"><code>POST /stripe/webhook</code></a></td>
<td>#2</td>
<td>Redis <code>DEL subscription_plan:event_invites:{id}</code></td>
<td>2</td>
<td>app/Enums/Concerns/TieredPlan.php:121</td>
</tr>
<tr>
<td><a href="#r-post-subscription-refund"><code>POST /subscription/refund</code></a></td>
<td>#6</td>
<td>MySQL <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR expires_at &gt; ?) AND ki…</code></td>
<td>2</td>
<td>app/Services/AbuseBlocklistService.php:143</td>
</tr>
<tr>
<td><a href="#r-post-users-user-block"><code>POST /users/{user}/block</code></a></td>
<td>#1</td>
<td>DynamoDB <code>GetItem matches (erősen konzisztens)</code></td>
<td>2</td>
<td>app/Models/DynamoUserMatch.php:144<br>app/Models/DynamoUserMatch.php:151</td>
</tr>
<tr>
<td><a href="#r-post-users-user-block"><code>POST /users/{user}/block</code></a></td>
<td>#1</td>
<td>DynamoDB <code>DeleteItem likes</code></td>
<td>2</td>
<td>app/Models/DynamoUserLike.php:204<br>app/Models/DynamoUserLike.php:205</td>
</tr>
</tbody>
</table></div>
<h3 id="minta-ciklus">Az adatmennyiséggel skálázódó műveletek (N+1 jelöltek)</h3>
<p>Ugyanaz a művelet ugyanazon az útvonalon a tesztek különböző kéréseiben eltérő darabszámban futott (pl. 1 és 3 között): a darabszám valószínűleg a feldolgozott elemek (üzenetek, értesítések, partnerek, mentések) számával nő. A tesztek kis adatmennyiséggel dolgoznak, élesben a felső érték nagyobb lehet.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Művelet</th>
<th>Kérésenként mérve</th>
<th>Forrás</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-post-register-phone-complete"><code>POST /register/phone/complete</code></a></td>
<td>Redis <code>DEL auth_user:{id}</code></td>
<td>2–3× (2 kérésben)</td>
<td>app/Models/User.php:327</td>
</tr>
<tr>
<td><a href="#r-post-register-phone-complete"><code>POST /register/phone/complete</code></a></td>
<td>Redis <code>DEL user_name_cache:{id}</code></td>
<td>2–3× (2 kérésben)</td>
<td>app/Models/User.php:328</td>
</tr>
<tr>
<td><a href="#r-post-register-phone-complete"><code>POST /register/phone/complete</code></a></td>
<td>Redis <code>DEL user_suspended_cache:{id}</code></td>
<td>2–3× (2 kérésben)</td>
<td>app/Models/User.php:329</td>
</tr>
<tr>
<td><a href="#r-get-qr-accept-qrcode"><code>GET /qr/accept/{qrCode}</code></a></td>
<td>Redis <code>MGET profile:{id}</code></td>
<td>1–2× (2 kérésben)</td>
<td>app/Models/Concerns/CachedByUserId.php:62</td>
</tr>
<tr>
<td><a href="#r-post-account-phone-verify"><code>POST /account/phone/verify</code></a></td>
<td>Redis <code>DEL auth_user:{id}</code></td>
<td>1–2× (3 kérésben)</td>
<td>app/Models/User.php:327</td>
</tr>
<tr>
<td><a href="#r-post-account-phone-verify"><code>POST /account/phone/verify</code></a></td>
<td>Redis <code>DEL user_name_cache:{id}</code></td>
<td>1–2× (3 kérésben)</td>
<td>app/Models/User.php:328</td>
</tr>
<tr>
<td><a href="#r-post-account-phone-verify"><code>POST /account/phone/verify</code></a></td>
<td>Redis <code>DEL user_suspended_cache:{id}</code></td>
<td>1–2× (3 kérésben)</td>
<td>app/Models/User.php:329</td>
</tr>
<tr>
<td><a href="#r-post-api-v1-auth-refresh"><code>POST /api/v1/auth/refresh</code></a></td>
<td>Redis <code>GET {hash}</code></td>
<td>1–2× (37 kérésben)</td>
<td></td>
</tr>
<tr>
<td><a href="#r-post-api-internal-chat-push-fallback"><code>POST /api/internal/chat/push-fallback</code></a></td>
<td>Redis <code>SETEX auth_user:{id}</code></td>
<td>1–2× (2 kérésben)</td>
<td>app/Models/User.php:267</td>
</tr>
<tr>
<td><a href="#r-post-billing"><code>POST /billing</code></a></td>
<td>MySQL <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code></td>
<td>1–2× (3 kérésben)</td>
<td>app/Repositories/EloquentErrorRepository.php:15</td>
</tr>
<tr>
<td><a href="#r-post-billing"><code>POST /billing</code></a></td>
<td>MySQL <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code></td>
<td>1–2× (3 kérésben)</td>
<td>app/Repositories/EloquentLogRepository.php:15</td>
</tr>
<tr>
<td><a href="#r-post-billing"><code>POST /billing</code></a></td>
<td>Redis <code>GET error_reporter:log:skipped:{hash}</code></td>
<td>1–2× (3 kérésben)</td>
<td>app/Support/ErrorReporting/SignatureWriteThrottle.php:69</td>
</tr>
<tr>
<td><a href="#r-post-billing"><code>POST /billing</code></a></td>
<td>Redis <code>DEL error_reporter:log:skipped:{hash}</code></td>
<td>1–2× (3 kérésben)</td>
<td>app/Support/ErrorReporting/SignatureWriteThrottle.php:69</td>
</tr>
<tr>
<td><a href="#r-post-chat-otheruserid-messages"><code>POST /chat/{otherUserId}/messages</code></a></td>
<td>Redis <code>MGET user_region:{id}</code></td>
<td>1–2× (4 kérésben)</td>
<td>app/Models/Concerns/CachedByUserId.php:62</td>
</tr>
<tr>
<td><a href="#r-post-compliance-accept"><code>POST /compliance/accept</code></a></td>
<td>MySQL <code>INSERT legal_acceptances</code></td>
<td>1–2× (8 kérésben)</td>
<td>app/Repositories/EloquentLegalAcceptanceRepository.php:93</td>
</tr>
<tr>
<td><a href="#r-post-compliance-accept"><code>POST /compliance/accept</code></a></td>
<td>Redis <code>DEL user_acceptance:{id}</code></td>
<td>1–2× (9 kérésben)</td>
<td>app/Repositories/EloquentLegalAcceptanceRepository.php:98</td>
</tr>
<tr>
<td><a href="#r-post-login-link-resend"><code>POST /login/link/resend</code></a></td>
<td>Redis <code>GET login_link_sent_at:{hash}{hash}</code></td>
<td>1–2× (2 kérésben)</td>
<td>app/Services/LoginLinkService.php:75</td>
</tr>
<tr>
<td><a href="#r-post-login-phone-resend"><code>POST /login/phone/resend</code></a></td>
<td>Redis <code>GET phone_code_sent_at:{hash}{hash}</code></td>
<td>1–2× (2 kérésben)</td>
<td>app/Services/PhoneCodeService.php:87</td>
</tr>
<tr>
<td><a href="#r-post-password-confirm-code"><code>POST /password/confirm/code</code></a></td>
<td>Redis <code>GET identity_confirmation:sent_at:{id}</code></td>
<td>1–2× (7 kérésben)</td>
<td>app/Services/IdentityConfirmationCodeService.php:47</td>
</tr>
<tr>
<td><a href="#r-post-password-email"><code>POST /password/email</code></a></td>
<td>Redis <code>GET password-email{hash}</code></td>
<td>1–2× (16 kérésben)</td>
<td></td>
</tr>
<tr>
<td><a href="#r-post-register"><code>POST /register</code></a></td>
<td>Redis <code>GET register{hash}</code></td>
<td>1–2× (17 kérésben)</td>
<td></td>
</tr>
<tr>
<td><a href="#r-post-register-phone-complete"><code>POST /register/phone/complete</code></a></td>
<td>MySQL <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR expires_at &gt; ?) AND ki…</code></td>
<td>1–2× (4 kérésben)</td>
<td>app/Services/AbuseBlocklistService.php:143</td>
</tr>
<tr>
<td><a href="#r-post-stripe-webhook"><code>POST /stripe/webhook</code></a></td>
<td>Redis <code>DEL subscription_plan:default:{id}</code></td>
<td>1–2× (4 kérésben)</td>
<td>app/Enums/Concerns/TieredPlan.php:121</td>
</tr>
<tr>
<td><a href="#r-post-stripe-webhook"><code>POST /stripe/webhook</code></a></td>
<td>Redis <code>DEL subscription_plan:event_invites:{id}</code></td>
<td>1–2× (4 kérésben)</td>
<td>app/Enums/Concerns/TieredPlan.php:121</td>
</tr>
<tr>
<td><a href="#r-post-subscription-refund"><code>POST /subscription/refund</code></a></td>
<td>MySQL <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR expires_at &gt; ?) AND ki…</code></td>
<td>1–2× (9 kérésben)</td>
<td>app/Services/AbuseBlocklistService.php:143</td>
</tr>
</tbody>
</table></div>
<h3 id="minta-get-iras">Írás GET-kérésben</h3>
<p>GET útvonal, ami (a throttle-on és a közös rétegeken túl) adatbázisba vagy Redisbe ír. Ezek egy része cache-feltöltés (miss után), a többi állapotváltozás olvasó kérésben.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Ág</th>
<th>Írás</th>
<th>Forrás</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-get-account-email-confirm-id-hash"><code>GET /account/email/confirm/{id}/{hash}</code></a></td>
<td>#1</td>
<td>MySQL <code>UPDATE users SET email, pending_email, updated_at WHERE id = ?</code></td>
<td>app/Http/Controllers/AccountController.php:166</td>
</tr>
<tr>
<td><a href="#r-get-account-email-confirm-id-hash"><code>GET /account/email/confirm/{id}/{hash}</code></a></td>
<td>#1</td>
<td>Redis <code>DEL auth_user:{id}</code></td>
<td>app/Models/User.php:327</td>
</tr>
<tr>
<td><a href="#r-get-account-email-confirm-id-hash"><code>GET /account/email/confirm/{id}/{hash}</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_name_cache:{id}</code></td>
<td>app/Models/User.php:328</td>
</tr>
<tr>
<td><a href="#r-get-account-email-confirm-id-hash"><code>GET /account/email/confirm/{id}/{hash}</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_suspended_cache:{id}</code></td>
<td>app/Models/User.php:329</td>
</tr>
<tr>
<td><a href="#r-get-account-email-confirm-id-hash"><code>GET /account/email/confirm/{id}/{hash}</code></a></td>
<td>#2</td>
<td>MySQL <code>UPDATE users SET pending_email, updated_at WHERE id = ?</code></td>
<td>app/Http/Controllers/AccountController.php:161</td>
</tr>
<tr>
<td><a href="#r-get-chat-realtime-token"><code>GET /chat/realtime-token</code></a></td>
<td>#1</td>
<td>Redis <code>EVAL presence:watchable:{id} [DEL + SADD (a lista újraírása)]</code></td>
<td>app/Services/PresenceService.php:149</td>
</tr>
<tr>
<td><a href="#r-get-discover-list"><code>GET /discover/list</code></a></td>
<td>#1</td>
<td>Redis <code>SETEX discover_shown_candidates:{id}</code></td>
<td>app/Services/DiscoverService.php:148</td>
</tr>
<tr>
<td><a href="#r-get-email-verify-id-hash"><code>GET /email/verify/{id}/{hash}</code></a></td>
<td>#1</td>
<td>MySQL <code>UPDATE users SET email_verified_at, updated_at WHERE id = ?</code></td>
<td>app/Http/Controllers/Auth/VerificationController.php:64</td>
</tr>
<tr>
<td><a href="#r-get-email-verify-id-hash"><code>GET /email/verify/{id}/{hash}</code></a></td>
<td>#1</td>
<td>Redis <code>DEL auth_user:{id}</code></td>
<td>app/Models/User.php:327</td>
</tr>
<tr>
<td><a href="#r-get-email-verify-id-hash"><code>GET /email/verify/{id}/{hash}</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_name_cache:{id}</code></td>
<td>app/Models/User.php:328</td>
</tr>
<tr>
<td><a href="#r-get-email-verify-id-hash"><code>GET /email/verify/{id}/{hash}</code></a></td>
<td>#1</td>
<td>Redis <code>DEL user_suspended_cache:{id}</code></td>
<td>app/Models/User.php:329</td>
</tr>
<tr>
<td><a href="#r-get-login-provider-callback"><code>GET /login/{provider}/callback</code></a></td>
<td>#1</td>
<td>MySQL <code>INSERT social_accounts</code></td>
<td>app/Http/Controllers/Auth/SocialLoginController.php:130</td>
</tr>
<tr>
<td><a href="#r-get-login-provider-callback"><code>GET /login/{provider}/callback</code></a></td>
<td>#1</td>
<td>Redis <code>DEL {session_id}</code></td>
<td>app/Http/Controllers/Auth/SocialLoginController.php:136</td>
</tr>
<tr>
<td><a href="#r-get-login-provider-callback"><code>GET /login/{provider}/callback</code></a></td>
<td>#1</td>
<td>Redis <code>SETEX auth_user:{id}</code></td>
<td>app/Listeners/CacheUserOnLogin.php:34</td>
</tr>
<tr>
<td><a href="#r-get-payment-cancel"><code>GET /payment/cancel</code></a></td>
<td>#1</td>
<td>DynamoDB <code>PutItem payments</code></td>
<td>app/Services/PaymentRecordService.php:99</td>
</tr>
<tr>
<td><a href="#r-get-qr-invite"><code>GET /qr/invite</code></a></td>
<td>#1</td>
<td>Redis <code>EVAL qr_invitations_count:{id}:{nap} [SETEX, ha nincs (add)]</code></td>
<td>app/Support/AtomicCounter.php:32</td>
</tr>
<tr>
<td><a href="#r-get-qr-invite"><code>GET /qr/invite</code></a></td>
<td>#1</td>
<td>Redis <code>INCRBY qr_invitations_count:{id}:{nap}</code></td>
<td>app/Support/AtomicCounter.php:34</td>
</tr>
<tr>
<td><a href="#r-get-qr-invite"><code>GET /qr/invite</code></a></td>
<td>#1</td>
<td>Redis <code>EVAL qr_invitations_count:{id}:{hónap} [SETEX, ha nincs (add)]</code></td>
<td>app/Support/AtomicCounter.php:32</td>
</tr>
<tr>
<td><a href="#r-get-qr-invite"><code>GET /qr/invite</code></a></td>
<td>#1</td>
<td>Redis <code>INCRBY qr_invitations_count:{id}:{hónap}</code></td>
<td>app/Support/AtomicCounter.php:34</td>
</tr>
<tr>
<td><a href="#r-get-qr-invite"><code>GET /qr/invite</code></a></td>
<td>#1</td>
<td>Redis <code>SETEX QR:{token}</code></td>
<td>app/Services/QrService.php:236</td>
</tr>
<tr>
<td><a href="#r-get-qr-invite"><code>GET /qr/invite</code></a></td>
<td>#2</td>
<td>Redis <code>DECRBY qr_invitations_count:{id}:{nap}</code></td>
<td>app/Services/QrService.php:326</td>
</tr>
<tr>
<td><a href="#r-get-qr-invite"><code>GET /qr/invite</code></a></td>
<td>#2</td>
<td>Redis <code>DECRBY qr_invitations_count:{id}:{hónap}</code></td>
<td>app/Services/QrService.php:327</td>
</tr>
</tbody>
</table></div>
<h3 id="minta-dynamo-sor">Egymás után futó DynamoDB-hívások</h3>
<p>Kérések, amelyek legalább három DynamoDB-hívást futtatnak egymás után (nem párhuzamosan). Minden hívás egy hálózati kör (régión belül tipikusan 3-10 ms).</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Ág</th>
<th>Egymás utáni hívás</th>
<th>Összes DynamoDB-hívás</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-get-account-export"><code>GET /account/export</code></a></td>
<td>#1</td>
<td>10</td>
<td>10</td>
</tr>
<tr>
<td><a href="#r-post-match-matcheduser-unmatch"><code>POST /match/{matchedUser}/unmatch</code></a></td>
<td>#1</td>
<td>6</td>
<td>7</td>
</tr>
<tr>
<td><a href="#r-post-chat-otheruserid-messages"><code>POST /chat/{otherUserId}/messages</code></a></td>
<td>#1</td>
<td>4</td>
<td>5</td>
</tr>
<tr>
<td><a href="#r-post-chat-otheruserid-read"><code>POST /chat/{otherUserId}/read</code></a></td>
<td>#1</td>
<td>4</td>
<td>5</td>
</tr>
<tr>
<td><a href="#r-post-match-matcheduser"><code>POST /match/{matchedUser}</code></a></td>
<td>#1</td>
<td>4</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-post-users-user-block"><code>POST /users/{user}/block</code></a></td>
<td>#1</td>
<td>3</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-post-users-user-report"><code>POST /users/{user}/report</code></a></td>
<td>#1</td>
<td>3</td>
<td>3</td>
</tr>
</tbody>
</table></div>
<h2>Összesítő táblázat</h2>
<p>Útvonalanként a <strong>legteljesebb sikeres ág</strong> (a mért ágak közül a legtöbb útvonal-specifikus műveletet futtató, nem hibás válasz) számai <code>miss esetén / találat esetén</code> bontásban. A <strong>Throttle</strong> oszlop a throttle-middleware Redis-köreit, az <strong>Össz. I/O</strong> oszlop a kérés összes adatbázis-, Redis- és DynamoDB-körét adja a közös rétegekkel és a queue-pushokkal együtt (meleg cache, bejelentkezett usernél a <code>GET auth_user:{id}</code>-vel). Az <strong>Ágak</strong> a mért, eltérő műveletsorú változatok száma.</p>
<ul class="doc-group-nav">
<li><a href="#sum-general">Alapoldalak és háttér-kérések</a> <span class="text-muted">(9)</span></li>
<li><a href="#sum-auth">Belépés és regisztráció</a> <span class="text-muted">(23)</span></li>
<li><a href="#sum-security">Jelszó, e-mail-megerősítés, MFA</a> <span class="text-muted">(16)</span></li>
<li><a href="#sum-account">Fiók és profil</a> <span class="text-muted">(22)</span></li>
<li><a href="#sum-payment">Fizetés, előfizetés, számlázás</a> <span class="text-muted">(21)</span></li>
<li><a href="#sum-chat">Chat, értesítések, jelenlét, push</a> <span class="text-muted">(15)</span></li>
<li><a href="#sum-match">Matchek, felfedezés, QR-meghívó, biztonság, helyzet</a> <span class="text-muted">(18)</span></li>
<li><a href="#sum-legal">Jogi megfelelőség és régió</a> <span class="text-muted">(8)</span></li>
<li><a href="#sum-support">Támogatás, fellebbezés, hibafigyelés</a> <span class="text-muted">(10)</span></li>
<li><a href="#sum-api">Mobil API és belső (booker-node) végpontok</a> <span class="text-muted">(7)</span></li>
</ul>
<h3 id="sum-general" data-toc="false">Alapoldalak és háttér-kérések</h3>
<p>Nyitóoldal, főoldal, GYIK, impresszum, valamint a böngésző háttérben küldött technikai kérései (CSRF-heartbeat, süti-beállítás, nyelvváltás). Kevés vagy semmi útvonal-specifikus művelet.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Ágak</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Throttle</th>
<th>Össz. I/O</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-get"><code>GET /</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
</tr>
<tr>
<td><a href="#r-get-api"><code>GET /api</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>0</td>
</tr>
<tr>
<td><a href="#r-post-cookie-consent-cookie-consent"><code>POST /cookie-consent/cookie-consent</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
</tr>
<tr>
<td><a href="#r-get-csrf-heartbeat"><code>GET /csrf-heartbeat</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+1</td>
<td>3</td>
</tr>
<tr>
<td><a href="#r-get-faq"><code>GET /faq</code></a></td>
<td>1</td>
<td>2 / 0</td>
<td>–</td>
<td>2 / 1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>3</td>
</tr>
<tr>
<td><a href="#r-get-home"><code>GET /home</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-get-impresszum"><code>GET /impresszum</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
</tr>
<tr>
<td><a href="#r-post-language-selector-switch"><code>POST /language-selector/switch</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
</tr>
<tr>
<td><a href="#r-get-up"><code>GET /up</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>0</td>
</tr>
</tbody>
</table></div>
<h3 id="sum-auth" data-toc="false">Belépés és regisztráció</h3>
<p>Minden, ami a bejelentkezéssel és a regisztrációval kapcsolatos: jelszavas, belépő linkes, SMS-es és social belépés, regisztráció, kijelentkezés és az admin átjelentkezésének befejezése.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Ágak</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Throttle</th>
<th>Össz. I/O</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-post-impersonate-stop"><code>POST /impersonate/stop</code></a></td>
<td>2</td>
<td>1 / 0</td>
<td>–</td>
<td>4 / 3</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>7</td>
</tr>
<tr>
<td><a href="#r-get-login"><code>GET /login</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
</tr>
<tr>
<td><a href="#r-post-login"><code>POST /login</code></a></td>
<td>5</td>
<td>4 / 2</td>
<td>–</td>
<td>11 / 9</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>15</td>
</tr>
<tr>
<td><a href="#r-get-login-link"><code>GET /login/link</code></a></td>
<td>1</td>
<td>1 / 0</td>
<td>–</td>
<td>3 / 1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>3</td>
</tr>
<tr>
<td><a href="#r-post-login-link"><code>POST /login/link</code></a></td>
<td>2</td>
<td>1</td>
<td>–</td>
<td>6</td>
<td>–</td>
<td>2</td>
<td>+1</td>
<td>12</td>
</tr>
<tr>
<td><a href="#r-post-login-link-resend"><code>POST /login/link/resend</code></a></td>
<td>1</td>
<td>1</td>
<td>–</td>
<td>6</td>
<td>–</td>
<td>2</td>
<td>+1</td>
<td>12</td>
</tr>
<tr>
<td><a href="#r-post-login-link-reset"><code>POST /login/link/reset</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
</tr>
<tr>
<td><a href="#r-get-login-link-token"><code>GET /login/link/{token}</code></a></td>
<td>1</td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>+1</td>
<td>5</td>
</tr>
<tr>
<td><a href="#r-post-login-link-token"><code>POST /login/link/{token}</code></a></td>
<td>1</td>
<td>2</td>
<td>–</td>
<td>9</td>
<td>–</td>
<td>2</td>
<td>+1</td>
<td>16</td>
</tr>
<tr>
<td><a href="#r-get-login-phone"><code>GET /login/phone</code></a></td>
<td>1</td>
<td>1 / 0</td>
<td>–</td>
<td>2 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
</tr>
<tr>
<td><a href="#r-post-login-phone"><code>POST /login/phone</code></a></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>9</td>
<td>–</td>
<td>1</td>
<td>+1</td>
<td>13</td>
</tr>
<tr>
<td><a href="#r-post-login-phone-resend"><code>POST /login/phone/resend</code></a></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>9</td>
<td>–</td>
<td>1</td>
<td>+1</td>
<td>13</td>
</tr>
<tr>
<td><a href="#r-post-login-phone-reset"><code>POST /login/phone/reset</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
</tr>
<tr>
<td><a href="#r-post-login-phone-verify"><code>POST /login/phone/verify</code></a></td>
<td>3</td>
<td>1</td>
<td>–</td>
<td>11</td>
<td>–</td>
<td>1</td>
<td>+1</td>
<td>16</td>
</tr>
<tr>
<td><a href="#r-get-login-provider"><code>GET /login/{provider}</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
</tr>
<tr>
<td><a href="#r-get-login-provider-callback"><code>GET /login/{provider}/callback</code></a></td>
<td>3</td>
<td>3</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>10</td>
</tr>
<tr>
<td><a href="#r-post-logout"><code>POST /logout</code></a></td>
<td>1</td>
<td>1</td>
<td>–</td>
<td>5</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>10</td>
</tr>
<tr>
<td><a href="#r-get-register"><code>GET /register</code></a></td>
<td>1</td>
<td>3 / 0</td>
<td>–</td>
<td>4 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
</tr>
<tr>
<td><a href="#r-post-register"><code>POST /register</code></a></td>
<td>5</td>
<td>9 / 6</td>
<td>–</td>
<td>12 / 8</td>
<td>–</td>
<td>5</td>
<td>+5</td>
<td>26</td>
</tr>
<tr>
<td><a href="#r-get-register-phone-complete"><code>GET /register/phone/complete</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
</tr>
<tr>
<td><a href="#r-post-register-phone-complete"><code>POST /register/phone/complete</code></a></td>
<td>3</td>
<td>16 / 13</td>
<td>–</td>
<td>18 / 14</td>
<td>–</td>
<td>6</td>
<td>–</td>
<td>37</td>
</tr>
<tr>
<td><a href="#r-get-register-social-complete"><code>GET /register/social/complete</code></a></td>
<td>1</td>
<td>3 / 0</td>
<td>–</td>
<td>4 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
</tr>
<tr>
<td><a href="#r-post-register-social-complete"><code>POST /register/social/complete</code></a></td>
<td>7</td>
<td>11 / 8</td>
<td>–</td>
<td>15 / 11</td>
<td>–</td>
<td>6</td>
<td>–</td>
<td>27</td>
</tr>
</tbody>
</table></div>
<h3 id="sum-security" data-toc="false">Jelszó, e-mail-megerősítés, MFA</h3>
<p>A fiók védelme: elfelejtett és megerősítő jelszó-kérés, e-mail cím megerősítése, kétlépcsős azonosítás (e-mail kód, TOTP).</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Ágak</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Throttle</th>
<th>Össz. I/O</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-post-email-resend"><code>POST /email/resend</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>+5</td>
<td>10</td>
</tr>
<tr>
<td><a href="#r-get-email-verify"><code>GET /email/verify</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-get-email-verify-id-hash"><code>GET /email/verify/{id}/{hash}</code></a></td>
<td>3</td>
<td>2</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>+5</td>
<td>13</td>
</tr>
<tr>
<td><a href="#r-get-mfa"><code>GET /mfa</code></a></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>3 / 2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-post-mfa-email"><code>POST /mfa/email</code></a></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>3 / 1</td>
<td>–</td>
<td>2</td>
<td>+1</td>
<td>8</td>
</tr>
<tr>
<td><a href="#r-delete-mfa-totp"><code>DELETE /mfa/totp</code></a></td>
<td>2</td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>9</td>
</tr>
<tr>
<td><a href="#r-get-mfa-totp"><code>GET /mfa/totp</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-post-mfa-totp"><code>POST /mfa/totp</code></a></td>
<td>1</td>
<td>1</td>
<td>–</td>
<td>8 / 7</td>
<td>–</td>
<td>2</td>
<td>+1</td>
<td>14</td>
</tr>
<tr>
<td><a href="#r-post-mfa-verify"><code>POST /mfa/verify</code></a></td>
<td>4</td>
<td>–</td>
<td>–</td>
<td>6</td>
<td>–</td>
<td>1</td>
<td>+1</td>
<td>12</td>
</tr>
<tr>
<td><a href="#r-get-password-confirm"><code>GET /password/confirm</code></a></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>3 / 2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-post-password-confirm"><code>POST /password/confirm</code></a></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>5</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>10</td>
</tr>
<tr>
<td><a href="#r-post-password-confirm-code"><code>POST /password/confirm/code</code></a></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>3 / 1</td>
<td>–</td>
<td>2</td>
<td>+1</td>
<td>8</td>
</tr>
<tr>
<td><a href="#r-post-password-email"><code>POST /password/email</code></a></td>
<td>4</td>
<td>4</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>+5</td>
<td>13</td>
</tr>
<tr>
<td><a href="#r-get-password-reset"><code>GET /password/reset</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-post-password-reset"><code>POST /password/reset</code></a></td>
<td>2</td>
<td>5</td>
<td>–</td>
<td>6</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>16</td>
</tr>
<tr>
<td><a href="#r-get-password-reset-token"><code>GET /password/reset/{token}</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
</tr>
</tbody>
</table></div>
<h3 id="sum-account" data-toc="false">Fiók és profil</h3>
<p>A user saját adatai: fiók-beállítások (e-mail, jelszó, telefonszám, helyadat-megosztás), adatexport, fióktörlés, profil és avatar.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Ágak</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Throttle</th>
<th>Össz. I/O</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-delete-account"><code>DELETE /account</code></a></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-get-account"><code>GET /account</code></a></td>
<td>4</td>
<td>5</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>9</td>
</tr>
<tr>
<td><a href="#r-get-account-blocked-users"><code>GET /account/blocked-users</code></a></td>
<td>3</td>
<td>4</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>8</td>
</tr>
<tr>
<td><a href="#r-patch-account-email"><code>PATCH /account/email</code></a></td>
<td>1</td>
<td>3</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>12</td>
</tr>
<tr>
<td><a href="#r-get-account-email-confirm-id-hash"><code>GET /account/email/confirm/{id}/{hash}</code></a></td>
<td>3</td>
<td>2</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>+1</td>
<td>11</td>
</tr>
<tr>
<td><a href="#r-delete-account-email-pending"><code>DELETE /account/email/pending</code></a></td>
<td>1</td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>9</td>
</tr>
<tr>
<td><a href="#r-get-account-export"><code>GET /account/export</code></a></td>
<td>1</td>
<td>14 / 13</td>
<td>–</td>
<td>2 / 1</td>
<td>10</td>
<td>1</td>
<td>+1</td>
<td>30</td>
</tr>
<tr>
<td><a href="#r-patch-account-location-sharing"><code>PATCH /account/location-sharing</code></a></td>
<td>2</td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>7</td>
</tr>
<tr>
<td><a href="#r-delete-account-marketing-consent"><code>DELETE /account/marketing-consent</code></a></td>
<td>1</td>
<td>3</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>2</td>
<td>+1</td>
<td>19</td>
</tr>
<tr>
<td><a href="#r-post-account-marketing-consent"><code>POST /account/marketing-consent</code></a></td>
<td>2</td>
<td>2</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>2</td>
<td>+1</td>
<td>12</td>
</tr>
<tr>
<td><a href="#r-patch-account-password"><code>PATCH /account/password</code></a></td>
<td>3</td>
<td>2</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>10</td>
</tr>
<tr>
<td><a href="#r-delete-account-phone"><code>DELETE /account/phone</code></a></td>
<td>1</td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>9</td>
</tr>
<tr>
<td><a href="#r-get-account-phone"><code>GET /account/phone</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-post-account-phone"><code>POST /account/phone</code></a></td>
<td>3</td>
<td>1</td>
<td>–</td>
<td>9</td>
<td>–</td>
<td>1</td>
<td>+1</td>
<td>16</td>
</tr>
<tr>
<td><a href="#r-post-account-phone-cancel"><code>POST /account/phone/cancel</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-post-account-phone-verify"><code>POST /account/phone/verify</code></a></td>
<td>3</td>
<td>7</td>
<td>–</td>
<td>14</td>
<td>–</td>
<td>2</td>
<td>+1</td>
<td>30</td>
</tr>
<tr>
<td><a href="#r-delete-account-social-socialaccount"><code>DELETE /account/social/{socialAccount}</code></a></td>
<td>4</td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>8</td>
</tr>
<tr>
<td><a href="#r-get-profile"><code>GET /profile</code></a></td>
<td>2</td>
<td>1</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>10</td>
</tr>
<tr>
<td><a href="#r-patch-profile"><code>PATCH /profile</code></a></td>
<td>5</td>
<td>3</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>2</td>
<td>+1</td>
<td>14</td>
</tr>
<tr>
<td><a href="#r-delete-profile-avatar"><code>DELETE /profile/avatar</code></a></td>
<td>2</td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>+1</td>
<td>9</td>
</tr>
<tr>
<td><a href="#r-post-profile-avatar"><code>POST /profile/avatar</code></a></td>
<td>4</td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>+1</td>
<td>9</td>
</tr>
<tr>
<td><a href="#r-post-profile-avatar-illustrated"><code>POST /profile/avatar/illustrated</code></a></td>
<td>3</td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>+1</td>
<td>9</td>
</tr>
</tbody>
</table></div>
<h3 id="sum-payment" data-toc="false">Fizetés, előfizetés, számlázás</h3>
<p>Befizetéssel kapcsolatos útvonalak: Stripe Checkout és a webhook, csomagváltás, lemondás, visszatérítés, fizetési előzmények, számlázási adatok és számlák.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Ágak</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Throttle</th>
<th>Össz. I/O</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-get-billing"><code>GET /billing</code></a></td>
<td>2</td>
<td>1</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>5</td>
</tr>
<tr>
<td><a href="#r-post-billing"><code>POST /billing</code></a></td>
<td>5</td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>10</td>
</tr>
<tr>
<td><a href="#r-get-billing-invoices"><code>GET /billing/invoices</code></a></td>
<td>1</td>
<td>1</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>5</td>
</tr>
<tr>
<td><a href="#r-get-billing-invoices-invoice-download"><code>GET /billing/invoices/{invoice}/download</code></a></td>
<td>2</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-get-payment"><code>GET /payment</code></a></td>
<td>5</td>
<td>2</td>
<td>–</td>
<td>4 / 2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>8</td>
</tr>
<tr>
<td><a href="#r-get-payment-cancel"><code>GET /payment/cancel</code></a></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-post-payment-event-invite-subscription"><code>POST /payment/event-invite-subscription</code></a></td>
<td>3</td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+1</td>
<td>8</td>
</tr>
<tr>
<td><a href="#r-get-payment-history"><code>GET /payment/history</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>5</td>
</tr>
<tr>
<td><a href="#r-get-payment-history-paymentrecordid"><code>GET /payment/history/{paymentRecordId}</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>5</td>
</tr>
<tr>
<td><a href="#r-post-payment-one-time"><code>POST /payment/one-time</code></a></td>
<td>2</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+1</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-get-payment-status"><code>GET /payment/status</code></a></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>5</td>
</tr>
<tr>
<td><a href="#r-post-payment-subscription"><code>POST /payment/subscription</code></a></td>
<td>7</td>
<td>7</td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>2</td>
<td>+1</td>
<td>19</td>
</tr>
<tr>
<td><a href="#r-get-payment-success"><code>GET /payment/success</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-get-stripe-payment-id"><code>GET /stripe/payment/{id}</code></a></td>
<td colspan="8" class="text-muted">nincs mért kérés</td>
</tr>
<tr>
<td><a href="#r-post-stripe-webhook"><code>POST /stripe/webhook</code></a></td>
<td>17</td>
<td>6</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>13</td>
</tr>
<tr>
<td><a href="#r-get-subscription"><code>GET /subscription</code></a></td>
<td>7</td>
<td>4</td>
<td>–</td>
<td>2 / 1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>9</td>
</tr>
<tr>
<td><a href="#r-post-subscription-cancel"><code>POST /subscription/cancel</code></a></td>
<td>5</td>
<td>3</td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>2</td>
<td>+1</td>
<td>13</td>
</tr>
<tr>
<td><a href="#r-get-subscription-portal"><code>GET /subscription/portal</code></a></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+1</td>
<td>5</td>
</tr>
<tr>
<td><a href="#r-post-subscription-refund"><code>POST /subscription/refund</code></a></td>
<td>9</td>
<td>13</td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>6</td>
<td>+1</td>
<td>29</td>
</tr>
<tr>
<td><a href="#r-get-subscription-withdrawal"><code>GET /subscription/withdrawal</code></a></td>
<td>3</td>
<td>6</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>10</td>
</tr>
<tr>
<td><a href="#r-post-subscription-withdrawal"><code>POST /subscription/withdrawal</code></a></td>
<td>5</td>
<td>15</td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>8</td>
<td>+1</td>
<td>31</td>
</tr>
</tbody>
</table></div>
<h3 id="sum-chat" data-toc="false">Chat, értesítések, jelenlét, push</h3>
<p>Üzenetküldés (DynamoDB + Redis pub/sub), olvasatlan-számlálók, értesítések, online-jelenlét és a push-értesítések feliratkozása.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Ágak</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Throttle</th>
<th>Össz. I/O</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-get-chat"><code>GET /chat</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-get-chat-overview"><code>GET /chat/overview</code></a></td>
<td>6</td>
<td>4 / 0</td>
<td>–</td>
<td>5 / 1</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>5</td>
</tr>
<tr>
<td><a href="#r-get-chat-realtime-token"><code>GET /chat/realtime-token</code></a></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>3 / 2</td>
<td>1 / 0</td>
<td>–</td>
<td>+1</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-get-chat-unread"><code>GET /chat/unread</code></a></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-get-chat-otheruserid-messages"><code>GET /chat/{otherUserId}/messages</code></a></td>
<td>4</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-post-chat-otheruserid-messages"><code>POST /chat/{otherUserId}/messages</code></a></td>
<td>7</td>
<td>2 / 0</td>
<td>–</td>
<td>11 / 7</td>
<td>6 / 5</td>
<td>–</td>
<td>+1</td>
<td>16</td>
</tr>
<tr>
<td><a href="#r-post-chat-otheruserid-read"><code>POST /chat/{otherUserId}/read</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>5</td>
<td>–</td>
<td>–</td>
<td>10</td>
</tr>
<tr>
<td><a href="#r-get-notifications"><code>GET /notifications</code></a></td>
<td>3</td>
<td>1 / 0</td>
<td>1</td>
<td>4 / 2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>7</td>
</tr>
<tr>
<td><a href="#r-post-notifications-read-all"><code>POST /notifications/read-all</code></a></td>
<td>2</td>
<td>1 / 0</td>
<td>–</td>
<td>3 / 2</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>8</td>
</tr>
<tr>
<td><a href="#r-get-notifications-recent"><code>GET /notifications/recent</code></a></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>5</td>
</tr>
<tr>
<td><a href="#r-post-notifications-sortkey-read"><code>POST /notifications/{sortKey}/read</code></a></td>
<td>1</td>
<td>1 / 0</td>
<td>–</td>
<td>3 / 2</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>7</td>
</tr>
<tr>
<td><a href="#r-post-presence-heartbeat"><code>POST /presence/heartbeat</code></a></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>+1</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-post-push-subscribe"><code>POST /push/subscribe</code></a></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>+1</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-post-push-unsubscribe"><code>POST /push/unsubscribe</code></a></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>+1</td>
<td>7</td>
</tr>
<tr>
<td><a href="#r-get-unread-counts"><code>GET /unread-counts</code></a></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>4 / 1</td>
<td>2 / 0</td>
<td>–</td>
<td>–</td>
<td>4</td>
</tr>
</tbody>
</table></div>
<h3 id="sum-match" data-toc="false">Matchek, felfedezés, QR-meghívó, biztonság, helyzet</h3>
<p>Ismerkedés: felfedezés a közelben, match/unmatch, QR-meghívó, letiltás és bejelentés, valamint a user helyzetének (GPS) rögzítése.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Ágak</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Throttle</th>
<th>Össz. I/O</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-get-discover"><code>GET /discover</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>3</td>
</tr>
<tr>
<td><a href="#r-get-discover-list"><code>GET /discover/list</code></a></td>
<td>6</td>
<td>2 / 1</td>
<td>1</td>
<td>6 / 2</td>
<td>2 / 0</td>
<td>–</td>
<td>+1</td>
<td>9</td>
</tr>
<tr>
<td><a href="#r-post-location"><code>POST /location</code></a></td>
<td>4</td>
<td>–</td>
<td>2</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>+1</td>
<td>8</td>
</tr>
<tr>
<td><a href="#r-get-location-cities"><code>GET /location/cities</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+1</td>
<td>5</td>
</tr>
<tr>
<td><a href="#r-delete-location-manual"><code>DELETE /location/manual</code></a></td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>+1</td>
<td>7</td>
</tr>
<tr>
<td><a href="#r-post-location-manual"><code>POST /location/manual</code></a></td>
<td>3</td>
<td>2</td>
<td>1</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>+1</td>
<td>9</td>
</tr>
<tr>
<td><a href="#r-post-match-matcheduser"><code>POST /match/{matchedUser}</code></a></td>
<td>10</td>
<td>6 / 2</td>
<td>1</td>
<td>20 / 13</td>
<td>5 / 4</td>
<td>–</td>
<td>+1</td>
<td>25</td>
</tr>
<tr>
<td><a href="#r-post-match-matcheduser-unmatch"><code>POST /match/{matchedUser}/unmatch</code></a></td>
<td>1</td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>7</td>
<td>2</td>
<td>+1</td>
<td>18</td>
</tr>
<tr>
<td><a href="#r-get-matches"><code>GET /matches</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-get-matches-list"><code>GET /matches/list</code></a></td>
<td>1</td>
<td>3 / 0</td>
<td>–</td>
<td>4 / 1</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-post-matches-mark-seen"><code>POST /matches/mark-seen</code></a></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>8</td>
</tr>
<tr>
<td><a href="#r-get-qr-accept-qrcode"><code>GET /qr/accept/{qrCode}</code></a></td>
<td>4</td>
<td>2 / 0</td>
<td>–</td>
<td>6 / 3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>7</td>
</tr>
<tr>
<td><a href="#r-post-qr-accept-qrcode"><code>POST /qr/accept/{qrCode}</code></a></td>
<td>3</td>
<td>5 / 1</td>
<td>–</td>
<td>20 / 15</td>
<td>2</td>
<td>–</td>
<td>+1</td>
<td>23</td>
</tr>
<tr>
<td><a href="#r-get-qr-invite"><code>GET /qr/invite</code></a></td>
<td>4</td>
<td>1 / 0</td>
<td>–</td>
<td>9 / 6</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>10</td>
</tr>
<tr>
<td><a href="#r-get-qr-invite-confirm"><code>GET /qr/invite/confirm</code></a></td>
<td>2</td>
<td>1 / 0</td>
<td>–</td>
<td>6 / 3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>7</td>
</tr>
<tr>
<td><a href="#r-delete-users-user-block"><code>DELETE /users/{user}/block</code></a></td>
<td>1</td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>+1</td>
<td>8</td>
</tr>
<tr>
<td><a href="#r-post-users-user-block"><code>POST /users/{user}/block</code></a></td>
<td>3</td>
<td>3</td>
<td>–</td>
<td>4</td>
<td>4</td>
<td>1</td>
<td>+1</td>
<td>19</td>
</tr>
<tr>
<td><a href="#r-post-users-user-report"><code>POST /users/{user}/report</code></a></td>
<td>4</td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>3</td>
<td>1</td>
<td>+1</td>
<td>12</td>
</tr>
</tbody>
</table></div>
<h3 id="sum-legal" data-toc="false">Jogi megfelelőség és régió</h3>
<p>Jogi dokumentumok elfogadása, elfogadási előzmény, régió-ellenőrzés és a régióváltás-védelem oldala.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Ágak</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Throttle</th>
<th>Össz. I/O</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-get-compliance"><code>GET /compliance</code></a></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-post-compliance-accept"><code>POST /compliance/accept</code></a></td>
<td>4</td>
<td>4 / 3</td>
<td>–</td>
<td>7 / 5</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>15</td>
</tr>
<tr>
<td><a href="#r-get-compliance-checkpoint"><code>GET /compliance/checkpoint</code></a></td>
<td>1</td>
<td>1 / 0</td>
<td>–</td>
<td>3 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-get-compliance-documents-type"><code>GET /compliance/documents/{type}</code></a></td>
<td>3</td>
<td>4 / 0</td>
<td>–</td>
<td>2 / 1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>3</td>
</tr>
<tr>
<td><a href="#r-get-compliance-history"><code>GET /compliance/history</code></a></td>
<td>1</td>
<td>2 / 0</td>
<td>–</td>
<td>2 / 1</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>5</td>
</tr>
<tr>
<td><a href="#r-post-compliance-region"><code>POST /compliance/region</code></a></td>
<td>2</td>
<td>3 / 1</td>
<td>–</td>
<td>5 / 3</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>9</td>
</tr>
<tr>
<td><a href="#r-get-compliance-region-check"><code>GET /compliance/region-check</code></a></td>
<td>1</td>
<td>2 / 0</td>
<td>–</td>
<td>3 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-get-region-guard"><code>GET /region-guard</code></a></td>
<td>1</td>
<td>1</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>5</td>
</tr>
</tbody>
</table></div>
<h3 id="sum-support" data-toc="false">Támogatás, fellebbezés, hibafigyelés</h3>
<p>Hibabejelentés (GYIK → AI chatbot → ticket), a user ticketjei, fellebbezés felfüggesztés ellen és a hibákra való feliratkozás.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Ágak</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Throttle</th>
<th>Össz. I/O</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-get-appeal"><code>GET /appeal</code></a></td>
<td>3</td>
<td>6</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>10</td>
</tr>
<tr>
<td><a href="#r-post-appeal"><code>POST /appeal</code></a></td>
<td>4</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>+1</td>
<td>8</td>
</tr>
<tr>
<td><a href="#r-get-error-reporter-my-subscriptions"><code>GET /error-reporter/my-subscriptions</code></a></td>
<td>2</td>
<td>1</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>5</td>
</tr>
<tr>
<td><a href="#r-get-error-reporter-my-subscriptions-id"><code>GET /error-reporter/my-subscriptions/{id}</code></a></td>
<td>1</td>
<td>2</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-post-error-reporter-subscribe"><code>POST /error-reporter/subscribe</code></a></td>
<td>2</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>3</td>
</tr>
<tr>
<td><a href="#r-post-support-chat"><code>POST /support/chat</code></a></td>
<td>3</td>
<td>7</td>
<td>–</td>
<td>6</td>
<td>–</td>
<td>–</td>
<td>+1</td>
<td>22</td>
</tr>
<tr>
<td><a href="#r-get-support-my-tickets"><code>GET /support/my-tickets</code></a></td>
<td>3</td>
<td>2</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-get-support-my-tickets-id"><code>GET /support/my-tickets/{id}</code></a></td>
<td>2</td>
<td>2</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-get-support-report"><code>GET /support/report</code></a></td>
<td>2</td>
<td>2 / 0</td>
<td>–</td>
<td>4 / 2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>6</td>
</tr>
<tr>
<td><a href="#r-post-support-report"><code>POST /support/report</code></a></td>
<td>5</td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>+1</td>
<td>9</td>
</tr>
</tbody>
</table></div>
<h3 id="sum-api" data-toc="false">Mobil API és belső (booker-node) végpontok</h3>
<p>Állapotmentes (JWT) mobil API és a booker-node által hívott belső végpontok - session nélkül.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Útvonal</th>
<th>Ágak</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Throttle</th>
<th>Össz. I/O</th>
</tr>
</thead>
<tbody>
<tr>
<td><a href="#r-post-api-v1-auth-login"><code>POST /api/v1/auth/login</code></a></td>
<td>5</td>
<td>2</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>1</td>
<td>+5</td>
<td>12</td>
</tr>
<tr>
<td><a href="#r-post-api-v1-auth-logout"><code>POST /api/v1/auth/logout</code></a></td>
<td>2</td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>5</td>
</tr>
<tr>
<td><a href="#r-get-api-v1-auth-me"><code>GET /api/v1/auth/me</code></a></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
</tr>
<tr>
<td><a href="#r-post-api-v1-auth-refresh"><code>POST /api/v1/auth/refresh</code></a></td>
<td>8</td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+5</td>
<td>10</td>
</tr>
<tr>
<td><a href="#r-post-api-internal-chat-push-fallback"><code>POST /api/internal/chat/push-fallback</code></a></td>
<td>3</td>
<td>2 / 0</td>
<td>–</td>
<td>4 / 2</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>3</td>
</tr>
<tr>
<td><a href="#r-post-api-internal-errors-report"><code>POST /api/internal/errors/report</code></a></td>
<td>3</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>4</td>
</tr>
<tr>
<td><a href="#r-post-api-internal-notifications-push-fallback"><code>POST /api/internal/notifications/push-fallback</code></a></td>
<td>3</td>
<td>1 / 0</td>
<td>–</td>
<td>2 / 1</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>2</td>
</tr>
</tbody>
</table></div>
<h3 id="sum-osszesen">Összesen</h3>
<ul>
<li><strong>149</strong> nem admin útvonal, ebből <strong>148</strong> mért, összesen <strong>386</strong> ággal.</li>
<li><strong>104</strong> útvonal 1. ágának számai térnek el miss és találat között; a többinél a műveletek cache-től függetlenek.</li>
<li><strong>32</strong> útvonal 1. ágának nincs útvonal-specifikus adatbázis-, Redis- vagy DynamoDB-művelete és jobja találat esetén (csak a közös rétegek futnak).</li>
</ul>
<h2>Útvonalak részletesen</h2>
<p>Minden útvonalnál: rövid leírás, a middleware-ek, a mérés terjedelme, az <strong>ágak táblázata</strong> (minden mért, eltérő műveletsorú változat a számaival és az 1. ághoz képesti eltéréssel), az 1. ág teljes műveletsora sorrendben, végül a többi ág saját műveletei. Minden művelet mellett: mit csinál és miért, zárójelben a forrás (<code>fájl:sor</code>). A <em>(miss esetén)</em> jelölésű lépések csak cache-hiánykor futnak.</p>
<h3 id="grp-general">Alapoldalak és háttér-kérések</h3>
<p>Nyitóoldal, főoldal, GYIK, impresszum, valamint a böngésző háttérben küldött technikai kérései (CSRF-heartbeat, süti-beállítás, nyelvváltás). Kevés vagy semmi útvonal-specifikus művelet.</p>
<h4 id="r-get">GET / <a class="doc-back" href="#sum-general" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Nyitóoldal (welcome nézet), adatműveletek nélkül.</p>
<ul>
<li><strong>Controller:</strong> <code>Closure</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 2 miss esetén / 2 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_application_returns_a_successful_response</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<h4 id="r-get-api">GET /api <a class="doc-back" href="#sum-general" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Átirányítás a főoldalra (<code>/</code>).</p>
<ul>
<li><strong>Controller:</strong> <code>Closure</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 0 miss esetén / 0 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_api_root_redirects</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<h4 id="r-post-cookie-consent-cookie-consent">POST /cookie-consent/cookie-consent <a class="doc-back" href="#sum-general" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Sütibeleegyezés mentése (<code>CookieConsentController</code>).</p>
<ul>
<li><strong>Controller:</strong> <code>App\Http\Controllers\CookieConsentController</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 2 miss esetén / 2 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_guest_cookie_consent</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<h4 id="r-get-csrf-heartbeat">GET /csrf-heartbeat <a class="doc-back" href="#sum-general" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Friss CSRF-token a lejáró session ellen; csak a tokent adja vissza.</p>
<ul>
<li><strong>Controller:</strong> <code>CsrfHeartbeatController&#64;heartbeat</code></li>
<li><strong>Middleware:</strong> <code>throttle.light:6,1,csrf</code></li>
<li><strong>Gyakoriság:</strong> 10 percenként, minden nyitott lapon</li>
<li><strong>Mérés:</strong> 17 kérés, 6 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> throttle 1 Redis</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 3 miss esetén / 3 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), túl sok kérés (429)<br><span class="text-muted small">pl. <code>test_a_guest_can_call_the_heartbeat_endpoint</code> · 17 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:csrf:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
</ol>
<h4 id="r-get-faq">GET /faq <a class="doc-back" href="#sum-general" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>GYIK oldal: a kategóriák és kérdések a user nyelvén.</p>
<ul>
<li><strong>Controller:</strong> <code>FaqController&#64;index</code></li>
<li><strong>Mérés:</strong> 11 kérés, 8 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2, Redis 2 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 6 miss esetén / 3 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_index_renders_the_content_from_the_database</code> · 11 kérés</span></td>
<td>2 / 0</td>
<td>–</td>
<td>2 / 1</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET published_faq_content</code><span class="doc-op-note">A GYIK (kategóriák és kérdések) a cache-ből, hogy a GYIK oldal és a support űrlap ne olvasson MySQL-ből minden megnyitáskor. <span class="text-nowrap">(app/Services/FaqContentService.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT faq_categories WHERE is_active = ?</code> <em>(miss esetén)</em><span class="doc-op-note">A GYIK kategóriák betöltése (cache-miss után, illetve a support űrlap/chat kategória-ellenőrzéséhez). <span class="text-nowrap">(app/Services/FaqContentService.php:78)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT faq_items WHERE faq_category_id IN (…) AND is_active = ?</code> <em>(miss esetén)</em><span class="doc-op-note">A GYIK kérdések betöltése a kategóriákhoz. <span class="text-nowrap">(app/Services/FaqContentService.php:78)</span></span></li>
<li><strong>Redis</strong> <code>SETEX published_faq_content</code> <em>(miss esetén)</em><span class="doc-op-note">A GYIK-tartalom cache-be írása a két MySQL-lekérdezés után. <span class="text-nowrap">(app/Services/FaqContentService.php:35)</span></span></li>
</ol>
<h4 id="r-get-home">GET /home <a class="doc-back" href="#sum-general" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A bejelentkezett user főoldala (irányítópult).</p>
<ul>
<li><strong>Controller:</strong> <code>HomeController&#64;index</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 16 kérés, 15 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 15 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), átirányítás (302) → <code>/email/verify</code><br><span class="text-muted small">pl. <code>test_a_remember_cookie_reauthentication_is_recorded_as_such</code> · 16 kérés</span></td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-get-impresszum">GET /impresszum <a class="doc-back" href="#sum-general" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Impresszum oldal (jogi tartalom).</p>
<ul>
<li><strong>Controller:</strong> <code>ImpressumController&#64;index</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 2 miss esetén / 2 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_impressum_page_is_publicly_reachable</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<h4 id="r-post-language-selector-switch">POST /language-selector/switch <a class="doc-back" href="#sum-general" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Nyelvváltás (nyelv-cookie beállítása; a bejelentkezett user nyelvét ugyanez a kérés menti, lásd „Változások a mérés óta”).</p>
<ul>
<li><strong>Controller:</strong> <code>App\Http\Controllers\SwitchLanguageController</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 2 miss esetén / 2 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_guest_language_switch</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<h4 id="r-get-up">GET /up <a class="doc-back" href="#sum-general" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A load balancer health-checkje (Laravel beépített <code>/up</code>, élesben külön php-fpm poolon). Nem nyit sessiont, nem fut rajta web-middleware.</p>
<ul>
<li><strong>Controller:</strong> <code>Closure</code></li>
<li><strong>Gyakoriság:</strong> a load balancer health-checkje, taszkonként néhány mp-enként (nem userhez kötött)</li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 0 miss esetén / 0 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_health_check</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<h3 id="grp-auth">Belépés és regisztráció</h3>
<p>Minden, ami a bejelentkezéssel és a regisztrációval kapcsolatos: jelszavas, belépő linkes, SMS-es és social belépés, regisztráció, kijelentkezés és az admin átjelentkezésének befejezése.</p>
<h4 id="r-post-impersonate-stop">POST /impersonate/stop <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Admin átjelentkezésének (impersonation) befejezése, visszalépés az admin fiókba.</p>
<ul>
<li><strong>Controller:</strong> <code>ImpersonateController&#64;stop</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 2 ág (további 1 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 4 (3 írás), Queue 1, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 3 (2 írás), Queue 1, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 11 miss esetén / 7 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/admin/users</code><br><span class="text-muted small">pl. <code>test_impersonate_stop_switches_back_to_the_admin</code></span></td>
<td>1 / 0</td>
<td>–</td>
<td>4 / 3</td>
<td>–</td>
<td>1</td>
<td>3</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>tiltott (403)<br><span class="text-muted small">pl. <code>test_impersonate_stop_is_forbidden_without_an_active_impersonation</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; −Redis <code>GET auth_user:{id}</code>; … (+2)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Support/PrefetchingUserProvider.php:53)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code> <em>(miss esetén)</em><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(app/Support/PrefetchingUserProvider.php:63)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Support/PrefetchingUserProvider.php:66)</span></span></li>
<li><strong>Redis</strong> <code>DEL {session_id}</code> <em>(fő Redis)</em><span class="doc-op-note">A régi session törlése a session-azonosító cseréjekor (belépés, kilépés, jelszócsere: a session fixation elleni védelem). <span class="text-nowrap">(app/Http/Controllers/ImpersonateController.php:44)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Listeners/CacheUserOnLogin.php:34)</span></span></li>
</ol>
<h4 id="r-get-login">GET /login <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Belépő oldal.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\LoginController&#64;showLoginForm</code></li>
<li><strong>Middleware:</strong> <code>guest</code></li>
<li><strong>Mérés:</strong> 5 kérés, 5 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 2 miss esetén / 2 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_endpoints_return_404_when_the_method_is_switched_off</code> · 5 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<h4 id="r-post-login">POST /login <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Belépés e-mail + jelszóval (zárolással és audit naplóval).</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\LoginController&#64;login</code></li>
<li><strong>Middleware:</strong> <code>guest</code>, <code>bot-block</code></li>
<li><strong>Mérés:</strong> 22 kérés, 12 teszt, 5 ág (további 3 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 4 (1 írás), Redis 11 (8 írás), Queue 2, workerben 4</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2 (1 írás), Redis 9 (7 írás), Queue 2, workerben 4</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 19 miss esetén / 15 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_login_from_the_default_region_resets_a_stale_temp_region_code</code></span></td>
<td>4 / 2</td>
<td>–</td>
<td>11 / 9</td>
<td>–</td>
<td>2</td>
<td>9</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_login_from_a_non_default_region_does_not_touch_the_temp_region_code</code> · 3 kérés</span></td>
<td>3 / 1</td>
<td>–</td>
<td>8 / 6</td>
<td>–</td>
<td>1</td>
<td>5</td>
<td>−MySQL <code>UPDATE users SET temp_region_code, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+3)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_a_lockout_after_too_many_failed_attempts_dispatches_an_audit_job</code> · 10 kérés</span></td>
<td>1</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>1</td>
<td>3</td>
<td>+Redis <code>EVAL {email}|{ip}:timer [SETEX, ha nincs (add)]</code>; +Redis <code>EVAL {email}|{ip} [SETEX, ha nincs (add)]</code>; +Redis <code>INCRBY {email}|{ip}</code>; −Redis <code>DEL {session_id}</code>; −Redis <code>SETEX auth_user:{id}</code>; −MySQL <code>UPDATE users SET temp_region_code, updated_at WHERE id = ?</code>; −Redis <code>GET auth_user:{id}</code>; … (+8)</td>
</tr>
<tr>
<td>4</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_login_is_rate_limited_after_too_many_failed_attempts</code></span></td>
<td>–</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>+Redis <code>GET {email}|{ip}:timer</code>; −MySQL <code>SELECT users WHERE email = ? AND deleted_at IS NULL LIMIT 1</code>; −Redis <code>DEL {session_id}</code>; −Redis <code>SETEX auth_user:{id}</code>; −MySQL <code>UPDATE users SET temp_region_code, updated_at WHERE id = ?</code>; … (+9)</td>
</tr>
<tr>
<td>5</td>
<td>átirányítás (302) → <code>/</code>, tiltott (403)<br><span class="text-muted small">pl. <code>test_login_is_blocked_when_turnstile_is_configured_and_the_token_is_invalid</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET {email}|{ip}</code>; −MySQL <code>SELECT users WHERE email = ? AND deleted_at IS NULL LIMIT 1</code>; −Redis <code>DEL {session_id}</code>; −Redis <code>SETEX auth_user:{id}</code>; … (+10)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET {email}|{ip}</code><span class="doc-op-note">A belépési kísérletek számlálója (<code>RateLimiter</code>, kulcs: e-mail + IP): túl sok sikertelen próba után a belépés zárolva (jelszó-találgatás elleni védelem).</span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE email = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">A user megkeresése e-mail cím alapján (a törölt fiókokat a soft delete kihagyja): a belépés, a jelszó-visszaállítás és a belépő link ezzel azonosítja a fiókot. <span class="text-nowrap">(app/Http/Controllers/Auth/LoginController.php:59)</span></span></li>
<li><strong>Redis</strong> <code>DEL {session_id}</code> <em>(fő Redis)</em><span class="doc-op-note">A régi session törlése a session-azonosító cseréjekor (belépés, kilépés, jelszócsere: a session fixation elleni védelem). <span class="text-nowrap">(app/Http/Controllers/Auth/LoginController.php:59)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Listeners/CacheUserOnLogin.php:34)</span></span></li>
<li><strong>Redis</strong> <code>GET regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az országkód → jogi régió (pl. HU → EU) leképezés a cache-ből (LegalCountry::getRegionsForCountries()). A jogi megfelelőség és a visszatérítési szabályok ebből tudják, melyik régióhoz tartozik egy ország. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az országok listája a jogi régiókkal való összerendeléshez (cache-miss után a regions_for_countries cache feltöltéséhez). <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_regions WHERE id IN (…)</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A jogi régiók beolvasása (pl. EU): az ország → régió leképezés második fele. <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>Redis</strong> <code>SETEX regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A leképezés cache-be írása a legal_countries/legal_regions lekérdezése után. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET temp_region_code, updated_at WHERE id = ?</code><span class="doc-op-note">Az ideiglenes (utazás közbeni) jogi régió törlése, ha a user hazatért a saját régiójába. <span class="text-nowrap">(app/Services/LegalComplianceService.php:98)</span></span></li>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Support/PrefetchingUserProvider.php:53)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL {email}|{ip}</code><span class="doc-op-note">A belépési kísérletek számlálójának nullázása sikeres belépés után.</span></li>
<li><strong>Redis</strong> <code>DEL {email}|{ip}:timer</code><span class="doc-op-note">A kísérlet-számláló ablakának törlése (sikeres művelet után a számláló nullázódik).</span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>Redis</strong> <code>EVAL {email}|{ip}:timer [SETEX, ha nincs (add)]</code> <em>(ág: #3)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) ablakának indítása: a lejárat időpontja, ha még nincs (<code>Cache::add</code>, Lua).</span></li>
<li><strong>Redis</strong> <code>EVAL {email}|{ip} [SETEX, ha nincs (add)]</code> <em>(ág: #3)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) létrehozása 0-val, ha még nincs (<code>Cache::add</code>, Lua).</span></li>
<li><strong>Redis</strong> <code>INCRBY {email}|{ip}</code> <em>(ág: #3)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) növelése.</span></li>
<li><strong>Redis</strong> <code>GET {email}|{ip}:timer</code> <em>(ág: #4)</em><span class="doc-op-note">A zárolás lejáratának olvasása (a „próbáld újra X mp múlva” üzenethez).</span></li>
</ul>
<h4 id="r-get-login-link">GET /login/link <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Belépés e-mail linkkel: címmegadó oldal.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\LoginLinkController&#64;show</code></li>
<li><strong>Middleware:</strong> <code>guest</code></li>
<li><strong>Mérés:</strong> 3 kérés, 2 teszt, 1 ág (további 1 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 3 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 6 miss esetén / 3 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_changing_the_address_returns_to_the_empty_form</code></span></td>
<td>1 / 0</td>
<td>–</td>
<td>3 / 1</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET login_link_sent_at:{hash}{hash}</code><span class="doc-op-note">A belépő link legutóbbi kiküldésének időpontja (a kulcsban az e-mail HMAC-ja): az újraküldési várakozás ellenőrzéséhez. <span class="text-nowrap">(app/Services/LoginLinkService.php:75)</span></span></li>
<li><strong>Redis</strong> <code>GET published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">Az adott ország (a példában HU) legutóbb publikált jogi dokumentumainak verziói (ÁSZF, adatkezelés, marketing). Az EnsureLegalCompliance middleware ebből dönti el, hogy a user a legfrissebb verziót fogadta-e el. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_documents ⨝ legal_regions ⨝ legal_document_countries ⨝ legal_countries WHERE is_published = ? AND NOT EXISTS (újabb publikált verzió) AND code = ?</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">A user országára publikált legfrissebb jogi dokumentumok verziói (típusonként és régiónként a legnagyobb verzió), cache-miss után. <span class="text-nowrap">(app/Models/LegalDocument.php:137)</span></span></li>
<li><strong>Redis</strong> <code>SETEX published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">A publikált jogi verziók cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
</ol>
<h4 id="r-post-login-link">POST /login/link <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Belépési link küldése e-mailben.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\LoginLinkController&#64;send</code></li>
<li><strong>Middleware:</strong> <code>guest</code>, <code>throttle.light:6,1,login-link-send</code>, <code>bot-block</code></li>
<li><strong>Mérés:</strong> 18 kérés, 16 teszt, 2 ág (további 3 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 6 (4 írás), Queue 2, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1, Redis 6 (4 írás), Queue 2, throttle 1 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 12 miss esetén / 12 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/login/link</code><br><span class="text-muted small">pl. <code>test_requesting_a_new_link_invalidates_the_previous_one</code></span></td>
<td>1</td>
<td>–</td>
<td>6</td>
<td>–</td>
<td>2</td>
<td>4</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>nem található (404)<br><span class="text-muted small">pl. <code>test_the_endpoints_return_404_when_the_method_is_switched_off</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET login_link_sent_at:{hash}{hash}</code>; −Redis <code>SETEX login_link_sent_at:{hash}{hash}</code>; −MySQL <code>SELECT users WHERE email = ? AND deleted_at IS NULL LIMIT 1</code>; −Redis <code>GET login_link_user:{id}</code>; … (+7)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:login-link-send:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>GET login_link_sent_at:{hash}{hash}</code><span class="doc-op-note">A belépő link legutóbbi kiküldésének időpontja (a kulcsban az e-mail HMAC-ja): az újraküldési várakozás ellenőrzéséhez. <span class="text-nowrap">(app/Services/LoginLinkService.php:75)</span></span></li>
<li><strong>Redis</strong> <code>SETEX login_link_sent_at:{hash}{hash}</code><span class="doc-op-note">A kiküldés időpontjának rögzítése az újraküldési várakozáshoz - ismeretlen e-mailnél is, hogy a válasz ne árulja el, létezik-e a fiók. <span class="text-nowrap">(app/Services/LoginLinkService.php:40)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE email = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">A user megkeresése e-mail cím alapján (a törölt fiókokat a soft delete kihagyja): a belépés, a jelszó-visszaállítás és a belépő link ezzel azonosítja a fiókot. <span class="text-nowrap">(app/Services/LoginLinkService.php:42)</span></span></li>
<li><strong>Redis</strong> <code>GET login_link_user:{id}</code><span class="doc-op-note">A user jelenleg érvényes belépő linkjének token-hash-e, hogy új link kiadásakor a régit érvényteleníteni lehessen. <span class="text-nowrap">(app/Services/LoginLinkService.php:48)</span></span></li>
<li><strong>Redis</strong> <code>DEL login_link:{hash}{hash}</code><span class="doc-op-note">A user korábbi belépő linkjének érvénytelenítése az új link kiadása előtt. <span class="text-nowrap">(app/Services/LoginLinkService.php:49)</span></span></li>
<li><strong>Redis</strong> <code>SETEX login_link:{hash}{hash}</code><span class="doc-op-note">Az új belépő link token-hash → user ID párjának tárolása a link lejáratáig (15 perc). <span class="text-nowrap">(app/Services/LoginLinkService.php:55)</span></span></li>
<li><strong>Redis</strong> <code>SETEX login_link_user:{id}</code><span class="doc-op-note">Az új link token-hash-ének megjegyzése a userhez (egyszerre csak egy link érvényes). <span class="text-nowrap">(app/Services/LoginLinkService.php:56)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Queue</strong> <code>job: SendQueuedNotifications (Notifications\LoginLinkNotification) [mail]</code> <em>(alap sor)</em></li>
</ol>
<h4 id="r-post-login-link-resend">POST /login/link/resend <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A link újraküldése a sessionben lévő címre.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\LoginLinkController&#64;resend</code></li>
<li><strong>Middleware:</strong> <code>guest</code>, <code>throttle.light:6,1,login-link-send</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 1 ág (további 2 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 6 (4 írás), Queue 2, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1, Redis 6 (4 írás), Queue 2, throttle 1 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 12 miss esetén / 12 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/login/link</code><br><span class="text-muted small">pl. <code>test_resending_emails_a_new_link_to_the_same_address_after_the_wait</code></span></td>
<td>1</td>
<td>–</td>
<td>6</td>
<td>–</td>
<td>2</td>
<td>4</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:login-link-send:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>GET login_link_sent_at:{hash}{hash}</code><span class="doc-op-note">A belépő link legutóbbi kiküldésének időpontja (a kulcsban az e-mail HMAC-ja): az újraküldési várakozás ellenőrzéséhez. <span class="text-nowrap">(app/Services/LoginLinkService.php:75)</span></span></li>
<li><strong>Redis</strong> <code>SETEX login_link_sent_at:{hash}{hash}</code><span class="doc-op-note">A kiküldés időpontjának rögzítése az újraküldési várakozáshoz - ismeretlen e-mailnél is, hogy a válasz ne árulja el, létezik-e a fiók. <span class="text-nowrap">(app/Services/LoginLinkService.php:40)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE email = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">A user megkeresése e-mail cím alapján (a törölt fiókokat a soft delete kihagyja): a belépés, a jelszó-visszaállítás és a belépő link ezzel azonosítja a fiókot. <span class="text-nowrap">(app/Services/LoginLinkService.php:42)</span></span></li>
<li><strong>Redis</strong> <code>GET login_link_user:{id}</code><span class="doc-op-note">A user jelenleg érvényes belépő linkjének token-hash-e, hogy új link kiadásakor a régit érvényteleníteni lehessen. <span class="text-nowrap">(app/Services/LoginLinkService.php:48)</span></span></li>
<li><strong>Redis</strong> <code>DEL login_link:{hash}{hash}</code><span class="doc-op-note">A user korábbi belépő linkjének érvénytelenítése az új link kiadása előtt. <span class="text-nowrap">(app/Services/LoginLinkService.php:49)</span></span></li>
<li><strong>Redis</strong> <code>SETEX login_link:{hash}{hash}</code><span class="doc-op-note">Az új belépő link token-hash → user ID párjának tárolása a link lejáratáig (15 perc). <span class="text-nowrap">(app/Services/LoginLinkService.php:55)</span></span></li>
<li><strong>Redis</strong> <code>SETEX login_link_user:{id}</code><span class="doc-op-note">Az új link token-hash-ének megjegyzése a userhez (egyszerre csak egy link érvényes). <span class="text-nowrap">(app/Services/LoginLinkService.php:56)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Queue</strong> <code>job: SendQueuedNotifications (Notifications\LoginLinkNotification) [mail]</code> <em>(alap sor)</em></li>
</ol>
<h4 id="r-post-login-link-reset">POST /login/link/reset <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Vissza az első lépéshez (másik cím megadása).</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\LoginLinkController&#64;reset</code></li>
<li><strong>Middleware:</strong> <code>guest</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 2 miss esetén / 2 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/login/link</code><br><span class="text-muted small">pl. <code>test_changing_the_address_returns_to_the_empty_form</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<h4 id="r-get-login-link-token">GET /login/link/{token} <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A linkre kattintás: megerősítő oldal (még nem lépteti be, nem használja el a linket).</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\LoginLinkController&#64;confirm</code></li>
<li><strong>Middleware:</strong> <code>guest</code>, <code>throttle.light:20,1,login-link-confirm</code></li>
<li><strong>Mérés:</strong> 4 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 1, throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1, Redis 1, throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 5 miss esetén / 5 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_opening_the_link_shows_a_confirmation_without_logging_in_or_using_it_up</code> · 4 kérés</span></td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:login-link-confirm:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>GET login_link:{hash}{hash}</code><span class="doc-op-note">A link token-hash-éhez tartozó user ID megkeresése: így azonosítja, ki léphet be a linkkel. A tokenből csak hash kerül a tárolóba. <span class="text-nowrap">(app/Services/LoginLinkService.php:86)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(app/Services/LoginLinkService.php:88)</span></span></li>
</ol>
<h4 id="r-post-login-link-token">POST /login/link/{token} <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Belépés a linkkel (egyszer használható).</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\LoginLinkController&#64;consume</code></li>
<li><strong>Middleware:</strong> <code>guest</code>, <code>throttle.light:10,1,login-link-consume</code></li>
<li><strong>Mérés:</strong> 7 kérés, 5 teszt, 1 ág (további 4 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2 (1 írás), Redis 9 (7 írás), Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2 (1 írás), Redis 9 (7 írás), Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 16 miss esetén / 16 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_confirming_the_link_logs_the_user_in_and_activates_an_unverified_account</code></span></td>
<td>2</td>
<td>–</td>
<td>9</td>
<td>–</td>
<td>2</td>
<td>8</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:login-link-consume:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>GET login_link:{hash}{hash}</code><span class="doc-op-note">A link token-hash-éhez tartozó user ID megkeresése: így azonosítja, ki léphet be a linkkel. A tokenből csak hash kerül a tárolóba. <span class="text-nowrap">(app/Services/LoginLinkService.php:101)</span></span></li>
<li><strong>Redis</strong> <code>DEL login_link:{hash}{hash}</code><span class="doc-op-note">A user korábbi belépő linkjének érvénytelenítése az új link kiadása előtt. <span class="text-nowrap">(app/Services/LoginLinkService.php:103)</span></span></li>
<li><strong>Redis</strong> <code>DEL login_link_user:{id}</code><span class="doc-op-note">A user link-hivatkozásának törlése, mert a link felhasználásra került. <span class="text-nowrap">(app/Services/LoginLinkService.php:118)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(app/Services/LoginLinkService.php:120)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET email_verified_at, updated_at WHERE id = ?</code><span class="doc-op-note">Az e-mail cím megerősítettre állítása (a megerősítő vagy belépő linket csak a postafiók birtokosa kaphatta meg). <span class="text-nowrap">(app/Http/Controllers/Auth/LoginLinkController.php:114)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>Redis</strong> <code>DEL {session_id}</code> <em>(fő Redis)</em><span class="doc-op-note">A régi session törlése a session-azonosító cseréjekor (belépés, kilépés, jelszócsere: a session fixation elleni védelem). <span class="text-nowrap">(app/Http/Controllers/Auth/LoginLinkController.php:119)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Listeners/CacheUserOnLogin.php:34)</span></span></li>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Support/PrefetchingUserProvider.php:53)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<h4 id="r-get-login-phone">GET /login/phone <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Belépés telefonszámmal: számmegadó oldal.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\PhoneLoginController&#64;show</code></li>
<li><strong>Middleware:</strong> <code>guest</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 2 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 5 miss esetén / 2 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), nem található (404)<br><span class="text-muted small">pl. <code>test_the_page_explains_how_data_is_handled_before_registration</code> · 3 kérés</span></td>
<td>1 / 0</td>
<td>–</td>
<td>2 / 0</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">Az adott ország (a példában HU) legutóbb publikált jogi dokumentumainak verziói (ÁSZF, adatkezelés, marketing). Az EnsureLegalCompliance middleware ebből dönti el, hogy a user a legfrissebb verziót fogadta-e el. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_documents ⨝ legal_regions ⨝ legal_document_countries ⨝ legal_countries WHERE is_published = ? AND NOT EXISTS (újabb publikált verzió) AND code = ?</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">A user országára publikált legfrissebb jogi dokumentumok verziói (típusonként és régiónként a legnagyobb verzió), cache-miss után. <span class="text-nowrap">(app/Models/LegalDocument.php:137)</span></span></li>
<li><strong>Redis</strong> <code>SETEX published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">A publikált jogi verziók cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
</ol>
<h4 id="r-post-login-phone">POST /login/phone <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>SMS-kód küldése a megadott számra.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\PhoneLoginController&#64;send</code></li>
<li><strong>Middleware:</strong> <code>guest</code>, <code>throttle.light:5,10,sms</code>, <code>bot-block</code></li>
<li><strong>Mérés:</strong> 18 kérés, 16 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 9 (7 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 9 (7 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 13 miss esetén / 13 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/login/phone</code><br><span class="text-muted small">pl. <code>test_a_national_format_number_is_normalized_to_e164</code> · 12 kérés</span></td>
<td>–</td>
<td>–</td>
<td>9</td>
<td>–</td>
<td>1</td>
<td>7</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/login/phone</code><br><span class="text-muted small">pl. <code>test_the_daily_limit_stops_further_sms</code></span></td>
<td>–</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>+Redis <code>GET phone_code_daily:{hash}{hash}:timer</code>; −Redis <code>EVAL phone_code_daily:{hash}{hash}:timer [SETEX, ha nincs (add)]</code>; −Redis <code>EVAL phone_code_daily:{hash}{hash} [SETEX, ha nincs (add)]</code>; −Redis <code>INCRBY phone_code_daily:{hash}{hash}</code>; −Redis <code>SETEX phone_code:{hash}{hash}</code>; … (+3)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/home</code>, nem található (404)<br><span class="text-muted small">pl. <code>test_an_invalid_phone_number_is_rejected_without_sending_an_sms</code> · 5 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET phone_code_sent_at:{hash}{hash}</code>; −Redis <code>GET phone_code_daily:{hash}{hash}</code>; −Redis <code>EVAL phone_code_daily:{hash}{hash}:timer [SETEX, ha nincs (add)]</code>; −Redis <code>EVAL phone_code_daily:{hash}{hash} [SETEX, ha nincs (add)]</code>; … (+8)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:sms:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>GET phone_code_sent_at:{hash}{hash}</code><span class="doc-op-note">A legutóbbi SMS-kiküldés időpontja az újraküldési várakozás ellenőrzéséhez. <span class="text-nowrap">(app/Services/PhoneCodeService.php:87)</span></span></li>
<li><strong>Redis</strong> <code>GET phone_code_daily:{hash}{hash}</code><span class="doc-op-note">Az adott telefonszámra aznap kiküldött SMS-ek száma (a szám HMAC-jával kulcsolva): a napi limit (SMS-pumping és költség elleni védelem) ellenőrzése. <span class="text-nowrap">(app/Services/PhoneCodeService.php:57)</span></span></li>
<li><strong>Redis</strong> <code>EVAL phone_code_daily:{hash}{hash}:timer [SETEX, ha nincs (add)]</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) ablakának indítása: a lejárat időpontja, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Services/PhoneCodeService.php:65)</span></span></li>
<li><strong>Redis</strong> <code>EVAL phone_code_daily:{hash}{hash} [SETEX, ha nincs (add)]</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) létrehozása 0-val, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Services/PhoneCodeService.php:65)</span></span></li>
<li><strong>Redis</strong> <code>INCRBY phone_code_daily:{hash}{hash}</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) növelése. <span class="text-nowrap">(app/Services/PhoneCodeService.php:65)</span></span></li>
<li><strong>Redis</strong> <code>SETEX phone_code:{hash}{hash}</code><span class="doc-op-note">Az SMS-ben küldött kód hash-ének tárolása rövid lejárattal; a kód maga nem kerül a tárolóba. <span class="text-nowrap">(app/Services/PhoneCodeService.php:70)</span></span></li>
<li><strong>Redis</strong> <code>SETEX phone_code_sent_at:{hash}{hash}</code><span class="doc-op-note">A kiküldés időpontjának rögzítése az újraküldési várakozáshoz. <span class="text-nowrap">(app/Services/PhoneCodeService.php:71)</span></span></li>
<li><strong>Redis</strong> <code>DEL phone_code_attempts:{hash}{hash}</code><span class="doc-op-note">A sikeres ellenőrzés után a próbálkozás-számláló törlése. <span class="text-nowrap">(app/Services/PhoneCodeService.php:72)</span></span></li>
<li><strong>Redis</strong> <code>DEL phone_code_attempts:{hash}{hash}:timer</code><span class="doc-op-note">A kísérlet-számláló ablakának törlése (sikeres művelet után a számláló nullázódik). <span class="text-nowrap">(app/Services/PhoneCodeService.php:72)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>Redis</strong> <code>GET phone_code_daily:{hash}{hash}:timer</code> <em>(ág: #2)</em><span class="doc-op-note">A telefonszámonkénti napi SMS-limit számlálójának lejárati kulcsa (RateLimiter). <span class="text-nowrap">(app/Services/PhoneCodeService.php:57)</span></span></li>
</ul>
<h4 id="r-post-login-phone-resend">POST /login/phone/resend <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Az SMS újraküldése.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\PhoneLoginController&#64;resend</code></li>
<li><strong>Middleware:</strong> <code>guest</code>, <code>throttle.light:5,10,sms</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 9 (7 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 9 (7 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 13 miss esetén / 13 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/login/phone</code><br><span class="text-muted small">pl. <code>test_resending_sends_a_new_code_to_the_same_number_after_the_wait</code></span></td>
<td>–</td>
<td>–</td>
<td>9</td>
<td>–</td>
<td>1</td>
<td>7</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/login/phone</code><br><span class="text-muted small">pl. <code>test_resending_within_the_wait_shows_the_remaining_seconds_without_sending</code></span></td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET phone_code_daily:{hash}{hash}</code>; −Redis <code>EVAL phone_code_daily:{hash}{hash}:timer [SETEX, ha nincs (add)]</code>; −Redis <code>EVAL phone_code_daily:{hash}{hash} [SETEX, ha nincs (add)]</code>; −Redis <code>INCRBY phone_code_daily:{hash}{hash}</code>; … (+7)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/login/phone</code><br><span class="text-muted small">pl. <code>test_resending_without_a_requested_number_returns_to_the_form</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET phone_code_sent_at:{hash}{hash}</code>; −Redis <code>GET phone_code_daily:{hash}{hash}</code>; −Redis <code>EVAL phone_code_daily:{hash}{hash}:timer [SETEX, ha nincs (add)]</code>; −Redis <code>EVAL phone_code_daily:{hash}{hash} [SETEX, ha nincs (add)]</code>; … (+8)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:sms:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>GET phone_code_sent_at:{hash}{hash}</code><span class="doc-op-note">A legutóbbi SMS-kiküldés időpontja az újraküldési várakozás ellenőrzéséhez. <span class="text-nowrap">(app/Services/PhoneCodeService.php:87)</span></span></li>
<li><strong>Redis</strong> <code>GET phone_code_daily:{hash}{hash}</code><span class="doc-op-note">Az adott telefonszámra aznap kiküldött SMS-ek száma (a szám HMAC-jával kulcsolva): a napi limit (SMS-pumping és költség elleni védelem) ellenőrzése. <span class="text-nowrap">(app/Services/PhoneCodeService.php:57)</span></span></li>
<li><strong>Redis</strong> <code>EVAL phone_code_daily:{hash}{hash}:timer [SETEX, ha nincs (add)]</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) ablakának indítása: a lejárat időpontja, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Services/PhoneCodeService.php:65)</span></span></li>
<li><strong>Redis</strong> <code>EVAL phone_code_daily:{hash}{hash} [SETEX, ha nincs (add)]</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) létrehozása 0-val, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Services/PhoneCodeService.php:65)</span></span></li>
<li><strong>Redis</strong> <code>INCRBY phone_code_daily:{hash}{hash}</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) növelése. <span class="text-nowrap">(app/Services/PhoneCodeService.php:65)</span></span></li>
<li><strong>Redis</strong> <code>SETEX phone_code:{hash}{hash}</code><span class="doc-op-note">Az SMS-ben küldött kód hash-ének tárolása rövid lejárattal; a kód maga nem kerül a tárolóba. <span class="text-nowrap">(app/Services/PhoneCodeService.php:70)</span></span></li>
<li><strong>Redis</strong> <code>SETEX phone_code_sent_at:{hash}{hash}</code><span class="doc-op-note">A kiküldés időpontjának rögzítése az újraküldési várakozáshoz. <span class="text-nowrap">(app/Services/PhoneCodeService.php:71)</span></span></li>
<li><strong>Redis</strong> <code>DEL phone_code_attempts:{hash}{hash}</code><span class="doc-op-note">A sikeres ellenőrzés után a próbálkozás-számláló törlése. <span class="text-nowrap">(app/Services/PhoneCodeService.php:72)</span></span></li>
<li><strong>Redis</strong> <code>DEL phone_code_attempts:{hash}{hash}:timer</code><span class="doc-op-note">A kísérlet-számláló ablakának törlése (sikeres művelet után a számláló nullázódik). <span class="text-nowrap">(app/Services/PhoneCodeService.php:72)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<h4 id="r-post-login-phone-reset">POST /login/phone/reset <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Vissza a szám megadásához.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\PhoneLoginController&#64;reset</code></li>
<li><strong>Middleware:</strong> <code>guest</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 2 miss esetén / 2 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/login/phone</code><br><span class="text-muted small">pl. <code>test_changing_the_number_forgets_it_so_the_code_can_no_longer_be_used</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<h4 id="r-post-login-phone-verify">POST /login/phone/verify <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>SMS-kód ellenőrzése és belépés (új számnál a regisztráció folytatása).</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\PhoneLoginController&#64;verify</code></li>
<li><strong>Middleware:</strong> <code>guest</code>, <code>throttle.light:10,1,login-phone-verify</code></li>
<li><strong>Mérés:</strong> 8 kérés, 8 teszt, 3 ág (további 1 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 11 (9 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1, Redis 11 (9 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 16 miss esetén / 16 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_a_valid_code_logs_in_the_owner_of_the_phone_number</code></span></td>
<td>1</td>
<td>–</td>
<td>11</td>
<td>–</td>
<td>1</td>
<td>9</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_a_wrong_code_does_not_log_in</code></span></td>
<td>–</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>1</td>
<td>3</td>
<td>−Redis <code>DEL phone_code:{hash}{hash}</code>; −Redis <code>DEL phone_code_sent_at:{hash}{hash}</code>; −Redis <code>DEL phone_code_attempts:{hash}{hash}</code>; −Redis <code>DEL phone_code_attempts:{hash}{hash}:timer</code>; … (+4)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/login/phone</code><br><span class="text-muted small">pl. <code>test_changing_the_number_forgets_it_so_the_code_can_no_longer_be_used</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET phone_code:{hash}{hash}</code>; −Redis <code>EVAL phone_code_attempts:{hash}{hash}:timer [SETEX, ha nincs (add)]</code>; −Redis <code>EVAL phone_code_attempts:{hash}{hash} [SETEX, ha nincs (add)]</code>; −Redis <code>INCRBY phone_code_attempts:{hash}{hash}</code>; … (+11)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:login-phone-verify:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>GET phone_code:{hash}{hash}</code><span class="doc-op-note">Az SMS-ben küldött kód hash-ének beolvasása (a szám HMAC-jával kulcsolva), hogy összevethesse a beírt kóddal. <span class="text-nowrap">(app/Services/PhoneCodeService.php:97)</span></span></li>
<li><strong>Redis</strong> <code>EVAL phone_code_attempts:{hash}{hash}:timer [SETEX, ha nincs (add)]</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) ablakának indítása: a lejárat időpontja, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Services/PhoneCodeService.php:103)</span></span></li>
<li><strong>Redis</strong> <code>EVAL phone_code_attempts:{hash}{hash} [SETEX, ha nincs (add)]</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) létrehozása 0-val, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Services/PhoneCodeService.php:103)</span></span></li>
<li><strong>Redis</strong> <code>INCRBY phone_code_attempts:{hash}{hash}</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) növelése. <span class="text-nowrap">(app/Services/PhoneCodeService.php:103)</span></span></li>
<li><strong>Redis</strong> <code>DEL phone_code:{hash}{hash}</code><span class="doc-op-note">A kód felhasználása után törlése, hogy csak egyszer lehessen használni. <span class="text-nowrap">(app/Services/PhoneCodeService.php:118)</span></span></li>
<li><strong>Redis</strong> <code>DEL phone_code_sent_at:{hash}{hash}</code><span class="doc-op-note">A kód felhasználása után az újraküldési időbélyeg törlése (a kód érvényét vesztette). <span class="text-nowrap">(app/Services/PhoneCodeService.php:119)</span></span></li>
<li><strong>Redis</strong> <code>DEL phone_code_attempts:{hash}{hash}</code><span class="doc-op-note">A sikeres ellenőrzés után a próbálkozás-számláló törlése. <span class="text-nowrap">(app/Services/PhoneCodeService.php:120)</span></span></li>
<li><strong>Redis</strong> <code>DEL phone_code_attempts:{hash}{hash}:timer</code><span class="doc-op-note">A kísérlet-számláló ablakának törlése (sikeres művelet után a számláló nullázódik). <span class="text-nowrap">(app/Services/PhoneCodeService.php:120)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE phone_hash = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">A telefonszám HMAC-lenyomata alapján a fiók megkeresése (a szám nyíltan nem kereshető, mert titkosítva tárolódik). <span class="text-nowrap">(app/Models/User.php:93)</span></span></li>
<li><strong>Redis</strong> <code>DEL {session_id}</code> <em>(fő Redis)</em><span class="doc-op-note">A régi session törlése a session-azonosító cseréjekor (belépés, kilépés, jelszócsere: a session fixation elleni védelem). <span class="text-nowrap">(app/Http/Controllers/Auth/PhoneLoginController.php:141)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Listeners/CacheUserOnLogin.php:34)</span></span></li>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Support/PrefetchingUserProvider.php:53)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<h4 id="r-get-login-provider">GET /login/{provider} <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Átirányítás a social providerhez (Google/Facebook).</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\SocialLoginController&#64;redirect</code></li>
<li><strong>Middleware:</strong> <code>guest</code></li>
<li><strong>Mérés:</strong> 4 kérés, 4 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 2 miss esetén / 2 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/o/oauth2/auth</code>, nem található (404)<br><span class="text-muted small">pl. <code>test_redirect_returns_404_when_the_provider_is_not_configured</code> · 4 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<h4 id="r-get-login-provider-callback">GET /login/{provider}/callback <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Social belépés visszahívása: fiók keresése/összekötése, vagy regisztráció indítása.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\SocialLoginController&#64;callback</code></li>
<li><strong>Middleware:</strong> <code>guest</code></li>
<li><strong>Mérés:</strong> 19 kérés, 19 teszt, 3 ág (további 3 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3 (1 írás), Redis 3 (2 írás), Queue 2, workerben 4</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 3 (1 írás), Redis 3 (2 írás), Queue 2, workerben 4</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 10 miss esetén / 10 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_callback_auto_links_to_an_existing_verified_user_with_the_same_email</code></span></td>
<td>3</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>2</td>
<td>3</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_callback_logs_in_the_user_for_an_already_linked_social_account</code></span></td>
<td>2</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>2</td>
<td>+MySQL <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code>; −MySQL <code>SELECT users WHERE email = ? AND deleted_at IS NULL LIMIT 1</code>; −MySQL <code>INSERT social_accounts</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; … (+1)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/login</code> <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_callback_handles_socialite_failures_gracefully</code></span></td>
<td>2</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>2</td>
<td>+MySQL <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>BEGIN</code>; +MySQL <code>INSERT logged_events</code>; +MySQL <code>COMMIT</code>; … (+2); −MySQL <code>SELECT social_accounts WHERE provider = ? AND provider_user_id = ? LI…</code>; −MySQL <code>SELECT users WHERE email = ? AND deleted_at IS NULL LIMIT 1</code>; −MySQL <code>INSERT social_accounts</code>; −job <code>job: RecordHybridAuditLogJob</code>; … (+5)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT social_accounts WHERE provider = ? AND provider_user_id = ? LIMIT 1</code><span class="doc-op-note">A provider-azonosító alapján a már összekötött fiók megkeresése a social belépésnél. <span class="text-nowrap">(app/Http/Controllers/Auth/SocialLoginController.php:109)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE email = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">A user megkeresése e-mail cím alapján (a törölt fiókokat a soft delete kihagyja): a belépés, a jelszó-visszaállítás és a belépő link ezzel azonosítja a fiókot. <span class="text-nowrap">(app/Http/Controllers/Auth/SocialLoginController.php:122)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT social_accounts</code><span class="doc-op-note">A social (Google/Facebook) fiók összekötése a userrel, hogy legközelebb a provider-azonosítóval beléphessen. <span class="text-nowrap">(app/Http/Controllers/Auth/SocialLoginController.php:130)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL {session_id}</code> <em>(fő Redis)</em><span class="doc-op-note">A régi session törlése a session-azonosító cseréjekor (belépés, kilépés, jelszócsere: a session fixation elleni védelem). <span class="text-nowrap">(app/Http/Controllers/Auth/SocialLoginController.php:136)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Listeners/CacheUserOnLogin.php:34)</span></span></li>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Support/PrefetchingUserProvider.php:53)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code> <em>(ág: #2)</em><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(app/Http/Controllers/Auth/SocialLoginController.php:113)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code> <em>(ág: #3)</em><span class="doc-op-note">Annak ellenőrzése, hogy a naplózott hiba/esemény már szerepel-e (aláírás alapján): a hibabejelentő egy sorba vonja az ismétlődőket. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT logged_events</code> <em>(ág: #3)</em><span class="doc-op-note">Új naplózott esemény (figyelmeztetés/hiba) rögzítése az admin "Exceptions" oldalhoz. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>Redis</strong> <code>GET error_reporter:log:skipped:{hash}</code> <em>(ág: #3)</em><span class="doc-op-note">A hibanapló-fék számlálója: hányszor maradt ki ugyanannak a hibának az írása az utolsó mentés óta. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>Redis</strong> <code>DEL error_reporter:log:skipped:{hash}</code> <em>(ág: #3)</em><span class="doc-op-note">A kihagyott (fékezett) hibanapló-írások számlálójának kiolvasása és törlése (<code>Cache::pull</code>), hogy a következő írás összesítve rögzítse őket. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
</ul>
<h4 id="r-post-logout">POST /logout <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Kijelentkezés.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\LoginController&#64;logout</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 5 kérés, 5 teszt, 1 ág (további 1 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1 (1 írás), Redis 5 (5 írás), Queue 1, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1 (1 írás), Redis 5 (5 írás), Queue 1, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 0 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 10 miss esetén / 10 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_the_escape_routes_stay_reachable_for_an_unverified_user</code> · 4 kérés</span></td>
<td>1</td>
<td>–</td>
<td>5</td>
<td>–</td>
<td>1</td>
<td>6</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>UPDATE users SET remember_token WHERE id = ?</code><span class="doc-op-note">A "maradjak bejelentkezve" token újragenerálása/törlése (kijelentkezéskor, illetve új belépéskor), hogy a régi cookie ne maradjon érvényes.</span></li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Listeners/RemoveUserFromCacheOnLogout.php:25)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL {session_id}</code> <em>(fő Redis)</em><span class="doc-op-note">A régi session törlése a session-azonosító cseréjekor (belépés, kilépés, jelszócsere: a session fixation elleni védelem).</span></li>
</ol>
<h4 id="r-get-register">GET /register <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Regisztrációs űrlap.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\RegisterController&#64;showRegistrationForm</code></li>
<li><strong>Middleware:</strong> <code>guest</code></li>
<li><strong>Mérés:</strong> 5 kérés, 5 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3, Redis 4 (2 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 9 miss esetén / 2 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_register_page_without_country_parameter_fills_the_hidden_country_code</code> · 5 kérés</span></td>
<td>3 / 0</td>
<td>–</td>
<td>4 / 0</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">Az országkód → jogi régió (pl. HU → EU) leképezés a cache-ből (LegalCountry::getRegionsForCountries()). A jogi megfelelőség és a visszatérítési szabályok ebből tudják, melyik régióhoz tartozik egy ország. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">Az országok listája a jogi régiókkal való összerendeléshez (cache-miss után a regions_for_countries cache feltöltéséhez). <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_regions WHERE id IN (…)</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">A jogi régiók beolvasása (pl. EU): az ország → régió leképezés második fele. <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>Redis</strong> <code>SETEX regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">A leképezés cache-be írása a legal_countries/legal_regions lekérdezése után. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>Redis</strong> <code>GET published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">Az adott ország (a példában HU) legutóbb publikált jogi dokumentumainak verziói (ÁSZF, adatkezelés, marketing). Az EnsureLegalCompliance middleware ebből dönti el, hogy a user a legfrissebb verziót fogadta-e el. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_documents ⨝ legal_regions ⨝ legal_document_countries ⨝ legal_countries WHERE is_published = ? AND NOT EXISTS (újabb publikált verzió) AND code = ?</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">A user országára publikált legfrissebb jogi dokumentumok verziói (típusonként és régiónként a legnagyobb verzió), cache-miss után. <span class="text-nowrap">(app/Models/LegalDocument.php:137)</span></span></li>
<li><strong>Redis</strong> <code>SETEX published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">A publikált jogi verziók cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
</ol>
<h4 id="r-post-register">POST /register <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Regisztráció: user létrehozása, jogi elfogadások rögzítése, megerősítő e-mail, belépés.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\RegisterController&#64;register</code></li>
<li><strong>Middleware:</strong> <code>guest</code>, <code>bot-block</code>, <code>throttle:5,1,register</code></li>
<li><strong>Mérés:</strong> 17 kérés, 12 teszt, 5 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 9 (3 írás), Redis 12 (9 írás), Queue 5, throttle 5 Redis, workerben 9</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 6 (3 írás), Redis 8 (7 írás), Queue 5, throttle 5 Redis, workerben 9</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 6 olvasás a readerről, 0 olvasás a writerről, 3 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 33 miss esetén / 26 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_registration_creates_the_user_and_logs_legal_acceptance</code> · 3 kérés</span></td>
<td>9 / 6</td>
<td>–</td>
<td>12 / 8</td>
<td>–</td>
<td>5</td>
<td>12</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_registration_is_rate_limited</code> · 4 kérés</span></td>
<td>6</td>
<td>–</td>
<td>7</td>
<td>–</td>
<td>5</td>
<td>10</td>
<td>−Redis <code>GET auth_user:{id}</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_registration_is_rejected_for_a_banned_email_address</code> · 7 kérés</span></td>
<td>6 / 3</td>
<td>–</td>
<td>4 / 0</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>−MySQL <code>INSERT users</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+10)</td>
</tr>
<tr>
<td>4</td>
<td>tiltott (403), validációs hiba (422)<br><span class="text-muted small">pl. <code>test_a_guests_password_reminders_do_not_block_registration</code> · 2 kérés</span></td>
<td>2 / 0</td>
<td>–</td>
<td>4 / 0</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>−MySQL <code>SELECT COUNT users WHERE email = ?</code>; −MySQL <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR ex…</code>; −MySQL <code>SELECT COUNT legal_countries WHERE code = ?</code>; −MySQL <code>INSERT users</code>; … (+13)</td>
</tr>
<tr>
<td>5</td>
<td>túl sok kérés (429)<br><span class="text-muted small">pl. <code>test_registration_is_rate_limited</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+Redis <code>GET register{hash}:timer</code>; −Redis <code>GET register{hash}</code>; −Redis <code>EVAL register{hash}:timer [SETEX, ha nincs (add)]</code>; −Redis <code>EVAL register{hash} [SETEX, ha nincs (add)]</code>; −Redis <code>INCRBY register{hash}</code>; … (+17)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET register{hash}</code> <em>(throttle)</em><span class="doc-op-note">A klasszikus <code>throttle:X,Y,előtag</code> számlálójának olvasása (<code>RateLimiter</code>): a kérés előtt a limithez, a válasz után még egyszer az <code>X-RateLimit-Remaining</code> fejléchez.</span></li>
<li><strong>Redis</strong> <code>EVAL register{hash}:timer [SETEX, ha nincs (add)]</code> <em>(throttle)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) ablakának indítása: a lejárat időpontja, ha még nincs (<code>Cache::add</code>, Lua).</span></li>
<li><strong>Redis</strong> <code>EVAL register{hash} [SETEX, ha nincs (add)]</code> <em>(throttle)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) létrehozása 0-val, ha még nincs (<code>Cache::add</code>, Lua).</span></li>
<li><strong>Redis</strong> <code>INCRBY register{hash}</code> <em>(throttle)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) növelése.</span></li>
<li><strong>Redis</strong> <code>GET published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az adott ország (a példában HU) legutóbb publikált jogi dokumentumainak verziói (ÁSZF, adatkezelés, marketing). Az EnsureLegalCompliance middleware ebből dönti el, hogy a user a legfrissebb verziót fogadta-e el. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_documents ⨝ legal_regions ⨝ legal_document_countries ⨝ legal_countries WHERE is_published = ? AND NOT EXISTS (újabb publikált verzió) AND code = ?</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A user országára publikált legfrissebb jogi dokumentumok verziói (típusonként és régiónként a legnagyobb verzió), cache-miss után. <span class="text-nowrap">(app/Models/LegalDocument.php:137)</span></span></li>
<li><strong>Redis</strong> <code>SETEX published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A publikált jogi verziók cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>Redis</strong> <code>GET regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az országkód → jogi régió (pl. HU → EU) leképezés a cache-ből (LegalCountry::getRegionsForCountries()). A jogi megfelelőség és a visszatérítési szabályok ebből tudják, melyik régióhoz tartozik egy ország. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az országok listája a jogi régiókkal való összerendeléshez (cache-miss után a regions_for_countries cache feltöltéséhez). <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_regions WHERE id IN (…)</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A jogi régiók beolvasása (pl. EU): az ország → régió leképezés második fele. <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>Redis</strong> <code>SETEX regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A leképezés cache-be írása a legal_countries/legal_regions lekérdezése után. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT COUNT users WHERE email = ?</code><span class="doc-op-note">Annak ellenőrzése, hogy az e-mail cím már foglalt-e (egyediség-validáció).</span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR expires_at &gt; ?) AND kind = ? AND value_hash = ? AND reason = ?</code><span class="doc-op-note">Tiltólista-ellenőrzés: szerepel-e a hash-elt e-mail / telefonszám / kártya egy korábban kitiltott fióknál (regisztrációnál, telefon- vagy e-mail-módosításnál). <span class="text-nowrap">(app/Services/AbuseBlocklistService.php:143)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT COUNT legal_countries WHERE code = ?</code><span class="doc-op-note">Annak ellenőrzése, hogy a választott országkódhoz van-e jogi beállítás (legal_countries sor).</span></li>
<li><strong>MySQL</strong> <code>INSERT users</code><span class="doc-op-note">Az új fiók létrehozása a regisztráció végén. <span class="text-nowrap">(app/Http/Controllers/Auth/RegisterController.php:108)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT legal_acceptances</code><span class="doc-op-note">A jogi elfogadás rögzítése (melyik dokumentum melyik verzióját mikor és honnan fogadta el): jogi bizonyíték. A beállítástól függően DynamoDB-ben is tárolható. <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:93)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL user_acceptance:{id}</code><span class="doc-op-note">A user jogi elfogadás-előzményének cache-törlése (új elfogadás vagy fiókadat-változás után). <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:98)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT legal_acceptances</code><span class="doc-op-note">A jogi elfogadás rögzítése (melyik dokumentum melyik verzióját mikor és honnan fogadta el): jogi bizonyíték. A beállítástól függően DynamoDB-ben is tárolható. <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:93)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL user_acceptance:{id}</code><span class="doc-op-note">A user jogi elfogadás-előzményének cache-törlése (új elfogadás vagy fiókadat-változás után). <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:98)</span></span></li>
<li><strong>Queue</strong> <code>job: Notifications\VerifyEmailQueued</code> <em>(alap sor)</em>
<ul>
<li><strong>MySQL</strong> <code>SELECT users WHERE id IN (…)</code><span class="doc-op-note">A sorba állított job a szerializált user-modellt újra betölti azonosító alapján (SerializesModels), mielőtt kiküldi az értesítést/levelet. <span class="text-nowrap">(app/Models/User.php:298)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL {session_id}</code> <em>(fő Redis)</em><span class="doc-op-note">A régi session törlése a session-azonosító cseréjekor (belépés, kilépés, jelszócsere: a session fixation elleni védelem).</span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Listeners/CacheUserOnLogin.php:34)</span></span></li>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Support/PrefetchingUserProvider.php:53)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>GET register{hash}</code> <em>(throttle)</em><span class="doc-op-note">A klasszikus <code>throttle:X,Y,előtag</code> számlálójának olvasása (<code>RateLimiter</code>): a kérés előtt a limithez, a válasz után még egyszer az <code>X-RateLimit-Remaining</code> fejléchez.</span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>Redis</strong> <code>GET published_legal_document_versions</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(ág: #4)</em><span class="doc-op-note">A publikált jogi dokumentumok legfrissebb verziói ország nélküli usernél (<code>LegalDocument::getLatestVersions()</code>), a konténer-lokális cache mögött. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_documents ⨝ legal_regions WHERE is_published = ? AND NOT EXISTS (újabb publikált verzió)</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(ág: #4)</em><span class="doc-op-note">A publikált legfrissebb jogi dokumentumok verziói (ország nélküli usernél), cache-miss után. <span class="text-nowrap">(app/Models/LegalDocument.php:137)</span></span></li>
<li><strong>Redis</strong> <code>SETEX published_legal_document_versions</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(ág: #4)</em><span class="doc-op-note">A publikált verziók cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>Redis</strong> <code>GET register{hash}:timer</code> <em>(throttle)</em> <em>(ág: #5)</em><span class="doc-op-note">A throttle-ablak lejáratának olvasása (a 429-es válasz <code>Retry-After</code> fejlécéhez).</span></li>
</ul>
<h4 id="r-get-register-phone-complete">GET /register/phone/complete <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Telefonos regisztráció befejezése: űrlap.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\PhoneLoginController&#64;showComplete</code></li>
<li><strong>Middleware:</strong> <code>guest</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 2 miss esetén / 2 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/login/phone</code><br><span class="text-muted small">pl. <code>test_the_registration_form_requires_a_verified_phone_in_the_session</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<h4 id="r-post-register-phone-complete">POST /register/phone/complete <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Telefonos regisztráció befejezése: a user létrehozása.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\PhoneLoginController&#64;completeRegistration</code></li>
<li><strong>Middleware:</strong> <code>guest</code></li>
<li><strong>Mérés:</strong> 4 kérés, 4 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 16 (6 írás), Redis 18 (15 írás), tranzakció 1, Queue 6, workerben 11</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 13 (6 írás), Redis 14 (13 írás), tranzakció 1, Queue 6, workerben 11</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 7 olvasás a readerről, 3 olvasás a writerről, 6 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 44 miss esetén / 37 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_registering_with_a_banned_phone_number_restricts_the_new_account</code></span></td>
<td>16 / 13</td>
<td>–</td>
<td>18 / 14</td>
<td>–</td>
<td>6</td>
<td>21</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_completing_registration_creates_the_user_with_an_encrypted_phone_and_sends_email_verification</code></span></td>
<td>14 / 11</td>
<td>–</td>
<td>15 / 11</td>
<td>–</td>
<td>5</td>
<td>17</td>
<td>+job <code>job: SendQueuedNotifications (Notifications\VerifyEmailQueued) [mail]</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; −Redis <code>DEL auth_user:{id}</code>; … (+6)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_completing_registration_with_an_existing_email_is_rejected</code> · 2 kérés</span></td>
<td>6 / 3</td>
<td>–</td>
<td>4 / 0</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>−MySQL <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR ex…</code>; −MySQL <code>SELECT users WHERE phone_hash = ? AND deleted_at IS NULL LIMIT 1</code>; −MySQL <code>INSERT users</code>; −job <code>job: RecordHybridAuditLogJob</code>; … (+19)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az adott ország (a példában HU) legutóbb publikált jogi dokumentumainak verziói (ÁSZF, adatkezelés, marketing). Az EnsureLegalCompliance middleware ebből dönti el, hogy a user a legfrissebb verziót fogadta-e el. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_documents ⨝ legal_regions ⨝ legal_document_countries ⨝ legal_countries WHERE is_published = ? AND NOT EXISTS (újabb publikált verzió) AND code = ?</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A user országára publikált legfrissebb jogi dokumentumok verziói (típusonként és régiónként a legnagyobb verzió), cache-miss után. <span class="text-nowrap">(app/Models/LegalDocument.php:137)</span></span></li>
<li><strong>Redis</strong> <code>SETEX published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A publikált jogi verziók cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>Redis</strong> <code>GET regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az országkód → jogi régió (pl. HU → EU) leképezés a cache-ből (LegalCountry::getRegionsForCountries()). A jogi megfelelőség és a visszatérítési szabályok ebből tudják, melyik régióhoz tartozik egy ország. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az országok listája a jogi régiókkal való összerendeléshez (cache-miss után a regions_for_countries cache feltöltéséhez). <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_regions WHERE id IN (…)</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A jogi régiók beolvasása (pl. EU): az ország → régió leképezés második fele. <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>Redis</strong> <code>SETEX regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A leképezés cache-be írása a legal_countries/legal_regions lekérdezése után. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT COUNT users WHERE email = ?</code><span class="doc-op-note">Annak ellenőrzése, hogy az e-mail cím már foglalt-e (egyediség-validáció). <span class="text-nowrap">(app/Http/Controllers/Auth/PhoneLoginController.php:187)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR expires_at &gt; ?) AND kind = ? AND value_hash = ? AND reason = ?</code><span class="doc-op-note">Tiltólista-ellenőrzés: szerepel-e a hash-elt e-mail / telefonszám / kártya egy korábban kitiltott fióknál (regisztrációnál, telefon- vagy e-mail-módosításnál). <span class="text-nowrap">(app/Services/AbuseBlocklistService.php:143)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT COUNT legal_countries WHERE code = ?</code><span class="doc-op-note">Annak ellenőrzése, hogy a választott országkódhoz van-e jogi beállítás (legal_countries sor). <span class="text-nowrap">(app/Http/Controllers/Auth/PhoneLoginController.php:187)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE phone_hash = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">A telefonszám HMAC-lenyomata alapján a fiók megkeresése (a szám nyíltan nem kereshető, mert titkosítva tárolódik). <span class="text-nowrap">(app/Models/User.php:93)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT users</code><span class="doc-op-note">Az új fiók létrehozása a regisztráció végén. <span class="text-nowrap">(app/Http/Controllers/Auth/Concerns/CreatesRegisteredUser.php:53)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT legal_acceptances</code><span class="doc-op-note">A jogi elfogadás rögzítése (melyik dokumentum melyik verzióját mikor és honnan fogadta el): jogi bizonyíték. A beállítástól függően DynamoDB-ben is tárolható. <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:93)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL user_acceptance:{id}</code><span class="doc-op-note">A user jogi elfogadás-előzményének cache-törlése (új elfogadás vagy fiókadat-változás után). <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:98)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT legal_acceptances</code><span class="doc-op-note">A jogi elfogadás rögzítése (melyik dokumentum melyik verzióját mikor és honnan fogadta el): jogi bizonyíték. A beállítástól függően DynamoDB-ben is tárolható. <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:93)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL user_acceptance:{id}</code><span class="doc-op-note">A user jogi elfogadás-előzményének cache-törlése (új elfogadás vagy fiókadat-változás után). <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:98)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_hash = ?) LIMIT 1</code><span class="doc-op-note">Megvan-e már ez a visszaélés-jel a usernél (hogy ne rögzítse kétszer). <span class="text-nowrap">(app/Services/AbuseSignalService.php:41)</span></span></li>
<li><strong>MySQL</strong> <code>BEGIN … COMMIT</code><span class="doc-op-note">Adatbázis-tranzakció: a <code>BEGIN</code> és a <code>COMMIT</code> két külön kör az adatbázishoz; a köztes lépések együtt (atomian) érvényesülnek vagy maradnak el. <span class="text-nowrap">(app/Services/AbuseSignalService.php:41)</span></span>
<ul>
<li><strong>MySQL</strong> <code>INSERT user_abuse_signals</code><span class="doc-op-note">Visszaélés-jel (e-mail-, kártya- vagy eszköz-ujjlenyomat hash) rögzítése a userhez: ezekkel ismeri fel a rendszer, ha egy kitiltott user új fiókkal tér vissza. <span class="text-nowrap">(app/Services/AbuseSignalService.php:41)</span></span></li>
</ul>
</li>
<li><strong>MySQL</strong> <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR expires_at &gt; ?) AND kind = ? AND value_hash = ? AND reason = ?</code><span class="doc-op-note">Tiltólista-ellenőrzés: szerepel-e a hash-elt e-mail / telefonszám / kártya egy korábban kitiltott fióknál (regisztrációnál, telefon- vagy e-mail-módosításnál). <span class="text-nowrap">(app/Services/AbuseBlocklistService.php:143)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(app/Services/UserSafetyService.php:240)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET restricted_at, updated_at WHERE id = ?</code><span class="doc-op-note">A fiók automatikus korlátozása (visszaélés-jel vagy bejelentés-küszöb miatt), illetve a korlátozás feloldása. <span class="text-nowrap">(app/Services/UserSafetyService.php:246)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>Queue</strong> <code>job: Notifications\VerifyEmailQueued</code> <em>(alap sor)</em>
<ul>
<li><strong>MySQL</strong> <code>SELECT users WHERE id IN (…)</code><span class="doc-op-note">A sorba állított job a szerializált user-modellt újra betölti azonosító alapján (SerializesModels), mielőtt kiküldi az értesítést/levelet. <span class="text-nowrap">(app/Models/User.php:298)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL {session_id}</code> <em>(fő Redis)</em><span class="doc-op-note">A régi session törlése a session-azonosító cseréjekor (belépés, kilépés, jelszócsere: a session fixation elleni védelem). <span class="text-nowrap">(app/Http/Controllers/Auth/PhoneLoginController.php:214)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET remember_token WHERE id = ?</code><span class="doc-op-note">A "maradjak bejelentkezve" token újragenerálása/törlése (kijelentkezéskor, illetve új belépéskor), hogy a régi cookie ne maradjon érvényes. <span class="text-nowrap">(app/Http/Controllers/Auth/PhoneLoginController.php:214)</span></span></li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Listeners/CacheUserOnLogin.php:34)</span></span></li>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Support/PrefetchingUserProvider.php:53)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<h4 id="r-get-register-social-complete">GET /register/social/complete <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Social regisztráció befejezése: űrlap.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\SocialLoginController&#64;showComplete</code></li>
<li><strong>Middleware:</strong> <code>guest</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3, Redis 4 (2 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 9 miss esetén / 2 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), átirányítás (302) → <code>/register</code><br><span class="text-muted small">pl. <code>test_show_complete_renders_the_form_with_a_pending_session</code> · 3 kérés</span></td>
<td>3 / 0</td>
<td>–</td>
<td>4 / 0</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az országkód → jogi régió (pl. HU → EU) leképezés a cache-ből (LegalCountry::getRegionsForCountries()). A jogi megfelelőség és a visszatérítési szabályok ebből tudják, melyik régióhoz tartozik egy ország. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az országok listája a jogi régiókkal való összerendeléshez (cache-miss után a regions_for_countries cache feltöltéséhez). <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_regions WHERE id IN (…)</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A jogi régiók beolvasása (pl. EU): az ország → régió leképezés második fele. <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>Redis</strong> <code>SETEX regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A leképezés cache-be írása a legal_countries/legal_regions lekérdezése után. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>Redis</strong> <code>GET published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">Az adott ország (a példában HU) legutóbb publikált jogi dokumentumainak verziói (ÁSZF, adatkezelés, marketing). Az EnsureLegalCompliance middleware ebből dönti el, hogy a user a legfrissebb verziót fogadta-e el. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_documents ⨝ legal_regions ⨝ legal_document_countries ⨝ legal_countries WHERE is_published = ? AND NOT EXISTS (újabb publikált verzió) AND code = ?</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">A user országára publikált legfrissebb jogi dokumentumok verziói (típusonként és régiónként a legnagyobb verzió), cache-miss után. <span class="text-nowrap">(app/Models/LegalDocument.php:137)</span></span></li>
<li><strong>Redis</strong> <code>SETEX published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em> <em>(nézet)</em><span class="doc-op-note">A publikált jogi verziók cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
</ol>
<h4 id="r-post-register-social-complete">POST /register/social/complete <a class="doc-back" href="#sum-auth" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Social regisztráció befejezése: a user létrehozása.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\SocialLoginController&#64;completeRegistration</code></li>
<li><strong>Middleware:</strong> <code>guest</code></li>
<li><strong>Mérés:</strong> 11 kérés, 11 teszt, 7 ág (további 1 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 11 (5 írás), Redis 15 (12 írás), Queue 6, workerben 10</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 8 (5 írás), Redis 11 (10 írás), Queue 6, workerben 10</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 6 olvasás a readerről, 0 olvasás a writerről, 5 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 34 miss esetén / 27 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_complete_registration_sends_a_verification_email_when_the_provider_did_not_verify_it</code></span></td>
<td>11 / 8</td>
<td>–</td>
<td>15 / 11</td>
<td>–</td>
<td>6</td>
<td>17</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_complete_registration_accepts_a_manually_entered_email_when_the_provider_gave_none</code></span></td>
<td>11 / 8</td>
<td>–</td>
<td>15 / 11</td>
<td>–</td>
<td>6</td>
<td>17</td>
<td>+MySQL <code>SELECT COUNT users WHERE email = ?</code>; +job <code>job: Notifications\VerifyEmailQueued</code>; +worker MySQL <code>SELECT users WHERE id IN (…)</code>; −MySQL <code>SELECT EXISTS users WHERE email = ? AND deleted_at IS NULL</code>; −job <code>job: SendQueuedNotifications (Notifications\VerifyEmailQueued) [mail]</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/login/google/callback</code><br><span class="text-muted small">pl. <code>test_complete_registration_rejects_a_banned_provider_email</code></span></td>
<td>6 / 3</td>
<td>–</td>
<td>4 / 0</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>−MySQL <code>INSERT users</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+11)</td>
</tr>
<tr>
<td>4</td>
<td>átirányítás (302) → <code>/login/google/callback</code><br><span class="text-muted small">pl. <code>test_complete_registration_rejects_a_banned_manually_entered_email</code></span></td>
<td>6 / 3</td>
<td>–</td>
<td>4 / 0</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>+MySQL <code>SELECT COUNT users WHERE email = ?</code>; −MySQL <code>SELECT EXISTS users WHERE email = ? AND deleted_at IS NULL</code>; −MySQL <code>INSERT users</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; … (+12)</td>
</tr>
<tr>
<td>5</td>
<td>átirányítás (302) → <code>/login/google/callback</code><br><span class="text-muted small">pl. <code>test_complete_registration_rejects_an_email_that_was_taken_after_the_callback</code></span></td>
<td>5 / 2</td>
<td>–</td>
<td>4 / 0</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>−MySQL <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR ex…</code>; −MySQL <code>INSERT users</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; … (+12)</td>
</tr>
<tr>
<td>6</td>
<td>átirányítás (302) → <code>/login/google/callback</code><br><span class="text-muted small">pl. <code>test_complete_registration_requires_email_when_the_provider_did_not_supply_one</code> · 3 kérés</span></td>
<td>4 / 1</td>
<td>–</td>
<td>4 / 0</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>−MySQL <code>SELECT EXISTS users WHERE email = ? AND deleted_at IS NULL</code>; −MySQL <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR ex…</code>; −MySQL <code>INSERT users</code>; −job <code>job: RecordHybridAuditLogJob</code>; … (+13)</td>
</tr>
<tr>
<td>7</td>
<td>átirányítás (302) → <code>/register</code><br><span class="text-muted small">pl. <code>test_complete_registration_redirects_to_register_without_a_pending_session</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT COUNT legal_countries WHERE code = ?</code>; −MySQL <code>SELECT EXISTS users WHERE email = ? AND deleted_at IS NULL</code>; −MySQL <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR ex…</code>; −MySQL <code>INSERT users</code>; … (+14)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az adott ország (a példában HU) legutóbb publikált jogi dokumentumainak verziói (ÁSZF, adatkezelés, marketing). Az EnsureLegalCompliance middleware ebből dönti el, hogy a user a legfrissebb verziót fogadta-e el. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_documents ⨝ legal_regions ⨝ legal_document_countries ⨝ legal_countries WHERE is_published = ? AND NOT EXISTS (újabb publikált verzió) AND code = ?</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A user országára publikált legfrissebb jogi dokumentumok verziói (típusonként és régiónként a legnagyobb verzió), cache-miss után. <span class="text-nowrap">(app/Models/LegalDocument.php:137)</span></span></li>
<li><strong>Redis</strong> <code>SETEX published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A publikált jogi verziók cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>Redis</strong> <code>GET regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az országkód → jogi régió (pl. HU → EU) leképezés a cache-ből (LegalCountry::getRegionsForCountries()). A jogi megfelelőség és a visszatérítési szabályok ebből tudják, melyik régióhoz tartozik egy ország. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az országok listája a jogi régiókkal való összerendeléshez (cache-miss után a regions_for_countries cache feltöltéséhez). <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_regions WHERE id IN (…)</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A jogi régiók beolvasása (pl. EU): az ország → régió leképezés második fele. <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>Redis</strong> <code>SETEX regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A leképezés cache-be írása a legal_countries/legal_regions lekérdezése után. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT COUNT legal_countries WHERE code = ?</code><span class="doc-op-note">Annak ellenőrzése, hogy a választott országkódhoz van-e jogi beállítás (legal_countries sor). <span class="text-nowrap">(app/Http/Controllers/Auth/SocialLoginController.php:190)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS users WHERE email = ? AND deleted_at IS NULL</code><span class="doc-op-note">Annak ellenőrzése, hogy az e-mail cím már foglalt-e (egyediség-validáció). <span class="text-nowrap">(app/Http/Controllers/Auth/SocialLoginController.php:204)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR expires_at &gt; ?) AND kind = ? AND value_hash = ? AND reason = ?</code><span class="doc-op-note">Tiltólista-ellenőrzés: szerepel-e a hash-elt e-mail / telefonszám / kártya egy korábban kitiltott fióknál (regisztrációnál, telefon- vagy e-mail-módosításnál). <span class="text-nowrap">(app/Services/AbuseBlocklistService.php:143)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT users</code><span class="doc-op-note">Az új fiók létrehozása a regisztráció végén. <span class="text-nowrap">(app/Http/Controllers/Auth/Concerns/CreatesRegisteredUser.php:53)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT legal_acceptances</code><span class="doc-op-note">A jogi elfogadás rögzítése (melyik dokumentum melyik verzióját mikor és honnan fogadta el): jogi bizonyíték. A beállítástól függően DynamoDB-ben is tárolható. <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:93)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL user_acceptance:{id}</code><span class="doc-op-note">A user jogi elfogadás-előzményének cache-törlése (új elfogadás vagy fiókadat-változás után). <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:98)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT legal_acceptances</code><span class="doc-op-note">A jogi elfogadás rögzítése (melyik dokumentum melyik verzióját mikor és honnan fogadta el): jogi bizonyíték. A beállítástól függően DynamoDB-ben is tárolható. <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:93)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL user_acceptance:{id}</code><span class="doc-op-note">A user jogi elfogadás-előzményének cache-törlése (új elfogadás vagy fiókadat-változás után). <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:98)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT social_accounts</code><span class="doc-op-note">A social (Google/Facebook) fiók összekötése a userrel, hogy legközelebb a provider-azonosítóval beléphessen. <span class="text-nowrap">(app/Http/Controllers/Auth/SocialLoginController.php:218)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL {session_id}</code> <em>(fő Redis)</em><span class="doc-op-note">A régi session törlése a session-azonosító cseréjekor (belépés, kilépés, jelszócsere: a session fixation elleni védelem). <span class="text-nowrap">(app/Http/Controllers/Auth/SocialLoginController.php:231)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET remember_token WHERE id = ?</code><span class="doc-op-note">A "maradjak bejelentkezve" token újragenerálása/törlése (kijelentkezéskor, illetve új belépéskor), hogy a régi cookie ne maradjon érvényes. <span class="text-nowrap">(app/Http/Controllers/Auth/SocialLoginController.php:231)</span></span></li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Listeners/CacheUserOnLogin.php:34)</span></span></li>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Support/PrefetchingUserProvider.php:53)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Queue</strong> <code>job: SendQueuedNotifications (Notifications\VerifyEmailQueued) [mail]</code> <em>(alap sor)</em></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT COUNT users WHERE email = ?</code> <em>(ág: #2, #4)</em><span class="doc-op-note">Annak ellenőrzése, hogy az e-mail cím már foglalt-e (egyediség-validáció). <span class="text-nowrap">(app/Http/Controllers/Auth/SocialLoginController.php:190)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id IN (…)</code> <em>(ág: #2)</em> <em>(workerben, job: App\Notifications\VerifyEmailQueued)</em><span class="doc-op-note">A sorba állított job a szerializált user-modellt újra betölti azonosító alapján (SerializesModels), mielőtt kiküldi az értesítést/levelet. <span class="text-nowrap">(app/Models/User.php:298)</span></span></li>
</ul>
<h3 id="grp-security">Jelszó, e-mail-megerősítés, MFA</h3>
<p>A fiók védelme: elfelejtett és megerősítő jelszó-kérés, e-mail cím megerősítése, kétlépcsős azonosítás (e-mail kód, TOTP).</p>
<h4 id="r-post-email-resend">POST /email/resend <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Megerősítő e-mail újraküldése (sorba állított értesítés).</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\VerificationController&#64;resend</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle:6,1,email-verification-resend</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Queue 1, throttle 5 Redis, workerben 1</li>
<li><strong>Ugyanez, találat esetén:</strong> Queue 1, throttle 5 Redis, workerben 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 12 miss esetén / 10 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_the_resend_route_works_and_public_pages_are_unaffected</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET email-verification-resend{hash}</code> <em>(throttle)</em><span class="doc-op-note">A klasszikus <code>throttle:X,Y,előtag</code> számlálójának olvasása (<code>RateLimiter</code>): a kérés előtt a limithez, a válasz után még egyszer az <code>X-RateLimit-Remaining</code> fejléchez.</span></li>
<li><strong>Redis</strong> <code>EVAL email-verification-resend{hash}:timer [SETEX, ha nincs (add)]</code> <em>(throttle)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) ablakának indítása: a lejárat időpontja, ha még nincs (<code>Cache::add</code>, Lua).</span></li>
<li><strong>Redis</strong> <code>EVAL email-verification-resend{hash} [SETEX, ha nincs (add)]</code> <em>(throttle)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) létrehozása 0-val, ha még nincs (<code>Cache::add</code>, Lua).</span></li>
<li><strong>Redis</strong> <code>INCRBY email-verification-resend{hash}</code> <em>(throttle)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) növelése.</span></li>
<li><strong>Queue</strong> <code>job: Notifications\VerifyEmailQueued</code> <em>(alap sor)</em>
<ul>
<li><strong>MySQL</strong> <code>SELECT users WHERE id IN (…)</code><span class="doc-op-note">A sorba állított job a szerializált user-modellt újra betölti azonosító alapján (SerializesModels), mielőtt kiküldi az értesítést/levelet. <span class="text-nowrap">(app/Models/User.php:298)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>GET email-verification-resend{hash}</code> <em>(throttle)</em><span class="doc-op-note">A klasszikus <code>throttle:X,Y,előtag</code> számlálójának olvasása (<code>RateLimiter</code>): a kérés előtt a limithez, a válasz után még egyszer az <code>X-RateLimit-Remaining</code> fejléchez.</span></li>
</ol>
<h4 id="r-get-email-verify">GET /email/verify <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>„Erősítsd meg az e-mail címed” oldal.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\VerificationController&#64;show</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 7 miss esetén / 4 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_escape_routes_stay_reachable_for_an_unverified_user</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-get-email-verify-id-hash">GET /email/verify/{id}/{hash} <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Aláírt megerősítő link: az e-mail cím megerősítettnek jelölése.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\VerificationController&#64;verify</code></li>
<li><strong>Middleware:</strong> <code>signed</code>, <code>throttle:6,1,email-verification-verify</code></li>
<li><strong>Mérés:</strong> 5 kérés, 5 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2 (1 írás), Redis 3 (3 írás), Queue 1, throttle 5 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2 (1 írás), Redis 3 (3 írás), Queue 1, throttle 5 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 13 miss esetén / 13 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_guest_can_verify_with_the_link_and_is_sent_to_login</code> · 2 kérés</span></td>
<td>2</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>4</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>tiltott (403), nem található (404)<br><span class="text-muted small">pl. <code>test_wrong_hash_is_forbidden_and_does_not_verify</code> · 2 kérés</span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>UPDATE users SET email_verified_at, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+3)</td>
</tr>
<tr>
<td>3</td>
<td>tiltott (403)<br><span class="text-muted small">pl. <code>test_unsigned_link_is_forbidden</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code>; −MySQL <code>UPDATE users SET email_verified_at, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; … (+4)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET email-verification-verify{hash}</code> <em>(throttle)</em><span class="doc-op-note">A klasszikus <code>throttle:X,Y,előtag</code> számlálójának olvasása (<code>RateLimiter</code>): a kérés előtt a limithez, a válasz után még egyszer az <code>X-RateLimit-Remaining</code> fejléchez.</span></li>
<li><strong>Redis</strong> <code>EVAL email-verification-verify{hash}:timer [SETEX, ha nincs (add)]</code> <em>(throttle)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) ablakának indítása: a lejárat időpontja, ha még nincs (<code>Cache::add</code>, Lua).</span></li>
<li><strong>Redis</strong> <code>EVAL email-verification-verify{hash} [SETEX, ha nincs (add)]</code> <em>(throttle)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) létrehozása 0-val, ha még nincs (<code>Cache::add</code>, Lua).</span></li>
<li><strong>Redis</strong> <code>INCRBY email-verification-verify{hash}</code> <em>(throttle)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) növelése.</span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(app/Http/Controllers/Auth/VerificationController.php:58)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET email_verified_at, updated_at WHERE id = ?</code><span class="doc-op-note">Az e-mail cím megerősítettre állítása (a megerősítő vagy belépő linket csak a postafiók birtokosa kaphatta meg). <span class="text-nowrap">(app/Http/Controllers/Auth/VerificationController.php:64)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>Redis</strong> <code>GET email-verification-verify{hash}</code> <em>(throttle)</em><span class="doc-op-note">A klasszikus <code>throttle:X,Y,előtag</code> számlálójának olvasása (<code>RateLimiter</code>): a kérés előtt a limithez, a válasz után még egyszer az <code>X-RateLimit-Remaining</code> fejléchez.</span></li>
</ol>
<h4 id="r-get-mfa">GET /mfa <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Admin második faktor kihívás oldala.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\MfaController&#64;challenge</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 3</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 9 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_an_admin_is_redirected_to_the_challenge_until_verified</code></span></td>
<td>–</td>
<td>–</td>
<td>3 / 2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/mfa/totp</code><br><span class="text-muted small">pl. <code>test_an_admin_can_set_up_and_use_google_authenticator</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET mfa:email_sent_at:{id}</code>; −Redis <code>GET mfa:attempts:{id}</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET mfa:email_sent_at:{id}</code><span class="doc-op-note">A legutóbbi kód-kiküldés időpontja: az újraküldési várakozás (és a "mikor küldhető újra" kijelzés) ebből számolódik. <span class="text-nowrap">(app/Services/MfaService.php:101)</span></span></li>
<li><strong>Redis</strong> <code>GET mfa:attempts:{id}</code><span class="doc-op-note">A hibás kétlépcsős kódok számlálója (RateLimiter): ha elérte a határt, a user zárolva van, és a kód ellenőrzése el sem indul. <span class="text-nowrap">(app/Services/MfaService.php:91)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-post-mfa-email">POST /mfa/email <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>E-mailes kód küldése a második faktorhoz.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\MfaController&#64;sendEmailCode</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:6,1,mfa-email</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 2 ág (további 1 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 3 (2 írás), Queue 2, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 1, Queue 2, throttle 1 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 12 miss esetén / 8 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/mfa</code><br><span class="text-muted small">pl. <code>test_an_admin_can_verify_with_an_email_code</code></span></td>
<td>–</td>
<td>–</td>
<td>3 / 1</td>
<td>–</td>
<td>2</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>nem található (404)<br><span class="text-muted small">pl. <code>test_an_admin_can_set_up_and_use_google_authenticator</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET mfa:email_sent_at:{id}</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+1)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:mfa-email:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>GET mfa:email_sent_at:{id}</code><span class="doc-op-note">A legutóbbi kód-kiküldés időpontja: az újraküldési várakozás (és a "mikor küldhető újra" kijelzés) ebből számolódik. <span class="text-nowrap">(app/Services/MfaService.php:101)</span></span></li>
<li><strong>Redis</strong> <code>SETEX mfa:email_code:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">Az e-mailben kiküldött kód hash-ének tárolása rövid lejárattal; maga a kód nem kerül a tárolóba. <span class="text-nowrap">(app/Services/MfaService.php:118)</span></span></li>
<li><strong>Redis</strong> <code>SETEX mfa:email_sent_at:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A kód-kiküldés időpontjának rögzítése az újraküldési várakozáshoz (levélküldés-spam elleni védelem). <span class="text-nowrap">(app/Services/MfaService.php:119)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Queue</strong> <code>job: SendQueuedNotifications (Notifications\MfaEmailCodeNotification) [mail]</code> <em>(alap sor)</em></li>
</ol>
<h4 id="r-delete-mfa-totp">DELETE /mfa/totp <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A TOTP kikapcsolása.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\MfaController&#64;destroyTotp</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>password.confirm</code></li>
<li><strong>Mérés:</strong> 5 kérés, 5 teszt, 2 ág (további 1 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1 (1 írás), Redis 3 (3 írás), Queue 1, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1 (1 írás), Redis 3 (3 írás), Queue 1, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 11 miss esetén / 9 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/mfa/totp</code><br><span class="text-muted small">pl. <code>test_an_admin_can_disable_totp_after_confirming_the_password</code></span></td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>4</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/password/confirm</code>, nem található (404)<br><span class="text-muted small">pl. <code>test_disabling_totp_without_a_recent_password_confirmation_redirects_to_the_confirmation_page</code> · 3 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>UPDATE users SET mfa_totp_secret, mfa_totp_confirmed_at, updated_at W…</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+3)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>UPDATE users SET mfa_totp_secret, mfa_totp_confirmed_at, updated_at WHERE id = ?</code><span class="doc-op-note">A TOTP (hitelesítő-app) titkának és megerősítési időpontjának mentése/törlése a kétlépcsős azonosítás be-/kikapcsolásakor. <span class="text-nowrap">(app/Services/MfaService.php:195)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
</ol>
<h4 id="r-get-mfa-totp">GET /mfa/totp <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Google Authenticator beállítása / állapota.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\MfaController&#64;showTotp</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 4 miss esetén / 4 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), átirányítás (302) → <code>/mfa</code><br><span class="text-muted small">pl. <code>test_an_admin_can_set_up_and_use_google_authenticator</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<h4 id="r-post-mfa-totp">POST /mfa/totp <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A TOTP beállításának megerősítése kóddal.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\MfaController&#64;confirmTotp</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,1,mfa-totp</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1 (1 írás), Redis 8 (6 írás), Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1 (1 írás), Redis 7 (5 írás), Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 0 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 15 miss esetén / 14 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_an_admin_can_set_up_and_use_google_authenticator</code></span></td>
<td>1</td>
<td>–</td>
<td>8 / 7</td>
<td>–</td>
<td>2</td>
<td>7</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:mfa-totp:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>GET mfa:attempts:{id}</code><span class="doc-op-note">A hibás kétlépcsős kódok számlálója (RateLimiter): ha elérte a határt, a user zárolva van, és a kód ellenőrzése el sem indul. <span class="text-nowrap">(app/Services/MfaService.php:91)</span></span></li>
<li><strong>Redis</strong> <code>GET mfa:totp_last_step:{id}</code><span class="doc-op-note">Az utoljára elfogadott TOTP időlépcső beolvasása: ugyanaz a hitelesítő-app kód nem fogadható el kétszer (replay-védelem). <span class="text-nowrap">(app/Services/MfaService.php:205)</span></span></li>
<li><strong>Redis</strong> <code>SETEX mfa:totp_last_step:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">Az elfogadott TOTP időlépcső rögzítése, hogy ugyanazzal a kóddal ne lehessen újra belépni. <span class="text-nowrap">(app/Services/MfaService.php:211)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET mfa_totp_secret, mfa_totp_confirmed_at, updated_at WHERE id = ?</code><span class="doc-op-note">A TOTP (hitelesítő-app) titkának és megerősítési időpontjának mentése/törlése a kétlépcsős azonosítás be-/kikapcsolásakor. <span class="text-nowrap">(app/Services/MfaService.php:183)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>Redis</strong> <code>DEL mfa:attempts:{id}</code><span class="doc-op-note">Az MFA-kísérletek számlálójának nullázása sikeres ellenőrzés után. <span class="text-nowrap">(app/Services/MfaService.php:84)</span></span></li>
<li><strong>Redis</strong> <code>DEL mfa:attempts:{id}:timer</code><span class="doc-op-note">A kísérlet-számláló ablakának törlése (sikeres művelet után a számláló nullázódik). <span class="text-nowrap">(app/Services/MfaService.php:84)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<h4 id="r-post-mfa-verify">POST /mfa/verify <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A második faktor kódjának ellenőrzése (zárolással).</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\MfaController&#64;verify</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,1,mfa-verify</code></li>
<li><strong>Mérés:</strong> 13 kérés, 4 teszt, 4 ág (további 2 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 6 (4 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 6 (4 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 12 miss esetén / 12 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/admin/ai-usage</code><br><span class="text-muted small">pl. <code>test_an_admin_can_verify_with_an_email_code</code></span></td>
<td>–</td>
<td>–</td>
<td>6</td>
<td>–</td>
<td>1</td>
<td>4</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/mfa</code><br><span class="text-muted small">pl. <code>test_repeated_wrong_codes_lock_the_verification</code></span></td>
<td>–</td>
<td>–</td>
<td>5</td>
<td>–</td>
<td>2</td>
<td>3</td>
<td>+Redis <code>EVAL mfa:attempts:{id}:timer [SETEX, ha nincs (add)]</code>; +Redis <code>EVAL mfa:attempts:{id} [SETEX, ha nincs (add)]</code>; +Redis <code>INCRBY mfa:attempts:{id}</code>; +job <code>job: RecordHybridAuditLogJob</code>; … (+2); −Redis <code>DEL mfa:email_code:{id}</code>; −Redis <code>DEL mfa:email_sent_at:{id}</code>; −Redis <code>DEL mfa:attempts:{id}</code>; −Redis <code>DEL mfa:attempts:{id}:timer</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/mfa</code><br><span class="text-muted small">pl. <code>test_repeated_wrong_codes_lock_the_verification</code> · 4 kérés</span></td>
<td>–</td>
<td>–</td>
<td>5</td>
<td>–</td>
<td>1</td>
<td>3</td>
<td>+Redis <code>EVAL mfa:attempts:{id}:timer [SETEX, ha nincs (add)]</code>; +Redis <code>EVAL mfa:attempts:{id} [SETEX, ha nincs (add)]</code>; +Redis <code>INCRBY mfa:attempts:{id}</code>; −Redis <code>DEL mfa:email_code:{id}</code>; −Redis <code>DEL mfa:email_sent_at:{id}</code>; −Redis <code>DEL mfa:attempts:{id}</code>; −Redis <code>DEL mfa:attempts:{id}:timer</code></td>
</tr>
<tr>
<td>4</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_repeated_wrong_codes_lock_the_verification</code></span></td>
<td>–</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+Redis <code>GET mfa:attempts:{id}:timer</code>; −Redis <code>GET mfa:email_code:{id}</code>; −Redis <code>DEL mfa:email_code:{id}</code>; −Redis <code>DEL mfa:email_sent_at:{id}</code>; −Redis <code>DEL mfa:attempts:{id}</code>; … (+4)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:mfa-verify:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>GET mfa:attempts:{id}</code><span class="doc-op-note">A hibás kétlépcsős kódok számlálója (RateLimiter): ha elérte a határt, a user zárolva van, és a kód ellenőrzése el sem indul. <span class="text-nowrap">(app/Services/MfaService.php:91)</span></span></li>
<li><strong>Redis</strong> <code>GET mfa:email_code:{id}</code><span class="doc-op-note">Az e-mailben kiküldött egyszer használatos kód hash-ének beolvasása, hogy összevethesse a beküldött kóddal. <span class="text-nowrap">(app/Services/MfaService.php:130)</span></span></li>
<li><strong>Redis</strong> <code>DEL mfa:email_code:{id}</code><span class="doc-op-note">A felhasznált MFA e-mail-kód törlése (egyszer használható). <span class="text-nowrap">(app/Services/MfaService.php:138)</span></span></li>
<li><strong>Redis</strong> <code>DEL mfa:email_sent_at:{id}</code><span class="doc-op-note">Az MFA-kód küldési időpontjának törlése a sikeres ellenőrzés után. <span class="text-nowrap">(app/Services/MfaService.php:139)</span></span></li>
<li><strong>Redis</strong> <code>DEL mfa:attempts:{id}</code><span class="doc-op-note">Az MFA-kísérletek számlálójának nullázása sikeres ellenőrzés után. <span class="text-nowrap">(app/Services/MfaService.php:84)</span></span></li>
<li><strong>Redis</strong> <code>DEL mfa:attempts:{id}:timer</code><span class="doc-op-note">A kísérlet-számláló ablakának törlése (sikeres művelet után a számláló nullázódik). <span class="text-nowrap">(app/Services/MfaService.php:84)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>Redis</strong> <code>EVAL mfa:attempts:{id}:timer [SETEX, ha nincs (add)]</code> <em>(ág: #2, #3)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) ablakának indítása: a lejárat időpontja, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Services/MfaService.php:221)</span></span></li>
<li><strong>Redis</strong> <code>EVAL mfa:attempts:{id} [SETEX, ha nincs (add)]</code> <em>(ág: #2, #3)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) létrehozása 0-val, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Services/MfaService.php:221)</span></span></li>
<li><strong>Redis</strong> <code>INCRBY mfa:attempts:{id}</code> <em>(ág: #2, #3)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) növelése. <span class="text-nowrap">(app/Services/MfaService.php:221)</span></span></li>
<li><strong>Redis</strong> <code>GET mfa:attempts:{id}:timer</code> <em>(ág: #4)</em><span class="doc-op-note">A kétlépcsős azonosítás hibás próbálkozás-számlálójának lejáratát tároló RateLimiter-kulcs (mennyi ideig zárolt még). <span class="text-nowrap">(app/Services/MfaService.php:91)</span></span></li>
</ul>
<h4 id="r-get-password-confirm">GET /password/confirm <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Jelszó- vagy kódmegerősítés érzékeny művelet előtt.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\ConfirmPasswordController&#64;showConfirmForm</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 3</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 15 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_a_user_without_a_password_is_offered_an_email_code_instead_of_a_password</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>3 / 2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_an_unverified_user_without_a_profile_can_open_escape_routes</code></span></td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET identity_confirmation:code:{id}</code>; −Redis <code>GET identity_confirmation:attempts:{id}</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET identity_confirmation:code:{id}</code><span class="doc-op-note">A jelszó nélküli fiók (social/belépő link/telefon) újra-azonosításához e-mailben küldött kód hash-ének beolvasása az ellenőrzéshez. <span class="text-nowrap">(app/Services/IdentityConfirmationCodeService.php:42)</span></span></li>
<li><strong>Redis</strong> <code>GET identity_confirmation:attempts:{id}</code><span class="doc-op-note">A hibás újra-azonosító kódok száma: elérve a határt a user ideiglenesen zárolva van. <span class="text-nowrap">(app/Services/IdentityConfirmationCodeService.php:54)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-post-password-confirm">POST /password/confirm <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A jelszó vagy az e-mail-kód ellenőrzése (kódnál zárolással).</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\ConfirmPasswordController&#64;confirm</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 16 kérés, 7 teszt, 3 ág (további 3 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 5 (3 írás), Queue 2, workerben 4</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 5 (3 írás), Queue 2, workerben 4</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 10 miss esetén / 10 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_repeated_wrong_codes_lock_the_confirmation_even_for_the_right_code</code></span></td>
<td>–</td>
<td>–</td>
<td>5</td>
<td>–</td>
<td>2</td>
<td>3</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_the_emailed_code_confirms_the_session_and_returns_to_the_intended_page</code></span></td>
<td>–</td>
<td>–</td>
<td>6</td>
<td>–</td>
<td>–</td>
<td>4</td>
<td>+Redis <code>DEL identity_confirmation:code:{id}</code>; +Redis <code>DEL identity_confirmation:sent_at:{id}</code>; +Redis <code>DEL identity_confirmation:attempts:{id}</code>; +Redis <code>DEL identity_confirmation:attempts:{id}:timer</code>; −Redis <code>EVAL identity_confirmation:attempts:{id}:timer [SETEX, ha nincs (add)]</code>; −Redis <code>EVAL identity_confirmation:attempts:{id} [SETEX, ha nincs (add)]</code>; −Redis <code>INCRBY identity_confirmation:attempts:{id}</code>; −job <code>job: RecordHybridAuditLogJob</code>; … (+2)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/password/confirm</code><br><span class="text-muted small">pl. <code>test_repeated_wrong_codes_lock_the_confirmation_even_for_the_right_code</code></span></td>
<td>–</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+Redis <code>GET identity_confirmation:attempts:{id}:timer</code>; −Redis <code>GET identity_confirmation:code:{id}</code>; −Redis <code>EVAL identity_confirmation:attempts:{id}:timer [SETEX, ha nincs (add)]</code>; −Redis <code>EVAL identity_confirmation:attempts:{id} [SETEX, ha nincs (add)]</code>; −Redis <code>INCRBY identity_confirmation:attempts:{id}</code>; … (+3)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET identity_confirmation:attempts:{id}</code><span class="doc-op-note">A hibás újra-azonosító kódok száma: elérve a határt a user ideiglenesen zárolva van. <span class="text-nowrap">(app/Services/IdentityConfirmationCodeService.php:54)</span></span></li>
<li><strong>Redis</strong> <code>GET identity_confirmation:code:{id}</code><span class="doc-op-note">A jelszó nélküli fiók (social/belépő link/telefon) újra-azonosításához e-mailben küldött kód hash-ének beolvasása az ellenőrzéshez. <span class="text-nowrap">(app/Services/IdentityConfirmationCodeService.php:93)</span></span></li>
<li><strong>Redis</strong> <code>EVAL identity_confirmation:attempts:{id}:timer [SETEX, ha nincs (add)]</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) ablakának indítása: a lejárat időpontja, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Services/IdentityConfirmationCodeService.php:110)</span></span></li>
<li><strong>Redis</strong> <code>EVAL identity_confirmation:attempts:{id} [SETEX, ha nincs (add)]</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) létrehozása 0-val, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Services/IdentityConfirmationCodeService.php:110)</span></span></li>
<li><strong>Redis</strong> <code>INCRBY identity_confirmation:attempts:{id}</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) növelése. <span class="text-nowrap">(app/Services/IdentityConfirmationCodeService.php:110)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>Redis</strong> <code>DEL identity_confirmation:code:{id}</code> <em>(ág: #2)</em><span class="doc-op-note">A felhasznált azonosító kód törlése (egyszer használható). <span class="text-nowrap">(app/Services/IdentityConfirmationCodeService.php:101)</span></span></li>
<li><strong>Redis</strong> <code>DEL identity_confirmation:sent_at:{id}</code> <em>(ág: #2)</em><span class="doc-op-note">Az azonosító kód küldési időpontjának törlése a sikeres megerősítés után. <span class="text-nowrap">(app/Services/IdentityConfirmationCodeService.php:102)</span></span></li>
<li><strong>Redis</strong> <code>DEL identity_confirmation:attempts:{id}</code> <em>(ág: #2)</em><span class="doc-op-note">Az azonosítókód-kísérletek számlálójának nullázása sikeres megerősítés után. <span class="text-nowrap">(app/Services/IdentityConfirmationCodeService.php:103)</span></span></li>
<li><strong>Redis</strong> <code>DEL identity_confirmation:attempts:{id}:timer</code> <em>(ág: #2)</em><span class="doc-op-note">A kísérlet-számláló ablakának törlése (sikeres művelet után a számláló nullázódik). <span class="text-nowrap">(app/Services/IdentityConfirmationCodeService.php:103)</span></span></li>
<li><strong>Redis</strong> <code>GET identity_confirmation:attempts:{id}:timer</code> <em>(ág: #3)</em><span class="doc-op-note">A jelszó nélküli fiók újra-azonosító kódjának hibás-próbálkozás számlálójához tartozó lejárati kulcs (RateLimiter). <span class="text-nowrap">(app/Services/IdentityConfirmationCodeService.php:54)</span></span></li>
</ul>
<h4 id="r-post-password-confirm-code">POST /password/confirm/code <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>E-mail kód küldése a jelszó nélküli fióknak a megerősítéshez.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\ConfirmPasswordController&#64;sendCode</code></li>
<li><strong>Middleware:</strong> <code>throttle.light:6,1,confirm-code</code>, <code>auth</code></li>
<li><strong>Mérés:</strong> 8 kérés, 7 teszt, 2 ág (további 2 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 3 (2 írás), Queue 2, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 1, Queue 2, throttle 1 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 18 miss esetén / 8 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/password/confirm</code><br><span class="text-muted small">pl. <code>test_sending_the_code_emails_it_and_shows_the_code_form</code> · 5 kérés</span></td>
<td>–</td>
<td>–</td>
<td>3 / 1</td>
<td>–</td>
<td>2</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>nem található (404)<br><span class="text-muted small">pl. <code>test_a_user_with_a_password_cannot_request_an_email_code</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET identity_confirmation:sent_at:{id}</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+1)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:confirm-code:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>GET identity_confirmation:sent_at:{id}</code><span class="doc-op-note">A legutóbbi kód-kiküldés időpontja az újraküldési várakozás ellenőrzéséhez. <span class="text-nowrap">(app/Services/IdentityConfirmationCodeService.php:47)</span></span></li>
<li><strong>Redis</strong> <code>SETEX identity_confirmation:code:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">Az e-mailben küldött újra-azonosító kód hash-ének tárolása rövid lejárattal. <span class="text-nowrap">(app/Services/IdentityConfirmationCodeService.php:74)</span></span></li>
<li><strong>Redis</strong> <code>SETEX identity_confirmation:sent_at:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A kód-kiküldés időpontjának rögzítése az újraküldési várakozáshoz. <span class="text-nowrap">(app/Services/IdentityConfirmationCodeService.php:75)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Queue</strong> <code>job: SendQueuedNotifications (Notifications\IdentityConfirmationCodeNotification) [mail]</code> <em>(alap sor)</em></li>
</ol>
<h4 id="r-post-password-email">POST /password/email <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Jelszó-visszaállító link küldése e-mailben.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\ForgotPasswordController&#64;sendResetLinkEmail</code></li>
<li><strong>Middleware:</strong> <code>bot-block</code>, <code>throttle:5,1,password-email</code></li>
<li><strong>Mérés:</strong> 16 kérés, 6 teszt, 4 ág (további 2 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 4 (2 írás), Queue 2, throttle 5 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 4 (2 írás), Queue 2, throttle 5 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 0 olvasás a writerről, 2 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 13 miss esetén / 13 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_reset_link_is_sent_without_a_captcha_field_when_turnstile_is_not_configured</code> · 2 kérés</span></td>
<td>4</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_a_password_reset_link_requested_by_a_guest_is_audited_without_an_actor</code></span></td>
<td>4</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>2</td>
<td>+job <code>job: Notifications\ResetPasswordQueued</code>; +worker MySQL <code>SELECT users WHERE id IN (…)</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; −job <code>job: SendQueuedNotifications (Notifications\ResetPasswordQueued) [mai…</code></td>
</tr>
<tr>
<td>3</td>
<td>validációs hiba (422)<br><span class="text-muted small">pl. <code>test_a_guests_password_reminders_do_not_block_registration</code> · 5 kérés</span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT password_reset_tokens WHERE email = ? LIMIT 1</code>; −MySQL <code>DELETE password_reset_tokens WHERE email = ?</code>; −MySQL <code>INSERT password_reset_tokens</code>; −job <code>job: RecordHybridAuditLogJob</code>; … (+3)</td>
</tr>
<tr>
<td>4</td>
<td>túl sok kérés (429)<br><span class="text-muted small">pl. <code>test_reset_link_request_is_rate_limited</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+Redis <code>GET password-email{hash}:timer</code>; −Redis <code>GET password-email{hash}</code>; −Redis <code>EVAL password-email{hash}:timer [SETEX, ha nincs (add)]</code>; −Redis <code>EVAL password-email{hash} [SETEX, ha nincs (add)]</code>; −Redis <code>INCRBY password-email{hash}</code>; … (+8)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET password-email{hash}</code> <em>(throttle)</em><span class="doc-op-note">A klasszikus <code>throttle:X,Y,előtag</code> számlálójának olvasása (<code>RateLimiter</code>): a kérés előtt a limithez, a válasz után még egyszer az <code>X-RateLimit-Remaining</code> fejléchez.</span></li>
<li><strong>Redis</strong> <code>EVAL password-email{hash}:timer [SETEX, ha nincs (add)]</code> <em>(throttle)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) ablakának indítása: a lejárat időpontja, ha még nincs (<code>Cache::add</code>, Lua).</span></li>
<li><strong>Redis</strong> <code>EVAL password-email{hash} [SETEX, ha nincs (add)]</code> <em>(throttle)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) létrehozása 0-val, ha még nincs (<code>Cache::add</code>, Lua).</span></li>
<li><strong>Redis</strong> <code>INCRBY password-email{hash}</code> <em>(throttle)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) növelése.</span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE email = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">A user megkeresése e-mail cím alapján (a törölt fiókokat a soft delete kihagyja): a belépés, a jelszó-visszaállítás és a belépő link ezzel azonosítja a fiókot.</span></li>
<li><strong>MySQL</strong> <code>SELECT password_reset_tokens WHERE email = ? LIMIT 1</code><span class="doc-op-note">A visszaállító token ellenőrzése (létezik-e, nem járt-e le).</span></li>
<li><strong>MySQL</strong> <code>DELETE password_reset_tokens WHERE email = ?</code><span class="doc-op-note">A token törlése: új kérésnél a régi érvénytelen, felhasználás után pedig nem használható újra.</span></li>
<li><strong>MySQL</strong> <code>INSERT password_reset_tokens</code><span class="doc-op-note">A jelszó-visszaállító token mentése (hash-elve).</span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>GET password-email{hash}</code> <em>(throttle)</em><span class="doc-op-note">A klasszikus <code>throttle:X,Y,előtag</code> számlálójának olvasása (<code>RateLimiter</code>): a kérés előtt a limithez, a válasz után még egyszer az <code>X-RateLimit-Remaining</code> fejléchez.</span></li>
<li><strong>Queue</strong> <code>job: SendQueuedNotifications (Notifications\ResetPasswordQueued) [mail]</code> <em>(alap sor)</em></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT users WHERE id IN (…)</code> <em>(ág: #2)</em> <em>(workerben, job: App\Notifications\ResetPasswordQueued)</em><span class="doc-op-note">A sorba állított job a szerializált user-modellt újra betölti azonosító alapján (SerializesModels), mielőtt kiküldi az értesítést/levelet. <span class="text-nowrap">(app/Models/User.php:303)</span></span></li>
<li><strong>Redis</strong> <code>GET password-email{hash}:timer</code> <em>(throttle)</em> <em>(ág: #4)</em><span class="doc-op-note">A throttle-ablak lejáratának olvasása (a 429-es válasz <code>Retry-After</code> fejlécéhez).</span></li>
</ul>
<h4 id="r-get-password-reset">GET /password/reset <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Elfelejtett jelszó oldal (e-mail megadása).</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\ForgotPasswordController&#64;showLinkRequestForm</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 13 miss esetén / 4 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_an_unverified_user_without_a_profile_can_open_escape_routes</code></span></td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-post-password-reset">POST /password/reset <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Új jelszó mentése a linkkel; az API-s refresh tokenek visszavonása.</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\ResetPasswordController&#64;reset</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 5 (3 írás), Redis 6 (5 írás), Queue 3, workerben 6</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 5 (3 írás), Redis 6 (5 írás), Queue 3, workerben 6</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 0 olvasás a writerről, 3 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 16 miss esetén / 16 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_password_reset_does_not_change_verification_timestamp_of_an_already_verified_account</code> · 2 kérés</span></td>
<td>5</td>
<td>–</td>
<td>6</td>
<td>–</td>
<td>3</td>
<td>8</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_password_reset_activates_a_previously_unverified_account</code></span></td>
<td>5</td>
<td>–</td>
<td>6</td>
<td>–</td>
<td>3</td>
<td>8</td>
<td>+MySQL <code>UPDATE users SET email_verified_at, password, remember_token, updated…</code>; −MySQL <code>UPDATE users SET password, remember_token, updated_at WHERE id = ?</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT users WHERE email = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">A user megkeresése e-mail cím alapján (a törölt fiókokat a soft delete kihagyja): a belépés, a jelszó-visszaállítás és a belépő link ezzel azonosítja a fiókot.</span></li>
<li><strong>MySQL</strong> <code>SELECT password_reset_tokens WHERE email = ? LIMIT 1</code><span class="doc-op-note">A visszaállító token ellenőrzése (létezik-e, nem járt-e le).</span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET password, remember_token, updated_at WHERE id = ?</code><span class="doc-op-note">Az új jelszó mentése (és a „emlékezz rám” token cseréje, hogy a többi eszköz kilépjen). <span class="text-nowrap">(app/Http/Controllers/Auth/ResetPasswordController.php:82)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>MySQL</strong> <code>DELETE refresh_tokens WHERE user_id = ?</code><span class="doc-op-note">A user API refresh tokenjeinek törlése (kijelentkezés / jelszócsere / visszaállítás), így a mobil bejelentkezések is megszűnnek. <span class="text-nowrap">(app/Services/RefreshTokenService.php:178)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL {session_id}</code> <em>(fő Redis)</em><span class="doc-op-note">A régi session törlése a session-azonosító cseréjekor (belépés, kilépés, jelszócsere: a session fixation elleni védelem). <span class="text-nowrap">(app/Http/Controllers/Auth/ResetPasswordController.php:91)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Listeners/CacheUserOnLogin.php:34)</span></span></li>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Support/PrefetchingUserProvider.php:53)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>MySQL</strong> <code>DELETE password_reset_tokens WHERE email = ?</code><span class="doc-op-note">A token törlése: új kérésnél a régi érvénytelen, felhasználás után pedig nem használható újra.</span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>UPDATE users SET email_verified_at, password, remember_token, updated_at WHERE id = ?</code> <em>(ág: #2)</em><span class="doc-op-note">A jelszó beállítása a visszaállító linken át; az e-mail megerősítettnek számít, mert a link csak a postafiók birtokosához jutott el; a remember_token cseréje kijelentkezteti a többi eszközt. <span class="text-nowrap">(app/Http/Controllers/Auth/ResetPasswordController.php:82)</span></span></li>
</ul>
<h4 id="r-get-password-reset-token">GET /password/reset/{token} <a class="doc-back" href="#sum-security" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Jelszó-visszaállító űrlap (az e-mail cím előtöltve).</p>
<ul>
<li><strong>Controller:</strong> <code>Auth\ResetPasswordController&#64;showResetForm</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 2 miss esetén / 2 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_reset_link_prefills_the_email_without_exposing_it_in_the_url</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<h3 id="grp-account">Fiók és profil</h3>
<p>A user saját adatai: fiók-beállítások (e-mail, jelszó, telefonszám, helyadat-megosztás), adatexport, fióktörlés, profil és avatar.</p>
<h4 id="r-delete-account">DELETE /account <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Fiók törlése (GDPR 17. cikk): anonimizálás/törlés és kijelentkeztetés.</p>
<ul>
<li><strong>Controller:</strong> <code>AccountController&#64;destroy</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>password.confirm</code></li>
<li><strong>Mérés:</strong> 4 kérés, 4 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 12 miss esetén / 4 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/password/confirm</code><br><span class="text-muted small">pl. <code>test_destroy_requires_the_deletion_acknowledgement</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/account</code> <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_a_failed_stripe_cancellation_keeps_the_account_and_shows_an_error</code></span></td>
<td>18</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>3</td>
<td>+MySQL <code>SELECT profiles WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code>; +MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; +MySQL <code>SELECT legal_acceptances WHERE user_id = ?</code>; +MySQL <code>SELECT social_accounts WHERE user_id = ? AND user_id IS NOT NULL</code>; … (+18)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_destroy_soft_deletes_the_account_and_logs_out</code></span></td>
<td>18</td>
<td>1</td>
<td>7</td>
<td>–</td>
<td>2</td>
<td>11</td>
<td>+MySQL <code>SELECT profiles WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code>; +MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; +MySQL <code>SELECT legal_acceptances WHERE user_id = ?</code>; +MySQL <code>SELECT social_accounts WHERE user_id = ? AND user_id IS NOT NULL</code>; … (+23)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT profiles WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A user profil-sorának beolvasása (cache nélkül: szerkesztés, export, fióktörlés). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:141)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Services/UserAuditTrailService.php:210)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_acceptances WHERE user_id = ?</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A user jogi elfogadásainak beolvasása (előzmény-oldal, adatexport, fióktörlés). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:160)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT social_accounts WHERE user_id = ? AND user_id IS NOT NULL</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A user összekötött social fiókjainak beolvasása (a Fiók oldalon mutatja, az exporthoz/törléshez kell). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:148)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_blocks WHERE blocker_id = ? OR blocked_id = ?</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A user által letiltott és őt letiltó userek listája (kizárás a felfedezésből és a chatből; exporthoz/törléshez). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:152)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_reports WHERE reporter_id = ? OR reported_user_id = ?</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A user által tett és ellene tett bejelentések beolvasása (adatexport, fióktörlés). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:156)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_report_appeals WHERE user_id = ?</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A user fellebbezéseinek beolvasása (adatexport, fióktörlés). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:164)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ?</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A user előfizetés-azonosítói az audit-előzmény szűréséhez. <span class="text-nowrap">(app/Services/UserAuditTrailService.php:168)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT refunds WHERE user_id = ?</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A user visszatérítéseinek beolvasása (adatexport, fióktörlés). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:172)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_regions WHERE user_id = ?</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A user régió-sorának beolvasása (adatexport, fióktörlés). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:176)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT support_tickets WHERE user_id = ?</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A user ticketjeinek beolvasása (lista, részletek, export, törlés). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:180)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT support_ticket_replies WHERE support_ticket_id IN (select id from support_tickets WHERE user_id = ?)</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A ticketekhez tartozó válaszok beolvasása (megjelenítés, export). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:184)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Services/AccountDeletionService.php:82)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscription_items WHERE subscription_id IN (…)</code> <em>(ág: #2)</em><span class="doc-op-note">Az előfizetés tételeinek (Stripe price azonosítók) beolvasása: ebből derül ki, melyik csomagon van a user. <span class="text-nowrap">(app/Services/AccountDeletionService.php:82)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code> <em>(ág: #2)</em><span class="doc-op-note">A bejelentett hiba megkeresése aláírás (signature) alapján: ugyanaz a hiba egy sorba vonódik. <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT reported_errors</code> <em>(ág: #2)</em><span class="doc-op-note">Új hiba rögzítése a hibabejelentések közé (a booker-node jelentette hiba). <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code> <em>(ág: #2)</em><span class="doc-op-note">Annak ellenőrzése, hogy a naplózott hiba/esemény már szerepel-e (aláírás alapján): a hibabejelentő egy sorba vonja az ismétlődőket. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT logged_events</code> <em>(ág: #2)</em><span class="doc-op-note">Új naplózott esemény (figyelmeztetés/hiba) rögzítése az admin "Exceptions" oldalhoz. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>Redis</strong> <code>GET error_reporter:log:skipped:{hash}</code> <em>(ág: #2)</em><span class="doc-op-note">A hibanapló-fék számlálója: hányszor maradt ki ugyanannak a hibának az írása az utolsó mentés óta. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>Redis</strong> <code>DEL error_reporter:log:skipped:{hash}</code> <em>(ág: #2)</em><span class="doc-op-note">A kihagyott (fékezett) hibanapló-írások számlálójának kiolvasása és törlése (<code>Cache::pull</code>), hogy a következő írás összesítve rögzítse őket. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code> <em>(ág: #3)</em><span class="doc-op-note">Vásárolt-e valaha a user (van-e előfizetése): a visszaélés-jelek kezelése ettől függ (<code>AbuseSignalService::userHadPurchase()</code>). <span class="text-nowrap">(app/Services/AbuseSignalService.php:145)</span></span></li>
<li><strong>MySQL</strong> <code>DELETE user_abuse_signals WHERE user_id = ?</code> <em>(ág: #3)</em><span class="doc-op-note">A user visszaélés-jeleinek (e-mail-, kártya-, eszköz-ujjlenyomat) törlése, amikor a jelek már nem kellenek (pl. fiók törlése után az anonimizálásnál). <span class="text-nowrap">(app/Services/AbuseSignalService.php:111)</span></span></li>
<li><strong>MySQL</strong> <code>DELETE social_accounts WHERE user_id = ? AND user_id IS NOT NULL</code> <em>(ág: #3)</em><span class="doc-op-note">A fiók törlésekor az összekötött social fiókok törlése. <span class="text-nowrap">(app/Services/AccountDeletionService.php:111)</span></span></li>
<li><strong>PostgreSQL</strong> <code>SELECT user_locations WHERE user_id IN (…)</code> <em>(ág: #3)</em><span class="doc-op-note">A törlendő pozíció-sor betöltése (az Eloquent <code>destroy()</code> előbb betölti, aztán soronként törli). <span class="text-nowrap">(app/Services/UserLocationService.php:245)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_location:last:{id}</code> <em>(ág: #3)</em><span class="doc-op-note">A legutóbb rögzített pozíció cache-ének törlése (kézi helyzet törlésekor vagy a helyadatok törlésénél). <span class="text-nowrap">(app/Services/UserLocationService.php:246)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE profiles SET gender, birthdate, updated_at WHERE id = ?</code> <em>(ág: #3)</em><span class="doc-op-note">A profil személyes adatainak törlése fióktörléskor. <span class="text-nowrap">(app/Services/AccountDeletionService.php:129)</span></span></li>
<li><strong>Redis</strong> <code>DEL profile:{id}</code> <em>(ág: #3)</em><span class="doc-op-note">A profil cache-bejegyzésének eldobása, mert a profil vagy a fiók megváltozott/törlődött; így nem marad elavult adat. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:38)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET name, email, password, remember_token, pending_email, mfa_totp_secret, mfa_totp_confirmed_at, phone, phone_hash, phone_verified_at, default_region_code, default_country_code, temp_region_code, deleted_at, updated_at WHERE id = ?</code> <em>(ág: #3)</em><span class="doc-op-note">Fiók törlése: a személyes adatok anonimizálása és a soft delete egy írásban. <span class="text-nowrap">(app/Services/AccountDeletionService.php:149)</span></span></li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code> <em>(ág: #3)</em><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code> <em>(ág: #3)</em><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code> <em>(ág: #3)</em><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>Redis</strong> <code>DEL {session_id}</code> <em>(fő Redis)</em> <em>(ág: #3)</em><span class="doc-op-note">A régi session törlése a session-azonosító cseréjekor (belépés, kilépés, jelszócsere: a session fixation elleni védelem). <span class="text-nowrap">(app/Http/Controllers/AccountController.php:292)</span></span></li>
</ul>
<h4 id="r-get-account">GET /account <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Fiókom oldal: bejelentkezési módok (összekötött social fiókok, van-e jelszó), e-mail, telefon, jelszó, letiltott userek, marketing-hozzájárulás, előfizetés-összegzés.</p>
<ul>
<li><strong>Controller:</strong> <code>AccountController&#64;edit</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 37 kérés, 37 teszt, 4 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 5, Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 5</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 7 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 15 miss esetén / 9 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_delete_modal_shows_the_subscription_and_withdrawal_notice_for_a_fresh_subscription</code> · 3 kérés</span></td>
<td>5</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_delete_modal_omits_the_withdrawal_notice_after_the_withdrawal_window</code></span></td>
<td>4</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code></td>
</tr>
<tr>
<td>3</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_edit_page_renders_for_an_authenticated_user</code> · 28 kérés</span></td>
<td>3</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code></td>
</tr>
<tr>
<td>4</td>
<td>átirányítás (302) → <code>/compliance/checkpoint</code><br><span class="text-muted small">pl. <code>test_a_guest_is_redirected_to_login</code> · 5 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code>; −MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −MySQL <code>SELECT social_accounts WHERE user_id = ? AND user_id IS NOT NULL</code>; … (+1)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Services/AccountDeletionService.php:49)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscription_items WHERE subscription_id IN (…)</code><span class="doc-op-note">Az előfizetés tételeinek (Stripe price azonosítók) beolvasása: ebből derül ki, melyik csomagon van a user. <span class="text-nowrap">(app/Services/AccountDeletionService.php:49)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Services/RefundPolicyResolver.php:63)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT social_accounts WHERE user_id = ? AND user_id IS NOT NULL</code><span class="doc-op-note">A user összekötött social fiókjainak beolvasása (a Fiók oldalon mutatja, az exporthoz/törléshez kell). <span class="text-nowrap">(app/Http/Controllers/AccountController.php:48)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT COUNT user_blocks WHERE blocker_id = ?</code><span class="doc-op-note">A user által letiltott felhasználók száma (a Fiókom oldal letiltott-userek kártyájához). <span class="text-nowrap">(app/Http/Controllers/AccountController.php:52)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-get-account-blocked-users">GET /account/blocked-users <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A letiltott felhasználók listája a Fiókom oldalon (feloldás gombbal).</p>
<ul>
<li><strong>Controller:</strong> <code>UserSafetyController&#64;blockedUsers</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 4, Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 4</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 7 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 17 miss esetén / 8 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_blocked_users_page_lists_only_the_users_i_blocked_with_an_unblock_button</code></span></td>
<td>4</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_blocked_users_page_shows_the_empty_state_without_blocks</code></span></td>
<td>1</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT user_blocks WHERE blocker_id = ? AND EXISTS (select * from use…</code>; −MySQL <code>SELECT users WHERE id IN (…) AND deleted_at IS NULL</code>; −MySQL <code>SELECT profiles WHERE user_id IN (…)</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_a_guest_is_redirected_to_login_from_the_blocked_users_page</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT COUNT user_blocks WHERE blocker_id = ? AND EXISTS (select * fr…</code>; −MySQL <code>SELECT user_blocks WHERE blocker_id = ? AND EXISTS (select * from use…</code>; −MySQL <code>SELECT users WHERE id IN (…) AND deleted_at IS NULL</code>; −MySQL <code>SELECT profiles WHERE user_id IN (…)</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT COUNT user_blocks WHERE blocker_id = ? AND EXISTS (select * from users WHERE blocked_id = id AND deleted_at IS NULL)</code><span class="doc-op-note">A letiltott, még létező (nem törölt) felhasználók száma a lapozáshoz. <span class="text-nowrap">(app/Http/Controllers/UserSafetyController.php:28)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_blocks WHERE blocker_id = ? AND EXISTS (select * from users WHERE blocked_id = id AND deleted_at IS NULL) LIMIT 20</code><span class="doc-op-note">A letiltott (még létező) userek egy oldala (20/oldal) a Fiókom oldal listájához. <span class="text-nowrap">(app/Http/Controllers/UserSafetyController.php:28)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id IN (…) AND deleted_at IS NULL</code><span class="doc-op-note">A letiltott userek betöltése a lista oldalához (eager load). <span class="text-nowrap">(app/Http/Controllers/UserSafetyController.php:28)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT profiles WHERE user_id IN (…)</code><span class="doc-op-note">A letiltott userek profiljainak betöltése a lista oldalához (eager load, avatar). <span class="text-nowrap">(app/Http/Controllers/UserSafetyController.php:28)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-patch-account-email">PATCH /account/email <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>E-mail cím cseréjének indítása: az új cím a <code>pending_email</code>-be kerül, és megerősítő linket kap (jelszó-újraigazolás kell hozzá).</p>
<ul>
<li><strong>Controller:</strong> <code>AccountController&#64;updateEmail</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>password.confirm</code></li>
<li><strong>Mérés:</strong> 16 kérés, 15 teszt, 1 ág (további 2 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3 (1 írás), Redis 3 (3 írás), Queue 2, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 3 (1 írás), Redis 3 (3 írás), Queue 2, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 5 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 20 miss esetén / 12 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_requesting_a_change_keeps_the_current_email_and_sends_the_confirmation_link_to_the_new_address</code> · 11 kérés</span></td>
<td>3</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>2</td>
<td>4</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT COUNT users WHERE email = ?</code><span class="doc-op-note">Annak ellenőrzése, hogy az e-mail cím már foglalt-e (egyediség-validáció). <span class="text-nowrap">(app/Http/Controllers/AccountController.php:117)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR expires_at &gt; ?) AND kind = ? AND value_hash = ? AND reason = ?</code><span class="doc-op-note">Tiltólista-ellenőrzés: szerepel-e a hash-elt e-mail / telefonszám / kártya egy korábban kitiltott fióknál (regisztrációnál, telefon- vagy e-mail-módosításnál). <span class="text-nowrap">(app/Services/AbuseBlocklistService.php:143)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET pending_email, updated_at WHERE id = ?</code><span class="doc-op-note">A függő (még meg nem erősített) új e-mail cím beállítása vagy visszavonása. <span class="text-nowrap">(app/Http/Controllers/AccountController.php:129)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>Queue</strong> <code>job: SendQueuedNotifications (Notifications\ConfirmEmailChangeNotification) [mail]</code> <em>(alap sor)</em></li>
</ol>
<h4 id="r-get-account-email-confirm-id-hash">GET /account/email/confirm/{id}/{hash} <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Az új címre küldött aláírt link: a megerősítés után a <code>users.email</code> lecserélődik.</p>
<ul>
<li><strong>Controller:</strong> <code>AccountController&#64;confirmEmail</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>signed</code>, <code>throttle.light:6,1,account-email-confirm</code></li>
<li><strong>Mérés:</strong> 7 kérés, 7 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2 (1 írás), Redis 3 (3 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2 (1 írás), Redis 3 (3 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 11 miss esetén / 11 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_the_confirmation_link_replaces_the_email_and_marks_it_verified</code></span></td>
<td>2</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>4</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_confirming_an_address_another_account_took_in_the_meantime_shows_an_error_and_drops_the_pending_change</code></span></td>
<td>2</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>4</td>
<td>+MySQL <code>UPDATE users SET pending_email, updated_at WHERE id = ?</code>; −MySQL <code>UPDATE users SET email, pending_email, updated_at WHERE id = ?</code></td>
</tr>
<tr>
<td>3</td>
<td>tiltott (403)<br><span class="text-muted small">pl. <code>test_an_expired_confirmation_link_is_rejected</code> · 5 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT EXISTS users WHERE email = ?</code>; −MySQL <code>UPDATE users SET email, pending_email, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; … (+4)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:account-email-confirm:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS users WHERE email = ?</code><span class="doc-op-note">Annak ellenőrzése, hogy az e-mail cím már foglalt-e (egyediség-validáció). <span class="text-nowrap">(app/Http/Controllers/AccountController.php:160)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET email, pending_email, updated_at WHERE id = ?</code><span class="doc-op-note">Az új e-mail cím átvezetése a megerősítő linkre kattintás után (a pending_email törlődik). <span class="text-nowrap">(app/Http/Controllers/AccountController.php:166)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>UPDATE users SET pending_email, updated_at WHERE id = ?</code> <em>(ág: #2)</em><span class="doc-op-note">A függő (még meg nem erősített) új e-mail cím beállítása vagy visszavonása. <span class="text-nowrap">(app/Http/Controllers/AccountController.php:161)</span></span></li>
</ul>
<h4 id="r-delete-account-email-pending">DELETE /account/email/pending <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A függőben lévő e-mail-csere visszavonása.</p>
<ul>
<li><strong>Controller:</strong> <code>AccountController&#64;cancelPendingEmail</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1 (1 írás), Redis 3 (3 írás), Queue 1, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1 (1 írás), Redis 3 (3 írás), Queue 1, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 0 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 9 miss esetén / 9 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_cancelling_the_pending_change_invalidates_the_confirmation_link</code></span></td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>4</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>UPDATE users SET pending_email, updated_at WHERE id = ?</code><span class="doc-op-note">A függő (még meg nem erősített) új e-mail cím beállítása vagy visszavonása. <span class="text-nowrap">(app/Http/Controllers/AccountController.php:177)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
</ol>
<h4 id="r-get-account-export">GET /account/export <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>GDPR-adatexport: a user összes adata (MySQL, DynamoDB, audit napló) egy JSON-fájlban.</p>
<ul>
<li><strong>Controller:</strong> <code>AccountController&#64;export</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:3,60,account-export</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág (további 1 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 14, Redis 2 (1 írás), DynamoDB 10, Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 13, Redis 1, DynamoDB 10, Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 17 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 40 miss esetén / 30 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_export_returns_a_downloadable_json_file_with_the_users_data</code></span></td>
<td>14 / 13</td>
<td>–</td>
<td>2 / 1</td>
<td>10</td>
<td>1</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:account-export:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Services/AccountExportService.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT profiles WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user profil-sorának beolvasása (cache nélkül: szerkesztés, export, fióktörlés). <span class="text-nowrap">(app/Services/AccountExportService.php:45)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT social_accounts WHERE user_id = ? AND user_id IS NOT NULL</code><span class="doc-op-note">A user összekötött social fiókjainak beolvasása (a Fiók oldalon mutatja, az exporthoz/törléshez kell). <span class="text-nowrap">(app/Services/AccountExportService.php:49)</span></span></li>
<li><strong>Redis</strong> <code>GET user_acceptance:{id}</code><span class="doc-op-note">A user jogi elfogadásai (melyik dokumentum melyik verzióját mikor) a cache-ből; az elfogadási előzmény oldal és az adatexport ebből olvas. <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:18)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_acceptances WHERE user_id = ?</code> <em>(miss esetén)</em><span class="doc-op-note">A user jogi elfogadásainak beolvasása (előzmény-oldal, adatexport, fióktörlés). <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:27)</span></span></li>
<li><strong>Redis</strong> <code>SETEX user_acceptance:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">Az elfogadások cache-be írása a tárolóból való beolvasás után. <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:29)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Services/AccountExportService.php:78)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query payments</code><span class="doc-op-note">A user fizetési rekordjai legújabb elöl (fizetési előzmények oldal, adatexport). <span class="text-nowrap">(app/Services/PaymentRecordService.php:217)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query matches</code><span class="doc-op-note">A user matchei az adatexporthoz. <span class="text-nowrap">(app/Services/MatchesService.php:351)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query likes</code><span class="doc-op-note">A user leadott lájkjainak beolvasása (csak <code>liked_user_id</code> és <code>expires_at</code>), a lejártak kihagyásával; utána <code>SET (TTL) liked_user_ids:{id}</code>. <span class="text-nowrap">(app/Support/DynamoDbPaginator.php:36)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query audit_logs</code> ×3<span class="doc-op-note">Egy auditált entitás (user, profil, számlázás stb.) eseményei, legújabb elöl. Az adatexport entitásonként külön Query-t futtat. <span class="text-nowrap">(app/Services/AuditLogService.php:44)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_acceptances WHERE user_id = ?</code><span class="doc-op-note">A user jogi elfogadásainak beolvasása (előzmény-oldal, adatexport, fióktörlés). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:160)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_blocks WHERE blocker_id = ? OR blocked_id = ?</code><span class="doc-op-note">A user által letiltott és őt letiltó userek listája (kizárás a felfedezésből és a chatből; exporthoz/törléshez). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:152)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_reports WHERE reporter_id = ? OR reported_user_id = ?</code><span class="doc-op-note">A user által tett és ellene tett bejelentések beolvasása (adatexport, fióktörlés). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:156)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_report_appeals WHERE user_id = ?</code><span class="doc-op-note">A user fellebbezéseinek beolvasása (adatexport, fióktörlés). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:164)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query audit_logs</code><span class="doc-op-note">Egy auditált entitás (user, profil, számlázás stb.) eseményei, legújabb elöl. Az adatexport entitásonként külön Query-t futtat. <span class="text-nowrap">(app/Services/AuditLogService.php:44)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ?</code><span class="doc-op-note">A user előfizetés-azonosítói az audit-előzmény szűréséhez. <span class="text-nowrap">(app/Services/UserAuditTrailService.php:168)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT refunds WHERE user_id = ?</code><span class="doc-op-note">A user visszatérítéseinek beolvasása (adatexport, fióktörlés). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:172)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_regions WHERE user_id = ?</code><span class="doc-op-note">A user régió-sorának beolvasása (adatexport, fióktörlés). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:176)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query audit_logs</code> ×2<span class="doc-op-note">Egy auditált entitás (user, profil, számlázás stb.) eseményei, legújabb elöl. Az adatexport entitásonként külön Query-t futtat. <span class="text-nowrap">(app/Services/AuditLogService.php:44)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT support_tickets WHERE user_id = ?</code><span class="doc-op-note">A user ticketjeinek beolvasása (lista, részletek, export, törlés). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:180)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT support_ticket_replies WHERE support_ticket_id IN (select id from support_tickets WHERE user_id = ?)</code><span class="doc-op-note">A ticketekhez tartozó válaszok beolvasása (megjelenítés, export). <span class="text-nowrap">(app/Services/UserAuditTrailService.php:184)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query audit_logs</code><span class="doc-op-note">Egy auditált entitás (user, profil, számlázás stb.) eseményei, legújabb elöl. Az adatexport entitásonként külön Query-t futtat. <span class="text-nowrap">(app/Services/AuditLogService.php:44)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<h4 id="r-patch-account-location-sharing">PATCH /account/location-sharing <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A helyzetmegosztás kikapcsolásakor törli a tárolt koordinátát (PostgreSQL); bekapcsoláskor nincs szerveroldali művelet (a kapcsoló állapotát a böngésző localStorage-e tárolja).</p>
<ul>
<li><strong>Controller:</strong> <code>AccountController&#64;updateLocationSharing</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> PostgreSQL 2 (1 írás), Redis 1 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> PostgreSQL 2 (1 írás), Redis 1 (1 írás)</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>PostgreSQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 15 miss esetén / 7 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_disabling_location_sharing_clears_the_stored_location</code></span></td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_enabling_location_sharing_does_not_persist_anything_itself</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−PostgreSQL <code>SELECT user_locations WHERE user_id IN (…)</code>; −PostgreSQL <code>DELETE user_locations WHERE user_id = ?</code>; −Redis <code>DEL user_location:last:{id}</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>PostgreSQL</strong> <code>SELECT user_locations WHERE user_id IN (…)</code><span class="doc-op-note">A törlendő pozíció-sor betöltése (az Eloquent <code>destroy()</code> előbb betölti, aztán soronként törli). <span class="text-nowrap">(app/Services/UserLocationService.php:245)</span></span></li>
<li><strong>PostgreSQL</strong> <code>DELETE user_locations WHERE user_id = ?</code><span class="doc-op-note">A user pozíciójának törlése: ha kikapcsolja a helyadat-megosztást, nem szerepelhet a felfedezésben. <span class="text-nowrap">(app/Services/UserLocationService.php:245)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_location:last:{id}</code><span class="doc-op-note">A legutóbb rögzített pozíció cache-ének törlése (kézi helyzet törlésekor vagy a helyadatok törlésénél). <span class="text-nowrap">(app/Services/UserLocationService.php:246)</span></span></li>
</ol>
<h4 id="r-delete-account-marketing-consent">DELETE /account/marketing-consent <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Marketing hozzájárulás visszavonása a Fiókom oldalon.</p>
<ul>
<li><strong>Controller:</strong> <code>AccountController&#64;withdrawMarketingConsent</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,10,marketing-consent</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3 (2 írás), Redis 4 (4 írás), Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 3 (2 írás), Redis 4 (4 írás), Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 3 olvasás a writerről, 3 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 28 miss esetén / 19 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_withdrawing_marketing_consent_clears_it_and_logs_the_withdrawal</code> · 2 kérés</span></td>
<td>3</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>2</td>
<td>6</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:marketing-consent:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET accepted_compliance, updated_at WHERE id = ?</code><span class="doc-op-note">A jogi elfogadás ténye a user soron (az EnsureLegalCompliance ezt nézi). <span class="text-nowrap">(app/Services/LegalComplianceService.php:256)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_documents WHERE type = ? AND version = ? LIMIT 1</code><span class="doc-op-note">A marketing-hozzájárulás dokumentumának megkeresése a verzió alapján (a visszavonás naplózásához). <span class="text-nowrap">(app/Services/LegalComplianceService.php:258)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT legal_acceptances</code><span class="doc-op-note">A jogi elfogadás rögzítése (melyik dokumentum melyik verzióját mikor és honnan fogadta el): jogi bizonyíték. A beállítástól függően DynamoDB-ben is tárolható. <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:93)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL user_acceptance:{id}</code><span class="doc-op-note">A user jogi elfogadás-előzményének cache-törlése (új elfogadás vagy fiókadat-változás után). <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:98)</span></span></li>
</ol>
<h4 id="r-post-account-marketing-consent">POST /account/marketing-consent <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Marketing hozzájárulás megadása a Fiókom oldalon (a user országára publikált legfrissebb verzióra).</p>
<ul>
<li><strong>Controller:</strong> <code>AccountController&#64;grantMarketingConsent</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,10,marketing-consent</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2 (2 írás), Redis 4 (4 írás), Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2 (2 írás), Redis 4 (4 írás), Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 0 olvasás a readerről, 0 olvasás a writerről, 2 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 12 miss esetén / 12 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_granting_marketing_consent_records_it_and_logs_the_acceptance</code></span></td>
<td>2</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>2</td>
<td>6</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_granting_marketing_consent_fails_without_a_published_declaration</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>UPDATE users SET accepted_compliance, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+5)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:marketing-consent:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET accepted_compliance, updated_at WHERE id = ?</code><span class="doc-op-note">A jogi elfogadás ténye a user soron (az EnsureLegalCompliance ezt nézi). <span class="text-nowrap">(app/Services/LegalComplianceService.php:230)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT legal_acceptances</code><span class="doc-op-note">A jogi elfogadás rögzítése (melyik dokumentum melyik verzióját mikor és honnan fogadta el): jogi bizonyíték. A beállítástól függően DynamoDB-ben is tárolható. <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:93)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL user_acceptance:{id}</code><span class="doc-op-note">A user jogi elfogadás-előzményének cache-törlése (új elfogadás vagy fiókadat-változás után). <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:98)</span></span></li>
</ol>
<h4 id="r-patch-account-password">PATCH /account/password <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Jelszó módosítása (jelszó nélküli fióknál az első jelszó beállítása); régi jelszó cseréjekor az API-s refresh tokenek is visszavonódnak.</p>
<ul>
<li><strong>Controller:</strong> <code>AccountController&#64;updatePassword</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>password.confirm</code></li>
<li><strong>Mérés:</strong> 7 kérés, 7 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2 (2 írás), Redis 3 (3 írás), Queue 1, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2 (2 írás), Redis 3 (3 írás), Queue 1, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 2 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 18 miss esetén / 10 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_a_user_can_update_their_password_with_a_strong_new_password</code> · 2 kérés</span></td>
<td>2</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>5</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_a_user_without_a_password_can_set_one_without_a_current_password</code></span></td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>4</td>
<td>−MySQL <code>DELETE refresh_tokens WHERE user_id = ?</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_a_guest_is_redirected_to_login</code> · 4 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>UPDATE users SET password, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+4)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>UPDATE users SET password, updated_at WHERE id = ?</code><span class="doc-op-note">Az új jelszó mentése (hash-elve). <span class="text-nowrap">(app/Http/Controllers/AccountController.php:204)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>MySQL</strong> <code>DELETE refresh_tokens WHERE user_id = ?</code><span class="doc-op-note">A user API refresh tokenjeinek törlése (kijelentkezés / jelszócsere / visszaállítás), így a mobil bejelentkezések is megszűnnek. <span class="text-nowrap">(app/Services/RefreshTokenService.php:178)</span></span></li>
</ol>
<h4 id="r-delete-account-phone">DELETE /account/phone <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A fiókhoz rendelt telefonszám törlése.</p>
<ul>
<li><strong>Controller:</strong> <code>AccountPhoneController&#64;destroy</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 1 ág (további 1 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1 (1 írás), Redis 3 (3 írás), Queue 1, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1 (1 írás), Redis 3 (3 írás), Queue 1, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 17 miss esetén / 9 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_a_user_can_remove_their_phone_number</code></span></td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>4</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>UPDATE users SET phone, phone_hash, phone_verified_at, updated_at WHERE id = ?</code><span class="doc-op-note">A telefonszám (titkosítva) és a HMAC-lenyomatának mentése/törlése a szám ellenőrzése után. <span class="text-nowrap">(app/Http/Controllers/AccountPhoneController.php:121)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
</ol>
<h4 id="r-get-account-phone">GET /account/phone <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Telefonszám-oldal: a szám megadása vagy a megerősítés lépése.</p>
<ul>
<li><strong>Controller:</strong> <code>AccountPhoneController&#64;show</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 4 kérés, 4 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 13 miss esetén / 4 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), nem található (404)<br><span class="text-muted small">pl. <code>test_the_phone_page_first_asks_for_the_number</code> · 4 kérés</span></td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-post-account-phone">POST /account/phone <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Telefonszám megadása: SMS-kód küldése a számra.</p>
<ul>
<li><strong>Controller:</strong> <code>AccountPhoneController&#64;send</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:5,10,sms</code></li>
<li><strong>Mérés:</strong> 10 kérés, 7 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 9 (7 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1, Redis 9 (7 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 24 miss esetén / 16 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/account/phone</code><br><span class="text-muted small">pl. <code>test_a_user_can_add_a_phone_number_verified_by_sms</code> · 5 kérés</span></td>
<td>1</td>
<td>–</td>
<td>9</td>
<td>–</td>
<td>1</td>
<td>7</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_a_phone_number_of_another_user_cannot_be_added</code></span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET phone_code_sent_at:{hash}{hash}</code>; −Redis <code>GET phone_code_daily:{hash}{hash}</code>; −Redis <code>EVAL phone_code_daily:{hash}{hash}:timer [SETEX, ha nincs (add)]</code>; −Redis <code>EVAL phone_code_daily:{hash}{hash} [SETEX, ha nincs (add)]</code>; … (+8)</td>
</tr>
<tr>
<td>3</td>
<td>validációs hiba (422), túl sok kérés (429)<br><span class="text-muted small">pl. <code>test_the_sms_routes_share_one_budget</code> · 4 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT users WHERE phone_hash = ? AND deleted_at IS NULL LIMIT 1</code>; −Redis <code>GET phone_code_sent_at:{hash}{hash}</code>; −Redis <code>GET phone_code_daily:{hash}{hash}</code>; −Redis <code>EVAL phone_code_daily:{hash}{hash}:timer [SETEX, ha nincs (add)]</code>; … (+9)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:sms:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE phone_hash = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">A telefonszám HMAC-lenyomata alapján a fiók megkeresése (a szám nyíltan nem kereshető, mert titkosítva tárolódik). <span class="text-nowrap">(app/Models/User.php:93)</span></span></li>
<li><strong>Redis</strong> <code>GET phone_code_sent_at:{hash}{hash}</code><span class="doc-op-note">A legutóbbi SMS-kiküldés időpontja az újraküldési várakozás ellenőrzéséhez. <span class="text-nowrap">(app/Services/PhoneCodeService.php:87)</span></span></li>
<li><strong>Redis</strong> <code>GET phone_code_daily:{hash}{hash}</code><span class="doc-op-note">Az adott telefonszámra aznap kiküldött SMS-ek száma (a szám HMAC-jával kulcsolva): a napi limit (SMS-pumping és költség elleni védelem) ellenőrzése. <span class="text-nowrap">(app/Services/PhoneCodeService.php:57)</span></span></li>
<li><strong>Redis</strong> <code>EVAL phone_code_daily:{hash}{hash}:timer [SETEX, ha nincs (add)]</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) ablakának indítása: a lejárat időpontja, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Services/PhoneCodeService.php:65)</span></span></li>
<li><strong>Redis</strong> <code>EVAL phone_code_daily:{hash}{hash} [SETEX, ha nincs (add)]</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) létrehozása 0-val, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Services/PhoneCodeService.php:65)</span></span></li>
<li><strong>Redis</strong> <code>INCRBY phone_code_daily:{hash}{hash}</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) növelése. <span class="text-nowrap">(app/Services/PhoneCodeService.php:65)</span></span></li>
<li><strong>Redis</strong> <code>SETEX phone_code:{hash}{hash}</code><span class="doc-op-note">Az SMS-ben küldött kód hash-ének tárolása rövid lejárattal; a kód maga nem kerül a tárolóba. <span class="text-nowrap">(app/Services/PhoneCodeService.php:70)</span></span></li>
<li><strong>Redis</strong> <code>SETEX phone_code_sent_at:{hash}{hash}</code><span class="doc-op-note">A kiküldés időpontjának rögzítése az újraküldési várakozáshoz. <span class="text-nowrap">(app/Services/PhoneCodeService.php:71)</span></span></li>
<li><strong>Redis</strong> <code>DEL phone_code_attempts:{hash}{hash}</code><span class="doc-op-note">A sikeres ellenőrzés után a próbálkozás-számláló törlése. <span class="text-nowrap">(app/Services/PhoneCodeService.php:72)</span></span></li>
<li><strong>Redis</strong> <code>DEL phone_code_attempts:{hash}{hash}:timer</code><span class="doc-op-note">A kísérlet-számláló ablakának törlése (sikeres művelet után a számláló nullázódik). <span class="text-nowrap">(app/Services/PhoneCodeService.php:72)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<h4 id="r-post-account-phone-cancel">POST /account/phone/cancel <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A megkezdett telefonszám-megerősítés elvetése (csak session).</p>
<ul>
<li><strong>Controller:</strong> <code>AccountPhoneController&#64;cancel</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 4 miss esetén / 4 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/account/phone</code><br><span class="text-muted small">pl. <code>test_cancelling_forgets_the_number_so_the_code_can_no_longer_be_verified</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<h4 id="r-post-account-phone-verify">POST /account/phone/verify <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>SMS-kód ellenőrzése, a szám hozzárendelése a fiókhoz.</p>
<ul>
<li><strong>Controller:</strong> <code>AccountPhoneController&#64;verify</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,1,account-phone-verify</code></li>
<li><strong>Mérés:</strong> 4 kérés, 4 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 7 (3 írás), Redis 14 (13 írás), tranzakció 1, Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 7 (3 írás), Redis 14 (13 írás), tranzakció 1, Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 3 olvasás a writerről, 3 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 30 miss esetén / 30 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_verifying_a_banned_phone_restricts_the_account</code></span></td>
<td>7</td>
<td>–</td>
<td>14</td>
<td>–</td>
<td>2</td>
<td>16</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_a_user_can_add_a_phone_number_verified_by_sms</code> · 2 kérés</span></td>
<td>5</td>
<td>–</td>
<td>11</td>
<td>–</td>
<td>1</td>
<td>12</td>
<td>−job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; −Redis <code>DEL auth_user:{id}</code>; … (+4)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/account/phone</code><br><span class="text-muted small">pl. <code>test_cancelling_forgets_the_number_so_the_code_can_no_longer_be_verified</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET phone_code:{hash}{hash}</code>; −Redis <code>EVAL phone_code_attempts:{hash}{hash}:timer [SETEX, ha nincs (add)]</code>; −Redis <code>EVAL phone_code_attempts:{hash}{hash} [SETEX, ha nincs (add)]</code>; −Redis <code>INCRBY phone_code_attempts:{hash}{hash}</code>; … (+19)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:account-phone-verify:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>GET phone_code:{hash}{hash}</code><span class="doc-op-note">Az SMS-ben küldött kód hash-ének beolvasása (a szám HMAC-jával kulcsolva), hogy összevethesse a beírt kóddal. <span class="text-nowrap">(app/Services/PhoneCodeService.php:97)</span></span></li>
<li><strong>Redis</strong> <code>EVAL phone_code_attempts:{hash}{hash}:timer [SETEX, ha nincs (add)]</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) ablakának indítása: a lejárat időpontja, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Services/PhoneCodeService.php:103)</span></span></li>
<li><strong>Redis</strong> <code>EVAL phone_code_attempts:{hash}{hash} [SETEX, ha nincs (add)]</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) létrehozása 0-val, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Services/PhoneCodeService.php:103)</span></span></li>
<li><strong>Redis</strong> <code>INCRBY phone_code_attempts:{hash}{hash}</code><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) növelése. <span class="text-nowrap">(app/Services/PhoneCodeService.php:103)</span></span></li>
<li><strong>Redis</strong> <code>DEL phone_code:{hash}{hash}</code><span class="doc-op-note">A kód felhasználása után törlése, hogy csak egyszer lehessen használni. <span class="text-nowrap">(app/Services/PhoneCodeService.php:118)</span></span></li>
<li><strong>Redis</strong> <code>DEL phone_code_sent_at:{hash}{hash}</code><span class="doc-op-note">A kód felhasználása után az újraküldési időbélyeg törlése (a kód érvényét vesztette). <span class="text-nowrap">(app/Services/PhoneCodeService.php:119)</span></span></li>
<li><strong>Redis</strong> <code>DEL phone_code_attempts:{hash}{hash}</code><span class="doc-op-note">A sikeres ellenőrzés után a próbálkozás-számláló törlése. <span class="text-nowrap">(app/Services/PhoneCodeService.php:120)</span></span></li>
<li><strong>Redis</strong> <code>DEL phone_code_attempts:{hash}{hash}:timer</code><span class="doc-op-note">A kísérlet-számláló ablakának törlése (sikeres művelet után a számláló nullázódik). <span class="text-nowrap">(app/Services/PhoneCodeService.php:120)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE phone_hash = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">A telefonszám HMAC-lenyomata alapján a fiók megkeresése (a szám nyíltan nem kereshető, mert titkosítva tárolódik). <span class="text-nowrap">(app/Models/User.php:93)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET phone, phone_hash, phone_verified_at, updated_at WHERE id = ?</code><span class="doc-op-note">A telefonszám (titkosítva) és a HMAC-lenyomatának mentése/törlése a szám ellenőrzése után. <span class="text-nowrap">(app/Http/Controllers/AccountPhoneController.php:97)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_hash = ?) LIMIT 1</code><span class="doc-op-note">Megvan-e már ez a visszaélés-jel a usernél (hogy ne rögzítse kétszer). <span class="text-nowrap">(app/Services/AbuseSignalService.php:41)</span></span></li>
<li><strong>MySQL</strong> <code>BEGIN … COMMIT</code><span class="doc-op-note">Adatbázis-tranzakció: a <code>BEGIN</code> és a <code>COMMIT</code> két külön kör az adatbázishoz; a köztes lépések együtt (atomian) érvényesülnek vagy maradnak el. <span class="text-nowrap">(app/Services/AbuseSignalService.php:41)</span></span>
<ul>
<li><strong>MySQL</strong> <code>INSERT user_abuse_signals</code><span class="doc-op-note">Visszaélés-jel (e-mail-, kártya- vagy eszköz-ujjlenyomat hash) rögzítése a userhez: ezekkel ismeri fel a rendszer, ha egy kitiltott user új fiókkal tér vissza. <span class="text-nowrap">(app/Services/AbuseSignalService.php:41)</span></span></li>
</ul>
</li>
<li><strong>MySQL</strong> <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR expires_at &gt; ?) AND kind = ? AND value_hash = ? AND reason = ?</code><span class="doc-op-note">Tiltólista-ellenőrzés: szerepel-e a hash-elt e-mail / telefonszám / kártya egy korábban kitiltott fióknál (regisztrációnál, telefon- vagy e-mail-módosításnál). <span class="text-nowrap">(app/Services/AbuseBlocklistService.php:143)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(app/Services/UserSafetyService.php:240)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET restricted_at, updated_at WHERE id = ?</code><span class="doc-op-note">A fiók automatikus korlátozása (visszaélés-jel vagy bejelentés-küszöb miatt), illetve a korlátozás feloldása. <span class="text-nowrap">(app/Services/UserSafetyService.php:246)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
</ol>
<h4 id="r-delete-account-social-socialaccount">DELETE /account/social/{socialAccount} <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Közösségi fiók (Google/Facebook stb.) leválasztása a Fiókom oldalon.</p>
<ul>
<li><strong>Controller:</strong> <code>AccountController&#64;destroySocialAccount</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 4 kérés, 4 teszt, 4 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3 (1 írás), Queue 1, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 3 (1 írás), Queue 1, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 5 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 16 miss esetén / 8 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_a_user_without_a_password_can_unlink_when_the_email_login_link_is_available</code></span></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_unlinking_a_social_account_keeps_the_other_sign_in_methods</code></span></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>1</td>
<td>−MySQL <code>SELECT EXISTS social_accounts WHERE user_id = ? AND user_id IS NOT NU…</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/account</code><br><span class="text-muted small">pl. <code>test_the_only_sign_in_method_cannot_be_unlinked</code></span></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>DELETE social_accounts WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code></td>
</tr>
<tr>
<td>4</td>
<td>nem található (404)<br><span class="text-muted small">pl. <code>test_another_users_social_account_cannot_be_unlinked</code></span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT EXISTS social_accounts WHERE user_id = ? AND user_id IS NOT NU…</code>; −MySQL <code>DELETE social_accounts WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; … (+1)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT social_accounts WHERE id = ? LIMIT 1</code> <em>(útvonal-paraméter)</em><span class="doc-op-note">A leválasztandó közösségi fiók betöltése (route model binding a <code>{socialAccount}</code> paraméterhez). <span class="text-nowrap">(route model binding)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS social_accounts WHERE user_id = ? AND user_id IS NOT NULL AND id != ?</code><span class="doc-op-note">Marad-e a usernek másik belépési módja (másik közösségi fiók) a leválasztás után, hogy ne zárja ki magát. <span class="text-nowrap">(app/Http/Controllers/AccountController.php:74)</span></span></li>
<li><strong>MySQL</strong> <code>DELETE social_accounts WHERE id = ?</code><span class="doc-op-note">A közösségi fiók leválasztása (a sor törlése). <span class="text-nowrap">(app/Http/Controllers/AccountController.php:82)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<h4 id="r-get-profile">GET /profile <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Profil oldal (név, nem, születési dátum, avatar).</p>
<ul>
<li><strong>Controller:</strong> <code>ProfileController&#64;edit</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 13 kérés, 13 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 3 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 20 miss esetén / 10 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_visiting_profile_resets_a_stale_temp_region_code_without_visiting_home</code> · 9 kérés</span></td>
<td>1</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/email/verify</code><br><span class="text-muted small">pl. <code>test_an_unverified_user_is_redirected_to_the_verification_notice_from_authenticated_pages</code> · 4 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT profiles WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT profiles WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user profil-sorának beolvasása (cache nélkül: szerkesztés, export, fióktörlés). <span class="text-nowrap">(app/Http/Controllers/ProfileController.php:37)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-patch-profile">PATCH /profile <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A profil mentése.</p>
<ul>
<li><strong>Controller:</strong> <code>ProfileController&#64;update</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:30,10,profile-update</code></li>
<li><strong>Mérés:</strong> 10 kérés, 8 teszt, 5 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3 (2 írás), Redis 4 (4 írás), Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 3 (2 írás), Redis 4 (4 írás), Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 2 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 22 miss esetén / 14 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/profile</code><br><span class="text-muted small">pl. <code>test_update_does_not_change_an_already_set_gender</code> · 2 kérés</span></td>
<td>3</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>2</td>
<td>6</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/profile</code><br><span class="text-muted small">pl. <code>test_update_saves_the_name_and_gender</code></span></td>
<td>3</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>2</td>
<td>6</td>
<td>+MySQL <code>INSERT profiles</code>; −MySQL <code>UPDATE profiles SET looking_for, updated_at WHERE id = ?</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/profile</code><br><span class="text-muted small">pl. <code>test_update_saves_the_looking_for_preference</code> · 2 kérés</span></td>
<td>2</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>1</td>
<td>5</td>
<td>−MySQL <code>UPDATE users SET name, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code></td>
</tr>
<tr>
<td>4</td>
<td>átirányítás (302) → <code>/profile</code><br><span class="text-muted small">pl. <code>test_update_requires_and_saves_the_birthdate_when_it_is_missing_everywhere</code></span></td>
<td>2</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>1</td>
<td>5</td>
<td>+MySQL <code>INSERT profiles</code>; −MySQL <code>UPDATE users SET name, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+1)</td>
</tr>
<tr>
<td>5</td>
<td>átirányítás (302) → <code>/profile</code><br><span class="text-muted small">pl. <code>test_update_requires_and_saves_the_birthdate_when_it_is_missing_everywhere</code> · 4 kérés</span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>UPDATE users SET name, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+5)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:profile-update:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT profiles WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user profil-sorának beolvasása (cache nélkül: szerkesztés, export, fióktörlés). <span class="text-nowrap">(app/Http/Controllers/ProfileController.php:62)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET name, updated_at WHERE id = ?</code><span class="doc-op-note">A megjelenített név módosítása a profil mentésekor. <span class="text-nowrap">(app/Http/Controllers/ProfileController.php:78)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE profiles SET looking_for, updated_at WHERE id = ?</code><span class="doc-op-note">A profil (keresett nem) mentése. <span class="text-nowrap">(app/Http/Controllers/ProfileController.php:93)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL profile:{id}</code><span class="doc-op-note">A profil cache-bejegyzésének eldobása, mert a profil vagy a fiók megváltozott/törlődött; így nem marad elavult adat. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:38)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>INSERT profiles</code> <em>(ág: #2, #4)</em><span class="doc-op-note">A profil létrehozása (az első mentéskor, ha még nincs profil-sor). <span class="text-nowrap">(app/Http/Controllers/ProfileController.php:93)</span></span></li>
</ul>
<h4 id="r-delete-profile-avatar">DELETE /profile/avatar <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A feltöltött profilkép eltávolítása (S3-objektum törlése és a profil frissítése).</p>
<ul>
<li><strong>Controller:</strong> <code>ProfileController&#64;destroyAvatar</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,10,avatar</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2 (1 írás), Redis 1 (1 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2 (1 írás), Redis 1 (1 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 17 miss esetén / 9 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/profile</code><br><span class="text-muted small">pl. <code>test_removing_the_profile_picture_deletes_the_uploaded_file_and_clears_the_avatar</code></span></td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/profile</code><br><span class="text-muted small">pl. <code>test_removing_an_illustrated_avatar_clears_it</code></span></td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>2</td>
<td>+MySQL <code>UPDATE profiles SET illustrated_avatar_key, updated_at WHERE id = ?</code>; −MySQL <code>UPDATE profiles SET avatar_path, updated_at WHERE id = ?</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:avatar:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT profiles WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user profil-sorának beolvasása (cache nélkül: szerkesztés, export, fióktörlés). <span class="text-nowrap">(app/Services/AvatarService.php:123)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE profiles SET avatar_path, updated_at WHERE id = ?</code><span class="doc-op-note">A profilkép útvonalának mentése (feltöltés) vagy törlése (eltávolítás). <span class="text-nowrap">(app/Services/AvatarService.php:133)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL profile:{id}</code><span class="doc-op-note">A profil cache-bejegyzésének eldobása, mert a profil vagy a fiók megváltozott/törlődött; így nem marad elavult adat. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:38)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>UPDATE profiles SET illustrated_avatar_key, updated_at WHERE id = ?</code> <em>(ág: #2)</em><span class="doc-op-note">Az illusztrált avatar kiválasztása. <span class="text-nowrap">(app/Services/AvatarService.php:133)</span></span></li>
</ul>
<h4 id="r-post-profile-avatar">POST /profile/avatar <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Saját fotó feltöltése avatarnak.</p>
<ul>
<li><strong>Controller:</strong> <code>ProfileController&#64;updateAvatar</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,10,avatar</code></li>
<li><strong>Mérés:</strong> 6 kérés, 4 teszt, 4 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2 (1 írás), Redis 1 (1 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2 (1 írás), Redis 1 (1 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 17 miss esetén / 9 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_reuploading_the_same_photo_keeps_its_path_and_a_new_photo_replaces_it</code> · 3 kérés</span></td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_uploading_a_photo_clears_a_previously_selected_illustrated_avatar</code></span></td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>2</td>
<td>+MySQL <code>UPDATE profiles SET avatar_path, illustrated_avatar_key, updated_at W…</code>; −MySQL <code>UPDATE profiles SET avatar_path, updated_at WHERE id = ?</code></td>
</tr>
<tr>
<td>3</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_reuploading_the_same_photo_keeps_its_path_and_a_new_photo_replaces_it</code></span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>UPDATE profiles SET avatar_path, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+1)</td>
</tr>
<tr>
<td>4</td>
<td>validációs hiba (422)<br><span class="text-muted small">pl. <code>test_an_avatar_larger_than_2048_pixels_is_rejected_before_decoding</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT profiles WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code>; −MySQL <code>UPDATE profiles SET avatar_path, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; … (+2)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:avatar:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT profiles WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user profil-sorának beolvasása (cache nélkül: szerkesztés, export, fióktörlés). <span class="text-nowrap">(app/Services/AvatarService.php:57)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE profiles SET avatar_path, updated_at WHERE id = ?</code><span class="doc-op-note">A profilkép útvonalának mentése (feltöltés) vagy törlése (eltávolítás). <span class="text-nowrap">(app/Services/AvatarService.php:85)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL profile:{id}</code><span class="doc-op-note">A profil cache-bejegyzésének eldobása, mert a profil vagy a fiók megváltozott/törlődött; így nem marad elavult adat. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:38)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>UPDATE profiles SET avatar_path, illustrated_avatar_key, updated_at WHERE id = ?</code> <em>(ág: #2)</em><span class="doc-op-note">A feltöltött profilkép elérési útjának mentése (az illusztrált avatar kulcsa törlődik). <span class="text-nowrap">(app/Services/AvatarService.php:85)</span></span></li>
</ul>
<h4 id="r-post-profile-avatar-illustrated">POST /profile/avatar/illustrated <a class="doc-back" href="#sum-account" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Illusztrált avatar választása.</p>
<ul>
<li><strong>Controller:</strong> <code>ProfileController&#64;selectIllustratedAvatar</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:40,10,avatar-illustrated</code></li>
<li><strong>Mérés:</strong> 4 kérés, 4 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2 (1 írás), Redis 1 (1 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2 (1 írás), Redis 1 (1 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 17 miss esetén / 9 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_selecting_an_illustrated_avatar_stores_the_key_and_returns_its_url</code> · 2 kérés</span></td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_selecting_an_illustrated_avatar_replaces_a_previously_uploaded_photo</code></span></td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>2</td>
<td>+MySQL <code>UPDATE profiles SET avatar_path, illustrated_avatar_key, updated_at W…</code>; −MySQL <code>UPDATE profiles SET illustrated_avatar_key, updated_at WHERE id = ?</code></td>
</tr>
<tr>
<td>3</td>
<td>validációs hiba (422)<br><span class="text-muted small">pl. <code>test_an_unknown_illustrated_avatar_key_is_rejected</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT profiles WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code>; −MySQL <code>UPDATE profiles SET illustrated_avatar_key, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; … (+2)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:avatar-illustrated:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT profiles WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user profil-sorának beolvasása (cache nélkül: szerkesztés, export, fióktörlés). <span class="text-nowrap">(app/Services/AvatarService.php:101)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE profiles SET illustrated_avatar_key, updated_at WHERE id = ?</code><span class="doc-op-note">Az illusztrált avatar kiválasztása. <span class="text-nowrap">(app/Services/AvatarService.php:112)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL profile:{id}</code><span class="doc-op-note">A profil cache-bejegyzésének eldobása, mert a profil vagy a fiók megváltozott/törlődött; így nem marad elavult adat. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:38)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>UPDATE profiles SET avatar_path, illustrated_avatar_key, updated_at WHERE id = ?</code> <em>(ág: #2)</em><span class="doc-op-note">A feltöltött profilkép elérési útjának mentése (az illusztrált avatar kulcsa törlődik). <span class="text-nowrap">(app/Services/AvatarService.php:112)</span></span></li>
</ul>
<h3 id="grp-payment">Fizetés, előfizetés, számlázás</h3>
<p>Befizetéssel kapcsolatos útvonalak: Stripe Checkout és a webhook, csomagváltás, lemondás, visszatérítés, fizetési előzmények, számlázási adatok és számlák.</p>
<h4 id="r-get-billing">GET /billing <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Számlázási adatok oldala (név, cím, adószám).</p>
<ul>
<li><strong>Controller:</strong> <code>BillingController&#64;edit</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 11 miss esetén / 5 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_edit_renders_without_an_existing_billing_account</code> · 2 kérés</span></td>
<td>1</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_a_guest_is_redirected_to_login</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Http/Controllers/BillingController.php:22)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-post-billing">POST /billing <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Számlázási adatok mentése; ha a fizetés közben derült ki a hiány, a mentés után folytatja a checkoutot.</p>
<ul>
<li><strong>Controller:</strong> <code>BillingController&#64;update</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 8 kérés, 8 teszt, 5 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3 (1 írás), tranzakció 1, Queue 1, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 3 (1 írás), tranzakció 1, Queue 1, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 15 miss esetén / 10 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/billing</code><br><span class="text-muted small">pl. <code>test_update_creates_a_billing_account_for_the_user</code> · 3 kérés</span></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/payment</code> <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_update_resumes_a_pending_subscription_checkout_intent_after_saving</code> · 2 kérés</span></td>
<td>12</td>
<td>–</td>
<td>8</td>
<td>1</td>
<td>3</td>
<td>11</td>
<td>+MySQL <code>BEGIN</code>; +job <code>job: RecordHybridAuditLogJob</code>; +worker DynamoDB <code>PutItem audit_logs</code>; +worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+15)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/payment</code> <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_update_resumes_a_pending_one_time_checkout_intent_after_saving</code></span></td>
<td>8</td>
<td>–</td>
<td>5</td>
<td>1</td>
<td>3</td>
<td>9</td>
<td>+MySQL <code>BEGIN</code>; +job <code>job: RecordHybridAuditLogJob</code>; +worker DynamoDB <code>PutItem audit_logs</code>; +worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+12)</td>
</tr>
<tr>
<td>4</td>
<td>átirányítás (302) → <code>/billing</code><br><span class="text-muted small">pl. <code>test_update_overwrites_the_existing_billing_account</code></span></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>1</td>
<td>+MySQL <code>UPDATE billing_accounts SET name, billing_address, updated_at WHERE i…</code>; −MySQL <code>BEGIN</code>; −MySQL <code>INSERT billing_accounts</code>; −MySQL <code>COMMIT</code></td>
</tr>
<tr>
<td>5</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_update_validates_required_fields</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT COUNT legal_countries WHERE code = ?</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −MySQL <code>BEGIN</code>; −MySQL <code>INSERT billing_accounts</code>; … (+4)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT COUNT legal_countries WHERE code = ?</code><span class="doc-op-note">Annak ellenőrzése, hogy a választott országkódhoz van-e jogi beállítás (legal_countries sor). <span class="text-nowrap">(app/Http/Controllers/BillingController.php:42)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Http/Controllers/BillingController.php:56)</span></span></li>
<li><strong>MySQL</strong> <code>BEGIN … COMMIT</code><span class="doc-op-note">Adatbázis-tranzakció: a <code>BEGIN</code> és a <code>COMMIT</code> két külön kör az adatbázishoz; a köztes lépések együtt (atomian) érvényesülnek vagy maradnak el. <span class="text-nowrap">(app/Http/Controllers/BillingController.php:56)</span></span>
<ul>
<li><strong>MySQL</strong> <code>INSERT billing_accounts</code><span class="doc-op-note">A számlázási profil létrehozása az első mentéskor. <span class="text-nowrap">(app/Http/Controllers/BillingController.php:56)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ul>
</li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code> <em>(ág: #2)</em><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:76)</span></span></li>
<li><strong>DynamoDB</strong> <code>PutItem payments</code> <em>(ág: #2, #3)</em><span class="doc-op-note">Egy "pending" fizetési napló-rekord létrehozása a Stripe Checkout indítása előtt (a rekord azonosítója a Checkout metadata-ban utazik, a webhook ezt frissíti). <span class="text-nowrap">(app/Services/PaymentRecordService.php:237)</span></span></li>
<li><strong>Redis</strong> <code>MGET stripe_price_localized:price_{ár}:huf</code> <em>(ág: #2)</em><span class="doc-op-note">A Stripe-árak helyi pénznemű (HUF/EUR/USD/AUD) összege a cache-ből egy körben (<code>MGET</code>), hogy az oldal ne hívja minden megnyitáskor a Stripe API-t. <span class="text-nowrap">(app/Services/LocalizedPriceService.php:132)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A bejelentett hiba megkeresése aláírás (signature) alapján: ugyanaz a hiba egy sorba vonódik. <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT reported_errors</code> <em>(ág: #2, #3)</em><span class="doc-op-note">Új hiba rögzítése a hibabejelentések közé (a booker-node jelentette hiba). <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code> <em>(ág: #2, #3)</em><span class="doc-op-note">Annak ellenőrzése, hogy a naplózott hiba/esemény már szerepel-e (aláírás alapján): a hibabejelentő egy sorba vonja az ismétlődőket. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT logged_events</code> <em>(ág: #2, #3)</em><span class="doc-op-note">Új naplózott esemény (figyelmeztetés/hiba) rögzítése az admin "Exceptions" oldalhoz. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>Redis</strong> <code>GET error_reporter:log:skipped:{hash}</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A hibanapló-fék számlálója: hányszor maradt ki ugyanannak a hibának az írása az utolsó mentés óta. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>Redis</strong> <code>DEL error_reporter:log:skipped:{hash}</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A kihagyott (fékezett) hibanapló-írások számlálójának kiolvasása és törlése (<code>Cache::pull</code>), hogy a következő írás összesítve rögzítse őket. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET stripe_id, updated_at WHERE id = ?</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A Stripe customer ID mentése a userhez (az első Stripe-hívásnál jön létre). <span class="text-nowrap">(app/Http/Controllers/PaymentController.php:325)</span></span></li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE logged_events SET occurrences, last_seen_at, updated_at WHERE id = ?</code> <em>(ág: #2)</em><span class="doc-op-note">Ismétlődő esemény: a számláló és az utolsó előfordulás frissítése új sor helyett. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:40)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE billing_accounts SET name, billing_address, updated_at WHERE id = ?</code> <em>(ág: #4)</em><span class="doc-op-note">A számlázási adatok (név, cím) mentése. <span class="text-nowrap">(app/Http/Controllers/BillingController.php:56)</span></span></li>
</ul>
<h4 id="r-get-billing-invoices">GET /billing/invoices <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A user saját számláinak listája.</p>
<ul>
<li><strong>Controller:</strong> <code>BillingController&#64;invoices</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 11 miss esetén / 5 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_invoices_page_renders_an_empty_list_without_a_billing_account</code></span></td>
<td>1</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Http/Controllers/BillingController.php:111)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-get-billing-invoices-invoice-download">GET /billing/invoices/{invoice}/download <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Számla PDF letöltése a saját S3-archívumból.</p>
<ul>
<li><strong>Controller:</strong> <code>BillingController&#64;downloadInvoice</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 4 kérés, 4 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 11 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), nem található (404)<br><span class="text-muted small">pl. <code>test_download_invoice_streams_the_archived_pdf</code> · 3 kérés</span></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_download_invoice_requires_authentication</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT invoices WHERE id = ? LIMIT 1</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT invoices WHERE id = ? LIMIT 1</code> <em>(útvonal-paraméter)</em><span class="doc-op-note">A számla betöltése azonosító alapján (route model binding a <code>{invoice}</code> paraméterhez, vagy a sztornó-job). <span class="text-nowrap">(route model binding)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Http/Controllers/BillingController.php:134)</span></span></li>
</ol>
<h4 id="r-get-payment">GET /payment <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Csomagválasztó oldal lokalizált árakkal.</p>
<ul>
<li><strong>Controller:</strong> <code>PaymentController&#64;choose</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 11 kérés, 11 teszt, 5 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2, Redis 4 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2, Redis 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 5 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 18 miss esetén / 8 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_choose_page_shows_no_price_for_event_invite_plans_without_a_configured_stripe_price</code></span></td>
<td>2</td>
<td>–</td>
<td>4 / 2</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_choose_page_shows_the_event_invite_plans_when_enabled</code></span></td>
<td>2</td>
<td>–</td>
<td>4 / 2</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>+Redis <code>MGET stripe_price_localized:price_{ár}:huf (×6)</code>; −Redis <code>MGET stripe_price_localized:price_{ár}:huf (×3)</code></td>
</tr>
<tr>
<td>3</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_choose_page_renders_for_an_authenticated_user</code> · 6 kérés</span></td>
<td>2</td>
<td>–</td>
<td>3 / 1</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>−Redis <code>MGET event_invites:sent:daily:{id}:{nap}, event_invites:sent:monthly:…</code></td>
</tr>
<tr>
<td>4</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_choose_page_renders_with_a_foreign_country_header</code></span></td>
<td>2</td>
<td>–</td>
<td>3 / 1</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>+Redis <code>MGET stripe_price_localized:price_{ár}:usd (×3)</code>; −Redis <code>MGET stripe_price_localized:price_{ár}:huf (×3)</code>; −Redis <code>MGET event_invites:sent:daily:{id}:{nap}, event_invites:sent:monthly:…</code></td>
</tr>
<tr>
<td>5</td>
<td>átirányítás (302) → <code>/email/verify</code><br><span class="text-muted small">pl. <code>test_an_unverified_user_is_redirected_to_the_verification_notice_from_authenticated_pages</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −Redis <code>MGET stripe_price_localized:price_{ár}:huf (×3)</code>; −Redis <code>MGET event_invites:sent:daily:{id}:{nap}, event_invites:sent:monthly:…</code>; −MySQL <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Services/LocalizedPriceService.php:57)</span></span></li>
<li><strong>Redis</strong> <code>MGET stripe_price_localized:price_{ár}:huf (×3)</code><span class="doc-op-note">A Stripe-árak helyi pénznemű (HUF/EUR/USD/AUD) összege a cache-ből egy körben (<code>MGET</code>), hogy az oldal ne hívja minden megnyitáskor a Stripe API-t. <span class="text-nowrap">(app/Services/LocalizedPriceService.php:132)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX stripe_price_localized:price_{ár}:huf ×3]</code> <em>(miss esetén)</em><span class="doc-op-note">A Stripe API-ból lekért helyi árak cache-be írása egy körben (MULTI/EXEC). <span class="text-nowrap">(app/Services/LocalizedPriceService.php:146)</span></span></li>
<li><strong>Redis</strong> <code>MGET event_invites:sent:daily:{id}:{nap}, event_invites:sent:monthly:{id}:{hónap}, event_invites:received:daily:{id}:{nap}, event_invites:received:monthly:{id}:{hónap} (×4)</code><span class="doc-op-note">Az esemény-meghívó kvóták (napi/havi küldött és fogadott) egy körben (<code>MGET</code>), a csomag-kártya hátralévő kereteihez. Csak <code>EVENT_INVITES_ENABLED=true</code> esetén. <span class="text-nowrap">(app/Services/EventInviteQuotaService.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code> <em>(nézet)</em><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:76)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>Redis</strong> <code>MGET stripe_price_localized:price_{ár}:huf (×6)</code> <em>(ág: #2)</em><span class="doc-op-note">A Stripe-árak helyi pénznemű (HUF/EUR/USD/AUD) összege a cache-ből egy körben (<code>MGET</code>), hogy az oldal ne hívja minden megnyitáskor a Stripe API-t. <span class="text-nowrap">(app/Services/LocalizedPriceService.php:132)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX stripe_price_localized:price_{ár}:huf ×6]</code> <em>(miss esetén)</em> <em>(ág: #2)</em><span class="doc-op-note">A Stripe API-ból lekért helyi árak cache-be írása egy körben (MULTI/EXEC). <span class="text-nowrap">(app/Services/LocalizedPriceService.php:146)</span></span></li>
<li><strong>Redis</strong> <code>MGET stripe_price_localized:price_{ár}:usd (×3)</code> <em>(ág: #4)</em><span class="doc-op-note">A Stripe-árak helyi pénznemű (HUF/EUR/USD/AUD) összege a cache-ből egy körben (<code>MGET</code>), hogy az oldal ne hívja minden megnyitáskor a Stripe API-t. <span class="text-nowrap">(app/Services/LocalizedPriceService.php:132)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX stripe_price_localized:price_{ár}:usd ×3]</code> <em>(miss esetén)</em> <em>(ág: #4)</em><span class="doc-op-note">A Stripe API-ból lekért helyi árak cache-be írása egy körben (MULTI/EXEC). <span class="text-nowrap">(app/Services/LocalizedPriceService.php:146)</span></span></li>
</ul>
<h4 id="r-get-payment-cancel">GET /payment/cancel <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Visszatérés a Stripe Checkoutról megszakítás után: a függő fizetési rekord lezárása.</p>
<ul>
<li><strong>Controller:</strong> <code>PaymentController&#64;cancel</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> DynamoDB 2 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> DynamoDB 2 (1 írás)</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 14 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/payment</code><br><span class="text-muted small">pl. <code>test_cancel_marks_the_pending_payment_record_as_canceled_when_given_its_id</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/payment</code><br><span class="text-muted small">pl. <code>test_cancel_does_not_overwrite_an_already_succeeded_record</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>−DynamoDB <code>PutItem payments</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/payment</code><br><span class="text-muted small">pl. <code>test_cancel_redirects_to_choose_with_an_info_message</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−DynamoDB <code>GetItem payments (erősen konzisztens)</code>; −DynamoDB <code>PutItem payments</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>DynamoDB</strong> <code>GetItem payments (erősen konzisztens)</code><span class="doc-op-note">Egy fizetési rekord beolvasása kulcs alapján (user_id + id): az állapot- és részletező oldalak ebből jelenítik meg a fizetést; más user rekordja nem érhető el. <span class="text-nowrap">(app/Services/PaymentRecordService.php:89)</span></span></li>
<li><strong>DynamoDB</strong> <code>PutItem payments</code><span class="doc-op-note">Egy "pending" fizetési napló-rekord létrehozása a Stripe Checkout indítása előtt (a rekord azonosítója a Checkout metadata-ban utazik, a webhook ezt frissíti). <span class="text-nowrap">(app/Services/PaymentRecordService.php:99)</span></span></li>
</ol>
<h4 id="r-post-payment-event-invite-subscription">POST /payment/event-invite-subscription <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Esemény-meghívás előfizetés indítása: Stripe Checkout létrehozása.</p>
<ul>
<li><strong>Controller:</strong> <code>PaymentController&#64;checkoutEventInviteSubscription</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,1,payment-checkout</code></li>
<li><strong>Mérés:</strong> 6 kérés, 6 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3, throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 3, throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 6 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 16 miss esetén / 8 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/billing</code><br><span class="text-muted small">pl. <code>test_checkout_event_invite_subscription_ignores_an_active_match_subscription</code></span></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/billing</code><br><span class="text-muted small">pl. <code>test_checkout_event_invite_subscription_redirects_to_billing_when_billing_details_are_incomplete</code></span></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/payment</code>, nem található (404), túl sok kérés (429)<br><span class="text-muted small">pl. <code>test_checkout_event_invite_subscription_returns_404_when_the_event_invites_are_disabled</code> · 4 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code>; −MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:payment-checkout:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:76)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscription_items WHERE subscription_id IN (…)</code><span class="doc-op-note">Az előfizetés tételeinek (Stripe price azonosítók) beolvasása: ebből derül ki, melyik csomagon van a user. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:76)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Http/Controllers/PaymentController.php:100)</span></span></li>
</ol>
<h4 id="r-get-payment-history">GET /payment/history <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Fizetési előzmények listája.</p>
<ul>
<li><strong>Controller:</strong> <code>PaymentController&#64;history</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 4 kérés, 4 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 1, DynamoDB 1</li>
<li><strong>Ugyanez, találat esetén:</strong> DynamoDB 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 14 miss esetén / 5 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_history_page_renders_the_users_payment_records</code> · 4 kérés</span></td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>DynamoDB</strong> <code>Query payments</code><span class="doc-op-note">A user fizetési rekordjai legújabb elöl (fizetési előzmények oldal, adatexport). <span class="text-nowrap">(app/Services/PaymentRecordService.php:217)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-get-payment-history-paymentrecordid">GET /payment/history/{paymentRecordId} <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Egy fizetési rekord részletei.</p>
<ul>
<li><strong>Controller:</strong> <code>PaymentController&#64;showHistoryItem</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 1, DynamoDB 1</li>
<li><strong>Ugyanez, találat esetén:</strong> DynamoDB 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 14 miss esetén / 5 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), nem található (404)<br><span class="text-muted small">pl. <code>test_history_details_show_the_success_view_without_purchase_tracking</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>DynamoDB</strong> <code>GetItem payments (erősen konzisztens)</code><span class="doc-op-note">Egy fizetési rekord beolvasása kulcs alapján (user_id + id): az állapot- és részletező oldalak ebből jelenítik meg a fizetést; más user rekordja nem érhető el. <span class="text-nowrap">(app/Services/PaymentRecordService.php:198)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-post-payment-one-time">POST /payment/one-time <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Egyszeri vásárlás indítása Stripe Checkouttal.</p>
<ul>
<li><strong>Controller:</strong> <code>PaymentController&#64;checkoutOneTime</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,1,payment-checkout</code></li>
<li><strong>Mérés:</strong> 7 kérés, 3 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1, throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 14 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/billing</code><br><span class="text-muted small">pl. <code>test_checkout_one_time_redirects_to_billing_when_billing_details_are_incomplete</code> · 2 kérés</span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/billing</code>, nem található (404)<br><span class="text-muted small">pl. <code>test_checkout_one_time_returns_404_when_one_time_payment_is_disabled</code> · 5 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:payment-checkout:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Http/Controllers/PaymentController.php:100)</span></span></li>
</ol>
<h4 id="r-get-payment-status">GET /payment/status <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>JSON: egy fizetés állapota (a sikeroldal pollingja).</p>
<ul>
<li><strong>Controller:</strong> <code>PaymentController&#64;status</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Gyakoriság:</strong> 2 mp-enként a fizetés-sikeres oldalon, amíg a fizetés függőben van</li>
<li><strong>Mérés:</strong> 6 kérés, 6 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> DynamoDB 1</li>
<li><strong>Ugyanez, találat esetén:</strong> DynamoDB 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 13 miss esetén / 5 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), nem található (404)<br><span class="text-muted small">pl. <code>test_status_returns_the_current_state_of_a_pending_payment_record</code> · 5 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>nem található (404)<br><span class="text-muted small">pl. <code>test_status_returns_404_without_a_payment_record_id</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−DynamoDB <code>GetItem payments (erősen konzisztens)</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>DynamoDB</strong> <code>GetItem payments (erősen konzisztens)</code><span class="doc-op-note">Egy fizetési rekord beolvasása kulcs alapján (user_id + id): az állapot- és részletező oldalak ebből jelenítik meg a fizetést; más user rekordja nem érhető el. <span class="text-nowrap">(app/Services/PaymentRecordService.php:198)</span></span></li>
</ol>
<h4 id="r-post-payment-subscription">POST /payment/subscription <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Előfizetés indítása vagy váltása: Stripe Checkout létrehozása.</p>
<ul>
<li><strong>Controller:</strong> <code>PaymentController&#64;checkoutSubscription</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,1,payment-checkout</code></li>
<li><strong>Mérés:</strong> 13 kérés, 9 teszt, 7 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 7 (3 írás), Redis 2 (2 írás), DynamoDB 1 (1 írás), tranzakció 1, Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 7 (3 írás), Redis 2 (2 írás), DynamoDB 1 (1 írás), tranzakció 1, Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 6 olvasás a readerről, 1 olvasás a writerről, 3 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 27 miss esetén / 19 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/payment</code><br><span class="text-muted small">pl. <code>test_upgrading_an_active_subscription_swaps_the_price_and_invoices_the_difference_immediately</code></span></td>
<td>7</td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>2</td>
<td>6</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/payment</code> <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_upgrading_keeps_the_current_plan_when_stripe_fails</code></span></td>
<td>7</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>3</td>
<td>+MySQL <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>BEGIN</code>; +MySQL <code>INSERT reported_errors</code>; +MySQL <code>COMMIT</code>; … (+4); −MySQL <code>UPDATE subscriptions SET stripe_price, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+6)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/billing</code><br><span class="text-muted small">pl. <code>test_upgrading_without_complete_billing_details_redirects_to_billing_before_touching_stripe</code></span></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>UPDATE subscriptions SET stripe_price, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+8)</td>
</tr>
<tr>
<td>4</td>
<td>átirányítás (302) → <code>/payment</code><br><span class="text-muted small">pl. <code>test_checkout_subscription_blocks_downgrading_to_a_smaller_plan</code> · 2 kérés</span></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −MySQL <code>UPDATE subscriptions SET stripe_price, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; … (+9)</td>
</tr>
<tr>
<td>5</td>
<td>átirányítás (302) → <code>/billing</code><br><span class="text-muted small">pl. <code>test_checkout_subscription_redirects_to_billing_when_billing_details_are_incomplete</code></span></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>UPDATE subscriptions SET stripe_price, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; … (+9)</td>
</tr>
<tr>
<td>6</td>
<td>átirányítás (302) → <code>/billing</code><br><span class="text-muted small">pl. <code>test_the_payment_checkouts_share_one_budget</code></span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −MySQL <code>UPDATE subscriptions SET stripe_price, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; … (+10)</td>
</tr>
<tr>
<td>7</td>
<td>átirányítás (302) → <code>/billing</code><br><span class="text-muted small">pl. <code>test_checkout_subscription_requires_a_valid_plan</code> · 6 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code>; −MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −MySQL <code>UPDATE subscriptions SET stripe_price, updated_at WHERE id = ?</code>; … (+11)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:payment-checkout:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:76)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscription_items WHERE subscription_id IN (…)</code><span class="doc-op-note">Az előfizetés tételeinek (Stripe price azonosítók) beolvasása: ebből derül ki, melyik csomagon van a user. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:76)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Http/Controllers/PaymentController.php:100)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE subscriptions SET stripe_price, updated_at WHERE id = ?</code><span class="doc-op-note">A csomagváltás átvezetése: az előfizetés az új csomag price azonosítójára áll. <span class="text-nowrap">(app/Http/Controllers/PaymentController.php:295)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL subscription_plan:default:{id}</code><span class="doc-op-note">A cache-elt csomag eldobása az előfizetés mentésekor/törlésekor (<code>App\Models\Subscription::booted()</code>) vagy a Stripe webhookban. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:121)</span></span></li>
<li><strong>Redis</strong> <code>DEL subscription_plan:event_invites:{id}</code><span class="doc-op-note">Az esemény-meghívó csomag cache-ének eldobása ugyanott. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:121)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscription_items WHERE subscription_id = ? AND subscription_id IS NOT NULL AND (stripe_id = ?) LIMIT 1</code><span class="doc-op-note">Az előfizetés tételeinek (Stripe price azonosítók) beolvasása: ebből derül ki, melyik csomagon van a user. <span class="text-nowrap">(app/Http/Controllers/PaymentController.php:295)</span></span></li>
<li><strong>MySQL</strong> <code>BEGIN … COMMIT</code><span class="doc-op-note">Adatbázis-tranzakció: a <code>BEGIN</code> és a <code>COMMIT</code> két külön kör az adatbázishoz; a köztes lépések együtt (atomian) érvényesülnek vagy maradnak el. <span class="text-nowrap">(app/Http/Controllers/PaymentController.php:295)</span></span>
<ul>
<li><strong>MySQL</strong> <code>INSERT subscription_items</code><span class="doc-op-note">Az előfizetés tételének létrehozása a Stripe-ból kapott price azonosítóval. <span class="text-nowrap">(app/Http/Controllers/PaymentController.php:295)</span></span></li>
</ul>
</li>
<li><strong>MySQL</strong> <code>DELETE subscription_items WHERE subscription_id = ? AND subscription_id IS NOT NULL AND stripe_id NOT IN (…)</code><span class="doc-op-note">A Stripe-ban már nem szereplő előfizetés-tételek törlése, hogy a helyi állapot egyezzen (Cashier webhook-szinkron). <span class="text-nowrap">(app/Http/Controllers/PaymentController.php:295)</span></span></li>
<li><strong>DynamoDB</strong> <code>PutItem payments</code><span class="doc-op-note">Egy "pending" fizetési napló-rekord létrehozása a Stripe Checkout indítása előtt (a rekord azonosítója a Checkout metadata-ban utazik, a webhook ezt frissíti). <span class="text-nowrap">(app/Services/PaymentRecordService.php:237)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code> <em>(ág: #2)</em><span class="doc-op-note">A bejelentett hiba megkeresése aláírás (signature) alapján: ugyanaz a hiba egy sorba vonódik. <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT reported_errors</code> <em>(ág: #2)</em><span class="doc-op-note">Új hiba rögzítése a hibabejelentések közé (a booker-node jelentette hiba). <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code> <em>(ág: #2)</em><span class="doc-op-note">Annak ellenőrzése, hogy a naplózott hiba/esemény már szerepel-e (aláírás alapján): a hibabejelentő egy sorba vonja az ismétlődőket. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT logged_events</code> <em>(ág: #2)</em><span class="doc-op-note">Új naplózott esemény (figyelmeztetés/hiba) rögzítése az admin "Exceptions" oldalhoz. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>Redis</strong> <code>GET error_reporter:log:skipped:{hash}</code> <em>(ág: #2)</em><span class="doc-op-note">A hibanapló-fék számlálója: hányszor maradt ki ugyanannak a hibának az írása az utolsó mentés óta. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>Redis</strong> <code>DEL error_reporter:log:skipped:{hash}</code> <em>(ág: #2)</em><span class="doc-op-note">A kihagyott (fékezett) hibanapló-írások számlálójának kiolvasása és törlése (<code>Cache::pull</code>), hogy a következő írás összesítve rögzítse őket. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
</ul>
<h4 id="r-get-payment-success">GET /payment/success <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Sikeroldal a Stripe-ról való visszairányítás után.</p>
<ul>
<li><strong>Controller:</strong> <code>PaymentController&#64;success</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 13 miss esetén / 4 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_success_page_renders</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-get-stripe-payment-id">GET /stripe/payment/{id} <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Cashier fizetés-megerősítő oldal (SCA/3DS): a Stripe PaymentIntent lekérdezése és megjelenítése.</p>
<ul>
<li><strong>Controller:</strong> <code>Laravel\Cashier\Http\Controllers\PaymentController&#64;show</code></li>
<li><strong>Middleware:</strong> <code>Laravel\Cashier\Http\Middleware\VerifyRedirectUrl</code></li>
<li><strong>Mérés:</strong> nincs mért kérés (a tesztsuite nem hívja)</li>
</ul>
<h4 id="r-post-stripe-webhook">POST /stripe/webhook <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Stripe webhook fogadása: fizetési rekordok, előfizetés-állapot, számla-job, visszatérítés és vita kezelése.</p>
<ul>
<li><strong>Controller:</strong> <code>StripeWebhookController&#64;handleWebhook</code></li>
<li><strong>Middleware:</strong> <code>Laravel\Cashier\Http\Middleware\VerifyWebhookSignature</code></li>
<li><strong>Mérés:</strong> 38 kérés, 33 teszt, 17 ág (további 4 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 6 (2 írás), Redis 4 (4 írás), tranzakció 1, Queue 1, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 6 (2 írás), Redis 4 (4 írás), tranzakció 1, Queue 1, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 2 olvasás a writerről, 2 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 13 miss esetén / 13 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_charge_succeeded_with_a_banned_card_restricts_the_user</code></span></td>
<td>6</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>1</td>
<td>6</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_customer_subscription_updated_forgets_the_cached_qr_plan</code></span></td>
<td>6</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>1</td>
<td>7</td>
<td>+MySQL <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL AND (s…</code>; +MySQL <code>INSERT subscriptions</code>; +Redis <code>DEL subscription_plan:default:{id}</code>; +Redis <code>DEL subscription_plan:event_invites:{id}</code>; … (+3); −Redis <code>EVAL stripe_webhook_event:evt_{id} [SETEX, ha nincs (add)]</code>; −MySQL <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_h…</code>; −MySQL <code>INSERT user_abuse_signals</code>; −MySQL <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR ex…</code>; … (+5)</td>
</tr>
<tr>
<td>3</td>
<td>sikeres (200) <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_checkout_session_completed_falls_back_to_null_for_a_fractional_us_sales_tax_rate</code></span></td>
<td>3</td>
<td>–</td>
<td>2</td>
<td>2</td>
<td>1</td>
<td>3</td>
<td>+DynamoDB <code>GetItem payments (erősen konzisztens)</code>; +DynamoDB <code>PutItem payments</code>; +MySQL <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>INSERT logged_events</code>; … (+3); −Redis <code>EVAL stripe_webhook_event:evt_{id} [SETEX, ha nincs (add)]</code>; −MySQL <code>SELECT users WHERE stripe_id = ? LIMIT 1</code>; −MySQL <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_h…</code>; −MySQL <code>INSERT user_abuse_signals</code>; … (+8)</td>
</tr>
<tr>
<td>4</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_subscription_deleted_looks_up_the_stripe_customer_once</code> · 3 kérés</span></td>
<td>2</td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>1</td>
<td>3</td>
<td>+MySQL <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code>; +DynamoDB <code>PutItem payments</code>; +Redis <code>DEL subscription_plan:default:{id}</code>; +Redis <code>DEL subscription_plan:event_invites:{id}</code>; −Redis <code>EVAL stripe_webhook_event:evt_{id} [SETEX, ha nincs (add)]</code>; −MySQL <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_h…</code>; −MySQL <code>BEGIN</code>; −MySQL <code>INSERT user_abuse_signals</code>; … (+7)</td>
</tr>
<tr>
<td>5</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_distinct_events_of_the_same_type_are_all_processed</code> · 3 kérés</span></td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>1</td>
<td>2</td>
<td>2</td>
<td>+DynamoDB <code>PutItem payments</code>; +MySQL <code>SELECT users WHERE id IN (…)</code>; +job <code>job: Notifications\PaymentFailedNotification (Notifications\PaymentFa…</code>; +worker MySQL <code>SELECT users WHERE id IN (…)</code>; −MySQL <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_h…</code>; −MySQL <code>BEGIN</code>; −MySQL <code>INSERT user_abuse_signals</code>; −MySQL <code>COMMIT</code>; … (+6)</td>
</tr>
<tr>
<td>6</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_charge_succeeded_stores_the_card_fingerprint_as_a_hashed_signal</code></span></td>
<td>4</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>−MySQL <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code>; −MySQL <code>UPDATE users SET restricted_at, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; … (+4)</td>
</tr>
<tr>
<td>7</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_invoice_payment_failed_logs_a_failed_renewal_for_the_matching_user</code></span></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>2</td>
<td>1</td>
<td>+DynamoDB <code>PutItem payments</code>; +MySQL <code>SELECT users WHERE id IN (…)</code>; +job <code>job: Notifications\PaymentFailedNotification (Notifications\PaymentFa…</code>; +worker MySQL <code>SELECT users WHERE id IN (…)</code>; −Redis <code>EVAL stripe_webhook_event:evt_{id} [SETEX, ha nincs (add)]</code>; −MySQL <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_h…</code>; −MySQL <code>BEGIN</code>; −MySQL <code>INSERT user_abuse_signals</code>; … (+7)</td>
</tr>
<tr>
<td>8</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_a_redelivered_event_is_processed_only_once</code></span></td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>1</td>
<td>2</td>
<td>2</td>
<td>+DynamoDB <code>PutItem payments</code>; +job <code>job: SendQueuedNotifications (Notifications\PaymentFailedNotification…</code>; −MySQL <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_h…</code>; −MySQL <code>BEGIN</code>; −MySQL <code>INSERT user_abuse_signals</code>; −MySQL <code>COMMIT</code>; … (+6)</td>
</tr>
<tr>
<td>9</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_charge_refunded_logs_a_refund_record</code> · 4 kérés</span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>1</td>
<td>+DynamoDB <code>Query payments</code>; +DynamoDB <code>PutItem payments</code>; −Redis <code>EVAL stripe_webhook_event:evt_{id} [SETEX, ha nincs (add)]</code>; −MySQL <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_h…</code>; −MySQL <code>BEGIN</code>; −MySQL <code>INSERT user_abuse_signals</code>; … (+7)</td>
</tr>
<tr>
<td>10</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_invoice_payment_succeeded_derives_the_real_vat_rate_for_a_subscription_renewal</code></span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>1</td>
<td>1</td>
<td>+DynamoDB <code>PutItem payments</code>; +job <code>job: CreatePendingInvoiceJob</code>; −Redis <code>EVAL stripe_webhook_event:evt_{id} [SETEX, ha nincs (add)]</code>; −MySQL <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_h…</code>; −MySQL <code>BEGIN</code>; −MySQL <code>INSERT user_abuse_signals</code>; … (+10)</td>
</tr>
<tr>
<td>11</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_charge_succeeded_without_card_details_or_known_user_is_ignored</code> · 2 kérés</span></td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>−MySQL <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_h…</code>; −MySQL <code>BEGIN</code>; −MySQL <code>INSERT user_abuse_signals</code>; −MySQL <code>COMMIT</code>; … (+9)</td>
</tr>
<tr>
<td>12</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_checkout_session_expired_marks_the_pending_payment_record_as_canceled</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>+DynamoDB <code>GetItem payments (erősen konzisztens)</code>; +DynamoDB <code>PutItem payments</code>; −Redis <code>EVAL stripe_webhook_event:evt_{id} [SETEX, ha nincs (add)]</code>; −MySQL <code>SELECT users WHERE stripe_id = ? LIMIT 1</code>; −MySQL <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_h…</code>; −MySQL <code>BEGIN</code>; … (+11)</td>
</tr>
<tr>
<td>13</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_charge_refunded_does_not_duplicate_a_refund_already_logged_by_the_controller</code></span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>+DynamoDB <code>Query payments</code>; −Redis <code>EVAL stripe_webhook_event:evt_{id} [SETEX, ha nincs (add)]</code>; −MySQL <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_h…</code>; −MySQL <code>BEGIN</code>; −MySQL <code>INSERT user_abuse_signals</code>; … (+10)</td>
</tr>
<tr>
<td>14</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_charge_refunded_without_a_matching_user_is_a_no_op</code> · 2 kérés</span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>EVAL stripe_webhook_event:evt_{id} [SETEX, ha nincs (add)]</code>; −MySQL <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_h…</code>; −MySQL <code>BEGIN</code>; −MySQL <code>INSERT user_abuse_signals</code>; … (+10)</td>
</tr>
<tr>
<td>15</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_checkout_session_expired_does_not_overwrite_an_already_succeeded_record</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>+DynamoDB <code>GetItem payments (erősen konzisztens)</code>; −Redis <code>EVAL stripe_webhook_event:evt_{id} [SETEX, ha nincs (add)]</code>; −MySQL <code>SELECT users WHERE stripe_id = ? LIMIT 1</code>; −MySQL <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_h…</code>; −MySQL <code>BEGIN</code>; … (+11)</td>
</tr>
<tr>
<td>16</td>
<td>sikeres (200), tiltott (403)<br><span class="text-muted small">pl. <code>test_a_request_with_an_invalid_signature_is_rejected</code> · 6 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>EVAL stripe_webhook_event:evt_{id} [SETEX, ha nincs (add)]</code>; −MySQL <code>SELECT users WHERE stripe_id = ? LIMIT 1</code>; −MySQL <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_h…</code>; −MySQL <code>BEGIN</code>; … (+11)</td>
</tr>
<tr>
<td>17</td>
<td>szerverhiba (500) <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_an_event_whose_processing_failed_is_processed_on_the_retry</code></span></td>
<td>4</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>–</td>
<td>5</td>
<td>+Redis <code>DEL stripe_webhook_event:evt_{id}</code>; +MySQL <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>BEGIN</code>; +MySQL <code>INSERT reported_errors</code>; … (+5); −MySQL <code>SELECT users WHERE stripe_id = ? LIMIT 1</code>; −MySQL <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_h…</code>; −MySQL <code>INSERT user_abuse_signals</code>; −MySQL <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR ex…</code>; … (+8)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL stripe_webhook_event:evt_{id} [SETEX, ha nincs (add)]</code><span class="doc-op-note">A Stripe-esemény azonosítójának atomi foglalása (<code>Cache::add</code>): egy ismételt kézbesítés ezen megáll, és semmi mást nem futtat. <span class="text-nowrap">(app/Http/Controllers/StripeWebhookController.php:474)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE stripe_id = ? LIMIT 1</code><span class="doc-op-note">A Stripe customer ID-hoz tartozó user megkeresése a webhookban. <span class="text-nowrap">(app/Http/Controllers/StripeWebhookController.php:499)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_abuse_signals WHERE (user_id = ? AND kind = ? AND value_hash = ?) LIMIT 1</code><span class="doc-op-note">Megvan-e már ez a visszaélés-jel a usernél (hogy ne rögzítse kétszer). <span class="text-nowrap">(app/Services/AbuseSignalService.php:41)</span></span></li>
<li><strong>MySQL</strong> <code>BEGIN … COMMIT</code><span class="doc-op-note">Adatbázis-tranzakció: a <code>BEGIN</code> és a <code>COMMIT</code> két külön kör az adatbázishoz; a köztes lépések együtt (atomian) érvényesülnek vagy maradnak el. <span class="text-nowrap">(app/Services/AbuseSignalService.php:41)</span></span>
<ul>
<li><strong>MySQL</strong> <code>INSERT user_abuse_signals</code><span class="doc-op-note">Visszaélés-jel (e-mail-, kártya- vagy eszköz-ujjlenyomat hash) rögzítése a userhez: ezekkel ismeri fel a rendszer, ha egy kitiltott user új fiókkal tér vissza. <span class="text-nowrap">(app/Services/AbuseSignalService.php:41)</span></span></li>
</ul>
</li>
<li><strong>MySQL</strong> <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR expires_at &gt; ?) AND kind = ? AND value_hash = ? AND reason = ?</code><span class="doc-op-note">Tiltólista-ellenőrzés: szerepel-e a hash-elt e-mail / telefonszám / kártya egy korábban kitiltott fióknál (regisztrációnál, telefon- vagy e-mail-módosításnál). <span class="text-nowrap">(app/Services/AbuseBlocklistService.php:143)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(app/Services/UserSafetyService.php:240)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET restricted_at, updated_at WHERE id = ?</code><span class="doc-op-note">A fiók automatikus korlátozása (visszaélés-jel vagy bejelentés-küszöb miatt), illetve a korlátozás feloldása. <span class="text-nowrap">(app/Services/UserSafetyService.php:246)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL AND (stripe_id = ?) LIMIT 1</code> <em>(ág: #2)</em><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Http/Controllers/StripeWebhookController.php:42)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT subscriptions</code> <em>(ág: #2)</em><span class="doc-op-note">A Stripe webhook után az előfizetés létrehozása (Cashier). <span class="text-nowrap">(app/Http/Controllers/StripeWebhookController.php:42)</span></span></li>
<li><strong>Redis</strong> <code>DEL subscription_plan:default:{id}</code> <em>(ág: #2, #4)</em><span class="doc-op-note">A cache-elt csomag eldobása az előfizetés mentésekor/törlésekor (<code>App\Models\Subscription::booted()</code>) vagy a Stripe webhookban. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:121)</span></span></li>
<li><strong>Redis</strong> <code>DEL subscription_plan:event_invites:{id}</code> <em>(ág: #2, #4)</em><span class="doc-op-note">Az esemény-meghívó csomag cache-ének eldobása ugyanott. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:121)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscription_items WHERE subscription_id = ? AND subscription_id IS NOT NULL AND (stripe_id = ?) LIMIT 1</code> <em>(ág: #2)</em><span class="doc-op-note">Az előfizetés tételeinek (Stripe price azonosítók) beolvasása: ebből derül ki, melyik csomagon van a user. <span class="text-nowrap">(app/Http/Controllers/StripeWebhookController.php:42)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT subscription_items</code> <em>(ág: #2)</em><span class="doc-op-note">Az előfizetés tételének létrehozása a Stripe-ból kapott price azonosítóval. <span class="text-nowrap">(app/Http/Controllers/StripeWebhookController.php:42)</span></span></li>
<li><strong>MySQL</strong> <code>DELETE subscription_items WHERE subscription_id = ? AND subscription_id IS NOT NULL AND stripe_id NOT IN (…)</code> <em>(ág: #2)</em><span class="doc-op-note">A Stripe-ban már nem szereplő előfizetés-tételek törlése, hogy a helyi állapot egyezzen (Cashier webhook-szinkron). <span class="text-nowrap">(app/Http/Controllers/StripeWebhookController.php:42)</span></span></li>
<li><strong>DynamoDB</strong> <code>GetItem payments (erősen konzisztens)</code> <em>(ág: #3, #12, #15)</em><span class="doc-op-note">Egy fizetési rekord beolvasása kulcs alapján (user_id + id): az állapot- és részletező oldalak ebből jelenítik meg a fizetést; más user rekordja nem érhető el. <span class="text-nowrap">(app/Services/PaymentRecordService.php:54)</span></span></li>
<li><strong>DynamoDB</strong> <code>PutItem payments</code> <em>(ág: #3, #4, #5, #7, #8, #9, #10, #12)</em><span class="doc-op-note">Egy "pending" fizetési napló-rekord létrehozása a Stripe Checkout indítása előtt (a rekord azonosítója a Checkout metadata-ban utazik, a webhook ezt frissíti). <span class="text-nowrap">(app/Services/PaymentRecordService.php:64)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code> <em>(ág: #3, #17)</em><span class="doc-op-note">Annak ellenőrzése, hogy a naplózott hiba/esemény már szerepel-e (aláírás alapján): a hibabejelentő egy sorba vonja az ismétlődőket. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT logged_events</code> <em>(ág: #3, #17)</em><span class="doc-op-note">Új naplózott esemény (figyelmeztetés/hiba) rögzítése az admin "Exceptions" oldalhoz. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>Redis</strong> <code>GET error_reporter:log:skipped:{hash}</code> <em>(ág: #3, #17)</em><span class="doc-op-note">A hibanapló-fék számlálója: hányszor maradt ki ugyanannak a hibának az írása az utolsó mentés óta. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>Redis</strong> <code>DEL error_reporter:log:skipped:{hash}</code> <em>(ág: #3, #17)</em><span class="doc-op-note">A kihagyott (fékezett) hibanapló-írások számlálójának kiolvasása és törlése (<code>Cache::pull</code>), hogy a következő írás összesítve rögzítse őket. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code> <em>(ág: #4)</em><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Http/Controllers/StripeWebhookController.php:265)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id IN (…)</code> <em>(ág: #5, #7)</em><span class="doc-op-note">A sorba állított job a szerializált user-modellt újra betölti azonosító alapján (SerializesModels), mielőtt kiküldi az értesítést/levelet. <span class="text-nowrap">(app/Http/Controllers/StripeWebhookController.php:244)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query payments</code> <em>(ág: #9, #13)</em><span class="doc-op-note">A user fizetési rekordjai legújabb elöl (fizetési előzmények oldal, adatexport). <span class="text-nowrap">(app/Services/PaymentRecordService.php:217)</span></span></li>
<li><strong>Redis</strong> <code>DEL stripe_webhook_event:evt_{id}</code> <em>(ág: #17)</em><span class="doc-op-note">A webhook-esemény foglalásának feloldása, ha a feldolgozás hibával állt le, hogy a Stripe újraküldése újra feldolgozhassa. <span class="text-nowrap">(app/Http/Controllers/StripeWebhookController.php:482)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code> <em>(ág: #17)</em><span class="doc-op-note">A bejelentett hiba megkeresése aláírás (signature) alapján: ugyanaz a hiba egy sorba vonódik. <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT reported_errors</code> <em>(ág: #17)</em><span class="doc-op-note">Új hiba rögzítése a hibabejelentések közé (a booker-node jelentette hiba). <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
</ul>
<h4 id="r-get-subscription">GET /subscription <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Előfizetés kezelése: aktuális csomag, lemondás és visszatérítés.</p>
<ul>
<li><strong>Controller:</strong> <code>SubscriptionController&#64;index</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 17 kérés, 16 teszt, 7 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 4, Redis 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 4, Redis 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 7 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 18 miss esetén / 9 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_index_shows_the_current_plan_with_its_price_and_the_cancel_and_refund_buttons</code></span></td>
<td>4</td>
<td>–</td>
<td>2 / 1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200) <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_index_shows_the_end_date_instead_of_the_cancel_buttons_on_the_grace_period</code></span></td>
<td>8</td>
<td>–</td>
<td>4 / 3</td>
<td>–</td>
<td>–</td>
<td>3</td>
<td>+MySQL <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>BEGIN</code>; +MySQL <code>INSERT reported_errors</code>; +MySQL <code>COMMIT</code>; … (+4)</td>
</tr>
<tr>
<td>3</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_subscription_page_shows_the_withdraw_button_within_the_period_only</code></span></td>
<td>5</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+MySQL <code>SELECT withdrawal_requests WHERE user_id = ? AND stripe_subscription_…</code>; −Redis <code>MGET stripe_price_localized:price_{ár}:huf</code></td>
</tr>
<tr>
<td>4</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_button_is_hidden_after_the_fourteen_days</code> · 2 kérés</span></td>
<td>4</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>MGET stripe_price_localized:price_{ár}:huf</code></td>
</tr>
<tr>
<td>5</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_index_still_shows_the_event_invite_card_for_an_existing_event_invite_subscriber</code></span></td>
<td>3</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −Redis <code>MGET stripe_price_localized:price_{ár}:huf</code></td>
</tr>
<tr>
<td>6</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_a_verified_user_is_not_redirected</code> · 7 kérés</span></td>
<td>2</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −Redis <code>MGET stripe_price_localized:price_{ár}:huf</code></td>
</tr>
<tr>
<td>7</td>
<td>átirányítás (302) → <code>/email/verify</code><br><span class="text-muted small">pl. <code>test_an_unverified_user_is_redirected_to_the_verification_notice_from_authenticated_pages</code> · 4 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code>; −MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −Redis <code>MGET stripe_price_localized:price_{ár}:huf</code>; … (+1)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Http/Controllers/SubscriptionController.php:32)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscription_items WHERE subscription_id IN (…)</code><span class="doc-op-note">Az előfizetés tételeinek (Stripe price azonosítók) beolvasása: ebből derül ki, melyik csomagon van a user. <span class="text-nowrap">(app/Http/Controllers/SubscriptionController.php:32)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Services/LocalizedPriceService.php:57)</span></span></li>
<li><strong>Redis</strong> <code>MGET stripe_price_localized:price_{ár}:huf</code><span class="doc-op-note">A Stripe-árak helyi pénznemű (HUF/EUR/USD/AUD) összege a cache-ből egy körben (<code>MGET</code>), hogy az oldal ne hívja minden megnyitáskor a Stripe API-t. <span class="text-nowrap">(app/Services/LocalizedPriceService.php:132)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT withdrawal_requests WHERE user_id = ? AND requested_at &gt;= ? LIMIT 1</code><span class="doc-op-note">Volt-e már elállási kérelem a 14 napos időszakban (egy előfizetésre csak egy elállás lehet). <span class="text-nowrap">(app/Http/Controllers/SubscriptionController.php:65)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code> <em>(ág: #2)</em><span class="doc-op-note">A bejelentett hiba megkeresése aláírás (signature) alapján: ugyanaz a hiba egy sorba vonódik. <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT reported_errors</code> <em>(ág: #2)</em><span class="doc-op-note">Új hiba rögzítése a hibabejelentések közé (a booker-node jelentette hiba). <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code> <em>(ág: #2)</em><span class="doc-op-note">Annak ellenőrzése, hogy a naplózott hiba/esemény már szerepel-e (aláírás alapján): a hibabejelentő egy sorba vonja az ismétlődőket. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT logged_events</code> <em>(ág: #2)</em><span class="doc-op-note">Új naplózott esemény (figyelmeztetés/hiba) rögzítése az admin "Exceptions" oldalhoz. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>Redis</strong> <code>GET error_reporter:log:skipped:{hash}</code> <em>(ág: #2)</em><span class="doc-op-note">A hibanapló-fék számlálója: hányszor maradt ki ugyanannak a hibának az írása az utolsó mentés óta. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>Redis</strong> <code>DEL error_reporter:log:skipped:{hash}</code> <em>(ág: #2)</em><span class="doc-op-note">A kihagyott (fékezett) hibanapló-írások számlálójának kiolvasása és törlése (<code>Cache::pull</code>), hogy a következő írás összesítve rögzítse őket. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT withdrawal_requests WHERE user_id = ? AND stripe_subscription_id = ? LIMIT 1</code> <em>(ág: #3)</em><span class="doc-op-note">Az előfizetéshez tartozó elállási kérelem keresése (dupla beküldés ellen). <span class="text-nowrap">(app/Services/WithdrawalRequestService.php:65)</span></span></li>
</ul>
<h4 id="r-post-subscription-cancel">POST /subscription/cancel <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Előfizetés lemondása az aktuális időszak végére.</p>
<ul>
<li><strong>Controller:</strong> <code>SubscriptionController&#64;cancel</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,1,subscription-stripe</code></li>
<li><strong>Mérés:</strong> 5 kérés, 5 teszt, 5 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3 (1 írás), Redis 2 (2 írás), DynamoDB 1 (1 írás), Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 3 (1 írás), Redis 2 (2 írás), DynamoDB 1 (1 írás), Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 5 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 21 miss esetén / 13 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/subscription</code><br><span class="text-muted small">pl. <code>test_cancel_ends_the_subscription_at_the_end_of_the_current_period</code></span></td>
<td>3</td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>2</td>
<td>4</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/subscription</code> <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_cancel_keeps_the_subscription_when_stripe_fails</code></span></td>
<td>6</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>3</td>
<td>+MySQL <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>BEGIN</code>; +MySQL <code>INSERT reported_errors</code>; +MySQL <code>COMMIT</code>; … (+4); −MySQL <code>UPDATE subscriptions SET ends_at, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+3)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/subscription</code><br><span class="text-muted small">pl. <code>test_cancel_returns_an_info_message_when_already_on_grace_period</code></span></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>UPDATE subscriptions SET ends_at, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+3)</td>
</tr>
<tr>
<td>4</td>
<td>átirányítás (302) → <code>/subscription</code><br><span class="text-muted small">pl. <code>test_cancel_returns_an_error_without_an_active_subscription</code></span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>UPDATE subscriptions SET ends_at, updated_at WHERE id = ?</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; … (+4)</td>
</tr>
<tr>
<td>5</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_a_guest_is_redirected_to_login_for_cancel</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>EVAL throttle:subscription-stripe:{u|ip}{id} [INCR+EXPIRE]</code>; −MySQL <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code>; −MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>UPDATE subscriptions SET ends_at, updated_at WHERE id = ?</code>; … (+6)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:subscription-stripe:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Http/Controllers/SubscriptionController.php:110)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscription_items WHERE subscription_id IN (…)</code><span class="doc-op-note">Az előfizetés tételeinek (Stripe price azonosítók) beolvasása: ebből derül ki, melyik csomagon van a user. <span class="text-nowrap">(app/Http/Controllers/SubscriptionController.php:110)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE subscriptions SET ends_at, updated_at WHERE id = ?</code><span class="doc-op-note">A lemondás rögzítése: az előfizetés a számlázási időszak végén lejár. <span class="text-nowrap">(app/Http/Controllers/SubscriptionController.php:124)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL subscription_plan:default:{id}</code><span class="doc-op-note">A cache-elt csomag eldobása az előfizetés mentésekor/törlésekor (<code>App\Models\Subscription::booted()</code>) vagy a Stripe webhookban. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:121)</span></span></li>
<li><strong>Redis</strong> <code>DEL subscription_plan:event_invites:{id}</code><span class="doc-op-note">Az esemény-meghívó csomag cache-ének eldobása ugyanott. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:121)</span></span></li>
<li><strong>DynamoDB</strong> <code>PutItem payments</code><span class="doc-op-note">Egy "pending" fizetési napló-rekord létrehozása a Stripe Checkout indítása előtt (a rekord azonosítója a Checkout metadata-ban utazik, a webhook ezt frissíti). <span class="text-nowrap">(app/Services/PaymentRecordService.php:237)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code> <em>(ág: #2)</em><span class="doc-op-note">A bejelentett hiba megkeresése aláírás (signature) alapján: ugyanaz a hiba egy sorba vonódik. <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT reported_errors</code> <em>(ág: #2)</em><span class="doc-op-note">Új hiba rögzítése a hibabejelentések közé (a booker-node jelentette hiba). <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code> <em>(ág: #2)</em><span class="doc-op-note">Annak ellenőrzése, hogy a naplózott hiba/esemény már szerepel-e (aláírás alapján): a hibabejelentő egy sorba vonja az ismétlődőket. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT logged_events</code> <em>(ág: #2)</em><span class="doc-op-note">Új naplózott esemény (figyelmeztetés/hiba) rögzítése az admin "Exceptions" oldalhoz. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>Redis</strong> <code>GET error_reporter:log:skipped:{hash}</code> <em>(ág: #2)</em><span class="doc-op-note">A hibanapló-fék számlálója: hányszor maradt ki ugyanannak a hibának az írása az utolsó mentés óta. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>Redis</strong> <code>DEL error_reporter:log:skipped:{hash}</code> <em>(ág: #2)</em><span class="doc-op-note">A kihagyott (fékezett) hibanapló-írások számlálójának kiolvasása és törlése (<code>Cache::pull</code>), hogy a következő írás összesítve rögzítse őket. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
</ul>
<h4 id="r-get-subscription-portal">GET /subscription/portal <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Átirányítás a Stripe Billing Portalra (kártyacsere, számlák).</p>
<ul>
<li><strong>Controller:</strong> <code>SubscriptionController&#64;portal</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,1,subscription-stripe</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 13 miss esetén / 5 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/subscription</code><br><span class="text-muted small">pl. <code>test_portal_redirects_with_an_info_message_without_a_stripe_customer</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_a_guest_is_redirected_to_login_for_portal</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>EVAL throttle:subscription-stripe:{u|ip}{id} [INCR+EXPIRE]</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:subscription-stripe:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
</ol>
<h4 id="r-post-subscription-refund">POST /subscription/refund <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Önkéntes visszatérítés: az időszak fel nem használt részének visszautalása, azonnali lezárás, jóváíró számla.</p>
<ul>
<li><strong>Controller:</strong> <code>SubscriptionController&#64;refund</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,1,subscription-stripe</code></li>
<li><strong>Mérés:</strong> 10 kérés, 10 teszt, 9 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 13 (4 írás), Redis 2 (2 írás), DynamoDB 1 (1 írás), tranzakció 1, Queue 6, throttle 1 Redis, workerben 10</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 13 (4 írás), Redis 2 (2 írás), DynamoDB 1 (1 írás), tranzakció 1, Queue 6, throttle 1 Redis, workerben 10</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 12 olvasás a readerről, 0 olvasás a writerről, 4 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 37 miss esetén / 29 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/subscription</code><br><span class="text-muted small">pl. <code>test_refund_refunds_the_unused_part_and_ends_the_subscription</code></span></td>
<td>13</td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>6</td>
<td>7</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/subscription</code><br><span class="text-muted small">pl. <code>test_refund_at_the_start_of_the_period_cancels_the_whole_invoice</code></span></td>
<td>9</td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>4</td>
<td>5</td>
<td>+MySQL <code>SELECT EXISTS invoices WHERE related_invoice_id = ? AND related_invoi…</code>; +job <code>job: CancelInvoiceJob</code>; −MySQL <code>SELECT invoices WHERE idempotency_key = ? LIMIT 1</code>; −MySQL <code>SELECT invoice_items WHERE invoice_id = ? AND invoice_id IS NOT NULL …</code>; −MySQL <code>SELECT invoices WHERE related_invoice_id = ? AND type = ?</code>; −MySQL <code>BEGIN</code>; … (+7)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/subscription</code> <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_refund_is_recorded_even_if_ending_the_subscription_fails</code></span></td>
<td>11</td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>2</td>
<td>5</td>
<td>+MySQL <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>BEGIN</code>; +MySQL <code>INSERT reported_errors</code>; +MySQL <code>COMMIT</code>; … (+4); −MySQL <code>SELECT invoices WHERE idempotency_key = ? LIMIT 1</code>; −MySQL <code>SELECT invoice_items WHERE invoice_id = ? AND invoice_id IS NOT NULL …</code>; −MySQL <code>SELECT invoices WHERE related_invoice_id = ? AND type = ?</code>; −MySQL <code>INSERT invoices</code>; … (+8)</td>
</tr>
<tr>
<td>4</td>
<td>átirányítás (302) → <code>/subscription</code> <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_refund_keeps_the_subscription_when_the_stripe_refund_fails</code></span></td>
<td>9</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>3</td>
<td>+MySQL <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>BEGIN</code>; +MySQL <code>INSERT reported_errors</code>; +MySQL <code>COMMIT</code>; … (+4); −MySQL <code>SELECT invoices WHERE stripe_payment_intent_id = ? LIMIT 1</code>; −MySQL <code>SELECT invoices WHERE idempotency_key = ? LIMIT 1</code>; −MySQL <code>SELECT invoice_items WHERE invoice_id = ? AND invoice_id IS NOT NULL …</code>; −MySQL <code>SELECT invoices WHERE related_invoice_id = ? AND type = ?</code>; … (+11)</td>
</tr>
<tr>
<td>5</td>
<td>átirányítás (302) → <code>/subscription</code><br><span class="text-muted small">pl. <code>test_refund_after_the_period_has_ended_refunds_nothing</code></span></td>
<td>5</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT invoices WHERE stripe_payment_intent_id = ? LIMIT 1</code>; −MySQL <code>SELECT invoices WHERE idempotency_key = ? LIMIT 1</code>; −MySQL <code>SELECT invoice_items WHERE invoice_id = ? AND invoice_id IS NOT NULL …</code>; −MySQL <code>SELECT invoices WHERE related_invoice_id = ? AND type = ?</code>; … (+13)</td>
</tr>
<tr>
<td>6</td>
<td>átirányítás (302) → <code>/subscription</code><br><span class="text-muted small">pl. <code>test_self_service_refund_is_denied_for_a_card_of_a_deleted_account_with_a_purchase</code></span></td>
<td>4</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+MySQL <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR ex…</code>; −MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −MySQL <code>SELECT invoices WHERE stripe_payment_intent_id = ? LIMIT 1</code>; −MySQL <code>SELECT invoices WHERE idempotency_key = ? LIMIT 1</code>; … (+15)</td>
</tr>
<tr>
<td>7</td>
<td>átirányítás (302) → <code>/subscription</code><br><span class="text-muted small">pl. <code>test_refund_is_not_calculated_without_a_known_payment</code></span></td>
<td>4</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −MySQL <code>SELECT invoices WHERE stripe_payment_intent_id = ? LIMIT 1</code>; −MySQL <code>SELECT invoices WHERE idempotency_key = ? LIMIT 1</code>; −MySQL <code>SELECT invoice_items WHERE invoice_id = ? AND invoice_id IS NOT NULL …</code>; … (+14)</td>
</tr>
<tr>
<td>8</td>
<td>átirányítás (302) → <code>/subscription</code><br><span class="text-muted small">pl. <code>test_self_service_refund_is_denied_for_an_email_of_a_deleted_account_with_a_purchase</code> · 2 kérés</span></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −MySQL <code>SELECT invoices WHERE stripe_payment_intent_id = ? LIMIT 1</code>; −MySQL <code>SELECT invoices WHERE idempotency_key = ? LIMIT 1</code>; … (+15)</td>
</tr>
<tr>
<td>9</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_a_guest_is_redirected_to_login_for_refund</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>EVAL throttle:subscription-stripe:{u|ip}{id} [INCR+EXPIRE]</code>; −MySQL <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code>; −MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR ex…</code>; … (+19)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:subscription-stripe:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Services/VoluntaryRefundService.php:47)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscription_items WHERE subscription_id IN (…)</code><span class="doc-op-note">Az előfizetés tételeinek (Stripe price azonosítók) beolvasása: ebből derül ki, melyik csomagon van a user. <span class="text-nowrap">(app/Services/VoluntaryRefundService.php:47)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR expires_at &gt; ?) AND kind = ? AND value_hash = ? AND reason = ?</code><span class="doc-op-note">Tiltólista-ellenőrzés: szerepel-e a hash-elt e-mail / telefonszám / kártya egy korábban kitiltott fióknál (regisztrációnál, telefon- vagy e-mail-módosításnál). <span class="text-nowrap">(app/Services/AbuseBlocklistService.php:143)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_abuse_signals WHERE user_id = ?</code><span class="doc-op-note">A user összes visszaélés-jele (fiók törlésénél a tiltólistára vételhez, illetve az exportban). <span class="text-nowrap">(app/Services/AbuseSignalService.php:224)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Services/RefundPolicyResolver.php:63)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT invoices WHERE stripe_payment_intent_id = ? LIMIT 1</code><span class="doc-op-note">A kifizetéshez tartozó saját számla megkeresése (idempotencia-kulcs / payment intent / azonosító alapján): a számlázási folyamat és a letöltés ebből indul. <span class="text-nowrap">(app/Services/VoluntaryRefundService.php:113)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT invoices WHERE idempotency_key = ? LIMIT 1</code><span class="doc-op-note">A kifizetéshez tartozó saját számla megkeresése (idempotencia-kulcs / payment intent / azonosító alapján): a számlázási folyamat és a letöltés ebből indul. <span class="text-nowrap">(app/Services/InvoiceService.php:399)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT invoice_items WHERE invoice_id = ? AND invoice_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A számla tételeinek beolvasása a részleges helyesbítő számla összegeinek kiszámításához. <span class="text-nowrap">(app/Services/InvoiceService.php:405)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT invoices WHERE related_invoice_id = ? AND type = ?</code><span class="doc-op-note">A számlához már kiállított részleges helyesbítő számlák, hogy a visszatéríthető összeg ne lépje túl az eredetit. <span class="text-nowrap">(app/Services/InvoiceService.php:426)</span></span></li>
<li><strong>MySQL</strong> <code>BEGIN … COMMIT</code><span class="doc-op-note">Adatbázis-tranzakció: a <code>BEGIN</code> és a <code>COMMIT</code> két külön kör az adatbázishoz; a köztes lépések együtt (atomian) érvényesülnek vagy maradnak el. <span class="text-nowrap">(app/Services/InvoiceService.php:435)</span></span>
<ul>
<li><strong>MySQL</strong> <code>INSERT invoices</code><span class="doc-op-note">A helyesbítő számla ("pending") rögzítése; a provider (Billingo) felé aszinkron job állítja ki. <span class="text-nowrap">(app/Services/InvoiceService.php:436)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>MySQL</strong> <code>INSERT invoice_items</code><span class="doc-op-note">A helyesbítő számla tételeinek rögzítése. <span class="text-nowrap">(app/Services/InvoiceService.php:450)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ul>
</li>
<li><strong>MySQL</strong> <code>UPDATE subscriptions SET stripe_status, ends_at, updated_at WHERE id = ?</code><span class="doc-op-note">Az előfizetés azonnali lezárása (visszatérítés után): az állapot és a lejárat átvezetése. <span class="text-nowrap">(app/Services/VoluntaryRefundService.php:130)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL subscription_plan:default:{id}</code><span class="doc-op-note">A cache-elt csomag eldobása az előfizetés mentésekor/törlésekor (<code>App\Models\Subscription::booted()</code>) vagy a Stripe webhookban. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:121)</span></span></li>
<li><strong>Redis</strong> <code>DEL subscription_plan:event_invites:{id}</code><span class="doc-op-note">Az esemény-meghívó csomag cache-ének eldobása ugyanott. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:121)</span></span></li>
<li><strong>DynamoDB</strong> <code>PutItem payments</code><span class="doc-op-note">Egy "pending" fizetési napló-rekord létrehozása a Stripe Checkout indítása előtt (a rekord azonosítója a Checkout metadata-ban utazik, a webhook ezt frissíti). <span class="text-nowrap">(app/Services/PaymentRecordService.php:237)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>MySQL</strong> <code>INSERT refunds</code><span class="doc-op-note">A visszatérítés strukturált audit-rekordja (ok, szabálykód, összeg): a jogi/pénzügyi visszakereshetőségért. <span class="text-nowrap">(app/Services/VoluntaryRefundService.php:151)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Queue</strong> <code>job: CreatePartialCreditNoteJob</code> <em>(alap sor)</em></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT EXISTS invoices WHERE related_invoice_id = ? AND related_invoice_id IS NOT NULL</code> <em>(ág: #2)</em><span class="doc-op-note">Van-e már helyesbítő (sztornó) számla az eredetihez, hogy egy visszatérítés ne állítson ki kettőt. <span class="text-nowrap">(app/Services/InvoiceService.php:353)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code> <em>(ág: #3, #4)</em><span class="doc-op-note">A bejelentett hiba megkeresése aláírás (signature) alapján: ugyanaz a hiba egy sorba vonódik. <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT reported_errors</code> <em>(ág: #3, #4)</em><span class="doc-op-note">Új hiba rögzítése a hibabejelentések közé (a booker-node jelentette hiba). <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code> <em>(ág: #3, #4)</em><span class="doc-op-note">Annak ellenőrzése, hogy a naplózott hiba/esemény már szerepel-e (aláírás alapján): a hibabejelentő egy sorba vonja az ismétlődőket. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT logged_events</code> <em>(ág: #3, #4)</em><span class="doc-op-note">Új naplózott esemény (figyelmeztetés/hiba) rögzítése az admin "Exceptions" oldalhoz. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>Redis</strong> <code>GET error_reporter:log:skipped:{hash}</code> <em>(ág: #3, #4)</em><span class="doc-op-note">A hibanapló-fék számlálója: hányszor maradt ki ugyanannak a hibának az írása az utolsó mentés óta. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>Redis</strong> <code>DEL error_reporter:log:skipped:{hash}</code> <em>(ág: #3, #4)</em><span class="doc-op-note">A kihagyott (fékezett) hibanapló-írások számlálójának kiolvasása és törlése (<code>Cache::pull</code>), hogy a következő írás összesítve rögzítse őket. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
</ul>
<h4 id="r-get-subscription-withdrawal">GET /subscription/withdrawal <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Elállási nyilatkozat oldala (14 napos elállás az előfizetéstől).</p>
<ul>
<li><strong>Controller:</strong> <code>WithdrawalController&#64;show</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 6 kérés, 6 teszt, 3 ág (további 1 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 6, Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 6</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 8 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 16 miss esetén / 10 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_confirmation_page_promises_the_full_refund</code> · 2 kérés</span></td>
<td>6</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/subscription</code><br><span class="text-muted small">pl. <code>test_a_user_without_a_subscription_cannot_withdraw</code></span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −MySQL <code>SELECT withdrawal_requests WHERE user_id = ? AND stripe_subscription_…</code>; −MySQL <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR ex…</code>; … (+1)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/subscription</code><br><span class="text-muted small">pl. <code>test_the_button_and_page_are_not_available_without_a_statutory_right</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code>; −MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −MySQL <code>SELECT withdrawal_requests WHERE user_id = ? AND stripe_subscription_…</code>; … (+2)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Services/WithdrawalRequestService.php:38)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscription_items WHERE subscription_id IN (…)</code><span class="doc-op-note">Az előfizetés tételeinek (Stripe price azonosítók) beolvasása: ebből derül ki, melyik csomagon van a user. <span class="text-nowrap">(app/Services/WithdrawalRequestService.php:38)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Services/RefundPolicyResolver.php:63)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT withdrawal_requests WHERE user_id = ? AND stripe_subscription_id = ? LIMIT 1</code><span class="doc-op-note">Az előfizetéshez tartozó elállási kérelem keresése (dupla beküldés ellen). <span class="text-nowrap">(app/Services/WithdrawalRequestService.php:65)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR expires_at &gt; ?) AND kind = ? AND value_hash = ? AND reason = ?</code><span class="doc-op-note">Tiltólista-ellenőrzés: szerepel-e a hash-elt e-mail / telefonszám / kártya egy korábban kitiltott fióknál (regisztrációnál, telefon- vagy e-mail-módosításnál). <span class="text-nowrap">(app/Services/AbuseBlocklistService.php:143)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_abuse_signals WHERE user_id = ?</code><span class="doc-op-note">A user összes visszaélés-jele (fiók törlésénél a tiltólistára vételhez, illetve az exportban). <span class="text-nowrap">(app/Services/AbuseSignalService.php:224)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-post-subscription-withdrawal">POST /subscription/withdrawal <a class="doc-back" href="#sum-payment" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Elállás az előfizetéstől: a jogszabályi elállási joggal rendelkezőnek automatikus teljes visszatérítés és lemondás.</p>
<ul>
<li><strong>Controller:</strong> <code>WithdrawalController&#64;store</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:5,1,subscription-withdrawal</code></li>
<li><strong>Mérés:</strong> 11 kérés, 11 teszt, 5 ág (további 6 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 15 (4 írás), Redis 2 (2 írás), DynamoDB 1 (1 írás), Queue 8, throttle 1 Redis, workerben 10</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 15 (4 írás), Redis 2 (2 írás), DynamoDB 1 (1 írás), Queue 8, throttle 1 Redis, workerben 10</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 6 olvasás a readerről, 7 olvasás a writerről, 4 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 36 miss esetén / 31 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/subscription</code><br><span class="text-muted small">pl. <code>test_submitting_refunds_the_full_amount_immediately_and_closes_the_request</code></span></td>
<td>15</td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>8</td>
<td>7</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/subscription</code> <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_a_stripe_cancel_failure_keeps_the_declaration_and_still_refunds</code></span></td>
<td>19</td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>8</td>
<td>8</td>
<td>+worker DynamoDB <code>PutItem audit_logs</code>; +worker Redis <code>RPUSH audit_logs:s3_buffer</code>; +MySQL <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>BEGIN</code>; … (+20); −MySQL <code>UPDATE subscriptions SET stripe_status, ends_at, updated_at WHERE id …</code>; −Redis <code>DEL subscription_plan:default:{id}</code>; −Redis <code>DEL subscription_plan:event_invites:{id}</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/subscription</code> <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_a_stripe_refund_failure_keeps_the_request_pending_with_a_note</code></span></td>
<td>17</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>5</td>
<td>8</td>
<td>+MySQL <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>BEGIN</code>; +MySQL <code>INSERT reported_errors</code>; +MySQL <code>COMMIT</code>; … (+5); −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; −MySQL <code>SELECT EXISTS invoices WHERE related_invoice_id = ? AND related_invoi…</code>; … (+4)</td>
</tr>
<tr>
<td>4</td>
<td>átirányítás (302) → <code>/subscription</code><br><span class="text-muted small">pl. <code>test_the_button_and_page_are_not_available_without_a_statutory_right</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code>; −MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −MySQL <code>SELECT withdrawal_requests WHERE user_id = ? AND stripe_subscription_…</code>; … (+20)</td>
</tr>
<tr>
<td>5</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_guests_are_sent_to_login</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>EVAL throttle:subscription-withdrawal:{u|ip}{id} [INCR+EXPIRE]</code>; −MySQL <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code>; −MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; … (+21)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:subscription-withdrawal:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Services/WithdrawalRequestService.php:38)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscription_items WHERE subscription_id IN (…)</code><span class="doc-op-note">Az előfizetés tételeinek (Stripe price azonosítók) beolvasása: ebből derül ki, melyik csomagon van a user. <span class="text-nowrap">(app/Services/WithdrawalRequestService.php:38)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Services/RefundPolicyResolver.php:63)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT withdrawal_requests WHERE user_id = ? AND stripe_subscription_id = ? LIMIT 1</code><span class="doc-op-note">Az előfizetéshez tartozó elállási kérelem keresése (dupla beküldés ellen). <span class="text-nowrap">(app/Services/WithdrawalRequestService.php:65)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT withdrawal_requests</code><span class="doc-op-note">Az elállási kérelem rögzítése (időpont, előfizetés, állapot), a 14 napos határidő és a visszatérítés nyomon követéséhez. <span class="text-nowrap">(app/Services/WithdrawalRequestService.php:94)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>MySQL</strong> <code>UPDATE subscriptions SET stripe_status, ends_at, updated_at WHERE id = ?</code><span class="doc-op-note">Az előfizetés azonnali lezárása (visszatérítés után): az állapot és a lejárat átvezetése. <span class="text-nowrap">(app/Services/WithdrawalRequestService.php:106)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL subscription_plan:default:{id}</code><span class="doc-op-note">A cache-elt csomag eldobása az előfizetés mentésekor/törlésekor (<code>App\Models\Subscription::booted()</code>) vagy a Stripe webhookban. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:121)</span></span></li>
<li><strong>Redis</strong> <code>DEL subscription_plan:event_invites:{id}</code><span class="doc-op-note">Az esemény-meghívó csomag cache-ének eldobása ugyanott. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:121)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS abuse_blocklist_entries WHERE (expires_at IS NULL OR expires_at &gt; ?) AND kind = ? AND value_hash = ? AND reason = ?</code><span class="doc-op-note">Tiltólista-ellenőrzés: szerepel-e a hash-elt e-mail / telefonszám / kártya egy korábban kitiltott fióknál (regisztrációnál, telefon- vagy e-mail-módosításnál). <span class="text-nowrap">(app/Services/AbuseBlocklistService.php:143)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_abuse_signals WHERE user_id = ?</code><span class="doc-op-note">A user összes visszaélés-jele (fiók törlésénél a tiltólistára vételhez, illetve az exportban). <span class="text-nowrap">(app/Services/AbuseSignalService.php:224)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT withdrawal_requests WHERE id = ? LIMIT 1</code><span class="doc-op-note">Az elállási kérelem újraolvasása azonosító alapján (a feldolgozás állapotának frissítéséhez). <span class="text-nowrap">(app/Services/WithdrawalRequestService.php:120)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT invoices WHERE stripe_subscription_id = ? AND type = ? AND status IN (…) AND stripe_payment_intent_id IS NOT NULL</code><span class="doc-op-note">Az előfizetés kifizetett számlái (payment intenttel), a teljes visszatérítés tételeihez. <span class="text-nowrap">(app/Services/WithdrawalRefundService.php:78)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT invoices WHERE related_invoice_id IN (…)</code><span class="doc-op-note">A számlák helyesbítő számláinak betöltése (eager load) a visszatérítendő összeg kiszámításához. <span class="text-nowrap">(app/Services/WithdrawalRefundService.php:78)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE id IN (…)</code><span class="doc-op-note">A számlákhoz tartozó számlázási fiókok betöltése (eager load). <span class="text-nowrap">(app/Services/WithdrawalRefundService.php:78)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS invoices WHERE related_invoice_id = ? AND related_invoice_id IS NOT NULL</code><span class="doc-op-note">Van-e már helyesbítő (sztornó) számla az eredetihez, hogy egy visszatérítés ne állítson ki kettőt. <span class="text-nowrap">(app/Services/InvoiceService.php:353)</span></span></li>
<li><strong>DynamoDB</strong> <code>PutItem payments</code><span class="doc-op-note">Egy "pending" fizetési napló-rekord létrehozása a Stripe Checkout indítása előtt (a rekord azonosítója a Checkout metadata-ban utazik, a webhook ezt frissíti). <span class="text-nowrap">(app/Services/PaymentRecordService.php:237)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>MySQL</strong> <code>INSERT refunds</code><span class="doc-op-note">A visszatérítés strukturált audit-rekordja (ok, szabálykód, összeg): a jogi/pénzügyi visszakereshetőségért. <span class="text-nowrap">(app/Services/WithdrawalRefundService.php:129)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>MySQL</strong> <code>UPDATE withdrawal_requests SET status, handled_at, note, updated_at WHERE id = ?</code><span class="doc-op-note">Az elállási kérelem lezárása (feldolgozva, időpont, megjegyzés). <span class="text-nowrap">(app/Services/WithdrawalRefundService.php:154)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Queue</strong> <code>job: SendQueuedNotifications (Notifications\WithdrawalReceivedNotification) [mail]</code> <em>(alap sor)</em></li>
<li><strong>Queue</strong> <code>job: SendQueuedNotifications (Notifications\WithdrawalRequestedAdminNotification) [mail]</code> <em>(alap sor)</em></li>
<li><strong>Queue</strong> <code>job: CancelInvoiceJob</code> <em>(alap sor)</em></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A bejelentett hiba megkeresése aláírás (signature) alapján: ugyanaz a hiba egy sorba vonódik. <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT reported_errors</code> <em>(ág: #2, #3)</em><span class="doc-op-note">Új hiba rögzítése a hibabejelentések közé (a booker-node jelentette hiba). <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code> <em>(ág: #2, #3)</em><span class="doc-op-note">Annak ellenőrzése, hogy a naplózott hiba/esemény már szerepel-e (aláírás alapján): a hibabejelentő egy sorba vonja az ismétlődőket. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT logged_events</code> <em>(ág: #2, #3)</em><span class="doc-op-note">Új naplózott esemény (figyelmeztetés/hiba) rögzítése az admin "Exceptions" oldalhoz. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>Redis</strong> <code>GET error_reporter:log:skipped:{hash}</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A hibanapló-fék számlálója: hányszor maradt ki ugyanannak a hibának az írása az utolsó mentés óta. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>Redis</strong> <code>DEL error_reporter:log:skipped:{hash}</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A kihagyott (fékezett) hibanapló-írások számlálójának kiolvasása és törlése (<code>Cache::pull</code>), hogy a következő írás összesítve rögzítse őket. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE withdrawal_requests SET note, updated_at WHERE id = ?</code> <em>(ág: #2, #3)</em><span class="doc-op-note">Megjegyzés rögzítése az elállási kérelemhez (pl. a visszatérítés eredménye). <span class="text-nowrap">(app/Services/WithdrawalRequestService.php:109)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT invoices WHERE id = ? LIMIT 1</code> <em>(ág: #2)</em> <em>(workerben, job: CancelInvoiceJob)</em><span class="doc-op-note">A számla betöltése azonosító alapján (route model binding a <code>{invoice}</code> paraméterhez, vagy a sztornó-job). <span class="text-nowrap">(app/Jobs/CancelInvoiceJob.php:46)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT invoices WHERE idempotency_key = ? LIMIT 1</code> <em>(ág: #2)</em> <em>(workerben, job: CancelInvoiceJob)</em><span class="doc-op-note">A kifizetéshez tartozó saját számla megkeresése (idempotencia-kulcs / payment intent / azonosító alapján): a számlázási folyamat és a letöltés ebből indul. <span class="text-nowrap">(app/Services/InvoiceService.php:320)</span></span></li>
<li><strong>Redis</strong> <code>SET invoice_cancel:{id} NX</code> <em>(fő Redis)</em> <em>(ág: #2)</em> <em>(workerben, job: CancelInvoiceJob)</em><span class="doc-op-note">Zár a számla sztornózására (<code>SET NX EX</code>), hogy két egyidejű visszatérítés ne állítson ki két helyesbítő számlát. <span class="text-nowrap">(app/Services/InvoiceService.php:264)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT invoices</code> <em>(ág: #2)</em> <em>(workerben, job: CancelInvoiceJob)</em><span class="doc-op-note">A helyesbítő számla ("pending") rögzítése; a provider (Billingo) felé aszinkron job állítja ki. <span class="text-nowrap">(app/Services/InvoiceService.php:282)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE invoices SET status, cancelled_at, updated_at WHERE id = ?</code> <em>(ág: #2)</em> <em>(workerben, job: CancelInvoiceJob)</em><span class="doc-op-note">A számla sztornózottra állítása a helyesbítő számla kiállítása után. <span class="text-nowrap">(app/Services/InvoiceService.php:300)</span></span></li>
<li><strong>Redis</strong> <code>EVAL invoice_cancel:{id} [zár feloldása]</code> <em>(fő Redis)</em> <em>(ág: #2)</em> <em>(workerben, job: CancelInvoiceJob)</em><span class="doc-op-note">A számla-sztornó zárjának feloldása. <span class="text-nowrap">(app/Services/InvoiceService.php:308)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE invoices SET pdf_path, updated_at WHERE id = ?</code> <em>(ág: #2)</em> <em>(workerben, job: ArchiveInvoicePdfJob)</em><span class="doc-op-note">A letöltött számla-PDF helyének mentése, hogy a következő letöltés már a tárolóból menjen. <span class="text-nowrap">(app/Jobs/ArchiveInvoicePdfJob.php:137)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE invoices SET status, updated_at WHERE id = ?</code> <em>(ág: #2)</em> <em>(workerben, job: SendInvoiceJob)</em><span class="doc-op-note">A számla állapotának frissítése (pl. kiállítva, sztornó folyamatban). <span class="text-nowrap">(app/Jobs/SendInvoiceJob.php:118)</span></span></li>
</ul>
<h3 id="grp-chat">Chat, értesítések, jelenlét, push</h3>
<p>Üzenetküldés (DynamoDB + Redis pub/sub), olvasatlan-számlálók, értesítések, online-jelenlét és a push-értesítések feliratkozása.</p>
<h4 id="r-get-chat">GET /chat <a class="doc-back" href="#sum-chat" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Chat oldal (HTML); az adatokat a JS tölti be a többi chat-végpontról.</p>
<ul>
<li><strong>Controller:</strong> <code>ChatController&#64;index</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 13 miss esetén / 4 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), átirányítás (302) → <code>/email/verify</code><br><span class="text-muted small">pl. <code>test_the_chat_page_renders_the_endpoints_for_the_client</code> · 3 kérés</span></td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-get-chat-overview">GET /chat/overview <a class="doc-back" href="#sum-chat" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Beszélgetéslista: a matchek, a másik fél alapadatai, az utolsó üzenet és az olvasatlan számok.</p>
<ul>
<li><strong>Controller:</strong> <code>ChatController&#64;overview</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Gyakoriság:</strong> a /chat oldalon betöltéskor, és 20 mp-enként, ha a websocket nem él</li>
<li><strong>Mérés:</strong> 17 kérés, 14 teszt, 6 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 4, Redis 5 (4 írás), DynamoDB 1</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 1, DynamoDB 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 6 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 19 miss esetén / 5 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_overview_marks_a_match_as_same_region_when_both_users_are_in_the_same_region</code> · 6 kérés</span></td>
<td>4 / 0</td>
<td>–</td>
<td>5 / 1</td>
<td>1</td>
<td>–</td>
<td>4</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_overview_reads_the_cached_partner_data_in_one_batch</code> · 5 kérés</span></td>
<td>3 / 0</td>
<td>–</td>
<td>4 / 1</td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>+Redis <code>MGET user_suspended_cache:{id}, user_name_cache:{id}, profile:{id} (×…</code>; −Redis <code>MGET user_suspended_cache:{id}, user_name_cache:{id}, profile:{id}, u…</code></td>
</tr>
<tr>
<td>3</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_messages_after_the_overview_cursor_returns_only_newer_messages</code> · 2 kérés</span></td>
<td>3 / 0</td>
<td>–</td>
<td>4 / 1</td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>+Redis <code>MGET user_name_cache:{id}, profile:{id}, user_region:{id} (×3)</code>; −Redis <code>MGET user_suspended_cache:{id}, user_name_cache:{id}, profile:{id}, u…</code></td>
</tr>
<tr>
<td>4</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_overview_reflects_the_newest_message_regardless_of_sender</code> · 2 kérés</span></td>
<td>2 / 0</td>
<td>–</td>
<td>3 / 1</td>
<td>1</td>
<td>–</td>
<td>2</td>
<td>+Redis <code>MGET user_name_cache:{id}, profile:{id} (×2)</code>; −Redis <code>MGET user_suspended_cache:{id}, user_name_cache:{id}, profile:{id}, u…</code></td>
</tr>
<tr>
<td>5</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_a_user_without_a_profile_reaches_the_chat_json_endpoints_but_not_the_chat_page</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>MGET user_suspended_cache:{id}, user_name_cache:{id}, profile:{id}, u…</code></td>
</tr>
<tr>
<td>6</td>
<td>nincs hitelesítve (401)<br><span class="text-muted small">pl. <code>test_a_guest_cannot_access_any_chat_endpoint</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−DynamoDB <code>Query matches</code>; −Redis <code>MGET user_suspended_cache:{id}, user_name_cache:{id}, profile:{id}, u…</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>DynamoDB</strong> <code>Query matches</code><span class="doc-op-note">A user matchei az adatexporthoz. <span class="text-nowrap">(app/Services/MatchesService.php:351)</span></span></li>
<li><strong>Redis</strong> <code>MGET user_suspended_cache:{id}, user_name_cache:{id}, profile:{id}, user_region:{id} (×4)</code><span class="doc-op-note">A matchlista partnereinek felfüggesztés-, név- és profil- (több régiónál régió-) cache-e egy körben a memóba (<code>MatchesService::prefetchMatchedUserCaches()</code>); a lista összerakása a memóból olvas. <span class="text-nowrap">(app/Services/MatchesService.php:525)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id IN (…) AND suspended_at IS NOT NULL AND deleted_at IS NULL</code> <em>(miss esetén)</em><span class="doc-op-note">A cache-ből hiányzó felfüggesztés-állapotok betöltése: a megadott ID-k közül melyik felfüggesztett (<code>User::suspendedAmong()</code>). <span class="text-nowrap">(app/Models/User.php:401)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX user_suspended_cache:{id}]</code> <em>(miss esetén)</em><span class="doc-op-note">A hiányzó felfüggesztés-állapotok cache-be írása (MULTI/EXEC, 1 óra). <span class="text-nowrap">(app/Models/User.php:404)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id IN (…) AND deleted_at IS NULL</code> <em>(miss esetén)</em><span class="doc-op-note">A név-cache-ből hiányzó userek betöltése egy lekérdezéssel (<code>MatchesService::cachedUserNames()</code>), utána cache-be írás. <span class="text-nowrap">(app/Services/MatchesService.php:569)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX user_name_cache:{id}]</code> <em>(miss esetén)</em><span class="doc-op-note">A hiányzó nevek cache-be írása egy körben (MULTI/EXEC). <span class="text-nowrap">(app/Services/MatchesService.php:577)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT profiles WHERE user_id IN (…)</code> <em>(miss esetén)</em><span class="doc-op-note">A cache-ből hiányzó profil(ok) betöltése egy lekérdezéssel (<code>Profile::cachedMany()</code>), utána cache-be írás. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:67)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX profile:{id}]</code> <em>(miss esetén)</em><span class="doc-op-note">A hiányzó profilok cache-be írása egy körben (<code>Cache::putMany</code>, MULTI/EXEC). <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:70)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_regions WHERE user_id IN (…)</code> <em>(miss esetén)</em><span class="doc-op-note">A cache-ből hiányzó régió-sor(ok) betöltése (<code>UserRegion::cachedMany()</code>), utána cache-be írás. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:67)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX user_region:{id}]</code> <em>(miss esetén)</em><span class="doc-op-note">A régió-sor cache-be írása a MySQL-olvasás után. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:70)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>Redis</strong> <code>MGET user_suspended_cache:{id}, user_name_cache:{id}, profile:{id} (×3)</code> <em>(ág: #2)</em><span class="doc-op-note">A matchlista partnereinek felfüggesztés-, név- és profil- (több régiónál régió-) cache-e egy körben a memóba (<code>MatchesService::prefetchMatchedUserCaches()</code>); a lista összerakása a memóból olvas. <span class="text-nowrap">(app/Services/MatchesService.php:525)</span></span></li>
<li><strong>Redis</strong> <code>MGET user_name_cache:{id}, profile:{id}, user_region:{id} (×3)</code> <em>(ág: #3)</em><span class="doc-op-note">A matchlista partnereinek felfüggesztés-, név- és profil- (több régiónál régió-) cache-e egy körben a memóba (<code>MatchesService::prefetchMatchedUserCaches()</code>); a lista összerakása a memóból olvas. <span class="text-nowrap">(app/Services/MatchesService.php:525)</span></span></li>
<li><strong>Redis</strong> <code>MGET user_name_cache:{id}, profile:{id} (×2)</code> <em>(ág: #4)</em><span class="doc-op-note">A matchlista partnereinek felfüggesztés-, név- és profil- (több régiónál régió-) cache-e egy körben a memóba (<code>MatchesService::prefetchMatchedUserCaches()</code>); a lista összerakása a memóból olvas. <span class="text-nowrap">(app/Services/MatchesService.php:525)</span></span></li>
</ul>
<h4 id="r-get-chat-realtime-token">GET /chat/realtime-token <a class="doc-back" href="#sum-chat" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Rövid életű, aláírt token a booker-node websocket-csatlakozáshoz.</p>
<ul>
<li><strong>Controller:</strong> <code>ChatController&#64;realtimeToken</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:30,1,realtime-token</code></li>
<li><strong>Gyakoriság:</strong> websocket-csatlakozáskor a 4 fő oldalon (a 15 perces token újrahasznosul)</li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 3 (2 írás), DynamoDB 1, throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 2 (1 írás), throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 14 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_realtime_token_returns_a_signed_token_for_the_authenticated_user</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>3 / 2</td>
<td>1 / 0</td>
<td>–</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>szerverhiba (503) <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_realtime_token_returns_503_when_the_secret_is_not_configured</code></span></td>
<td>4</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>3</td>
<td>+MySQL <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>BEGIN</code>; +MySQL <code>INSERT reported_errors</code>; +MySQL <code>COMMIT</code>; … (+4); −Redis <code>GET matched_user_ids:{id}</code>; −Redis <code>EVAL presence:watchable:{id} [DEL + SADD (a lista újraírása)]</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:realtime-token:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>GET matched_user_ids:{id}</code><span class="doc-op-note">A user matchelt partnereinek ID-listája a cache-ből (10 perc); miss esetén DynamoDB <code>Query matches</code>. <span class="text-nowrap">(app/Models/DynamoUserMatch.php:170)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query matches</code> <em>(miss esetén)</em><span class="doc-op-note">A user matchei az adatexporthoz. <span class="text-nowrap">(app/Models/DynamoUserMatch.php:174)</span></span></li>
<li><strong>Redis</strong> <code>SETEX matched_user_ids:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A matchelt ID-lista cache-be írása a DynamoDB-lekérdezés után. <span class="text-nowrap">(app/Models/DynamoUserMatch.php:170)</span></span></li>
<li><strong>Redis</strong> <code>EVAL presence:watchable:{id} [DEL + SADD (a lista újraírása)]</code> <em>(realtime Redis)</em><span class="doc-op-note">A <code>presence:watchable:{id}</code> halmaz újraírása a matchelt ID-kkal (a booker-node csak ezeknek a usereknek az online-állapotát engedi figyelni). <span class="text-nowrap">(app/Services/PresenceService.php:149)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code> <em>(ág: #2)</em><span class="doc-op-note">A bejelentett hiba megkeresése aláírás (signature) alapján: ugyanaz a hiba egy sorba vonódik. <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT reported_errors</code> <em>(ág: #2)</em><span class="doc-op-note">Új hiba rögzítése a hibabejelentések közé (a booker-node jelentette hiba). <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code> <em>(ág: #2)</em><span class="doc-op-note">Annak ellenőrzése, hogy a naplózott hiba/esemény már szerepel-e (aláírás alapján): a hibabejelentő egy sorba vonja az ismétlődőket. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT logged_events</code> <em>(ág: #2)</em><span class="doc-op-note">Új naplózott esemény (figyelmeztetés/hiba) rögzítése az admin "Exceptions" oldalhoz. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>Redis</strong> <code>GET error_reporter:log:skipped:{hash}</code> <em>(ág: #2)</em><span class="doc-op-note">A hibanapló-fék számlálója: hányszor maradt ki ugyanannak a hibának az írása az utolsó mentés óta. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>Redis</strong> <code>DEL error_reporter:log:skipped:{hash}</code> <em>(ág: #2)</em><span class="doc-op-note">A kihagyott (fékezett) hibanapló-írások számlálójának kiolvasása és törlése (<code>Cache::pull</code>), hogy a következő írás összesítve rögzítse őket. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
</ul>
<h4 id="r-get-chat-unread">GET /chat/unread <a class="doc-back" href="#sum-chat" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A user olvasatlan üzenetei.</p>
<ul>
<li><strong>Controller:</strong> <code>ChatController&#64;unread</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 1 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 1, DynamoDB 2</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 1, DynamoDB 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 12 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_unread_lists_only_the_authenticated_users_unread_messages</code></span></td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_unread_lists_only_the_authenticated_users_unread_messages</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET matched_user_ids:{id}</code>; −DynamoDB <code>BatchGetItem messages (1 elem)</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>DynamoDB</strong> <code>Query messages [unread_recipient_id-index]</code><span class="doc-op-note">A user olvasatlan üzeneteinek kulcsai a ritka (sparse) GSI-ból: a számláló újraszámolásához / az olvasottra jelöléshez, scan nélkül. <span class="text-nowrap">(app/Services/ChatService.php:276)</span></span></li>
<li><strong>Redis</strong> <code>GET matched_user_ids:{id}</code><span class="doc-op-note">A user matchelt partnereinek ID-listája a cache-ből (10 perc); miss esetén DynamoDB <code>Query matches</code>. <span class="text-nowrap">(app/Models/DynamoUserMatch.php:170)</span></span></li>
<li><strong>DynamoDB</strong> <code>BatchGetItem messages (1 elem)</code><span class="doc-op-note">Az olvasatlan üzenetek teljes tartalmának betöltése kulcsok alapján (100 kulcsonként egy hívás): az <code>unread_recipient_id-index</code> GSI csak a kulcsokat és a lejáratot vetíti, a szöveg innen jön. <span class="text-nowrap">(app/Support/DynamoBatchGet.php:65)</span></span></li>
</ol>
<h4 id="r-get-chat-otheruserid-messages">GET /chat/{otherUserId}/messages <a class="doc-back" href="#sum-chat" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Egy beszélgetés üzenetei, lapozható (<code>before</code>/<code>after</code> kurzor).</p>
<ul>
<li><strong>Controller:</strong> <code>ChatController&#64;messages</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Gyakoriság:</strong> beszélgetés megnyitásakor, eseményre, és 20 mp-enként a nyitott beszélgetésre, ha a websocket nem él</li>
<li><strong>Mérés:</strong> 6 kérés, 5 teszt, 4 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 1, DynamoDB 2</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 1, DynamoDB 2</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 6 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_send_and_fetch_messages_between_matched_users</code></span></td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_messages_before_a_cursor_returns_the_page_preceding_it</code> · 3 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>MGET user_suspended_cache:{id}</code></td>
</tr>
<tr>
<td>3</td>
<td>tiltott (403)<br><span class="text-muted small">pl. <code>test_messages_is_forbidden_between_unmatched_users</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>MGET user_suspended_cache:{id}</code>; −DynamoDB <code>Query messages</code></td>
</tr>
<tr>
<td>4</td>
<td>validációs hiba (422)<br><span class="text-muted small">pl. <code>test_messages_returns_422_when_both_cursors_are_given</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−DynamoDB <code>GetItem matches</code>; −Redis <code>MGET user_suspended_cache:{id}</code>; −DynamoDB <code>Query messages</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>DynamoDB</strong> <code>GetItem matches</code><span class="doc-op-note">A match-sor beolvasása a (user, másik user) párra: ebből derül ki a beszélgetés azonosítója és régiója, és hogy a két user egyáltalán matchelt-e (jogosultság-ellenőrzés). <span class="text-nowrap">(app/Models/DynamoUserMatch.php:210)</span></span></li>
<li><strong>Redis</strong> <code>MGET user_suspended_cache:{id}</code><span class="doc-op-note">A partner(ek) felfüggesztés-állapota a cache-ből (<code>User::suspendedAmong()</code>): felfüggesztett partner beszélgetése nem látszik és neki nem lehet írni. <span class="text-nowrap">(app/Models/User.php:395)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query messages</code><span class="doc-op-note">A beszélgetés (match_id partíció) legutóbbi üzeneteinek lekérdezése, időrendben - egyetlen olcsó Query. <span class="text-nowrap">(app/Services/ChatService.php:201)</span></span></li>
</ol>
<h4 id="r-post-chat-otheruserid-messages">POST /chat/{otherUserId}/messages <a class="doc-back" href="#sum-chat" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Üzenet küldése: jogosultság (match, letiltás, felfüggesztés), mentés, előnézet-frissítés, olvasatlan-számláló és élő esemény (<code>PUBLISH</code>); ha a címzettnek nincs élő kapcsolata, presence-ellenőrzés és offline címzettnél push-job.</p>
<ul>
<li><strong>Controller:</strong> <code>ChatController&#64;send</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:60,1,chat-send</code></li>
<li><strong>Mérés:</strong> 70 kérés, 7 teszt, 7 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2, Redis 11 (6 írás), DynamoDB 6 (3 írás), throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 7 (3 írás), DynamoDB 5 (3 írás), throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 29 miss esetén / 16 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (201)<br><span class="text-muted small">pl. <code>test_send_and_fetch_messages_between_matched_users</code> · 3 kérés</span></td>
<td>2 / 0</td>
<td>–</td>
<td>11 / 7</td>
<td>6 / 5</td>
<td>–</td>
<td>9</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (201)<br><span class="text-muted small">pl. <code>test_messages_after_the_overview_cursor_returns_only_newer_messages</code></span></td>
<td>1 / 0</td>
<td>–</td>
<td>7 / 5</td>
<td>4</td>
<td>–</td>
<td>6</td>
<td>+Redis <code>MGET user_suspended_cache:{id}</code>; −Redis <code>MGET user_suspended_cache:{id} (×2)</code>; −DynamoDB <code>Query messages [unread_recipient_id-index]</code>; −Redis <code>GET matched_user_ids:{id}</code>; −Redis <code>SETEX chat:unread_count:{id}</code></td>
</tr>
<tr>
<td>3</td>
<td>sikeres (201)<br><span class="text-muted small">pl. <code>test_messages_before_a_cursor_returns_the_page_preceding_it</code></span></td>
<td>–</td>
<td>–</td>
<td>4</td>
<td>4</td>
<td>–</td>
<td>5</td>
<td>+Redis <code>MGET user_suspended_cache:{id}</code>; −Redis <code>MGET user_suspended_cache:{id} (×2)</code>; −Redis <code>MGET user_region:{id}</code>; −DynamoDB <code>Query messages [unread_recipient_id-index]</code>; −Redis <code>GET matched_user_ids:{id}</code>; … (+1)</td>
</tr>
<tr>
<td>4</td>
<td>sikeres (201)<br><span class="text-muted small">pl. <code>test_messages_before_a_cursor_returns_the_page_preceding_it</code></span></td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>4</td>
<td>–</td>
<td>5</td>
<td>−Redis <code>GET user_blocks:{id}</code>; −Redis <code>MGET user_suspended_cache:{id} (×2)</code>; −Redis <code>MGET user_region:{id}</code>; −DynamoDB <code>Query messages [unread_recipient_id-index]</code>; … (+2)</td>
</tr>
<tr>
<td>5</td>
<td>tiltott (403)<br><span class="text-muted small">pl. <code>test_send_is_forbidden_between_unmatched_users</code></span></td>
<td>1 / 0</td>
<td>–</td>
<td>2 / 1</td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>−Redis <code>MGET user_suspended_cache:{id} (×2)</code>; −DynamoDB <code>PutItem messages</code>; −DynamoDB <code>UpdateItem matches (feltételes)</code>; −Redis <code>MGET user_region:{id}</code>; … (+5)</td>
</tr>
<tr>
<td>6</td>
<td>tiltott (403)<br><span class="text-muted small">pl. <code>test_send_is_forbidden_after_a_block</code></span></td>
<td>1 / 0</td>
<td>–</td>
<td>2 / 1</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>−DynamoDB <code>GetItem matches (erősen konzisztens)</code>; −Redis <code>MGET user_suspended_cache:{id} (×2)</code>; −DynamoDB <code>PutItem messages</code>; −DynamoDB <code>UpdateItem matches (feltételes)</code>; … (+6)</td>
</tr>
<tr>
<td>7</td>
<td>validációs hiba (422), túl sok kérés (429)<br><span class="text-muted small">pl. <code>test_send_requires_a_non_empty_body</code> · 62 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET user_blocks:{id}</code>; −DynamoDB <code>GetItem matches (erősen konzisztens)</code>; −Redis <code>MGET user_suspended_cache:{id} (×2)</code>; −DynamoDB <code>PutItem messages</code>; … (+7)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:chat-send:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>GET user_blocks:{id}</code><span class="doc-op-note">A user által letiltott és őt letiltó userek ID-listája a cache-ből: a chat, a match és a felfedezés ebből zárja ki a letiltottakat. <span class="text-nowrap">(app/Services/UserSafetyService.php:99)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_blocks WHERE blocker_id = ? OR blocked_id = ?</code> <em>(miss esetén)</em><span class="doc-op-note">A user által letiltott és őt letiltó userek listája (kizárás a felfedezésből és a chatből; exporthoz/törléshez). <span class="text-nowrap">(app/Services/UserSafetyService.php:101)</span></span></li>
<li><strong>Redis</strong> <code>SETEX user_blocks:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A letiltási lista cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Services/UserSafetyService.php:99)</span></span></li>
<li><strong>DynamoDB</strong> <code>GetItem matches (erősen konzisztens)</code><span class="doc-op-note">A match-sor beolvasása a (user, másik user) párra: ebből derül ki a beszélgetés azonosítója és régiója, és hogy a két user egyáltalán matchelt-e (jogosultság-ellenőrzés). <span class="text-nowrap">(app/Services/ChatService.php:442)</span></span></li>
<li><strong>Redis</strong> <code>MGET user_suspended_cache:{id} (×2)</code><span class="doc-op-note">A két fél felfüggesztés-állapota egy körben a cache-ből (<code>User::suspendedAmong()</code>). <span class="text-nowrap">(app/Models/User.php:395)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id IN (…) AND suspended_at IS NOT NULL AND deleted_at IS NULL</code> <em>(miss esetén)</em><span class="doc-op-note">A cache-ből hiányzó felfüggesztés-állapotok betöltése: a megadott ID-k közül melyik felfüggesztett (<code>User::suspendedAmong()</code>). <span class="text-nowrap">(app/Models/User.php:401)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX user_suspended_cache:{id} ×2]</code> <em>(miss esetén)</em><span class="doc-op-note">A hiányzó felfüggesztés-állapotok cache-be írása egy körben (MULTI/EXEC, 1 óra). <span class="text-nowrap">(app/Models/User.php:404)</span></span></li>
<li><strong>DynamoDB</strong> <code>PutItem messages</code><span class="doc-op-note">Az új chat-üzenet mentése (match_id partíció, időrendi sort key, TTL-lel lejáró rekord). <span class="text-nowrap">(app/Services/ChatService.php:102)</span></span></li>
<li><strong>DynamoDB</strong> <code>UpdateItem matches (feltételes)</code> ×2<span class="doc-op-note">A beszélgetés-előnézet (utolsó üzenet, időpont) frissítése a match-sorban; feltételes, hogy egy régebbi üzenet ne írja felül az újabbat. Mindkét irányú sorra fut (a második párhuzamosan). <span class="text-nowrap">(app/Models/DynamoUserMatch.php:284)</span></span></li>
<li><strong>Redis</strong> <code>MGET user_region:{id}</code><span class="doc-op-note">A partner(ek) kiszolgáló régiója a cache-ből: ebből dől el, melyik régió Redisébe/DynamoDB-jébe kerül az esemény (többrégiós útválasztás). <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
<li><strong>Redis</strong> <code>EVAL chat:unread_count:{id} [INCR, ha létezik]</code> <em>(fő Redis)</em><span class="doc-op-note">A címzett olvasatlan-számlálójának atomi növelése, ha a kulcs létezik (egy Lua-hívás: EXISTS + INCR + EXPIRE); ha nem, a DynamoDB GSI-ból újraszámolja. <span class="text-nowrap">(app/Services/ChatService.php:551)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query messages [unread_recipient_id-index]</code><span class="doc-op-note">A user olvasatlan üzeneteinek kulcsai a ritka (sparse) GSI-ból: a számláló újraszámolásához / az olvasottra jelöléshez, scan nélkül. <span class="text-nowrap">(app/Services/ChatService.php:276)</span></span></li>
<li><strong>Redis</strong> <code>GET matched_user_ids:{id}</code><span class="doc-op-note">A user matchelt partnereinek ID-listája a cache-ből (10 perc); miss esetén DynamoDB <code>Query matches</code>. <span class="text-nowrap">(app/Models/DynamoUserMatch.php:170)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query matches</code> <em>(miss esetén)</em><span class="doc-op-note">A user matchei az adatexporthoz. <span class="text-nowrap">(app/Models/DynamoUserMatch.php:174)</span></span></li>
<li><strong>Redis</strong> <code>SETEX matched_user_ids:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A matchelt ID-lista cache-be írása a DynamoDB-lekérdezés után. <span class="text-nowrap">(app/Models/DynamoUserMatch.php:170)</span></span></li>
<li><strong>Redis</strong> <code>MGET user_suspended_cache:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em><span class="doc-op-note">A partner(ek) felfüggesztés-állapota a cache-ből (<code>User::suspendedAmong()</code>): felfüggesztett partner beszélgetése nem látszik és neki nem lehet írni. <span class="text-nowrap">(app/Models/User.php:395)</span></span></li>
<li><strong>Redis</strong> <code>SETEX chat:unread_count:{id}</code> <em>(fő Redis)</em><span class="doc-op-note">A számláló kiírása a DynamoDB GSI-ból újraszámolt értékkel (rövid lejárattal). <span class="text-nowrap">(app/Services/ChatService.php:255)</span></span></li>
<li><strong>Redis</strong> <code>PUBLISH chat:user:{id}</code> <em>(realtime Redis)</em> <em>(feliratkozó: 0)</em><span class="doc-op-note">"Új üzenet" esemény a címzett pub/sub csatornájára (csak azonosítók, szöveg nélkül): a booker-node ebből azonnal websocketen értesíti, vagy push-fallbacket indít. <span class="text-nowrap">(app/Services/ChatService.php:620)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT user_regions WHERE user_id IN (…)</code> <em>(miss esetén)</em> <em>(ág: #2)</em><span class="doc-op-note">A cache-ből hiányzó régió-sor(ok) betöltése (<code>UserRegion::cachedMany()</code>), utána cache-be írás. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:67)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX user_region:{id}]</code> <em>(miss esetén)</em> <em>(ág: #2)</em><span class="doc-op-note">A régió-sor cache-be írása a MySQL-olvasás után. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:70)</span></span></li>
</ul>
<h4 id="r-post-chat-otheruserid-read">POST /chat/{otherUserId}/read <a class="doc-back" href="#sum-chat" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A beszélgetés olvasottra jelölése.</p>
<ul>
<li><strong>Controller:</strong> <code>ChatController&#64;markRead</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 2 (1 írás), DynamoDB 5 (3 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 2 (1 írás), DynamoDB 5 (3 írás)</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 16 miss esetén / 10 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_mark_read_clears_unread_state</code></span></td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>5</td>
<td>–</td>
<td>4</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>DynamoDB</strong> <code>GetItem matches</code><span class="doc-op-note">A match-sor beolvasása a (user, másik user) párra: ebből derül ki a beszélgetés azonosítója és régiója, és hogy a két user egyáltalán matchelt-e (jogosultság-ellenőrzés). <span class="text-nowrap">(app/Models/DynamoUserMatch.php:210)</span></span></li>
<li><strong>Redis</strong> <code>MGET user_suspended_cache:{id}</code><span class="doc-op-note">A partner(ek) felfüggesztés-állapota a cache-ből (<code>User::suspendedAmong()</code>): felfüggesztett partner beszélgetése nem látszik és neki nem lehet írni. <span class="text-nowrap">(app/Models/User.php:395)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query messages [unread_recipient_id-index]</code><span class="doc-op-note">A user olvasatlan üzeneteinek kulcsai a ritka (sparse) GSI-ból: a számláló újraszámolásához / az olvasottra jelöléshez, scan nélkül. <span class="text-nowrap">(app/Services/ChatService.php:374)</span></span></li>
<li><strong>DynamoDB</strong> <code>UpdateItem messages</code><span class="doc-op-note">Az üzenet olvasatlan-jelzésének (unread_recipient_id) eltávolítása: így kikerül a ritka GSI-ból is. <span class="text-nowrap">(app/Services/ChatService.php:418)</span></span></li>
<li><strong>Redis</strong> <code>DEL chat:unread_count:{id}</code> <em>(fő Redis)</em><span class="doc-op-note">Olvasottra jelölés után a számláló eldobása; a következő lekérdezés újraszámolja (nem csökkentjük pontosan, így nem lehet negatív/pontatlan). <span class="text-nowrap">(app/Services/ChatService.php:383)</span></span></li>
<li><strong>DynamoDB</strong> <code>UpdateItem matches (feltételes)</code> ×2<span class="doc-op-note">A beszélgetés-előnézet (utolsó üzenet, időpont) frissítése a match-sorban; feltételes, hogy egy régebbi üzenet ne írja felül az újabbat. Mindkét irányú sorra fut (a második párhuzamosan). <span class="text-nowrap">(app/Models/DynamoUserMatch.php:284)</span></span></li>
</ol>
<h4 id="r-get-notifications">GET /notifications <a class="doc-back" href="#sum-chat" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Értesítési és helyzet-beállítások oldala: push-feliratkozás, helyzetmegosztás és a Platinum kézi helyzet.</p>
<ul>
<li><strong>Controller:</strong> <code>NotificationController&#64;index</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 6 kérés, 6 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, PostgreSQL 1, Redis 4 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> PostgreSQL 1, Redis 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>PostgreSQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 18 miss esetén / 7 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_index_renders_the_notification_settings_page</code> · 3 kérés</span></td>
<td>1 / 0</td>
<td>1</td>
<td>4 / 2</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_a_platinum_user_sees_the_location_picker_with_the_current_city_selected</code></span></td>
<td>2 / 0</td>
<td>–</td>
<td>4 / 2</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>−PostgreSQL <code>SELECT user_locations WHERE user_id = ? LIMIT 1</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/email/verify</code><br><span class="text-muted small">pl. <code>test_an_unverified_user_is_redirected_to_the_verification_notice_from_authenticated_pages</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET user_location:last:{id}</code>; −PostgreSQL <code>SELECT user_locations WHERE user_id = ? LIMIT 1</code>; −Redis <code>GET subscription_plan:default:{id}</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET user_location:last:{id}</code><span class="doc-op-note">A user legutóbb rögzített pozíciója a cache-ből: ebből dönti el a helyzet-heartbeat, kell-e PostgreSQL-írás, és ebből tudja a Felfedezés a saját pozíciót. <span class="text-nowrap">(app/Services/UserLocationService.php:181)</span></span></li>
<li><strong>PostgreSQL</strong> <code>SELECT user_locations WHERE user_id = ? LIMIT 1</code><span class="doc-op-note">A legutóbb rögzített pozíció beolvasása, ha nincs a cache-ben (<code>UserLocationService::lastRecorded()</code>). <span class="text-nowrap">(app/Services/UserLocationService.php:189)</span></span></li>
<li><strong>Redis</strong> <code>GET subscription_plan:default:{id}</code><span class="doc-op-note">A user csomagja a cache-ből (<code>SubscriptionPlan::cachedForUser()</code>): a lájk-, QR-keret és a Platinum kézi helyzet ebből dönt, nem az előfizetés-sorokból. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:100)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code> <em>(miss esetén)</em><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:76)</span></span></li>
<li><strong>Redis</strong> <code>SETEX subscription_plan:default:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A csomag cache-be írása (legfeljebb 1 nap, a lemondott/próbaidős előfizetés végénél nem tovább). <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:114)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT subscription_items WHERE subscription_id IN (…)</code> <em>(miss esetén)</em> <em>(ág: #2)</em><span class="doc-op-note">Az előfizetés tételeinek (Stripe price azonosítók) beolvasása: ebből derül ki, melyik csomagon van a user. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:76)</span></span></li>
</ul>
<h4 id="r-post-notifications-read-all">POST /notifications/read-all <a class="doc-back" href="#sum-chat" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Az összes értesítés olvasottra jelölése.</p>
<ul>
<li><strong>Controller:</strong> <code>NotificationController&#64;readAll</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 3 (2 írás), DynamoDB 2 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 2 (1 írás), DynamoDB 2 (1 írás)</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 18 miss esetén / 8 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_read_all_returns_json_when_requested_as_json</code></span></td>
<td>1 / 0</td>
<td>–</td>
<td>3 / 2</td>
<td>2</td>
<td>–</td>
<td>3</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/notifications</code><br><span class="text-muted small">pl. <code>test_read_all_marks_every_notification_as_read</code></span></td>
<td>1 / 0</td>
<td>–</td>
<td>3 / 2</td>
<td>2</td>
<td>–</td>
<td>3</td>
<td>+DynamoDB <code>BatchWriteItem notifications (2 elem)</code>; −DynamoDB <code>BatchWriteItem notifications (1 elem)</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>DynamoDB</strong> <code>Query notifications</code><span class="doc-op-note">A user értesítéseinek lekérdezése (legújabb elöl, lejártak kiszűrve): a számláló, a harang-legördülő és a "látottra jelölés" ebből dolgozik. <span class="text-nowrap">(app/Services/UserNotificationService.php:185)</span></span></li>
<li><strong>DynamoDB</strong> <code>BatchWriteItem notifications (1 elem)</code><span class="doc-op-note">Több értesítés törlése egyetlen BatchWriteItem hívásban (25 elem/hívás): az olvasottra/látottra jelölt értesítések eltűnnek a listából. <span class="text-nowrap">(app/Support/DynamoBatchWrite.php:85)</span></span></li>
<li><strong>Redis</strong> <code>MGET user_region:{id}</code><span class="doc-op-note">A partner(ek) kiszolgáló régiója a cache-ből: ebből dől el, melyik régió Redisébe/DynamoDB-jébe kerül az esemény (többrégiós útválasztás). <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_regions WHERE user_id IN (…)</code> <em>(miss esetén)</em><span class="doc-op-note">A cache-ből hiányzó régió-sor(ok) betöltése (<code>UserRegion::cachedMany()</code>), utána cache-be írás. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:67)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX user_region:{id}]</code> <em>(miss esetén)</em><span class="doc-op-note">A régió-sor cache-be írása a MySQL-olvasás után. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:70)</span></span></li>
<li><strong>Redis</strong> <code>DEL notifications:unread_count:{id}</code> <em>(fő Redis)</em><span class="doc-op-note">A számláló eldobása, mert új értesítés érkezett vagy értesítések olvasottra lettek jelölve. <span class="text-nowrap">(app/Services/UserNotificationService.php:239)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>DynamoDB</strong> <code>BatchWriteItem notifications (2 elem)</code> <em>(ág: #2)</em><span class="doc-op-note">Több értesítés törlése egyetlen BatchWriteItem hívásban (25 elem/hívás): az olvasottra/látottra jelölt értesítések eltűnnek a listából. <span class="text-nowrap">(app/Support/DynamoBatchWrite.php:85)</span></span></li>
</ul>
<h4 id="r-get-notifications-recent">GET /notifications/recent <a class="doc-back" href="#sum-chat" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Harang-legördülő: az olvasatlan értesítések.</p>
<ul>
<li><strong>Controller:</strong> <code>NotificationController&#64;recent</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> DynamoDB 1</li>
<li><strong>Ugyanez, találat esetén:</strong> DynamoDB 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 13 miss esetén / 5 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_recent_returns_at_most_eight_notifications_with_read_state</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>tiltott (403)<br><span class="text-muted small">pl. <code>test_a_json_request_from_an_unverified_user_gets_403_instead_of_a_redirect</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−DynamoDB <code>Query notifications</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>DynamoDB</strong> <code>Query notifications</code><span class="doc-op-note">A user értesítéseinek lekérdezése (legújabb elöl, lejártak kiszűrve): a számláló, a harang-legördülő és a "látottra jelölés" ebből dolgozik. <span class="text-nowrap">(app/Services/UserNotificationService.php:185)</span></span></li>
</ol>
<h4 id="r-post-notifications-sortkey-read">POST /notifications/{sortKey}/read <a class="doc-back" href="#sum-chat" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Egy értesítés olvasottra jelölése.</p>
<ul>
<li><strong>Controller:</strong> <code>NotificationController&#64;read</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 3 (2 írás), DynamoDB 1 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 2 (1 írás), DynamoDB 1 (1 írás)</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 17 miss esetén / 7 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), átirányítás (302) → <code>/notifications</code><br><span class="text-muted small">pl. <code>test_read_marks_a_single_notification_as_read</code> · 3 kérés</span></td>
<td>1 / 0</td>
<td>–</td>
<td>3 / 2</td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>DynamoDB</strong> <code>BatchWriteItem notifications (1 elem)</code><span class="doc-op-note">Több értesítés törlése egyetlen BatchWriteItem hívásban (25 elem/hívás): az olvasottra/látottra jelölt értesítések eltűnnek a listából. <span class="text-nowrap">(app/Support/DynamoBatchWrite.php:85)</span></span></li>
<li><strong>Redis</strong> <code>MGET user_region:{id}</code><span class="doc-op-note">A partner(ek) kiszolgáló régiója a cache-ből: ebből dől el, melyik régió Redisébe/DynamoDB-jébe kerül az esemény (többrégiós útválasztás). <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_regions WHERE user_id IN (…)</code> <em>(miss esetén)</em><span class="doc-op-note">A cache-ből hiányzó régió-sor(ok) betöltése (<code>UserRegion::cachedMany()</code>), utána cache-be írás. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:67)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX user_region:{id}]</code> <em>(miss esetén)</em><span class="doc-op-note">A régió-sor cache-be írása a MySQL-olvasás után. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:70)</span></span></li>
<li><strong>Redis</strong> <code>DEL notifications:unread_count:{id}</code> <em>(fő Redis)</em><span class="doc-op-note">A számláló eldobása, mert új értesítés érkezett vagy értesítések olvasottra lettek jelölve. <span class="text-nowrap">(app/Services/UserNotificationService.php:239)</span></span></li>
</ol>
<h4 id="r-post-presence-heartbeat">POST /presence/heartbeat <a class="doc-back" href="#sum-chat" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Online-jelzés (presence) frissítése Redisben; ezt a kliens akkor küldi, ha a booker-node websocket nem él.</p>
<ul>
<li><strong>Controller:</strong> <code>PresenceController&#64;heartbeat</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:12,1,presence</code></li>
<li><strong>Gyakoriság:</strong> 90 mp-enként, minden nyitott lapon, ha a websocket nem él</li>
<li><strong>Mérés:</strong> 8 kérés, 7 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 2 (2 írás), throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 2 (2 írás), throttle 1 Redis</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 6 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_background_polling_endpoints_are_not_redirected</code> · 5 kérés</span></td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_repeated_heartbeats_refresh_the_same_member_instead_of_duplicating_it</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>−Redis <code>PUBLISH presence:events</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_a_guest_is_redirected_to_login</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>EVAL throttle:presence:{u|ip}{id} [INCR+EXPIRE]</code>; −Redis <code>EVAL presence:live:{id} [redis.call(&#x27;ZREMRANGEBYSCORE&#x27;, KEYS[1], &#x27;-in…</code>; −Redis <code>PUBLISH presence:events</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:presence:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>EVAL presence:live:{id} [redis.call(&#x27;ZREMRANGEBYSCORE&#x27;, KEYS[1], &#x27;-inf&#x27;, ARGV[1]) loc]</code> <em>(realtime Redis)</em><span class="doc-op-note">A user "online" jelzésének frissítése: egy állandó tag a presence sorted setben + a lejárat kitolása (egyetlen Lua-hívás). Ezt látják a matchek az online-státuszként. <span class="text-nowrap">(app/Services/PresenceService.php:112)</span></span></li>
<li><strong>Redis</strong> <code>PUBLISH presence:events</code> <em>(realtime Redis)</em> <em>(feliratkozó: 0)</em><span class="doc-op-note">Az első online-jelzéskor esemény a csatornára, hogy a csatlakozott kliensek azonnal lássák az új online státuszt. <span class="text-nowrap">(app/Services/PresenceService.php:123)</span></span></li>
</ol>
<h4 id="r-post-push-subscribe">POST /push/subscribe <a class="doc-back" href="#sum-chat" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>FCM push-token regisztrálása (DynamoDB).</p>
<ul>
<li><strong>Controller:</strong> <code>PushSubscriptionController&#64;store</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:20,60,push</code></li>
<li><strong>Mérés:</strong> 4 kérés, 4 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> DynamoDB 1 (1 írás), throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> DynamoDB 1 (1 írás), throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 14 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_authenticated_user_can_subscribe</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>validációs hiba (422)<br><span class="text-muted small">pl. <code>test_subscribe_requires_a_token</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−DynamoDB <code>PutItem fcm_tokens</code></td>
</tr>
<tr>
<td>3</td>
<td>nincs hitelesítve (401)<br><span class="text-muted small">pl. <code>test_guest_cannot_subscribe</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>EVAL throttle:push:{u|ip}{id} [INCR+EXPIRE]</code>; −DynamoDB <code>PutItem fcm_tokens</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:push:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>DynamoDB</strong> <code>PutItem fcm_tokens</code><span class="doc-op-note">Az eszköz FCM-tokenjének regisztrálása a userhez (egyetlen PutItem, felülírja az esetleges régit). <span class="text-nowrap">(app/Models/DynamoFcmToken.php:75)</span></span></li>
</ol>
<h4 id="r-post-push-unsubscribe">POST /push/unsubscribe <a class="doc-back" href="#sum-chat" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>FCM push-token törlése.</p>
<ul>
<li><strong>Controller:</strong> <code>PushSubscriptionController&#64;destroy</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:20,60,push</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> DynamoDB 2 (1 írás), throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> DynamoDB 2 (1 írás), throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 15 miss esetén / 7 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_user_can_unsubscribe_their_own_token</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_user_cannot_unsubscribe_someone_elses_token</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>−DynamoDB <code>DeleteItem fcm_tokens</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:push:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>DynamoDB</strong> <code>GetItem fcm_tokens (erősen konzisztens)</code><span class="doc-op-note">A token beolvasása, hogy csak a saját tulajdonú tokent lehessen törölni. <span class="text-nowrap">(app/Http/Controllers/PushSubscriptionController.php:35)</span></span></li>
<li><strong>DynamoDB</strong> <code>DeleteItem fcm_tokens</code><span class="doc-op-note">A token törlése: a user leiratkozott a push-értesítésekről ezen az eszközön. <span class="text-nowrap">(app/Http/Controllers/PushSubscriptionController.php:38)</span></span></li>
</ol>
<h4 id="r-get-unread-counts">GET /unread-counts <a class="doc-back" href="#sum-chat" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A navbar két olvasatlan-jelvényének (Üzenetek, harang) száma egy kérésben; a két Redis-számláló egy <code>MGET</code>-tel jön, csak a hiányzót számolja újra. A korábbi <code>GET /chat/unread/count</code> és <code>GET /notifications/unread/count</code> helyett.</p>
<ul>
<li><strong>Controller:</strong> <code>UnreadCountsController&#64;show</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Gyakoriság:</strong> lapbetöltéskor, és 30 mp-enként látható lapon, ha a websocket nem él (mindkét navbar-jelvény egy kérésben)</li>
<li><strong>Mérés:</strong> 5 kérés, 4 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 4 (2 írás), DynamoDB 2</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 1</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 9 miss esetén / 4 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_it_returns_the_unread_message_and_notification_counts_and_caches_them</code> · 4 kérés</span></td>
<td>–</td>
<td>–</td>
<td>4 / 1</td>
<td>2 / 0</td>
<td>–</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>nincs hitelesítve (401)<br><span class="text-muted small">pl. <code>test_a_guest_gets_401</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>MGET chat:unread_count:{id}, notifications:unread_count:{id} (×2)</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>MGET chat:unread_count:{id}, notifications:unread_count:{id} (×2)</code> <em>(fő Redis)</em><span class="doc-op-note">A navbar két olvasatlan-számlálója (chat és értesítés) egy körben (<code>UnreadCountsController</code>); a hiányzót a saját forrásából számolja újra. <span class="text-nowrap">(app/Http/Controllers/UnreadCountsController.php:27)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query messages [unread_recipient_id-index]</code> <em>(miss esetén)</em><span class="doc-op-note">A user olvasatlan üzeneteinek kulcsai a ritka (sparse) GSI-ból: a számláló újraszámolásához / az olvasottra jelöléshez, scan nélkül. <span class="text-nowrap">(app/Services/ChatService.php:276)</span></span></li>
<li><strong>Redis</strong> <code>GET matched_user_ids:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A user matchelt partnereinek ID-listája a cache-ből (10 perc); miss esetén DynamoDB <code>Query matches</code>. <span class="text-nowrap">(app/Models/DynamoUserMatch.php:170)</span></span></li>
<li><strong>Redis</strong> <code>SETEX chat:unread_count:{id}</code> <em>(miss esetén)</em> <em>(fő Redis)</em><span class="doc-op-note">A számláló kiírása a DynamoDB GSI-ból újraszámolt értékkel (rövid lejárattal). <span class="text-nowrap">(app/Services/ChatService.php:255)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query notifications</code> <em>(miss esetén)</em><span class="doc-op-note">A user értesítéseinek lekérdezése (legújabb elöl, lejártak kiszűrve): a számláló, a harang-legördülő és a "látottra jelölés" ebből dolgozik. <span class="text-nowrap">(app/Services/UserNotificationService.php:185)</span></span></li>
<li><strong>Redis</strong> <code>SETEX notifications:unread_count:{id}</code> <em>(miss esetén)</em> <em>(fő Redis)</em><span class="doc-op-note">A számláló kiírása a már beolvasott értesítés-lapból / újraszámolás után, hogy a következő kérdezés ne olvasson újra DynamoDB-t. <span class="text-nowrap">(app/Services/UserNotificationService.php:220)</span></span></li>
</ol>
<h3 id="grp-match">Matchek, felfedezés, QR-meghívó, biztonság, helyzet</h3>
<p>Ismerkedés: felfedezés a közelben, match/unmatch, QR-meghívó, letiltás és bejelentés, valamint a user helyzetének (GPS) rögzítése.</p>
<h4 id="r-get-discover">GET /discover <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Felfedezés oldal (HTML); a kártyákat a JS tölti a <code>/discover/list</code>-ről.</p>
<ul>
<li><strong>Controller:</strong> <code>DiscoverController&#64;index</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 3 miss esetén / 3 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/email/verify</code><br><span class="text-muted small">pl. <code>test_an_unverified_user_is_redirected_to_the_verification_notice_from_authenticated_pages</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p>Az 1. ágnak nincs útvonal-specifikus DB-, Redis- vagy DynamoDB-művelete (csak a közös rétegek futnak).</p>
<h4 id="r-get-discover-list">GET /discover/list <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Közeli (100 km) userek profilja, akikkel még nincs match és akiket még nem lájkoltál (PostGIS-keresés, blokkolt userek kiszűrve).</p>
<ul>
<li><strong>Controller:</strong> <code>DiscoverController&#64;list</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:30,1,discover</code></li>
<li><strong>Mérés:</strong> 18 kérés, 14 teszt, 6 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2, PostgreSQL 1, Redis 6 (4 írás), DynamoDB 2, throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1, PostgreSQL 1, Redis 2 (1 írás), throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 5 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>PostgreSQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 24 miss esetén / 9 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_a_candidate_within_100km_is_included_and_a_far_one_is_excluded</code> · 9 kérés</span></td>
<td>2 / 1</td>
<td>1</td>
<td>6 / 2</td>
<td>2 / 0</td>
<td>–</td>
<td>4</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_a_candidate_not_matching_my_looking_for_preference_is_excluded</code> · 2 kérés</span></td>
<td>2 / 1</td>
<td>1</td>
<td>6 / 2</td>
<td>2 / 0</td>
<td>–</td>
<td>4</td>
<td>+MySQL <code>SELECT users ⨝ profiles WHERE suspended_at IS NULL AND gender IS NOT …</code>; −MySQL <code>SELECT users ⨝ profiles WHERE suspended_at IS NULL AND gender IS NOT …</code></td>
</tr>
<tr>
<td>3</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_excluded_user_lists_are_read_from_the_cache_in_one_batch</code> · 4 kérés</span></td>
<td>1 / 0</td>
<td>1</td>
<td>4 / 1</td>
<td>2 / 0</td>
<td>–</td>
<td>3</td>
<td>−MySQL <code>SELECT users ⨝ profiles WHERE suspended_at IS NULL AND gender IS NOT …</code>; −Redis <code>SETEX discover_shown_candidates:{id}</code></td>
</tr>
<tr>
<td>4</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_a_new_match_and_an_unmatch_show_up_immediately_despite_the_cache</code></span></td>
<td>1</td>
<td>1</td>
<td>4 / 2</td>
<td>2 / 0</td>
<td>–</td>
<td>3</td>
<td>+Redis <code>MGET matched_user_ids:{id}, liked_user_ids:{id} (×2)</code>; −Redis <code>MGET matched_user_ids:{id}, liked_user_ids:{id}, user_blocks:{id} (×3)</code></td>
</tr>
<tr>
<td>5</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_an_already_liked_candidate_is_excluded_until_the_like_expires</code></span></td>
<td>1</td>
<td>1</td>
<td>3 / 2</td>
<td>1 / 0</td>
<td>–</td>
<td>2</td>
<td>+Redis <code>MGET liked_user_ids:{id}</code>; −Redis <code>MGET matched_user_ids:{id}, liked_user_ids:{id}, user_blocks:{id} (×3)</code></td>
</tr>
<tr>
<td>6</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_user_without_a_location_gets_an_empty_list</code></span></td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>MGET matched_user_ids:{id}, liked_user_ids:{id}, user_blocks:{id} (×3)</code>; −MySQL <code>SELECT users ⨝ profiles WHERE suspended_at IS NULL AND gender IS NOT …</code>; −Redis <code>SETEX discover_shown_candidates:{id}</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:discover:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>PostgreSQL</strong> <code>SELECT user_locations ⨝ LATERAL WHERE user_id &lt;&gt; user_id AND updated_at &gt;= ? AND ST_DWithin(geo, geo, ?) LIMIT ?</code><span class="doc-op-note">A közeli userek keresése: a saját ponttól a beállított sugáron belüli, friss pozíciójú userek (PostGIS ST_DWithin, legközelebbiek elöl, korlátozott darabszám). <span class="text-nowrap">(app/Services/UserLocationService.php:284)</span></span></li>
<li><strong>Redis</strong> <code>MGET matched_user_ids:{id}, liked_user_ids:{id}, user_blocks:{id} (×3)</code><span class="doc-op-note">A Discover kizáró listái (matchelt, lájkolt, letiltott userek) egy körben a memóba (<code>DiscoverService::candidates()</code>); a hiányzót a saját forrása tölti. <span class="text-nowrap">(app/Services/DiscoverService.php:72)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query matches</code> <em>(miss esetén)</em><span class="doc-op-note">A user matchei az adatexporthoz. <span class="text-nowrap">(app/Models/DynamoUserMatch.php:174)</span></span></li>
<li><strong>Redis</strong> <code>SETEX matched_user_ids:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A matchelt ID-lista cache-be írása a DynamoDB-lekérdezés után. <span class="text-nowrap">(app/Models/DynamoUserMatch.php:170)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query likes</code> <em>(miss esetén)</em><span class="doc-op-note">A user leadott lájkjainak beolvasása (csak <code>liked_user_id</code> és <code>expires_at</code>), a lejártak kihagyásával; utána <code>SET (TTL) liked_user_ids:{id}</code>. <span class="text-nowrap">(app/Support/DynamoDbPaginator.php:36)</span></span></li>
<li><strong>Redis</strong> <code>SETEX liked_user_ids:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A lájkolt ID-k cache-be írása (10 perc) a DynamoDB-lekérdezés után. <span class="text-nowrap">(app/Models/DynamoUserLike.php:127)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_blocks WHERE blocker_id = ? OR blocked_id = ?</code> <em>(miss esetén)</em><span class="doc-op-note">A user által letiltott és őt letiltó userek listája (kizárás a felfedezésből és a chatből; exporthoz/törléshez). <span class="text-nowrap">(app/Services/UserSafetyService.php:101)</span></span></li>
<li><strong>Redis</strong> <code>SETEX user_blocks:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A letiltási lista cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Services/UserSafetyService.php:99)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users ⨝ profiles WHERE suspended_at IS NULL AND gender IS NOT NULL AND (looking_for IS NULL OR looking_for = ? OR looking_for = ?) AND id IN (…) AND deleted_at IS NULL LIMIT 200</code><span class="doc-op-note">A közeli userek szűrése a profil-preferenciák szerint (nem, keresett nem; felfüggesztettek nélkül), az avatar-mezőkkel együtt, egy joinnal. <span class="text-nowrap">(app/Services/DiscoverService.php:97)</span></span></li>
<li><strong>Redis</strong> <code>SETEX discover_shown_candidates:{id}</code><span class="doc-op-note">A most mutatott jelöltek ID-listájának mentése (15 perc), hogy a lájk ne kérdezze újra a PostgreSQL-t. <span class="text-nowrap">(app/Services/DiscoverService.php:148)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT users ⨝ profiles WHERE suspended_at IS NULL AND gender IS NOT NULL AND gender = ? AND (looking_for IS NULL OR looking_for = ? OR looking_for = ?) AND id IN (…) AND deleted_at IS NULL LIMIT 200</code> <em>(ág: #2)</em><span class="doc-op-note">A közeli userek szűrése a profil-preferenciák szerint (nem, keresett nem; felfüggesztettek nélkül), az avatar-mezőkkel együtt, egy joinnal. <span class="text-nowrap">(app/Services/DiscoverService.php:97)</span></span></li>
<li><strong>Redis</strong> <code>MGET matched_user_ids:{id}, liked_user_ids:{id} (×2)</code> <em>(ág: #4)</em><span class="doc-op-note">A Discover kizáró listái (matchelt, lájkolt, letiltott userek) egy körben a memóba (<code>DiscoverService::candidates()</code>); a hiányzót a saját forrása tölti. <span class="text-nowrap">(app/Services/DiscoverService.php:72)</span></span></li>
<li><strong>Redis</strong> <code>MGET liked_user_ids:{id}</code> <em>(ág: #5)</em><span class="doc-op-note">A Discover kizáró listái (matchelt, lájkolt, letiltott userek) egy körben a memóba (<code>DiscoverService::candidates()</code>); a hiányzót a saját forrása tölti. <span class="text-nowrap">(app/Services/DiscoverService.php:72)</span></span></li>
</ul>
<h4 id="r-post-location">POST /location <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A böngésző helyzetének mentése (PostgreSQL/PostGIS), legfeljebb a minimális időközönként.</p>
<ul>
<li><strong>Controller:</strong> <code>LocationController&#64;update</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:12,1,location</code></li>
<li><strong>Gyakoriság:</strong> 5 percenként, helymeghatározási engedéllyel, bejelentkezett oldalakon</li>
<li><strong>Mérés:</strong> 19 kérés, 6 teszt, 4 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> PostgreSQL 2 (1 írás), Redis 2 (1 írás), throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> PostgreSQL 2 (1 írás), Redis 2 (1 írás), throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>PostgreSQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 14 miss esetén / 8 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_authenticated_user_can_submit_a_location</code> · 3 kérés</span></td>
<td>–</td>
<td>2</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_a_second_submission_within_the_minimum_interval_is_a_no_op</code> · 12 kérés</span></td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−PostgreSQL <code>SELECT user_locations WHERE user_id = ? LIMIT 1</code>; −PostgreSQL <code>INSERT user_locations ON CONFLICT</code>; −Redis <code>SETEX user_location:last:{id}</code></td>
</tr>
<tr>
<td>3</td>
<td>validációs hiba (422), túl sok kérés (429)<br><span class="text-muted small">pl. <code>test_it_rejects_out_of_range_coordinates</code> · 3 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET user_location:last:{id}</code>; −PostgreSQL <code>SELECT user_locations WHERE user_id = ? LIMIT 1</code>; −PostgreSQL <code>INSERT user_locations ON CONFLICT</code>; −Redis <code>SETEX user_location:last:{id}</code></td>
</tr>
<tr>
<td>4</td>
<td>nincs hitelesítve (401)<br><span class="text-muted small">pl. <code>test_guest_cannot_submit_a_location</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>EVAL throttle:location:{u|ip}{id} [INCR+EXPIRE]</code>; −Redis <code>GET user_location:last:{id}</code>; −PostgreSQL <code>SELECT user_locations WHERE user_id = ? LIMIT 1</code>; −PostgreSQL <code>INSERT user_locations ON CONFLICT</code>; … (+1)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:location:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>GET user_location:last:{id}</code><span class="doc-op-note">A user legutóbb rögzített pozíciója a cache-ből: ebből dönti el a helyzet-heartbeat, kell-e PostgreSQL-írás, és ebből tudja a Felfedezés a saját pozíciót. <span class="text-nowrap">(app/Services/UserLocationService.php:181)</span></span></li>
<li><strong>PostgreSQL</strong> <code>SELECT user_locations WHERE user_id = ? LIMIT 1</code><span class="doc-op-note">A legutóbb rögzített pozíció beolvasása, ha nincs a cache-ben (<code>UserLocationService::lastRecorded()</code>). <span class="text-nowrap">(app/Services/UserLocationService.php:189)</span></span></li>
<li><strong>PostgreSQL</strong> <code>INSERT user_locations ON CONFLICT</code><span class="doc-op-note">A user utolsó ismert pozíciójának mentése/frissítése (INSERT ... ON CONFLICT DO UPDATE): ebből számol a felfedezés és a match-távolság. <span class="text-nowrap">(app/Services/UserLocationService.php:78)</span></span></li>
<li><strong>Redis</strong> <code>SETEX user_location:last:{id}</code><span class="doc-op-note">A legutóbb rögzített pozíció cache-be írása (PostgreSQL-írás vagy -olvasás után). <span class="text-nowrap">(app/Services/UserLocationService.php:218)</span></span></li>
</ol>
<h4 id="r-get-location-cities">GET /location/cities <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Platinum kézi helyzet: az ország városlistája (statikus lista, adatbázis nélkül).</p>
<ul>
<li><strong>Controller:</strong> <code>LocationController&#64;cities</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:60,1,location-cities</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 13 miss esetén / 5 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), validációs hiba (422)<br><span class="text-muted small">pl. <code>test_the_city_list_of_a_supported_country_is_returned</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:location-cities:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
</ol>
<h4 id="r-delete-location-manual">DELETE /location/manual <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Platinum kézi helyzet törlése (vissza a böngésző által küldött helyzetre).</p>
<ul>
<li><strong>Controller:</strong> <code>LocationController&#64;clearManual</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,10,location-manual</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> PostgreSQL 1 (1 írás), Redis 1 (1 írás), throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> PostgreSQL 1 (1 írás), Redis 1 (1 írás), throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>PostgreSQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 0 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 15 miss esetén / 7 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/notifications</code><br><span class="text-muted small">pl. <code>test_resetting_removes_the_manual_location</code></span></td>
<td>–</td>
<td>1</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:location-manual:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>PostgreSQL</strong> <code>DELETE user_locations WHERE user_id = ? AND is_manual = ?</code><span class="doc-op-note">A kézi (Platinum) helyzet törlése. <span class="text-nowrap">(app/Services/UserLocationService.php:133)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_location:last:{id}</code><span class="doc-op-note">A legutóbb rögzített pozíció cache-ének törlése (kézi helyzet törlésekor vagy a helyadatok törlésénél). <span class="text-nowrap">(app/Services/UserLocationService.php:134)</span></span></li>
</ol>
<h4 id="r-post-location-manual">POST /location/manual <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Platinum kézi helyzet beállítása egy kiválasztott városra.</p>
<ul>
<li><strong>Controller:</strong> <code>LocationController&#64;setManual</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,10,location-manual</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2, PostgreSQL 1 (1 írás), Redis 1 (1 írás), throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2, PostgreSQL 1 (1 írás), Redis 1 (1 írás), throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 5 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>PostgreSQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 0 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 17 miss esetén / 9 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/notifications</code><br><span class="text-muted small">pl. <code>test_a_platinum_user_can_set_a_city_as_their_location</code></span></td>
<td>2</td>
<td>1</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_an_unknown_city_is_rejected</code></span></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−PostgreSQL <code>INSERT user_locations ON CONFLICT</code>; −Redis <code>SETEX user_location:last:{id}</code></td>
</tr>
<tr>
<td>3</td>
<td>tiltott (403)<br><span class="text-muted small">pl. <code>test_a_non_platinum_user_cannot_set_a_city_as_their_location</code></span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −PostgreSQL <code>INSERT user_locations ON CONFLICT</code>; −Redis <code>SETEX user_location:last:{id}</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:location-manual:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:76)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscription_items WHERE subscription_id IN (…)</code><span class="doc-op-note">Az előfizetés tételeinek (Stripe price azonosítók) beolvasása: ebből derül ki, melyik csomagon van a user. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:76)</span></span></li>
<li><strong>PostgreSQL</strong> <code>INSERT user_locations ON CONFLICT</code><span class="doc-op-note">A user utolsó ismert pozíciójának mentése/frissítése (INSERT ... ON CONFLICT DO UPDATE): ebből számol a felfedezés és a match-távolság. <span class="text-nowrap">(app/Services/UserLocationService.php:109)</span></span></li>
<li><strong>Redis</strong> <code>SETEX user_location:last:{id}</code><span class="doc-op-note">A legutóbb rögzített pozíció cache-be írása (PostgreSQL-írás vagy -olvasás után). <span class="text-nowrap">(app/Services/UserLocationService.php:218)</span></span></li>
</ol>
<h4 id="r-post-match-matcheduser">POST /match/{matchedUser} <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Lájk a Felfedezésből (vagy a matchlistából). Előtte: havi match-kvóta, jelölt-ellenőrzés (profil-preferencia és körzet; ha a jelölt az utolsó listában szerepelt, PostgreSQL nélkül), letiltás és korlátozás. Ha a másik fél már lájkolta a usert, a match mindkét irányban létrejön, „új match” értesítéssel; különben csak a lájk kerül a <code>likes</code> táblába.</p>
<ul>
<li><strong>Controller:</strong> <code>MatchController&#64;store</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:30,1,match</code></li>
<li><strong>Mérés:</strong> 21 kérés, 19 teszt, 10 ág (további 1 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 6, PostgreSQL 1, Redis 20 (12 írás), DynamoDB 5 (3 írás), throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2, PostgreSQL 1, Redis 13 (7 írás), DynamoDB 4 (3 írás), throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 7 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>PostgreSQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 39 miss esetén / 25 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), átirányítás (302) → <code>/chat</code><br><span class="text-muted small">pl. <code>test_the_first_like_only_records_a_like_and_the_reciprocal_like_creates_the_match_in_both_directions</code> · 2 kérés</span></td>
<td>6 / 2</td>
<td>1</td>
<td>20 / 13</td>
<td>5 / 4</td>
<td>–</td>
<td>15</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200), átirányítás (302) → <code>/chat</code><br><span class="text-muted small">pl. <code>test_a_platinum_user_can_match_near_their_manually_chosen_city</code> · 3 kérés</span></td>
<td>5 / 2</td>
<td>1</td>
<td>11 / 7</td>
<td>3 / 2</td>
<td>–</td>
<td>7</td>
<td>−Redis <code>GET auth_user:{id}</code>; −DynamoDB <code>TransactWriteItems (Put:matches ×2)</code>; −Redis <code>PIPELINE [DEL matched_user_ids:{id} ×2]</code>; −Redis <code>PIPELINE [EVAL presence:watchable:{id} ×2]</code>; … (+4)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/chat</code>, validációs hiba (422)<br><span class="text-muted small">pl. <code>test_it_blocks_creating_a_match_once_the_monthly_limit_is_reached</code> · 2 kérés</span></td>
<td>4 / 2</td>
<td>1</td>
<td>10 / 6</td>
<td>1 / 0</td>
<td>–</td>
<td>5</td>
<td>−DynamoDB <code>PutItem likes (feltételes)</code>; −Redis <code>DEL liked_user_ids:{id}</code>; −DynamoDB <code>GetItem likes (erősen konzisztens)</code>; −Redis <code>GET auth_user:{id}</code>; … (+7)</td>
</tr>
<tr>
<td>4</td>
<td>átirányítás (302) → <code>/chat</code>, ütközés (409)<br><span class="text-muted small">pl. <code>test_matching_again_with_an_already_matched_user_shows_an_info_message</code> · 2 kérés</span></td>
<td>3 / 2</td>
<td>1</td>
<td>6 / 3</td>
<td>1 / 0</td>
<td>–</td>
<td>2</td>
<td>−Redis <code>EVAL matches_count:{id}:{hónap} [SETEX, ha nincs (add)]</code>; −Redis <code>INCRBY matches_count:{id}:{hónap}</code>; −Redis <code>GET subscription_plan:default:{id}</code>; −DynamoDB <code>PutItem likes (feltételes)</code>; … (+10)</td>
</tr>
<tr>
<td>5</td>
<td>átirányítás (302) → <code>/chat</code>, tiltott (403)<br><span class="text-muted small">pl. <code>test_matching_a_blocked_user_shows_an_error</code> · 2 kérés</span></td>
<td>2 / 1</td>
<td>1</td>
<td>4 / 2</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>−MySQL <code>SELECT EXISTS users WHERE id IN (…) AND restricted_at IS NOT NULL AND…</code>; −Redis <code>GET matched_user_ids:{id}</code>; −Redis <code>EVAL matches_count:{id}:{hónap} [SETEX, ha nincs (add)]</code>; −Redis <code>INCRBY matches_count:{id}:{hónap}</code>; … (+12)</td>
</tr>
<tr>
<td>6</td>
<td>átirányítás (302) → <code>/chat</code>, validációs hiba (422)<br><span class="text-muted small">pl. <code>test_matching_with_yourself_is_rejected_with_a_friendly_message</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT EXISTS users ⨝ profiles WHERE suspended_at IS NULL AND gender …</code>; −Redis <code>GET discover_shown_candidates:{id}</code>; −PostgreSQL <code>SELECT EXISTS user_locations ⨝ user_locations WHERE user_id = ? AND u…</code>; −Redis <code>GET user_blocks:{id}</code>; … (+16)</td>
</tr>
<tr>
<td>7</td>
<td>tiltott (403)<br><span class="text-muted small">pl. <code>test_matching_a_restricted_user_via_json_returns_403</code></span></td>
<td>3 / 2</td>
<td>1</td>
<td>4 / 2</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>−Redis <code>GET matched_user_ids:{id}</code>; −Redis <code>EVAL matches_count:{id}:{hónap} [SETEX, ha nincs (add)]</code>; −Redis <code>INCRBY matches_count:{id}:{hónap}</code>; −Redis <code>GET subscription_plan:default:{id}</code>; … (+11)</td>
</tr>
<tr>
<td>8</td>
<td>tiltott (403)<br><span class="text-muted small">pl. <code>test_matching_a_user_outside_the_discover_radius_via_json_returns_403</code> · 2 kérés</span></td>
<td>2</td>
<td>1</td>
<td>2 / 1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+MySQL <code>SELECT EXISTS users WHERE id = ? AND deleted_at IS NULL</code>; −Redis <code>GET user_blocks:{id}</code>; −MySQL <code>SELECT EXISTS users WHERE id IN (…) AND restricted_at IS NOT NULL AND…</code>; −Redis <code>GET matched_user_ids:{id}</code>; −Redis <code>EVAL matches_count:{id}:{hónap} [SETEX, ha nincs (add)]</code>; … (+13)</td>
</tr>
<tr>
<td>9</td>
<td>tiltott (403), nem található (404)<br><span class="text-muted small">pl. <code>test_it_returns_404_for_a_non_existent_target_user</code> · 3 kérés</span></td>
<td>2</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+MySQL <code>SELECT EXISTS users WHERE id = ? AND deleted_at IS NULL</code>; −Redis <code>GET discover_shown_candidates:{id}</code>; −PostgreSQL <code>SELECT EXISTS user_locations ⨝ user_locations WHERE user_id = ? AND u…</code>; −Redis <code>GET user_blocks:{id}</code>; −MySQL <code>SELECT EXISTS users WHERE id IN (…) AND restricted_at IS NOT NULL AND…</code>; … (+15)</td>
</tr>
<tr>
<td>10</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_a_guest_is_redirected_to_login</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>EVAL throttle:match:{u|ip}{id} [INCR+EXPIRE]</code>; −MySQL <code>SELECT EXISTS users ⨝ profiles WHERE suspended_at IS NULL AND gender …</code>; −Redis <code>GET discover_shown_candidates:{id}</code>; −PostgreSQL <code>SELECT EXISTS user_locations ⨝ user_locations WHERE user_id = ? AND u…</code>; … (+17)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:match:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS users ⨝ profiles WHERE suspended_at IS NULL AND gender IS NOT NULL AND (looking_for IS NULL OR looking_for = ? OR looking_for = ?) AND id = ? AND deleted_at IS NULL</code><span class="doc-op-note">Jelölt-ellenőrzés a lájk előtt (<code>DiscoverService::isCandidate()</code>): a másik user nincs felfüggesztve, és a két profil keresési preferenciája illeszkedik. <span class="text-nowrap">(app/Services/DiscoverService.php:121)</span></span></li>
<li><strong>Redis</strong> <code>GET discover_shown_candidates:{id}</code><span class="doc-op-note">A Felfedezés-listában utoljára mutatott jelöltek (15 perc): ha a lájkolt user köztük volt, a körzet-ellenőrzés PostgreSQL nélkül megvan. <span class="text-nowrap">(app/Services/DiscoverService.php:125)</span></span></li>
<li><strong>PostgreSQL</strong> <code>SELECT EXISTS user_locations ⨝ user_locations WHERE user_id = ? AND updated_at &gt;= ? AND ST_DWithin(geo, geo, ?)</code><span class="doc-op-note">Körzet-ellenőrzés: a két user friss pozíciója a beállított sugáron belül van-e (<code>ST_DWithin</code>), pl. a lájk/match vagy a bejelentés jogosultságához. <span class="text-nowrap">(app/Services/UserLocationService.php:338)</span></span></li>
<li><strong>Redis</strong> <code>GET user_blocks:{id}</code><span class="doc-op-note">A user által letiltott és őt letiltó userek ID-listája a cache-ből: a chat, a match és a felfedezés ebből zárja ki a letiltottakat. <span class="text-nowrap">(app/Services/UserSafetyService.php:99)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_blocks WHERE blocker_id = ? OR blocked_id = ?</code> <em>(miss esetén)</em><span class="doc-op-note">A user által letiltott és őt letiltó userek listája (kizárás a felfedezésből és a chatből; exporthoz/törléshez). <span class="text-nowrap">(app/Services/UserSafetyService.php:101)</span></span></li>
<li><strong>Redis</strong> <code>SETEX user_blocks:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A letiltási lista cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Services/UserSafetyService.php:99)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS users WHERE id IN (…) AND restricted_at IS NOT NULL AND deleted_at IS NULL</code><span class="doc-op-note">Annak ellenőrzése, hogy a match két szereplője közül bármelyik korlátozott-e (restricted_at): jogosultsági döntés, ezért friss SQL, nem cache. <span class="text-nowrap">(app/Services/UserSafetyService.php:256)</span></span></li>
<li><strong>Redis</strong> <code>GET matched_user_ids:{id}</code><span class="doc-op-note">A user matchelt partnereinek ID-listája a cache-ből (10 perc); miss esetén DynamoDB <code>Query matches</code>. <span class="text-nowrap">(app/Models/DynamoUserMatch.php:170)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query matches</code> <em>(miss esetén)</em><span class="doc-op-note">A user matchei az adatexporthoz. <span class="text-nowrap">(app/Models/DynamoUserMatch.php:174)</span></span></li>
<li><strong>Redis</strong> <code>SETEX matched_user_ids:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A matchelt ID-lista cache-be írása a DynamoDB-lekérdezés után. <span class="text-nowrap">(app/Models/DynamoUserMatch.php:170)</span></span></li>
<li><strong>Redis</strong> <code>EVAL matches_count:{id}:{hónap} [SETEX, ha nincs (add)]</code><span class="doc-op-note">A havi match-kvóta számlálójának létrehozása lejárattal, ha még nincs (<code>Cache::add</code>, Lua): az atomi növelés előfeltétele. <span class="text-nowrap">(app/Support/AtomicCounter.php:32)</span></span></li>
<li><strong>Redis</strong> <code>INCRBY matches_count:{id}:{hónap}</code><span class="doc-op-note">A havi match-kvóta atomi növelése; ha a csomag limitjét túllépi, a lájk elutasításra kerül (és visszacsökken). <span class="text-nowrap">(app/Support/AtomicCounter.php:34)</span></span></li>
<li><strong>Redis</strong> <code>GET subscription_plan:default:{id}</code><span class="doc-op-note">A user csomagja a cache-ből (<code>SubscriptionPlan::cachedForUser()</code>): a lájk-, QR-keret és a Platinum kézi helyzet ebből dönt, nem az előfizetés-sorokból. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:100)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code> <em>(miss esetén)</em><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:76)</span></span></li>
<li><strong>Redis</strong> <code>SETEX subscription_plan:default:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A csomag cache-be írása (legfeljebb 1 nap, a lemondott/próbaidős előfizetés végénél nem tovább). <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:114)</span></span></li>
<li><strong>DynamoDB</strong> <code>PutItem likes (feltételes)</code><span class="doc-op-note">A lájk rögzítése (feltételes írás: ha már létezik, nem írja felül; TTL-lel lejár). <span class="text-nowrap">(app/Models/DynamoUserLike.php:71)</span></span></li>
<li><strong>Redis</strong> <code>DEL liked_user_ids:{id}</code><span class="doc-op-note">A user lájk-listájának cache-törlése (új lájk, unmatch vagy letiltás után), hogy a Felfedezés frissen töltse be. <span class="text-nowrap">(app/Support/BatchedCacheForget.php:30)</span></span></li>
<li><strong>DynamoDB</strong> <code>GetItem likes (erősen konzisztens)</code><span class="doc-op-note">A viszont-lájk ellenőrzése: lájkolta-e már a másik fél a usert (erősen konzisztens olvasás, hogy egy épp most leadott lájk is látsszon). Ha igen, létrejön a match. <span class="text-nowrap">(app/Models/DynamoUserLike.php:104)</span></span></li>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Models/User.php:253)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code> <em>(miss esetén)</em><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(app/Models/User.php:263)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Models/User.php:267)</span></span></li>
<li><strong>DynamoDB</strong> <code>TransactWriteItems (Put:matches ×2)</code><span class="doc-op-note">A match létrehozása mindkét irányban (A→B és B→A sor) egy tranzakcióban: vagy mindkét sor létrejön, vagy egyik sem. <span class="text-nowrap">(app/Services/MatchesService.php:210)</span></span></li>
<li><strong>Redis</strong> <code>PIPELINE [DEL matched_user_ids:{id} ×2]</code><span class="doc-op-note">A két fél matchelt-ID-listájának cache-törlése egy körben (<code>App\Support\BatchedCacheForget</code>). <span class="text-nowrap">(app/Support/BatchedCacheForget.php:37)</span></span></li>
<li><strong>Redis</strong> <code>PIPELINE [EVAL presence:watchable:{id} ×2]</code> <em>(realtime Redis)</em><span class="doc-op-note">Új match után a két user felvétele egymás figyelhető userei közé, egy pipeline-ban (<code>PresenceService::grantMutualWatch()</code>). <span class="text-nowrap">(app/Services/PresenceService.php:165)</span></span></li>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Models/User.php:253)</span></span></li>
<li><strong>DynamoDB</strong> <code>BatchWriteItem notifications (1 elem)</code><span class="doc-op-note">Az értesítések mentése egy BatchWriteItem-ben (25 elem/hívás) - több címzett (új match mindkét félnek, broadcast-lap) esetén. <span class="text-nowrap">(app/Support/DynamoBatchWrite.php:85)</span></span></li>
<li><strong>Redis</strong> <code>MGET user_region:{id}</code><span class="doc-op-note">A partner(ek) kiszolgáló régiója a cache-ből: ebből dől el, melyik régió Redisébe/DynamoDB-jébe kerül az esemény (többrégiós útválasztás). <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_regions WHERE user_id IN (…)</code> <em>(miss esetén)</em><span class="doc-op-note">A cache-ből hiányzó régió-sor(ok) betöltése (<code>UserRegion::cachedMany()</code>), utána cache-be írás. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:67)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX user_region:{id}]</code> <em>(miss esetén)</em><span class="doc-op-note">A régió-sor cache-be írása a MySQL-olvasás után. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:70)</span></span></li>
<li><strong>Redis</strong> <code>DEL notifications:unread_count:{id}</code> <em>(fő Redis)</em><span class="doc-op-note">A számláló eldobása, mert új értesítés érkezett vagy értesítések olvasottra lettek jelölve. <span class="text-nowrap">(app/Services/UserNotificationService.php:135)</span></span></li>
<li><strong>Redis</strong> <code>PIPELINE [PUBLISH notify:user:{id}]</code> <em>(realtime Redis)</em><span class="doc-op-note">„Új értesítés” esemény a címzett(ek) pub/sub csatornájára, egy pipeline-ban (<code>UserNotificationService::deliver()</code>); a 0 feliratkozós címzettnek push megy. <span class="text-nowrap">(app/Services/UserNotificationService.php:142)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT subscription_items WHERE subscription_id IN (…)</code> <em>(miss esetén)</em> <em>(ág: #2)</em><span class="doc-op-note">Az előfizetés tételeinek (Stripe price azonosítók) beolvasása: ebből derül ki, melyik csomagon van a user. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:76)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS users WHERE id = ? AND deleted_at IS NULL</code> <em>(ág: #8, #9)</em><span class="doc-op-note">Létezik-e a lájkolt user - csak az elutasító ágban fut, hogy a nem létező ID 404-et kapjon (a sikeres lájk nem olvas users-sort). <span class="text-nowrap">(app/Http/Controllers/MatchController.php:91)</span></span></li>
</ul>
<h4 id="r-post-match-matcheduser-unmatch">POST /match/{matchedUser}/unmatch <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Match megszüntetése (a másik fél letiltása nélkül).</p>
<ul>
<li><strong>Controller:</strong> <code>MatchController&#64;unmatch</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:30,1,match</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 3 (3 írás), DynamoDB 7 (4 írás), Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1, Redis 3 (3 írás), DynamoDB 7 (4 írás), Queue 2, throttle 1 Redis, workerben 4</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 26 miss esetén / 18 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/matches</code><br><span class="text-muted small">pl. <code>test_unmatching_dissolves_the_match_in_both_directions</code> · 2 kérés</span></td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>7</td>
<td>2</td>
<td>7</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:match:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code> <em>(útvonal-paraméter)</em><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(route model binding)</span></span></li>
<li><strong>DynamoDB</strong> <code>GetItem matches (erősen konzisztens)</code><span class="doc-op-note">A match-sor beolvasása a (user, másik user) párra: ebből derül ki a beszélgetés azonosítója és régiója, és hogy a két user egyáltalán matchelt-e (jogosultság-ellenőrzés). <span class="text-nowrap">(app/Models/DynamoUserMatch.php:144)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query messages</code><span class="doc-op-note">A beszélgetés (match_id partíció) legutóbbi üzeneteinek lekérdezése, időrendben - egyetlen olcsó Query. <span class="text-nowrap">(app/Models/DynamoMessage.php:142)</span></span></li>
<li><strong>DynamoDB</strong> <code>DeleteItem matches</code><span class="doc-op-note">A match mindkét oldali sorának törlése (unmatch). <span class="text-nowrap">(app/Models/DynamoUserMatch.php:148)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>DynamoDB</strong> <code>GetItem matches (erősen konzisztens)</code><span class="doc-op-note">A match-sor beolvasása a (user, másik user) párra: ebből derül ki a beszélgetés azonosítója és régiója, és hogy a két user egyáltalán matchelt-e (jogosultság-ellenőrzés). <span class="text-nowrap">(app/Models/DynamoUserMatch.php:151)</span></span></li>
<li><strong>DynamoDB</strong> <code>DeleteItem matches</code><span class="doc-op-note">A match mindkét oldali sorának törlése (unmatch). <span class="text-nowrap">(app/Models/DynamoUserMatch.php:151)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>DynamoDB</strong> <code>DeleteItem likes</code> ×2<span class="doc-op-note">A lájk törlése (unmatch vagy letiltás után a pár lájkjai is törlődnek, hogy egy új lájk ne hozza vissza azonnal a matchet). <span class="text-nowrap">(app/Models/DynamoUserLike.php:204)</span></span></li>
<li><strong>Redis</strong> <code>PIPELINE [DEL liked_user_ids:{id} ×2]</code><span class="doc-op-note">A két fél lájk-listájának cache-törlése egy körben (<code>App\Support\BatchedCacheForget</code>). <span class="text-nowrap">(app/Support/BatchedCacheForget.php:37)</span></span></li>
<li><strong>Redis</strong> <code>PIPELINE [DEL matched_user_ids:{id} ×2]</code><span class="doc-op-note">A két fél matchelt-ID-listájának cache-törlése egy körben (<code>App\Support\BatchedCacheForget</code>). <span class="text-nowrap">(app/Support/BatchedCacheForget.php:37)</span></span></li>
<li><strong>Redis</strong> <code>PIPELINE [SREM presence:watchable:{id} ×2, PUBLISH presence:events]</code> <em>(realtime Redis)</em><span class="doc-op-note">Unmatch/letiltás után a két user kivétele egymás figyelhető userei közül és a <code>watch_revoked</code> esemény, egy pipeline-ban (<code>PresenceService::revokeMutualWatch()</code>). <span class="text-nowrap">(app/Services/PresenceService.php:182)</span></span></li>
</ol>
<h4 id="r-get-matches">GET /matches <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Matchek oldala (HTML); az adatokat a JS tölti a <code>/matches/list</code>-ről.</p>
<ul>
<li><strong>Controller:</strong> <code>MatchController&#64;index</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 13 miss esetén / 4 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), átirányítás (302) → <code>/email/verify</code><br><span class="text-muted small">pl. <code>test_the_matches_page_renders_the_endpoints_for_the_client</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-get-matches-list">GET /matches/list <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A user matchei részletekkel (ugyanaz az adatforrás, mint a chat-lista).</p>
<ul>
<li><strong>Controller:</strong> <code>MatchController&#64;list</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3, Redis 4 (3 írás), DynamoDB 1</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 1, DynamoDB 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 6 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 20 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_list_returns_only_the_authenticated_users_matches</code></span></td>
<td>3 / 0</td>
<td>–</td>
<td>4 / 1</td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>DynamoDB</strong> <code>Query matches</code><span class="doc-op-note">A user matchei az adatexporthoz. <span class="text-nowrap">(app/Services/MatchesService.php:351)</span></span></li>
<li><strong>Redis</strong> <code>MGET user_suspended_cache:{id}, user_name_cache:{id}, profile:{id}, user_region:{id} (×4)</code><span class="doc-op-note">A matchlista partnereinek felfüggesztés-, név- és profil- (több régiónál régió-) cache-e egy körben a memóba (<code>MatchesService::prefetchMatchedUserCaches()</code>); a lista összerakása a memóból olvas. <span class="text-nowrap">(app/Services/MatchesService.php:525)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id IN (…) AND suspended_at IS NOT NULL AND deleted_at IS NULL</code> <em>(miss esetén)</em><span class="doc-op-note">A cache-ből hiányzó felfüggesztés-állapotok betöltése: a megadott ID-k közül melyik felfüggesztett (<code>User::suspendedAmong()</code>). <span class="text-nowrap">(app/Models/User.php:401)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX user_suspended_cache:{id}]</code> <em>(miss esetén)</em><span class="doc-op-note">A hiányzó felfüggesztés-állapotok cache-be írása (MULTI/EXEC, 1 óra). <span class="text-nowrap">(app/Models/User.php:404)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id IN (…) AND deleted_at IS NULL</code> <em>(miss esetén)</em><span class="doc-op-note">A név-cache-ből hiányzó userek betöltése egy lekérdezéssel (<code>MatchesService::cachedUserNames()</code>), utána cache-be írás. <span class="text-nowrap">(app/Services/MatchesService.php:569)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX user_name_cache:{id}]</code> <em>(miss esetén)</em><span class="doc-op-note">A hiányzó nevek cache-be írása egy körben (MULTI/EXEC). <span class="text-nowrap">(app/Services/MatchesService.php:577)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT profiles WHERE user_id IN (…)</code> <em>(miss esetén)</em><span class="doc-op-note">A cache-ből hiányzó profil(ok) betöltése egy lekérdezéssel (<code>Profile::cachedMany()</code>), utána cache-be írás. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:67)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX profile:{id}]</code> <em>(miss esetén)</em><span class="doc-op-note">A hiányzó profilok cache-be írása egy körben (<code>Cache::putMany</code>, MULTI/EXEC). <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:70)</span></span></li>
</ol>
<h4 id="r-post-matches-mark-seen">POST /matches/mark-seen <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Az „új match” értesítések olvasottra jelölése.</p>
<ul>
<li><strong>Controller:</strong> <code>MatchController&#64;markSeen</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 1 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 2 (1 írás), DynamoDB 2 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 2 (1 írás), DynamoDB 2 (1 írás)</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 16 miss esetén / 8 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_mark_seen_returns_the_new_matches_once_and_clears_their_notifications</code></span></td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>2</td>
<td>–</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_mark_seen_returns_the_new_matches_once_and_clears_their_notifications</code></span></td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>−DynamoDB <code>BatchWriteItem notifications (1 elem)</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>DynamoDB</strong> <code>Query notifications</code><span class="doc-op-note">A user értesítéseinek lekérdezése (legújabb elöl, lejártak kiszűrve): a számláló, a harang-legördülő és a "látottra jelölés" ebből dolgozik. <span class="text-nowrap">(app/Services/UserNotificationService.php:185)</span></span></li>
<li><strong>DynamoDB</strong> <code>BatchWriteItem notifications (1 elem)</code><span class="doc-op-note">Több értesítés törlése egyetlen BatchWriteItem hívásban (25 elem/hívás): az olvasottra/látottra jelölt értesítések eltűnnek a listából. <span class="text-nowrap">(app/Support/DynamoBatchWrite.php:85)</span></span></li>
<li><strong>Redis</strong> <code>SETEX notifications:unread_count:{id}</code> <em>(fő Redis)</em><span class="doc-op-note">A számláló kiírása a már beolvasott értesítés-lapból / újraszámolás után, hogy a következő kérdezés ne olvasson újra DynamoDB-t. <span class="text-nowrap">(app/Services/UserNotificationService.php:300)</span></span></li>
<li><strong>Redis</strong> <code>GET notifications:unread_count:{id}</code> <em>(fő Redis)</em><span class="doc-op-note">Az olvasatlan értesítések száma a cache-ből (a harang-badge ezt kérdezi, rövid időközönként). <span class="text-nowrap">(app/Services/UserNotificationService.php:204)</span></span></li>
</ol>
<h4 id="r-get-qr-accept-qrcode">GET /qr/accept/{qrCode} <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>QR-meghívó megnyitása: megmutatja, ki hívta meg a usert (a kódot nem használja el).</p>
<ul>
<li><strong>Controller:</strong> <code>QrController&#64;show</code></li>
<li><strong>Mérés:</strong> 4 kérés, 4 teszt, 4 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2, Redis 6 (2 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 3</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 5 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 20 miss esetén / 7 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_opening_the_code_shows_the_inviter_without_using_the_code_up</code></span></td>
<td>2 / 0</td>
<td>–</td>
<td>6 / 3</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_accepting_your_own_code_is_rejected_and_keeps_the_code_usable</code></span></td>
<td>–</td>
<td>–</td>
<td>2 / 1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET auth_user:{id}</code>; −Redis <code>MGET profile:{id}</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_opening_an_unknown_code_shows_an_error</code></span></td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+Redis <code>GET QR:{hash}</code>; −Redis <code>GET QR:{token}</code>; −Redis <code>GET auth_user:{id}</code>; −Redis <code>MGET profile:{id}</code></td>
</tr>
<tr>
<td>4</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_a_guest_scanning_the_code_is_sent_to_login_and_the_code_is_kept_pending</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET QR:{token}</code>; −Redis <code>GET auth_user:{id}</code>; −Redis <code>MGET profile:{id}</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET QR:{token}</code><span class="doc-op-note">A QR-token megkeresése: ki a meghívó, és érvényes-e még a kód. <span class="text-nowrap">(app/Services/QrService.php:259)</span></span></li>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Models/User.php:253)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code> <em>(miss esetén)</em><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(app/Models/User.php:263)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Models/User.php:267)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT profiles WHERE user_id IN (…)</code> <em>(miss esetén)</em><span class="doc-op-note">A cache-ből hiányzó profil(ok) betöltése egy lekérdezéssel (<code>Profile::cachedMany()</code>), utána cache-be írás. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:67)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX profile:{id}]</code> <em>(miss esetén)</em><span class="doc-op-note">A hiányzó profilok cache-be írása egy körben (<code>Cache::putMany</code>, MULTI/EXEC). <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:70)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>Redis</strong> <code>GET QR:{hash}</code> <em>(ág: #3)</em><span class="doc-op-note">A QR-kód kulcsának olvasása: kié a meghívó, érvényes-e még. <span class="text-nowrap">(app/Services/QrService.php:259)</span></span></li>
</ul>
<h4 id="r-post-qr-accept-qrcode">POST /qr/accept/{qrCode} <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>QR-meghívó elfogadása: a kód elhasználása és a match létrehozása a meghívóval.</p>
<ul>
<li><strong>Controller:</strong> <code>QrController&#64;accept</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,1,qr-accept</code></li>
<li><strong>Mérés:</strong> 5 kérés, 4 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 5, Redis 20 (14 írás), DynamoDB 2 (2 írás), throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1, Redis 15 (10 írás), DynamoDB 2 (2 írás), throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 8 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 40 miss esetén / 23 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/matches</code><br><span class="text-muted small">pl. <code>test_an_authenticated_user_accepting_a_valid_code_gets_matched_with_the_inviter</code> · 2 kérés</span></td>
<td>5 / 1</td>
<td>–</td>
<td>20 / 15</td>
<td>2</td>
<td>–</td>
<td>16</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_accepting_a_code_once_the_acceptors_monthly_match_limit_is_reached_shows_an_error_and_keeps_the_code</code></span></td>
<td>3 / 1</td>
<td>–</td>
<td>9 / 7</td>
<td>–</td>
<td>–</td>
<td>6</td>
<td>−Redis <code>GET auth_user:{id}</code>; −DynamoDB <code>TransactWriteItems (Put:matches ×2)</code>; −Redis <code>PIPELINE [DEL matched_user_ids:{id} ×2]</code>; −Redis <code>PIPELINE [EVAL presence:watchable:{id} ×2]</code>; … (+5)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_a_code_can_only_be_accepted_once</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>−Redis <code>GET user_blocks:{id}</code>; −MySQL <code>SELECT EXISTS users WHERE id IN (…) AND restricted_at IS NOT NULL AND…</code>; −Redis <code>EVAL matches_count:{id}:{hónap} [SETEX, ha nincs (add)]</code>; −Redis <code>INCRBY matches_count:{id}:{hónap}</code>; … (+10)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:qr-accept:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>Redis</strong> <code>SET qr_accept:{token} NX</code> <em>(fő Redis)</em><span class="doc-op-note">Zár a QR-kódra (<code>SET NX EX</code>), hogy egy kód két egyidejű elfogadása ne hozzon létre két matchet. <span class="text-nowrap">(app/Services/QrService.php:286)</span></span></li>
<li><strong>Redis</strong> <code>GET QR:{token}</code><span class="doc-op-note">A QR-token megkeresése: ki a meghívó, és érvényes-e még a kód. <span class="text-nowrap">(app/Services/QrService.php:259)</span></span></li>
<li><strong>Redis</strong> <code>GET user_blocks:{id}</code><span class="doc-op-note">A user által letiltott és őt letiltó userek ID-listája a cache-ből: a chat, a match és a felfedezés ebből zárja ki a letiltottakat. <span class="text-nowrap">(app/Services/UserSafetyService.php:99)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_blocks WHERE blocker_id = ? OR blocked_id = ?</code> <em>(miss esetén)</em><span class="doc-op-note">A user által letiltott és őt letiltó userek listája (kizárás a felfedezésből és a chatből; exporthoz/törléshez). <span class="text-nowrap">(app/Services/UserSafetyService.php:101)</span></span></li>
<li><strong>Redis</strong> <code>SETEX user_blocks:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A letiltási lista cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Services/UserSafetyService.php:99)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS users WHERE id IN (…) AND restricted_at IS NOT NULL AND deleted_at IS NULL</code><span class="doc-op-note">Annak ellenőrzése, hogy a match két szereplője közül bármelyik korlátozott-e (restricted_at): jogosultsági döntés, ezért friss SQL, nem cache. <span class="text-nowrap">(app/Services/UserSafetyService.php:256)</span></span></li>
<li><strong>Redis</strong> <code>EVAL matches_count:{id}:{hónap} [SETEX, ha nincs (add)]</code><span class="doc-op-note">A havi match-kvóta számlálójának létrehozása lejárattal, ha még nincs (<code>Cache::add</code>, Lua): az atomi növelés előfeltétele. <span class="text-nowrap">(app/Support/AtomicCounter.php:32)</span></span></li>
<li><strong>Redis</strong> <code>INCRBY matches_count:{id}:{hónap}</code><span class="doc-op-note">A havi match-kvóta atomi növelése; ha a csomag limitjét túllépi, a lájk elutasításra kerül (és visszacsökken). <span class="text-nowrap">(app/Support/AtomicCounter.php:34)</span></span></li>
<li><strong>Redis</strong> <code>GET subscription_plan:default:{id}</code><span class="doc-op-note">A user csomagja a cache-ből (<code>SubscriptionPlan::cachedForUser()</code>): a lájk-, QR-keret és a Platinum kézi helyzet ebből dönt, nem az előfizetés-sorokból. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:100)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code> <em>(miss esetén)</em><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:76)</span></span></li>
<li><strong>Redis</strong> <code>SETEX subscription_plan:default:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A csomag cache-be írása (legfeljebb 1 nap, a lemondott/próbaidős előfizetés végénél nem tovább). <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:114)</span></span></li>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Models/User.php:253)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code> <em>(miss esetén)</em><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(app/Models/User.php:263)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Models/User.php:267)</span></span></li>
<li><strong>DynamoDB</strong> <code>TransactWriteItems (Put:matches ×2)</code><span class="doc-op-note">A match létrehozása mindkét irányban (A→B és B→A sor) egy tranzakcióban: vagy mindkét sor létrejön, vagy egyik sem. <span class="text-nowrap">(app/Services/MatchesService.php:210)</span></span></li>
<li><strong>Redis</strong> <code>PIPELINE [DEL matched_user_ids:{id} ×2]</code><span class="doc-op-note">A két fél matchelt-ID-listájának cache-törlése egy körben (<code>App\Support\BatchedCacheForget</code>). <span class="text-nowrap">(app/Support/BatchedCacheForget.php:37)</span></span></li>
<li><strong>Redis</strong> <code>PIPELINE [EVAL presence:watchable:{id} ×2]</code> <em>(realtime Redis)</em><span class="doc-op-note">Új match után a két user felvétele egymás figyelhető userei közé, egy pipeline-ban (<code>PresenceService::grantMutualWatch()</code>). <span class="text-nowrap">(app/Services/PresenceService.php:165)</span></span></li>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Models/User.php:253)</span></span></li>
<li><strong>DynamoDB</strong> <code>BatchWriteItem notifications (2 elem)</code><span class="doc-op-note">Az értesítések mentése egy BatchWriteItem-ben (25 elem/hívás) - több címzett (új match mindkét félnek, broadcast-lap) esetén. <span class="text-nowrap">(app/Support/DynamoBatchWrite.php:85)</span></span></li>
<li><strong>Redis</strong> <code>MGET user_region:{id} (×2)</code><span class="doc-op-note">A címzettek kiszolgáló régiója egy körben (többrégiós útválasztás; csak <code>APP_REGION</code> mellett). <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_regions WHERE user_id IN (…)</code> <em>(miss esetén)</em><span class="doc-op-note">A cache-ből hiányzó régió-sor(ok) betöltése (<code>UserRegion::cachedMany()</code>), utána cache-be írás. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:67)</span></span></li>
<li><strong>Redis</strong> <code>TRANSACTION [SETEX user_region:{id} ×2]</code> <em>(miss esetén)</em><span class="doc-op-note">A hiányzó régió-sorok cache-be írása egy körben (MULTI/EXEC). <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:70)</span></span></li>
<li><strong>Redis</strong> <code>DEL notifications:unread_count:{id} (×2)</code> <em>(fő Redis)</em><span class="doc-op-note">A számláló eldobása, mert új értesítés érkezett vagy értesítések olvasottra lettek jelölve. <span class="text-nowrap">(app/Services/UserNotificationService.php:135)</span></span></li>
<li><strong>Redis</strong> <code>PIPELINE [PUBLISH notify:user:{id}]</code> ×2 <em>(realtime Redis)</em><span class="doc-op-note">„Új értesítés” esemény a címzett(ek) pub/sub csatornájára, egy pipeline-ban (<code>UserNotificationService::deliver()</code>); a 0 feliratkozós címzettnek push megy. <span class="text-nowrap">(app/Services/UserNotificationService.php:142)</span></span></li>
<li><strong>Redis</strong> <code>DEL QR:{token}</code><span class="doc-op-note">A token elfogyasztása elfogadáskor: a meghívó kód egyszer használható. <span class="text-nowrap">(app/Services/QrService.php:295)</span></span></li>
<li><strong>Redis</strong> <code>EVAL qr_accept:{token} [zár feloldása]</code> <em>(fő Redis)</em><span class="doc-op-note">A QR-elfogadás zárjának feloldása (Lua: csak a saját zárát törli). <span class="text-nowrap">(app/Services/QrService.php:286)</span></span></li>
</ol>
<h4 id="r-get-qr-invite">GET /qr/invite <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>QR-kód generálása (a napi és havi keretet fogyasztja).</p>
<ul>
<li><strong>Controller:</strong> <code>QrController&#64;invite</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 5 kérés, 5 teszt, 4 ág (további 1 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 9 (6 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 6 (5 írás)</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 22 miss esetén / 10 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_authenticated_user_can_generate_a_qr_code</code></span></td>
<td>1 / 0</td>
<td>–</td>
<td>9 / 6</td>
<td>–</td>
<td>–</td>
<td>6</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/qr/invite</code><br><span class="text-muted small">pl. <code>test_reaching_the_monthly_limit_dispatches_an_audit_log_job</code></span></td>
<td>1 / 0</td>
<td>–</td>
<td>9 / 7</td>
<td>–</td>
<td>–</td>
<td>7</td>
<td>+Redis <code>DECRBY qr_invitations_count:{id}:{nap}</code>; +Redis <code>DECRBY qr_invitations_count:{id}:{hónap}</code>; −Redis <code>SETEX QR:{token}</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/qr/invite</code><br><span class="text-muted small">pl. <code>test_reaching_the_daily_limit_redirects_back_with_an_error</code></span></td>
<td>–</td>
<td>–</td>
<td>6</td>
<td>–</td>
<td>1</td>
<td>6</td>
<td>+Redis <code>DECRBY qr_invitations_count:{id}:{nap}</code>; +Redis <code>DECRBY qr_invitations_count:{id}:{hónap}</code>; +job <code>job: RecordHybridAuditLogJob</code>; +worker DynamoDB <code>PutItem audit_logs</code>; … (+1); −Redis <code>GET subscription_plan:default:{id}</code>; −Redis <code>SETEX QR:{token}</code></td>
</tr>
<tr>
<td>4</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_guest_is_redirected_to_login</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>EVAL qr_invitations_count:{id}:{nap} [SETEX, ha nincs (add)]</code>; −Redis <code>INCRBY qr_invitations_count:{id}:{nap}</code>; −Redis <code>EVAL qr_invitations_count:{id}:{hónap} [SETEX, ha nincs (add)]</code>; −Redis <code>INCRBY qr_invitations_count:{id}:{hónap}</code>; … (+2)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL qr_invitations_count:{id}:{nap} [SETEX, ha nincs (add)]</code><span class="doc-op-note">A napi QR-meghívó-kvóta számlálójának létrehozása lejárattal, ha még nincs. <span class="text-nowrap">(app/Support/AtomicCounter.php:32)</span></span></li>
<li><strong>Redis</strong> <code>INCRBY qr_invitations_count:{id}:{nap}</code><span class="doc-op-note">A napi QR-meghívó-kvóta atomi növelése. <span class="text-nowrap">(app/Support/AtomicCounter.php:34)</span></span></li>
<li><strong>Redis</strong> <code>EVAL qr_invitations_count:{id}:{hónap} [SETEX, ha nincs (add)]</code><span class="doc-op-note">A havi QR-meghívó-kvóta számlálójának létrehozása lejárattal, ha még nincs. <span class="text-nowrap">(app/Support/AtomicCounter.php:32)</span></span></li>
<li><strong>Redis</strong> <code>INCRBY qr_invitations_count:{id}:{hónap}</code><span class="doc-op-note">A havi QR-meghívó-kvóta atomi növelése. <span class="text-nowrap">(app/Support/AtomicCounter.php:34)</span></span></li>
<li><strong>Redis</strong> <code>GET subscription_plan:default:{id}</code><span class="doc-op-note">A user csomagja a cache-ből (<code>SubscriptionPlan::cachedForUser()</code>): a lájk-, QR-keret és a Platinum kézi helyzet ebből dönt, nem az előfizetés-sorokból. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:100)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code> <em>(miss esetén)</em><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:76)</span></span></li>
<li><strong>Redis</strong> <code>SETEX subscription_plan:default:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A csomag cache-be írása (legfeljebb 1 nap, a lemondott/próbaidős előfizetés végénél nem tovább). <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:114)</span></span></li>
<li><strong>Redis</strong> <code>GET subscription_plan:default:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em><span class="doc-op-note">A user csomagja a cache-ből (<code>SubscriptionPlan::cachedForUser()</code>): a lájk-, QR-keret és a Platinum kézi helyzet ebből dönt, nem az előfizetés-sorokból. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:100)</span></span></li>
<li><strong>Redis</strong> <code>SETEX QR:{token}</code><span class="doc-op-note">Az egyszer használatos meghívó-token → meghívó user ID tárolása lejárattal. <span class="text-nowrap">(app/Services/QrService.php:236)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>Redis</strong> <code>DECRBY qr_invitations_count:{id}:{nap}</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A napi QR-kvóta visszacsökkentése, ha a növelés túllépte a limitet. <span class="text-nowrap">(app/Services/QrService.php:326)</span></span></li>
<li><strong>Redis</strong> <code>DECRBY qr_invitations_count:{id}:{hónap}</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A havi QR-kvóta visszacsökkentése, ha a növelés túllépte a limitet (a kísérlet nem számít). <span class="text-nowrap">(app/Services/QrService.php:327)</span></span></li>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code> <em>(ág: #3)</em> <em>(workerben, job: RecordHybridAuditLogJob)</em><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em> <em>(ág: #3)</em> <em>(workerben, job: RecordHybridAuditLogJob)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
<h4 id="r-get-qr-invite-confirm">GET /qr/invite/confirm <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Megerősítő oldal a generálás előtt: a hátralévő keret kijelzése, keretet nem fogyaszt.</p>
<ul>
<li><strong>Controller:</strong> <code>QrController&#64;confirm</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 6 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 3</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 19 miss esetén / 7 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_confirm_page_renders_without_generating_a_qr_code</code></span></td>
<td>1 / 0</td>
<td>–</td>
<td>6 / 3</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_confirm_page_hides_the_generate_button_once_the_daily_limit_is_reached</code></span></td>
<td>–</td>
<td>–</td>
<td>3 / 2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET subscription_plan:default:{id}</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET subscription_plan:default:{id}</code><span class="doc-op-note">A user csomagja a cache-ből (<code>SubscriptionPlan::cachedForUser()</code>): a lájk-, QR-keret és a Platinum kézi helyzet ebből dönt, nem az előfizetés-sorokból. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:100)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code> <em>(miss esetén)</em><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:76)</span></span></li>
<li><strong>Redis</strong> <code>SETEX subscription_plan:default:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A csomag cache-be írása (legfeljebb 1 nap, a lemondott/próbaidős előfizetés végénél nem tovább). <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:114)</span></span></li>
<li><strong>Redis</strong> <code>GET qr_invitations_count:{id}:{hónap}</code><span class="doc-op-note">A user e havi QR-meghívó generálásainak száma: a havi keret ellenőrzéséhez. <span class="text-nowrap">(app/Services/QrService.php:60)</span></span></li>
<li><strong>Redis</strong> <code>GET qr_invitations_count:{id}:{nap}</code><span class="doc-op-note">A user aznapi QR-meghívó generálásainak száma: a napi keret (csomagonként 1-5) ellenőrzéséhez. <span class="text-nowrap">(app/Services/QrService.php:52)</span></span></li>
<li><strong>Redis</strong> <code>GET subscription_plan:default:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em><span class="doc-op-note">A user csomagja a cache-ből (<code>SubscriptionPlan::cachedForUser()</code>): a lájk-, QR-keret és a Platinum kézi helyzet ebből dönt, nem az előfizetés-sorokból. <span class="text-nowrap">(app/Enums/Concerns/TieredPlan.php:100)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-delete-users-user-block">DELETE /users/{user}/block <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Egy user tiltásának feloldása.</p>
<ul>
<li><strong>Controller:</strong> <code>UserSafetyController&#64;unblock</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:30,60,user-block</code></li>
<li><strong>Mérés:</strong> 1 kérés, 1 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2 (1 írás), Redis 1 (1 írás), throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2 (1 írás), Redis 1 (1 írás), throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 8 miss esetén / 8 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_unblock_removes_the_block_row</code></span></td>
<td>2</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:user-block:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code> <em>(útvonal-paraméter)</em><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(route model binding)</span></span></li>
<li><strong>MySQL</strong> <code>DELETE user_blocks WHERE blocker_id = ? AND blocked_id = ?</code><span class="doc-op-note">A letiltás feloldása. <span class="text-nowrap">(app/Services/UserSafetyService.php:64)</span></span></li>
<li><strong>Redis</strong> <code>PIPELINE [DEL user_blocks:{id} ×2]</code><span class="doc-op-note">A két fél letiltási listájának cache-törlése egy körben, a letiltás/feloldás után (<code>App\Support\BatchedCacheForget</code>). <span class="text-nowrap">(app/Support/BatchedCacheForget.php:37)</span></span></li>
</ol>
<h4 id="r-post-users-user-block">POST /users/{user}/block <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>User blokkolása (a köztük lévő match megszűnik).</p>
<ul>
<li><strong>Controller:</strong> <code>UserSafetyController&#64;block</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:30,60,user-block</code></li>
<li><strong>Mérés:</strong> 4 kérés, 4 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3 (1 írás), Redis 4 (4 írás), DynamoDB 4 (2 írás), tranzakció 1, Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 3 (1 írás), Redis 4 (4 írás), DynamoDB 4 (2 írás), tranzakció 1, Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 5 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 27 miss esetén / 19 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_block_creates_a_block_row</code> · 2 kérés</span></td>
<td>3</td>
<td>–</td>
<td>4</td>
<td>4</td>
<td>1</td>
<td>7</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_a_user_cannot_block_themselves</code></span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT user_blocks WHERE (blocker_id = ? AND blocked_id = ?) LIMIT 1</code>; −MySQL <code>BEGIN</code>; −MySQL <code>INSERT user_blocks</code>; −job <code>job: RecordHybridAuditLogJob</code>; … (+9)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_a_guest_is_redirected_to_login_for_block</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>EVAL throttle:user-block:{u|ip}{id} [INCR+EXPIRE]</code>; −MySQL <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code>; −MySQL <code>SELECT user_blocks WHERE (blocker_id = ? AND blocked_id = ?) LIMIT 1</code>; −MySQL <code>BEGIN</code>; … (+11)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:user-block:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code> <em>(útvonal-paraméter)</em><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(route model binding)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_blocks WHERE (blocker_id = ? AND blocked_id = ?) LIMIT 1</code><span class="doc-op-note">Létezik-e már ez a letiltás (ne jöjjön létre kétszer). <span class="text-nowrap">(app/Services/UserSafetyService.php:43)</span></span></li>
<li><strong>MySQL</strong> <code>BEGIN … COMMIT</code><span class="doc-op-note">Adatbázis-tranzakció: a <code>BEGIN</code> és a <code>COMMIT</code> két külön kör az adatbázishoz; a köztes lépések együtt (atomian) érvényesülnek vagy maradnak el. <span class="text-nowrap">(app/Services/UserSafetyService.php:43)</span></span>
<ul>
<li><strong>MySQL</strong> <code>INSERT user_blocks</code><span class="doc-op-note">A letiltás rögzítése. <span class="text-nowrap">(app/Services/UserSafetyService.php:43)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ul>
</li>
<li><strong>Redis</strong> <code>PIPELINE [DEL user_blocks:{id} ×2]</code><span class="doc-op-note">A két fél letiltási listájának cache-törlése egy körben, a letiltás/feloldás után (<code>App\Support\BatchedCacheForget</code>). <span class="text-nowrap">(app/Support/BatchedCacheForget.php:37)</span></span></li>
<li><strong>DynamoDB</strong> <code>GetItem matches (erősen konzisztens)</code> ×2<span class="doc-op-note">A match-sor beolvasása a (user, másik user) párra: ebből derül ki a beszélgetés azonosítója és régiója, és hogy a két user egyáltalán matchelt-e (jogosultság-ellenőrzés). <span class="text-nowrap">(app/Models/DynamoUserMatch.php:144)</span></span></li>
<li><strong>DynamoDB</strong> <code>DeleteItem likes</code> ×2<span class="doc-op-note">A lájk törlése (unmatch vagy letiltás után a pár lájkjai is törlődnek, hogy egy új lájk ne hozza vissza azonnal a matchet). <span class="text-nowrap">(app/Models/DynamoUserLike.php:204)</span></span></li>
<li><strong>Redis</strong> <code>PIPELINE [DEL liked_user_ids:{id} ×2]</code><span class="doc-op-note">A két fél lájk-listájának cache-törlése egy körben (<code>App\Support\BatchedCacheForget</code>). <span class="text-nowrap">(app/Support/BatchedCacheForget.php:37)</span></span></li>
<li><strong>Redis</strong> <code>PIPELINE [DEL matched_user_ids:{id} ×2]</code><span class="doc-op-note">A két fél matchelt-ID-listájának cache-törlése egy körben (<code>App\Support\BatchedCacheForget</code>). <span class="text-nowrap">(app/Support/BatchedCacheForget.php:37)</span></span></li>
<li><strong>Redis</strong> <code>PIPELINE [SREM presence:watchable:{id} ×2, PUBLISH presence:events]</code> <em>(realtime Redis)</em><span class="doc-op-note">Unmatch/letiltás után a két user kivétele egymás figyelhető userei közül és a <code>watch_revoked</code> esemény, egy pipeline-ban (<code>PresenceService::revokeMutualWatch()</code>). <span class="text-nowrap">(app/Services/PresenceService.php:182)</span></span></li>
</ol>
<h4 id="r-post-users-user-report">POST /users/{user}/report <a class="doc-back" href="#sum-match" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>User jelentése moderációra.</p>
<ul>
<li><strong>Controller:</strong> <code>UserSafetyController&#64;report</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:10,60,user-report</code></li>
<li><strong>Mérés:</strong> 15 kérés, 5 teszt, 4 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3 (1 írás), DynamoDB 3, Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 3 (1 írás), DynamoDB 3, Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 1 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 20 miss esetén / 12 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_report_creates_a_report_row</code></span></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>3</td>
<td>1</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_report_requires_a_valid_reason</code> · 2 kérés</span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−DynamoDB <code>GetItem matches</code>; −DynamoDB <code>GetItem matches (erősen konzisztens)</code>; −DynamoDB <code>Query messages</code>; −MySQL <code>INSERT user_reports</code>; … (+4)</td>
</tr>
<tr>
<td>3</td>
<td>tiltott (403)<br><span class="text-muted small">pl. <code>test_reporting_a_user_the_reporter_never_encountered_returns_403</code> · 11 kérés</span></td>
<td>1</td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>+PostgreSQL <code>SELECT EXISTS user_locations ⨝ user_locations WHERE user_id = ? AND u…</code>; −DynamoDB <code>GetItem matches (erősen konzisztens)</code>; −DynamoDB <code>Query messages</code>; −MySQL <code>INSERT user_reports</code>; −job <code>job: RecordHybridAuditLogJob</code>; … (+3)</td>
</tr>
<tr>
<td>4</td>
<td>túl sok kérés (429)<br><span class="text-muted small">pl. <code>test_reports_stop_with_429_after_the_hourly_limit</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code>; −DynamoDB <code>GetItem matches</code>; −DynamoDB <code>GetItem matches (erősen konzisztens)</code>; −DynamoDB <code>Query messages</code>; … (+5)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:user-report:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code> <em>(útvonal-paraméter)</em><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(route model binding)</span></span></li>
<li><strong>DynamoDB</strong> <code>GetItem matches</code><span class="doc-op-note">A match-sor beolvasása a (user, másik user) párra: ebből derül ki a beszélgetés azonosítója és régiója, és hogy a két user egyáltalán matchelt-e (jogosultság-ellenőrzés). <span class="text-nowrap">(app/Models/DynamoUserMatch.php:210)</span></span></li>
<li><strong>DynamoDB</strong> <code>GetItem matches (erősen konzisztens)</code><span class="doc-op-note">A match-sor beolvasása a (user, másik user) párra: ebből derül ki a beszélgetés azonosítója és régiója, és hogy a két user egyáltalán matchelt-e (jogosultság-ellenőrzés). <span class="text-nowrap">(app/Services/ModerationEvidenceService.php:34)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query messages</code><span class="doc-op-note">A bejelentett beszélgetés üzenetei a moderációs bizonyítékhoz (a bejelentés mellé mentve). <span class="text-nowrap">(app/Services/ModerationEvidenceService.php:50)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT user_reports</code><span class="doc-op-note">A felhasználó-bejelentés rögzítése a moderációs sorba (a bizonyíték-pillanatkép a rekordba kerül). <span class="text-nowrap">(app/Services/UserSafetyService.php:186)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>MySQL</strong> <code>SELECT COUNT user_reports WHERE reported_user_id = ? AND status != ? AND created_at &gt;= ?</code><span class="doc-op-note">Az elmúlt időszak nyitott bejelentéseinek száma a bejelentett userre: ha eléri a küszöböt, a fiók automatikusan korlátozásra kerül. <span class="text-nowrap">(app/Services/UserSafetyService.php:225)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>PostgreSQL</strong> <code>SELECT EXISTS user_locations ⨝ user_locations WHERE user_id = ? AND updated_at &gt;= ? AND ST_DWithin(geo, geo, ?)</code> <em>(ág: #3)</em><span class="doc-op-note">Körzet-ellenőrzés: a két user friss pozíciója a beállított sugáron belül van-e (<code>ST_DWithin</code>), pl. a lájk/match vagy a bejelentés jogosultságához. <span class="text-nowrap">(app/Services/UserLocationService.php:338)</span></span></li>
</ul>
<h3 id="grp-legal">Jogi megfelelőség és régió</h3>
<p>Jogi dokumentumok elfogadása, elfogadási előzmény, régió-ellenőrzés és a régióváltás-védelem oldala.</p>
<h4 id="r-get-compliance">GET /compliance <a class="doc-back" href="#sum-legal" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Jogi dokumentumok áttekintő oldala (publikus).</p>
<ul>
<li><strong>Controller:</strong> <code>PublicComplianceController&#64;index</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 7 miss esetén / 4 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_a_logged_in_user_sees_the_link_to_their_acceptance_history</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-post-compliance-accept">POST /compliance/accept <a class="doc-back" href="#sum-legal" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Jogi dokumentumok elfogadásának rögzítése.</p>
<ul>
<li><strong>Controller:</strong> <code>PublicComplianceController&#64;accept</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 11 kérés, 11 teszt, 4 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 4 (3 írás), Redis 7 (6 írás), Queue 3, workerben 6</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 3 (3 írás), Redis 5 (5 írás), Queue 3, workerben 6</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 0 olvasás a writerről, 3 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 20 miss esetén / 15 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_checkboxes_mode_accepts_when_both_checkboxes_are_checked</code> · 7 kérés</span></td>
<td>4 / 3</td>
<td>–</td>
<td>7 / 5</td>
<td>–</td>
<td>3</td>
<td>9</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_an_accepted_document_is_stored_in_dynamodb_and_shown_in_the_history</code></span></td>
<td>2 / 1</td>
<td>–</td>
<td>7 / 5</td>
<td>2</td>
<td>1</td>
<td>9</td>
<td>+DynamoDB <code>PutItem legal_acceptances</code>; −MySQL <code>INSERT legal_acceptances</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_accepting_the_marketing_consent_checkbox_records_it_on_the_user</code></span></td>
<td>3 / 2</td>
<td>–</td>
<td>6 / 4</td>
<td>–</td>
<td>2</td>
<td>7</td>
<td>−MySQL <code>INSERT legal_acceptances</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+1)</td>
</tr>
<tr>
<td>4</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_checkboxes_mode_requires_each_checkbox_individually</code> · 2 kérés</span></td>
<td>1 / 0</td>
<td>–</td>
<td>2 / 0</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>−MySQL <code>INSERT legal_acceptances</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+5)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az adott ország (a példában HU) legutóbb publikált jogi dokumentumainak verziói (ÁSZF, adatkezelés, marketing). Az EnsureLegalCompliance middleware ebből dönti el, hogy a user a legfrissebb verziót fogadta-e el. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_documents ⨝ legal_regions ⨝ legal_document_countries ⨝ legal_countries WHERE is_published = ? AND NOT EXISTS (újabb publikált verzió) AND code = ?</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A user országára publikált legfrissebb jogi dokumentumok verziói (típusonként és régiónként a legnagyobb verzió), cache-miss után. <span class="text-nowrap">(app/Models/LegalDocument.php:137)</span></span></li>
<li><strong>Redis</strong> <code>SETEX published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A publikált jogi verziók cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT legal_acceptances</code><span class="doc-op-note">A jogi elfogadás rögzítése (melyik dokumentum melyik verzióját mikor és honnan fogadta el): jogi bizonyíték. A beállítástól függően DynamoDB-ben is tárolható. <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:93)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL user_acceptance:{id}</code><span class="doc-op-note">A user jogi elfogadás-előzményének cache-törlése (új elfogadás vagy fiókadat-változás után). <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:98)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT legal_acceptances</code><span class="doc-op-note">A jogi elfogadás rögzítése (melyik dokumentum melyik verzióját mikor és honnan fogadta el): jogi bizonyíték. A beállítástól függően DynamoDB-ben is tárolható. <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:93)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL user_acceptance:{id}</code><span class="doc-op-note">A user jogi elfogadás-előzményének cache-törlése (új elfogadás vagy fiókadat-változás után). <span class="text-nowrap">(app/Repositories/EloquentLegalAcceptanceRepository.php:98)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET accepted_compliance, updated_at WHERE id = ?</code><span class="doc-op-note">A jogi elfogadás ténye a user soron (az EnsureLegalCompliance ezt nézi). <span class="text-nowrap">(app/Http/Controllers/PublicComplianceController.php:183)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem legal_acceptances</code> <em>(ág: #2)</em><span class="doc-op-note">A jogi elfogadás naplózása a DynamoDB <code>legal_acceptances</code> táblába (élesben ez a tároló, lásd <code>LEGAL_COMPLIANCE_ACCEPTANCE_DRIVER</code>). <span class="text-nowrap">(app/Repositories/DynamoLegalAcceptanceRepository.php:59)</span></span></li>
</ul>
<h4 id="r-get-compliance-checkpoint">GET /compliance/checkpoint <a class="doc-back" href="#sum-legal" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Elfogadási oldal: az új vagy módosult jogi dokumentumok elfogadásra.</p>
<ul>
<li><strong>Controller:</strong> <code>PublicComplianceController&#64;checkpoint</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 8 kérés, 8 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 3 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 10 miss esetén / 4 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_checkboxes_mode_renders_a_separate_checkbox_per_document</code> · 8 kérés</span></td>
<td>1 / 0</td>
<td>–</td>
<td>3 / 0</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az adott ország (a példában HU) legutóbb publikált jogi dokumentumainak verziói (ÁSZF, adatkezelés, marketing). Az EnsureLegalCompliance middleware ebből dönti el, hogy a user a legfrissebb verziót fogadta-e el. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_documents ⨝ legal_regions ⨝ legal_document_countries ⨝ legal_countries WHERE is_published = ? AND NOT EXISTS (újabb publikált verzió) AND code = ?</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A user országára publikált legfrissebb jogi dokumentumok verziói (típusonként és régiónként a legnagyobb verzió), cache-miss után. <span class="text-nowrap">(app/Models/LegalDocument.php:137)</span></span></li>
<li><strong>Redis</strong> <code>SETEX published_legal_document_versions:HU</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A publikált jogi verziók cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Models/LegalDocument.php:114)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-get-compliance-documents-type">GET /compliance/documents/{type} <a class="doc-back" href="#sum-legal" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Egy dokumentumtípus (pl. adatkezelési tájékoztató) verzióinak listája.</p>
<ul>
<li><strong>Controller:</strong> <code>PublicComplianceController&#64;documents</code></li>
<li><strong>Mérés:</strong> 5 kérés, 5 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 4, Redis 2 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 8 miss esetén / 3 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_each_region_lists_the_country_links_of_its_latest_published_version</code> · 2 kérés</span></td>
<td>4 / 0</td>
<td>–</td>
<td>2 / 1</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_of_two_published_documents_with_the_same_version_the_later_one_counts_everywhere</code> · 2 kérés</span></td>
<td>3 / 0</td>
<td>–</td>
<td>2 / 1</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>+Redis <code>GET published_legal_documents:privacy_policy</code>; −Redis <code>GET published_legal_documents:terms</code></td>
</tr>
<tr>
<td>3</td>
<td>nem található (404)<br><span class="text-muted small">pl. <code>test_an_unknown_document_type_returns_404</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET published_legal_documents:terms</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET published_legal_documents:terms</code><span class="doc-op-note">Az adott típusú publikált jogi dokumentum(ok) a cache-ből (dokumentumlista/elfogadás oldal). <span class="text-nowrap">(app/Models/LegalDocument.php:155)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_documents WHERE type = ? AND is_published = ? AND NOT EXISTS (újabb publikált verzió)</code> <em>(miss esetén)</em><span class="doc-op-note">Az adott típusú, legfrissebb publikált jogi dokumentum(ok) (cache-miss után; a legnagyobb verziójú publikált sor régiónként). <span class="text-nowrap">(app/Models/LegalDocument.php:165)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_document_countries WHERE legal_document_id IN (…)</code> <em>(miss esetén)</em><span class="doc-op-note">A jogi dokumentumok ország-hozzárendelései (melyik országra publikált), a dokumentumlista szűréséhez. <span class="text-nowrap">(app/Models/LegalDocument.php:165)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_countries WHERE id IN (…)</code> <em>(miss esetén)</em><span class="doc-op-note">A jogi dokumentumok országainak betöltése (eager load), az ország szerinti szűréshez. <span class="text-nowrap">(app/Models/LegalDocument.php:165)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_regions WHERE id IN (…)</code> <em>(miss esetén)</em><span class="doc-op-note">A jogi régiók beolvasása (pl. EU): az ország → régió leképezés második fele. <span class="text-nowrap">(app/Models/LegalDocument.php:165)</span></span></li>
<li><strong>Redis</strong> <code>SETEX published_legal_documents:terms</code> <em>(miss esetén)</em><span class="doc-op-note">A publikált dokumentumok cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Models/LegalDocument.php:155)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>Redis</strong> <code>GET published_legal_documents:privacy_policy</code> <em>(ág: #2)</em><span class="doc-op-note">Az adott típusú (itt: adatvédelmi tájékoztató) publikált jogi dokumentum a cache-ből a nyilvános jogi oldalhoz. <span class="text-nowrap">(app/Models/LegalDocument.php:155)</span></span></li>
<li><strong>Redis</strong> <code>SETEX published_legal_documents:privacy_policy</code> <em>(miss esetén)</em> <em>(ág: #2)</em><span class="doc-op-note">A publikált dokumentum cache-be írása a MySQL-lekérdezés után. <span class="text-nowrap">(app/Models/LegalDocument.php:155)</span></span></li>
</ul>
<h4 id="r-get-compliance-history">GET /compliance/history <a class="doc-back" href="#sum-legal" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A user korábbi elfogadásainak előzménye.</p>
<ul>
<li><strong>Controller:</strong> <code>PublicComplianceController&#64;history</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2, Redis 2 (1 írás), DynamoDB 1</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 9 miss esetén / 5 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_an_accepted_document_is_stored_in_dynamodb_and_shown_in_the_history</code> · 2 kérés</span></td>
<td>2 / 0</td>
<td>–</td>
<td>2 / 1</td>
<td>1 / 0</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET user_acceptance:{id}</code><span class="doc-op-note">A user jogi elfogadásai (melyik dokumentum melyik verzióját mikor) a cache-ből; az elfogadási előzmény oldal és az adatexport ebből olvas. <span class="text-nowrap">(app/Repositories/DynamoLegalAcceptanceRepository.php:18)</span></span></li>
<li><strong>DynamoDB</strong> <code>Query legal_acceptances</code> <em>(miss esetén)</em><span class="doc-op-note">A user jogi elfogadásainak listája a DynamoDB-ből (legfrissebb elöl), az előzmény-oldalhoz vagy egy adott dokumentumtípus utolsó elfogadásához. <span class="text-nowrap">(app/Repositories/DynamoLegalAcceptanceRepository.php:31)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_documents WHERE id IN (…)</code> <em>(miss esetén)</em><span class="doc-op-note">A DynamoDB-ből kiolvasott elfogadásokhoz tartozó dokumentumok betöltése egy lekérdezéssel (a DynamoDB nem tud joinolni). <span class="text-nowrap">(app/Repositories/DynamoLegalAcceptanceRepository.php:81)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_regions WHERE id IN (…)</code> <em>(miss esetén)</em><span class="doc-op-note">A jogi régiók beolvasása (pl. EU): az ország → régió leképezés második fele. <span class="text-nowrap">(app/Repositories/DynamoLegalAcceptanceRepository.php:81)</span></span></li>
<li><strong>Redis</strong> <code>SETEX user_acceptance:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">Az elfogadások cache-be írása a tárolóból való beolvasás után. <span class="text-nowrap">(app/Repositories/DynamoLegalAcceptanceRepository.php:35)</span></span></li>
</ol>
<h4 id="r-post-compliance-region">POST /compliance/region <a class="doc-back" href="#sum-legal" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Ideiglenes (utazási) jogi régió beállítása.</p>
<ul>
<li><strong>Controller:</strong> <code>PublicComplianceController&#64;storeRegion</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3 (1 írás), Redis 5 (4 írás), Queue 1, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1 (1 írás), Redis 3 (3 írás), Queue 1, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 15 miss esetén / 9 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/compliance/checkpoint</code><br><span class="text-muted small">pl. <code>test_store_region_as_permanent_does_not_crash_for_an_unrecognized_country</code></span></td>
<td>3 / 1</td>
<td>–</td>
<td>5 / 3</td>
<td>–</td>
<td>1</td>
<td>5</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/compliance/checkpoint</code><br><span class="text-muted small">pl. <code>test_store_region_as_temporary_does_not_crash_for_an_unrecognized_country</code></span></td>
<td>2 / 0</td>
<td>–</td>
<td>5 / 3</td>
<td>–</td>
<td>–</td>
<td>4</td>
<td>−MySQL <code>UPDATE users SET default_region_code, accepted_compliance, updated_at…</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az országkód → jogi régió (pl. HU → EU) leképezés a cache-ből (LegalCountry::getRegionsForCountries()). A jogi megfelelőség és a visszatérítési szabályok ebből tudják, melyik régióhoz tartozik egy ország. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az országok listája a jogi régiókkal való összerendeléshez (cache-miss után a regions_for_countries cache feltöltéséhez). <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_regions WHERE id IN (…)</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A jogi régiók beolvasása (pl. EU): az ország → régió leképezés második fele. <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>Redis</strong> <code>SETEX regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A leképezés cache-be írása a legal_countries/legal_regions lekérdezése után. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE users SET default_region_code, accepted_compliance, updated_at WHERE id = ?</code><span class="doc-op-note">A jogi/compliance régió és az elfogadás rögzítése a user soron (a régió-választó oldal után). <span class="text-nowrap">(app/Http/Controllers/PublicComplianceController.php:82)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Models/User.php:327)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_name_cache:{id}</code><span class="doc-op-note">A user nevének cache-törlése a users-sor mentésekor (<code>User::booted()</code> hook), hogy a chat/matchlista friss nevet mutasson. <span class="text-nowrap">(app/Models/User.php:328)</span></span></li>
<li><strong>Redis</strong> <code>DEL user_suspended_cache:{id}</code><span class="doc-op-note">A felfüggesztés-állapot cache-ének törlése a users-sor mentésekor (<code>User::booted()</code> hook). <span class="text-nowrap">(app/Models/User.php:329)</span></span></li>
</ol>
<h4 id="r-get-compliance-region-check">GET /compliance/region-check <a class="doc-back" href="#sum-legal" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Régió-ellenőrző oldal: a kérés országa nem tartozik a user jogi régiójába.</p>
<ul>
<li><strong>Controller:</strong> <code>PublicComplianceController&#64;checkRegion</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2, Redis 3 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> nincs útvonal-specifikus művelet</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 3 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 11 miss esetén / 4 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_region_check_page_does_not_crash_for_a_country_missing_from_legal_countries</code> · 3 kérés</span></td>
<td>2 / 0</td>
<td>–</td>
<td>3 / 0</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az országkód → jogi régió (pl. HU → EU) leképezés a cache-ből (LegalCountry::getRegionsForCountries()). A jogi megfelelőség és a visszatérítési szabályok ebből tudják, melyik régióhoz tartozik egy ország. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">Az országok listája a jogi régiókkal való összerendeléshez (cache-miss után a regions_for_countries cache feltöltéséhez). <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT legal_regions WHERE id IN (…)</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A jogi régiók beolvasása (pl. EU): az ország → régió leképezés második fele. <span class="text-nowrap">(app/Models/LegalCountry.php:37)</span></span></li>
<li><strong>Redis</strong> <code>SETEX regions_for_countries</code> <em>(helyi cache-miss esetén: konténerenként legfeljebb 30 mp-enként)</em><span class="doc-op-note">A leképezés cache-be írása a legal_countries/legal_regions lekérdezése után. <span class="text-nowrap">(app/Models/LegalCountry.php:35)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-get-region-guard">GET /region-guard <a class="doc-back" href="#sum-legal" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>„Régióváltás blokkolva” oldal a cooldown idejére.</p>
<ul>
<li><strong>Controller:</strong> <code>RegionGuardController&#64;show</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 14 miss esetén / 5 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), átirányítás (302) → <code>/home</code><br><span class="text-muted small">pl. <code>test_a_blocked_user_can_still_reach_the_blocked_page_and_log_out</code> · 2 kérés</span></td>
<td>1</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT user_regions WHERE user_id = ? LIMIT 1</code><span class="doc-op-note">A user régió-sora a régióváltás-zár oldalához (mikor válthat újra). <span class="text-nowrap">(app/Http/Controllers/RegionGuardController.php:20)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h3 id="grp-support">Támogatás, fellebbezés, hibafigyelés</h3>
<p>Hibabejelentés (GYIK → AI chatbot → ticket), a user ticketjei, fellebbezés felfüggesztés ellen és a hibákra való feliratkozás.</p>
<h4 id="r-get-appeal">GET /appeal <a class="doc-back" href="#sum-support" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Felfüggesztett fiók fellebbezési oldala.</p>
<ul>
<li><strong>Controller:</strong> <code>AppealController&#64;show</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 6, Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 6</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 7 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 13 miss esetén / 10 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_a_suspended_user_can_still_withdraw_within_the_statutory_period_and_land_on_the_appeal_page</code></span></td>
<td>6</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_appeal_page_tells_a_subscriber_about_the_billing_pause</code></span></td>
<td>5</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT withdrawal_requests WHERE user_id = ? AND stripe_subscription_…</code></td>
</tr>
<tr>
<td>3</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_page_shows_the_pending_appeal_instead_of_the_form</code></span></td>
<td>2</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT user_report_appeals WHERE user_id = ? AND user_id IS NOT NULL …</code>; −MySQL <code>SELECT subscription_items WHERE subscription_id IN (…)</code>; −MySQL <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIM…</code>; −MySQL <code>SELECT withdrawal_requests WHERE user_id = ? AND stripe_subscription_…</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT user_report_appeals WHERE user_id = ? AND user_id IS NOT NULL AND status = ? LIMIT 1</code><span class="doc-op-note">A user függő fellebbezéseinek vizsgálata: egyszerre csak egy fellebbezés nyújtható be. <span class="text-nowrap">(app/Http/Controllers/AppealController.php:26)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT user_report_appeals WHERE user_id = ? AND user_id IS NOT NULL AND status != ? LIMIT 1</code><span class="doc-op-note">A user függő fellebbezéseinek vizsgálata: egyszerre csak egy fellebbezés nyújtható be. <span class="text-nowrap">(app/Http/Controllers/AppealController.php:31)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscriptions WHERE user_id = ? AND user_id IS NOT NULL</code><span class="doc-op-note">A user előfizetéseinek (Cashier) beolvasása: az aktuális csomag, a lemondás és a visszatérítés ebből indul. <span class="text-nowrap">(app/Http/Controllers/AppealController.php:36)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT subscription_items WHERE subscription_id IN (…)</code><span class="doc-op-note">Az előfizetés tételeinek (Stripe price azonosítók) beolvasása: ebből derül ki, melyik csomagon van a user. <span class="text-nowrap">(app/Http/Controllers/AppealController.php:36)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT billing_accounts WHERE user_id = ? AND user_id IS NOT NULL LIMIT 1</code><span class="doc-op-note">A user számlázási profiljának (név, cím, adószám) beolvasása: a számlázási oldal, a checkout előfeltétele, az export és a törlés használja. <span class="text-nowrap">(app/Services/RefundPolicyResolver.php:63)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT withdrawal_requests WHERE user_id = ? AND stripe_subscription_id = ? LIMIT 1</code><span class="doc-op-note">Az előfizetéshez tartozó elállási kérelem keresése (dupla beküldés ellen). <span class="text-nowrap">(app/Services/WithdrawalRequestService.php:65)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-post-appeal">POST /appeal <a class="doc-back" href="#sum-support" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Fellebbezés beadása (egyszerre egy függőben lévő lehet).</p>
<ul>
<li><strong>Controller:</strong> <code>AppealController&#64;store</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:5,60,appeal</code></li>
<li><strong>Mérés:</strong> 6 kérés, 5 teszt, 4 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2 (1 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2 (1 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 10 miss esetén / 8 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/appeal</code><br><span class="text-muted small">pl. <code>test_a_suspended_user_can_submit_an_appeal_for_the_suspending_report</code></span></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_a_second_appeal_is_rejected_while_one_is_pending</code> · 3 kérés</span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>INSERT user_report_appeals</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_a_guest_is_redirected_to_login</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>EVAL throttle:appeal:{u|ip}{id} [INCR+EXPIRE]</code>; −MySQL <code>SELECT EXISTS user_report_appeals WHERE user_id = ? AND user_id IS NO…</code>; −MySQL <code>INSERT user_report_appeals</code>; −job <code>job: RecordHybridAuditLogJob</code>; … (+2)</td>
</tr>
<tr>
<td>4</td>
<td>tiltott (403)<br><span class="text-muted small">pl. <code>test_a_user_who_is_not_suspended_cannot_submit_an_appeal</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT EXISTS user_report_appeals WHERE user_id = ? AND user_id IS NO…</code>; −MySQL <code>INSERT user_report_appeals</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; … (+1)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:appeal:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT EXISTS user_report_appeals WHERE user_id = ? AND user_id IS NOT NULL AND status = ?</code><span class="doc-op-note">A user függő fellebbezéseinek vizsgálata: egyszerre csak egy fellebbezés nyújtható be. <span class="text-nowrap">(app/Http/Controllers/AppealController.php:51)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT user_report_appeals</code><span class="doc-op-note">A fellebbezés rögzítése a felfüggesztés/korlátozás ellen (admin bírálja el). <span class="text-nowrap">(app/Http/Controllers/AppealController.php:59)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<h4 id="r-get-error-reporter-my-subscriptions">GET /error-reporter/my-subscriptions <a class="doc-back" href="#sum-support" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A user saját hibajelentés-feliratkozásai (<code>ErrorSubscriptionController</code>).</p>
<ul>
<li><strong>Controller:</strong> <code>App\Http\Controllers\ErrorSubscriptionController&#64;index</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 4 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 14 miss esetén / 5 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_user_subscriptions_index_shows_an_empty_state_instead_of_a_table_without_subscriptions</code></span></td>
<td>1</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200) <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_user_subscriptions_index_falls_back_to_the_raw_route_name_when_untranslated</code> · 2 kérés</span></td>
<td>2</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+MySQL <code>SELECT reported_errors WHERE id IN (…)</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT error_subscriptions WHERE user_id = ?</code><span class="doc-op-note">A user hibákra való feliratkozásainak beolvasása. <span class="text-nowrap">(app/Repositories/EloquentSubscriptionRepository.php:41)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT reported_errors WHERE id IN (…)</code> <em>(ág: #2)</em><span class="doc-op-note">A user által figyelt hibák adatainak beolvasása. <span class="text-nowrap">(app/Repositories/EloquentSubscriptionRepository.php:41)</span></span></li>
</ul>
<h4 id="r-get-error-reporter-my-subscriptions-id">GET /error-reporter/my-subscriptions/{id} <a class="doc-back" href="#sum-support" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Egy hibajelentés-feliratkozás részletei.</p>
<ul>
<li><strong>Controller:</strong> <code>App\Http\Controllers\ErrorSubscriptionController&#64;show</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 2 kérés, 2 teszt, 1 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2, Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 5 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 15 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200) <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_user_subscription_show_falls_back_to_the_raw_route_name_when_untranslated</code> · 2 kérés</span></td>
<td>2</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT error_subscriptions WHERE user_id = ? AND id = ? LIMIT 1</code><span class="doc-op-note">A user hibákra való feliratkozásainak beolvasása. <span class="text-nowrap">(app/Repositories/EloquentSubscriptionRepository.php:49)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT reported_errors WHERE id IN (…)</code><span class="doc-op-note">A user által figyelt hibák adatainak beolvasása. <span class="text-nowrap">(app/Repositories/EloquentSubscriptionRepository.php:49)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-post-error-reporter-subscribe">POST /error-reporter/subscribe <a class="doc-back" href="#sum-support" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Feliratkozás egy hiba értesítéseire.</p>
<ul>
<li><strong>Controller:</strong> <code>App\Http\Controllers\ErrorSubscriptionController&#64;subscribe</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1 (1 írás)</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 0 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 3 miss esetén / 3 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_a_guest_can_subscribe_with_just_an_email_without_being_redirected_to_login</code> · 2 kérés</span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_a_guest_subscription_requires_an_email</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>INSERT error_subscriptions</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>INSERT error_subscriptions</code><span class="doc-op-note">Feliratkozás egy hiba állapotváltozásaira. <span class="text-nowrap">(app/Repositories/EloquentSubscriptionRepository.php:15)</span></span></li>
</ol>
<h4 id="r-post-support-chat">POST /support/chat <a class="doc-back" href="#sum-support" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A support-chatbot válasza a GYIK-kategória és a beszélgetés előzménye alapján.</p>
<ul>
<li><strong>Controller:</strong> <code>SupportChatController&#64;message</code></li>
<li><strong>Middleware:</strong> <code>auth</code>, <code>throttle.light:20,10,support-chat</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 7 (2 írás), Redis 6 (3 írás), tranzakció 2, throttle 1 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 7 (2 írás), Redis 6 (3 írás), tranzakció 2, throttle 1 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 7 olvasás a readerről, 1 olvasás a writerről, 2 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 30 miss esetén / 22 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200) <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_a_logged_in_user_can_reach_the_chat_endpoint</code></span></td>
<td>7</td>
<td>–</td>
<td>6</td>
<td>–</td>
<td>–</td>
<td>5</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>validációs hiba (422)<br><span class="text-muted small">pl. <code>test_a_history_entry_longer_than_2000_characters_is_rejected</code></span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT faq_categories WHERE key = ? LIMIT 1</code>; −Redis <code>GET claude_client:hard_failure</code>; −MySQL <code>SELECT faq_items WHERE faq_category_id = ? AND faq_category_id IS NOT…</code>; −MySQL <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code>; … (+6)</td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_a_guest_is_redirected_to_login</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>EVAL throttle:support-chat:{u|ip}{id} [INCR+EXPIRE]</code>; −MySQL <code>SELECT faq_categories WHERE is_active = ?</code>; −MySQL <code>SELECT faq_categories WHERE key = ? LIMIT 1</code>; −Redis <code>GET claude_client:hard_failure</code>; … (+8)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:support-chat:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT faq_categories WHERE is_active = ?</code><span class="doc-op-note">A GYIK kategóriák betöltése (cache-miss után, illetve a support űrlap/chat kategória-ellenőrzéséhez). <span class="text-nowrap">(app/Models/FaqCategory.php:69)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT faq_categories WHERE key = ? LIMIT 1</code><span class="doc-op-note">A kiválasztott támogatási kategória (GYIK-kategória) betöltése a kulcsa alapján. <span class="text-nowrap">(app/Http/Controllers/SupportChatController.php:23)</span></span></li>
<li><strong>Redis</strong> <code>GET claude_client:hard_failure</code><span class="doc-op-note">Annak ellenőrzése, hogy az Anthropic API tartósan hibás-e (érvénytelen kulcs / elfogyott kredit). Ha igen, az AI-funkciók ki vannak kapcsolva, és nem próbál felesleges hívást indítani. <span class="text-nowrap">(app/Services/ClaudeClient.php:50)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT faq_items WHERE faq_category_id = ? AND faq_category_id IS NOT NULL AND is_active = ?</code><span class="doc-op-note">A GYIK kérdések betöltése a kategóriákhoz. <span class="text-nowrap">(app/Services/SupportChatbotService.php:47)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code><span class="doc-op-note">Annak ellenőrzése, hogy a naplózott hiba/esemény már szerepel-e (aláírás alapján): a hibabejelentő egy sorba vonja az ismétlődőket. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>BEGIN … COMMIT</code><span class="doc-op-note">Adatbázis-tranzakció: a <code>BEGIN</code> és a <code>COMMIT</code> két külön kör az adatbázishoz; a köztes lépések együtt (atomian) érvényesülnek vagy maradnak el. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span>
<ul>
<li><strong>MySQL</strong> <code>INSERT logged_events</code><span class="doc-op-note">Új naplózott esemény (figyelmeztetés/hiba) rögzítése az admin "Exceptions" oldalhoz. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>GET error_reporter:log:skipped:{hash}</code><span class="doc-op-note">A hibanapló-fék számlálója: hányszor maradt ki ugyanannak a hibának az írása az utolsó mentés óta. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>Redis</strong> <code>DEL error_reporter:log:skipped:{hash}</code><span class="doc-op-note">A kihagyott (fékezett) hibanapló-írások számlálójának kiolvasása és törlése (<code>Cache::pull</code>), hogy a következő írás összesítve rögzítse őket. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>Redis</strong> <code>SETEX claude_client:hard_failure</code><span class="doc-op-note">Az AI-kliens tartós hibájának jelzője (pl. érvénytelen kulcs): amíg él, a support chat nem hívja az AI-t. <span class="text-nowrap">(app/Services/ClaudeClient.php:164)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code><span class="doc-op-note">Annak ellenőrzése, hogy a naplózott hiba/esemény már szerepel-e (aláírás alapján): a hibabejelentő egy sorba vonja az ismétlődőket. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>BEGIN … COMMIT</code><span class="doc-op-note">Adatbázis-tranzakció: a <code>BEGIN</code> és a <code>COMMIT</code> két külön kör az adatbázishoz; a köztes lépések együtt (atomian) érvényesülnek vagy maradnak el. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span>
<ul>
<li><strong>MySQL</strong> <code>INSERT logged_events</code><span class="doc-op-note">Új naplózott esemény (figyelmeztetés/hiba) rögzítése az admin "Exceptions" oldalhoz. <span class="text-nowrap">(app/Repositories/EloquentLogRepository.php:15)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>GET error_reporter:log:skipped:{hash}</code><span class="doc-op-note">A hibanapló-fék számlálója: hányszor maradt ki ugyanannak a hibának az írása az utolsó mentés óta. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
<li><strong>Redis</strong> <code>DEL error_reporter:log:skipped:{hash}</code><span class="doc-op-note">A kihagyott (fékezett) hibanapló-írások számlálójának kiolvasása és törlése (<code>Cache::pull</code>), hogy a következő írás összesítve rögzítse őket. <span class="text-nowrap">(app/Support/ErrorReporting/SignatureWriteThrottle.php:69)</span></span></li>
</ol>
<h4 id="r-get-support-my-tickets">GET /support/my-tickets <a class="doc-back" href="#sum-support" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A user saját support jegyeinek listája.</p>
<ul>
<li><strong>Controller:</strong> <code>SupportTicketController&#64;index</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 5 kérés, 5 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2, Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 5 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 15 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_list_shows_only_the_users_own_tickets</code></span></td>
<td>2</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_an_unverified_user_without_a_profile_can_open_escape_routes</code> · 3 kérés</span></td>
<td>1</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT support_tickets WHERE user_id = ? AND user_id IS NOT NULL LIMI…</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/login</code><br><span class="text-muted small">pl. <code>test_a_guest_is_redirected_to_login</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT COUNT support_tickets WHERE user_id = ? AND user_id IS NOT NULL</code>; −MySQL <code>SELECT support_tickets WHERE user_id = ? AND user_id IS NOT NULL LIMI…</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT COUNT support_tickets WHERE user_id = ? AND user_id IS NOT NULL</code><span class="doc-op-note">A user ticketjeinek száma a listaoldal oldaltörés/üres állapot kezeléséhez. <span class="text-nowrap">(app/Http/Controllers/SupportTicketController.php:21)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT support_tickets WHERE user_id = ? AND user_id IS NOT NULL LIMIT 20</code><span class="doc-op-note">A user ticketjeinek beolvasása (lista, részletek, export, törlés). <span class="text-nowrap">(app/Http/Controllers/SupportTicketController.php:21)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-get-support-my-tickets-id">GET /support/my-tickets/{id} <a class="doc-back" href="#sum-support" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Egy support jegy beszélgetése.</p>
<ul>
<li><strong>Controller:</strong> <code>SupportTicketController&#64;show</code></li>
<li><strong>Middleware:</strong> <code>auth</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2, Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 5 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 15 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_a_ticket_shows_the_users_message_and_the_admin_replies</code></span></td>
<td>2</td>
<td>–</td>
<td>1 / 0</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>nem található (404)<br><span class="text-muted small">pl. <code>test_another_users_ticket_is_not_found</code> · 2 kérés</span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT support_ticket_replies WHERE support_ticket_id IN (…)</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT support_tickets WHERE user_id = ? AND user_id IS NOT NULL AND id = ? LIMIT 1</code><span class="doc-op-note">A user ticketjeinek beolvasása (lista, részletek, export, törlés). <span class="text-nowrap">(app/Http/Controllers/SupportTicketController.php:30)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT support_ticket_replies WHERE support_ticket_id IN (…)</code><span class="doc-op-note">A ticketekhez tartozó válaszok beolvasása (megjelenítés, export). <span class="text-nowrap">(app/Http/Controllers/SupportTicketController.php:30)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-get-support-report">GET /support/report <a class="doc-back" href="#sum-support" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Support bejelentés űrlapja.</p>
<ul>
<li><strong>Controller:</strong> <code>SupportReportController&#64;index</code></li>
<li><strong>Mérés:</strong> 6 kérés, 6 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2, Redis 4 (1 írás)</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 5 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 18 miss esetén / 6 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_logged_in_user_sees_every_category_on_the_report_page</code> · 5 kérés</span></td>
<td>2 / 0</td>
<td>–</td>
<td>4 / 2</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_the_page_reports_ai_as_disabled_when_no_anthropic_key_is_configured</code></span></td>
<td>2 / 0</td>
<td>–</td>
<td>3 / 1</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>−Redis <code>GET claude_client:hard_failure</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET published_faq_content</code><span class="doc-op-note">A GYIK (kategóriák és kérdések) a cache-ből, hogy a GYIK oldal és a support űrlap ne olvasson MySQL-ből minden megnyitáskor. <span class="text-nowrap">(app/Services/FaqContentService.php:35)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT faq_categories WHERE is_active = ?</code> <em>(miss esetén)</em><span class="doc-op-note">A GYIK kategóriák betöltése (cache-miss után, illetve a support űrlap/chat kategória-ellenőrzéséhez). <span class="text-nowrap">(app/Services/FaqContentService.php:78)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT faq_items WHERE faq_category_id IN (…) AND is_active = ?</code> <em>(miss esetén)</em><span class="doc-op-note">A GYIK kérdések betöltése a kategóriákhoz. <span class="text-nowrap">(app/Services/FaqContentService.php:78)</span></span></li>
<li><strong>Redis</strong> <code>SETEX published_faq_content</code> <em>(miss esetén)</em><span class="doc-op-note">A GYIK-tartalom cache-be írása a két MySQL-lekérdezés után. <span class="text-nowrap">(app/Services/FaqContentService.php:35)</span></span></li>
<li><strong>Redis</strong> <code>GET claude_client:hard_failure</code><span class="doc-op-note">Annak ellenőrzése, hogy az Anthropic API tartósan hibás-e (érvénytelen kulcs / elfogyott kredit). Ha igen, az AI-funkciók ki vannak kapcsolva, és nem próbál felesleges hívást indítani. <span class="text-nowrap">(app/Services/ClaudeClient.php:50)</span></span></li>
<li><strong>Redis</strong> <code>MGET profile:{id}</code> <em>(csak miss esetén: melegen a memóból jön)</em> <em>(nézet)</em><span class="doc-op-note">A profil(ok) a cache-ből (<code>Profile::cachedMany()</code>): a profil-teljesség ellenőrzése, a navbar-avatar és a listák is ebből dolgoznak; a hiányzókat egy MySQL-lekérdezés tölti. <span class="text-nowrap">(app/Models/Concerns/CachedByUserId.php:62)</span></span></li>
</ol>
<h4 id="r-post-support-report">POST /support/report <a class="doc-back" href="#sum-support" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Support bejelentés beküldése (jegy létrehozása).</p>
<ul>
<li><strong>Controller:</strong> <code>SupportReportController&#64;store</code></li>
<li><strong>Middleware:</strong> <code>throttle.light:5,60,support-report</code></li>
<li><strong>Mérés:</strong> 12 kérés, 7 teszt, 5 ág (további 1 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3 (1 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 3 (1 írás), Queue 1, throttle 1 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 5 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 17 miss esetén / 9 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>átirányítás (302) → <code>/support/report</code><br><span class="text-muted small">pl. <code>test_logged_in_user_can_submit_a_ticket_for_an_allowed_category</code> · 2 kérés</span></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>átirányítás (302) → <code>/support/report</code><br><span class="text-muted small">pl. <code>test_guest_can_submit_the_other_category_directly_with_an_email</code></span></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>1</td>
<td>+MySQL <code>SELECT faq_categories WHERE is_active = ? AND guest_reportable = ?</code>; −MySQL <code>SELECT faq_categories WHERE is_active = ?</code>; −MySQL <code>SELECT faq_categories WHERE key = ? LIMIT 1</code></td>
</tr>
<tr>
<td>3</td>
<td>átirányítás (302) → <code>/</code><br><span class="text-muted small">pl. <code>test_guest_cannot_submit_a_ticket_for_a_non_guest_reportable_category</code></span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+MySQL <code>SELECT faq_categories WHERE is_active = ? AND guest_reportable = ?</code>; −MySQL <code>SELECT faq_categories WHERE is_active = ?</code>; −MySQL <code>SELECT faq_categories WHERE key = ? LIMIT 1</code>; −MySQL <code>INSERT support_tickets</code>; −job <code>job: RecordHybridAuditLogJob</code>; … (+2)</td>
</tr>
<tr>
<td>4</td>
<td>validációs hiba (422)<br><span class="text-muted small">pl. <code>test_a_route_still_stops_at_its_own_limit</code> · 5 kérés</span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT faq_categories WHERE key = ? LIMIT 1</code>; −MySQL <code>INSERT support_tickets</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; … (+1)</td>
</tr>
<tr>
<td>5</td>
<td>túl sok kérés (429)<br><span class="text-muted small">pl. <code>test_a_route_still_stops_at_its_own_limit</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT faq_categories WHERE is_active = ?</code>; −MySQL <code>SELECT faq_categories WHERE key = ? LIMIT 1</code>; −MySQL <code>INSERT support_tickets</code>; −job <code>job: RecordHybridAuditLogJob</code>; … (+2)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EVAL throttle:support-report:{u|ip}{id} [INCR+EXPIRE]</code> <em>(throttle)</em><span class="doc-op-note">A <code>throttle.light</code> számlálója egyetlen Lua-hívással (<code>INCR</code>, az első találatnál <code>EXPIRE</code>): a limit fölött a kérés 429-cel áll meg. Útvonalanként saját előtag (lásd <code>routes/web.php</code>). <span class="text-nowrap">(app/Http/Middleware/LightThrottle.php:71)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT faq_categories WHERE is_active = ?</code><span class="doc-op-note">A GYIK kategóriák betöltése (cache-miss után, illetve a support űrlap/chat kategória-ellenőrzéséhez). <span class="text-nowrap">(app/Models/FaqCategory.php:69)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT faq_categories WHERE key = ? LIMIT 1</code><span class="doc-op-note">A kiválasztott támogatási kategória (GYIK-kategória) betöltése a kulcsa alapján. <span class="text-nowrap">(app/Http/Controllers/SupportReportController.php:52)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT support_tickets</code><span class="doc-op-note">A beküldött hibabejelentés (ticket) mentése. <span class="text-nowrap">(app/Http/Controllers/SupportReportController.php:62)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>SELECT faq_categories WHERE is_active = ? AND guest_reportable = ?</code> <em>(ág: #2, #3)</em><span class="doc-op-note">A vendégként is bejelenthető kategóriák kulcsai, a bejelentő űrlap validációjához. <span class="text-nowrap">(app/Models/FaqCategory.php:69)</span></span></li>
</ul>
<h3 id="grp-api">Mobil API és belső (booker-node) végpontok</h3>
<p>Állapotmentes (JWT) mobil API és a booker-node által hívott belső végpontok - session nélkül.</p>
<h4 id="r-post-api-v1-auth-login">POST /api/v1/auth/login <a class="doc-back" href="#sum-api" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Mobil API belépés (e-mail + jelszó): access JWT és refresh token kiadása.</p>
<ul>
<li><strong>Controller:</strong> <code>Api\AuthController&#64;login</code></li>
<li><strong>Middleware:</strong> <code>throttle:api-login</code></li>
<li><strong>Mérés:</strong> 15 kérés, 10 teszt, 5 ág (további 2 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2 (1 írás), Redis 4 (3 írás), Queue 1, throttle 5 Redis, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2 (1 írás), Redis 4 (3 írás), Queue 1, throttle 5 Redis, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 12 miss esetén / 12 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_login_returns_a_token_pair_that_authenticates_the_user</code></span></td>
<td>2</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>1</td>
<td>4</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>validációs hiba (422)<br><span class="text-muted small">pl. <code>test_login_returns_422_for_an_unknown_email</code> · 6 kérés</span></td>
<td>1</td>
<td>–</td>
<td>4</td>
<td>–</td>
<td>1</td>
<td>3</td>
<td>+Redis <code>EVAL api_login:{email}|{ip}:timer [SETEX, ha nincs (add)]</code>; +Redis <code>EVAL api_login:{email}|{ip} [SETEX, ha nincs (add)]</code>; +Redis <code>INCRBY api-login:{email}|{ip}</code>; −Redis <code>DEL api-login:{email}|{ip}</code>; −Redis <code>DEL api-login:{email}|{ip}:timer</code>; −Redis <code>SETEX auth_user:{id}</code>; −MySQL <code>INSERT refresh_tokens</code></td>
</tr>
<tr>
<td>3</td>
<td>tiltott (403)<br><span class="text-muted small">pl. <code>test_login_returns_403_for_a_suspended_account</code> · 3 kérés</span></td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>−Redis <code>SETEX auth_user:{id}</code>; −job <code>job: RecordHybridAuditLogJob</code>; −worker DynamoDB <code>PutItem audit_logs</code>; −worker Redis <code>RPUSH audit_logs:s3_buffer</code>; … (+1)</td>
</tr>
<tr>
<td>4</td>
<td>túl sok kérés (429)<br><span class="text-muted small">pl. <code>test_login_returns_429_after_five_failed_attempts</code></span></td>
<td>–</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>+Redis <code>GET api_login:{email}|{ip}:timer</code>; −MySQL <code>SELECT users WHERE email = ? AND deleted_at IS NULL LIMIT 1</code>; −Redis <code>DEL api-login:{email}|{ip}</code>; −Redis <code>DEL api-login:{email}|{ip}:timer</code>; −Redis <code>SETEX auth_user:{id}</code>; … (+1)</td>
</tr>
<tr>
<td>5</td>
<td>validációs hiba (422)<br><span class="text-muted small">pl. <code>test_login_returns_422_when_the_credentials_are_missing</code> · 2 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET api_login:{email}|{ip}</code>; −MySQL <code>SELECT users WHERE email = ? AND deleted_at IS NULL LIMIT 1</code>; −Redis <code>DEL api-login:{email}|{ip}</code>; −Redis <code>DEL api-login:{email}|{ip}:timer</code>; … (+5)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET {hash}</code> <em>(throttle)</em><span class="doc-op-note">A klasszikus <code>throttle:</code> számlálójának olvasása (<code>RateLimiter</code>): a kérés előtt a limit ellenőrzéséhez, a válasz után még egyszer az <code>X-RateLimit-Remaining</code> fejléchez.</span></li>
<li><strong>Redis</strong> <code>EVAL {hash}:timer [SETEX, ha nincs (add)]</code> <em>(throttle)</em><span class="doc-op-note">A throttle-ablak lejárati időpontjának rögzítése, ha még nincs (<code>Cache::add</code>, Lua).</span></li>
<li><strong>Redis</strong> <code>EVAL {hash} [SETEX, ha nincs (add)]</code> <em>(throttle)</em><span class="doc-op-note">A throttle-számláló létrehozása 0-val, ha még nincs (<code>Cache::add</code>, Lua).</span></li>
<li><strong>Redis</strong> <code>INCRBY {hash}</code> <em>(throttle)</em><span class="doc-op-note">A throttle-számláló növelése.</span></li>
<li><strong>Redis</strong> <code>GET api_login:{email}|{ip}</code><span class="doc-op-note">A belépési kísérletek számlálója (<code>RateLimiter</code>, kulcs: e-mail + IP): túl sok sikertelen próba után a belépés zárolva (jelszó-találgatás elleni védelem). <span class="text-nowrap">(app/Http/Requests/ApiLoginRequest.php:101)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE email = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">A user megkeresése e-mail cím alapján (a törölt fiókokat a soft delete kihagyja): a belépés, a jelszó-visszaállítás és a belépő link ezzel azonosítja a fiókot. <span class="text-nowrap">(app/Http/Requests/ApiLoginRequest.php:68)</span></span></li>
<li><strong>Redis</strong> <code>DEL api-login:{email}|{ip}</code><span class="doc-op-note">A belépési kísérletek számlálójának nullázása sikeres belépés után. <span class="text-nowrap">(app/Http/Requests/ApiLoginRequest.php:85)</span></span></li>
<li><strong>Redis</strong> <code>DEL api-login:{email}|{ip}:timer</code><span class="doc-op-note">A kísérlet-számláló ablakának törlése (sikeres művelet után a számláló nullázódik). <span class="text-nowrap">(app/Http/Requests/ApiLoginRequest.php:85)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Listeners/CacheUserOnLogin.php:34)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
<li><strong>MySQL</strong> <code>INSERT refresh_tokens</code><span class="doc-op-note">Új refresh token család létrehozása a mobil belépéskor (bejelentkezésenként egy sor). <span class="text-nowrap">(app/Services/RefreshTokenService.php:60)</span></span></li>
<li><strong>Redis</strong> <code>GET {hash}</code> <em>(throttle)</em><span class="doc-op-note">A klasszikus <code>throttle:</code> számlálójának olvasása (<code>RateLimiter</code>): a kérés előtt a limit ellenőrzéséhez, a válasz után még egyszer az <code>X-RateLimit-Remaining</code> fejléchez.</span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>Redis</strong> <code>EVAL api_login:{email}|{ip}:timer [SETEX, ha nincs (add)]</code> <em>(ág: #2)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) ablakának indítása: a lejárat időpontja, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Http/Requests/ApiLoginRequest.php:79)</span></span></li>
<li><strong>Redis</strong> <code>EVAL api_login:{email}|{ip} [SETEX, ha nincs (add)]</code> <em>(ág: #2)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) létrehozása 0-val, ha még nincs (<code>Cache::add</code>, Lua). <span class="text-nowrap">(app/Http/Requests/ApiLoginRequest.php:79)</span></span></li>
<li><strong>Redis</strong> <code>INCRBY api-login:{email}|{ip}</code> <em>(ág: #2)</em><span class="doc-op-note">Kísérlet-számláló (<code>RateLimiter</code>) növelése. <span class="text-nowrap">(app/Http/Requests/ApiLoginRequest.php:79)</span></span></li>
<li><strong>Redis</strong> <code>GET api_login:{email}|{ip}:timer</code> <em>(ág: #4)</em><span class="doc-op-note">A zárolás lejáratának olvasása (a „próbáld újra X mp múlva” üzenethez). <span class="text-nowrap">(app/Http/Requests/ApiLoginRequest.php:101)</span></span></li>
</ul>
<h4 id="r-post-api-v1-auth-logout">POST /api/v1/auth/logout <a class="doc-back" href="#sum-api" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Kijelentkezés: a refresh token(ek) törlése, az access token Redis-blacklistre kerül.</p>
<ul>
<li><strong>Controller:</strong> <code>Api\AuthController&#64;logout</code></li>
<li><strong>Middleware:</strong> <code>App\Http\Middleware\JwtAuthMiddleware:strict</code></li>
<li><strong>Mérés:</strong> 3 kérés, 3 teszt, 2 ág (további 1 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1 (1 írás), Redis 3 (2 írás), Queue 1, workerben 2</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 1 (1 írás), Redis 3 (2 írás), Queue 1, workerben 2</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 0 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 5 miss esetén / 5 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (204)<br><span class="text-muted small">pl. <code>test_logout_from_all_devices_revokes_every_session</code></span></td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>3</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (204)<br><span class="text-muted small">pl. <code>test_logout_does_not_revoke_another_users_session_with_the_same_session_id</code></span></td>
<td>1</td>
<td>–</td>
<td>3</td>
<td>–</td>
<td>1</td>
<td>3</td>
<td>+MySQL <code>DELETE refresh_tokens WHERE user_id = ? AND family_id = ?</code>; −MySQL <code>DELETE refresh_tokens WHERE user_id = ?</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EXISTS jwt:blacklist:{uuid}</code> <em>(JWT)</em> <em>(fő Redis)</em><span class="doc-op-note">A mobil access token visszavonás-ellenőrzése (kijelentkezett token tiltólistája), csak a <code>jwt.auth:strict</code> végpontokon. <span class="text-nowrap">(app/Services/AccessTokenBlacklist.php:69)</span></span></li>
<li><strong>MySQL</strong> <code>DELETE refresh_tokens WHERE user_id = ?</code><span class="doc-op-note">A user API refresh tokenjeinek törlése (kijelentkezés / jelszócsere / visszaállítás), így a mobil bejelentkezések is megszűnnek. <span class="text-nowrap">(app/Services/RefreshTokenService.php:178)</span></span></li>
<li><strong>Redis</strong> <code>SETEX jwt:blacklist:{uuid}</code> <em>(fő Redis)</em><span class="doc-op-note">A kijelentkezett access token felvétele a tiltólistára a token hátralévő élettartamára. <span class="text-nowrap">(app/Services/AccessTokenBlacklist.php:55)</span></span></li>
<li><strong>Redis</strong> <code>DEL auth_user:{id}</code><span class="doc-op-note">A user cache-bejegyzésének törlése, mert a user adata vagy bejelentkezési állapota megváltozott (belépés/kilépés, nyelv-, régió- vagy fiókadat-módosítás); a következő kérés frissen tölti be a MySQL-ből. <span class="text-nowrap">(app/Listeners/RemoveUserFromCacheOnLogout.php:25)</span></span></li>
<li><strong>Queue</strong> <code>job: RecordHybridAuditLogJob</code> <em>(sor: audit-logs)</em>
<ul>
<li><strong>DynamoDB</strong> <code>PutItem audit_logs</code><span class="doc-op-note">Az audit-esemény mentése a "friss" audit táblába (30 napos TTL): innen olvas az admin audit-napló és a user előzmény-oldala, az S3-archívum mellett. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:149)</span></span></li>
<li><strong>Redis</strong> <code>RPUSH audit_logs:s3_buffer</code> <em>(fő Redis)</em><span class="doc-op-note">Az audit-esemény pufferelése egy Redis-listába. Az audit-logs:flush-s3 parancs 5 percenként batch-ben írja ki S3-ra (hosszú távú archívum), így nem keletkezik eseményenként egy apró S3-fájl. <span class="text-nowrap">(app/Jobs/RecordHybridAuditLogJob.php:173)</span></span></li>
</ul>
</li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>DELETE refresh_tokens WHERE user_id = ? AND family_id = ?</code> <em>(ág: #2)</em><span class="doc-op-note">Mobil kijelentkezés: az eszköz refresh token-családjának törlése. <span class="text-nowrap">(app/Services/RefreshTokenService.php:169)</span></span></li>
</ul>
<h4 id="r-get-api-v1-auth-me">GET /api/v1/auth/me <a class="doc-back" href="#sum-api" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>A bejelentkezett user adatai (a tokenből).</p>
<ul>
<li><strong>Controller:</strong> <code>Api\AuthController&#64;me</code></li>
<li><strong>Middleware:</strong> <code>App\Http\Middleware\JwtAuthMiddleware:strict</code></li>
<li><strong>Mérés:</strong> 5 kérés, 5 teszt, 2 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> Redis 1</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 1</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 1 miss esetén / 1 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200), nincs hitelesítve (401)<br><span class="text-muted small">pl. <code>test_login_returns_a_token_pair_that_authenticates_the_user</code> · 4 kérés</span></td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>nincs hitelesítve (401)<br><span class="text-muted small">pl. <code>test_me_returns_401_without_an_access_token</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>EXISTS jwt:blacklist:{uuid}</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>EXISTS jwt:blacklist:{uuid}</code> <em>(JWT)</em> <em>(fő Redis)</em><span class="doc-op-note">A mobil access token visszavonás-ellenőrzése (kijelentkezett token tiltólistája), csak a <code>jwt.auth:strict</code> végpontokon. <span class="text-nowrap">(app/Services/AccessTokenBlacklist.php:69)</span></span></li>
</ol>
<h4 id="r-post-api-v1-auth-refresh">POST /api/v1/auth/refresh <a class="doc-back" href="#sum-api" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Refresh token forgatása: új access és új refresh token (friss DB-adatból dönt).</p>
<ul>
<li><strong>Controller:</strong> <code>Api\AuthController&#64;refresh</code></li>
<li><strong>Middleware:</strong> <code>throttle:api-refresh</code></li>
<li><strong>Mérés:</strong> 37 kérés, 7 teszt, 8 ág (további 1 ág csak azért rövidebb, mert a teszt fake-eli a queue-t/eseményeket/értesítéseket - ezeket nem mutatjuk)</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 3 (1 írás), tranzakció 1, throttle 5 Redis</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 3 (1 írás), tranzakció 1, throttle 5 Redis</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 0 olvasás a readerről, 2 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 10 miss esetén / 10 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_refresh_returns_a_new_pair_and_replaces_the_used_refresh_token</code></span></td>
<td>3</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>nincs hitelesítve (401) <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_refresh_returns_401_for_a_deleted_account</code></span></td>
<td>7</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>4</td>
<td>+MySQL <code>BEGIN</code>; +MySQL <code>DELETE refresh_tokens WHERE id = ?</code>; +MySQL <code>COMMIT</code>; +MySQL <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code>; … (+5); −MySQL <code>UPDATE refresh_tokens SET token_hash, previous_token_hash, rotated_at…</code></td>
</tr>
<tr>
<td>3</td>
<td>nincs hitelesítve (401) <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_refresh_returns_401_for_an_unknown_refresh_token</code> · 2 kérés</span></td>
<td>4</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>3</td>
<td>+MySQL <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>BEGIN</code>; +MySQL <code>INSERT reported_errors</code>; +MySQL <code>COMMIT</code>; … (+4); −MySQL <code>SELECT refresh_tokens WHERE family_id = ? LIMIT 1</code>; −MySQL <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code>; −MySQL <code>UPDATE refresh_tokens SET token_hash, previous_token_hash, rotated_at…</code></td>
</tr>
<tr>
<td>4</td>
<td>nincs hitelesítve (401) <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_a_burst_of_api_refreshes_does_not_block_api_logins_from_the_same_ip</code> · 28 kérés</span></td>
<td>3</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>+MySQL <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>UPDATE logged_events SET occurrences, updated_at WHERE id = ?</code>; +Redis <code>GET error_reporter:log:skipped:{hash}</code>; … (+1); −MySQL <code>BEGIN</code>; −MySQL <code>SELECT refresh_tokens WHERE family_id = ? LIMIT 1</code>; −MySQL <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code>; −MySQL <code>UPDATE refresh_tokens SET token_hash, previous_token_hash, rotated_at…</code>; … (+1)</td>
</tr>
<tr>
<td>5</td>
<td>nincs hitelesítve (401) <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_a_burst_of_api_refreshes_does_not_block_api_logins_from_the_same_ip</code></span></td>
<td>3</td>
<td>–</td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>2</td>
<td>+MySQL <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code>; +MySQL <code>UPDATE logged_events SET occurrences, last_seen_at, updated_at WHERE …</code>; +Redis <code>GET error_reporter:log:skipped:{hash}</code>; … (+1); −MySQL <code>BEGIN</code>; −MySQL <code>SELECT refresh_tokens WHERE family_id = ? LIMIT 1</code>; −MySQL <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code>; −MySQL <code>UPDATE refresh_tokens SET token_hash, previous_token_hash, rotated_at…</code>; … (+1)</td>
</tr>
<tr>
<td>6</td>
<td>tiltott (403)<br><span class="text-muted small">pl. <code>test_refresh_returns_403_for_a_suspended_user_and_keeps_the_refresh_token_usable</code></span></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+MySQL <code>ROLLBACK</code>; −MySQL <code>UPDATE refresh_tokens SET token_hash, previous_token_hash, rotated_at…</code>; −MySQL <code>COMMIT</code></td>
</tr>
<tr>
<td>7</td>
<td>validációs hiba (422)<br><span class="text-muted small">pl. <code>test_refresh_returns_422_without_a_refresh_token</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>BEGIN</code>; −MySQL <code>SELECT refresh_tokens WHERE family_id = ? LIMIT 1</code>; −MySQL <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code>; −MySQL <code>UPDATE refresh_tokens SET token_hash, previous_token_hash, rotated_at…</code>; … (+1)</td>
</tr>
<tr>
<td>8</td>
<td>túl sok kérés (429)<br><span class="text-muted small">pl. <code>test_a_burst_of_api_refreshes_does_not_block_api_logins_from_the_same_ip</code></span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+Redis <code>GET {hash}:timer</code>; −Redis <code>GET {hash}</code>; −Redis <code>EVAL {hash}:timer [SETEX, ha nincs (add)]</code>; −Redis <code>EVAL {hash} [SETEX, ha nincs (add)]</code>; −Redis <code>INCRBY {hash}</code>; … (+5)</td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET {hash}</code> <em>(throttle)</em><span class="doc-op-note">A klasszikus <code>throttle:</code> számlálójának olvasása (<code>RateLimiter</code>): a kérés előtt a limit ellenőrzéséhez, a válasz után még egyszer az <code>X-RateLimit-Remaining</code> fejléchez.</span></li>
<li><strong>Redis</strong> <code>EVAL {hash}:timer [SETEX, ha nincs (add)]</code> <em>(throttle)</em><span class="doc-op-note">A throttle-ablak lejárati időpontjának rögzítése, ha még nincs (<code>Cache::add</code>, Lua).</span></li>
<li><strong>Redis</strong> <code>EVAL {hash} [SETEX, ha nincs (add)]</code> <em>(throttle)</em><span class="doc-op-note">A throttle-számláló létrehozása 0-val, ha még nincs (<code>Cache::add</code>, Lua).</span></li>
<li><strong>Redis</strong> <code>INCRBY {hash}</code> <em>(throttle)</em><span class="doc-op-note">A throttle-számláló növelése.</span></li>
<li><strong>MySQL</strong> <code>BEGIN … COMMIT</code><span class="doc-op-note">Adatbázis-tranzakció: a <code>BEGIN</code> és a <code>COMMIT</code> két külön kör az adatbázishoz; a köztes lépések együtt (atomian) érvényesülnek vagy maradnak el. <span class="text-nowrap">(app/Services/RefreshTokenService.php:89)</span></span>
<ul>
<li><strong>MySQL</strong> <code>SELECT refresh_tokens WHERE family_id = ? LIMIT 1</code><span class="doc-op-note">A refresh token családjának beolvasása a frissítés ellenőrzéséhez (lopás-észlelés is). <span class="text-nowrap">(app/Services/RefreshTokenService.php:95)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(app/Services/RefreshTokenService.php:114)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE refresh_tokens SET token_hash, previous_token_hash, rotated_at, successor_ciphertext, updated_at WHERE id = ?</code><span class="doc-op-note">A refresh token forgatása: ugyanaz a sor új token-hash-t kap (az előző rövid türelmi idővel még elfogadott). <span class="text-nowrap">(app/Services/RefreshTokenService.php:131)</span></span></li>
</ul>
</li>
<li><strong>Redis</strong> <code>GET {hash}</code> <em>(throttle)</em><span class="doc-op-note">A klasszikus <code>throttle:</code> számlálójának olvasása (<code>RateLimiter</code>): a kérés előtt a limit ellenőrzéséhez, a válasz után még egyszer az <code>X-RateLimit-Remaining</code> fejléchez.</span></li>
</ol>
<p><strong>A többi ág saját műveletei</strong> (az 1. ágban nem szereplők):</p>
<ul>
<li><strong>MySQL</strong> <code>DELETE refresh_tokens WHERE id = ?</code> <em>(ág: #2)</em><span class="doc-op-note">A lejárt vagy visszavont refresh token sorának törlése a frissítési kísérletkor. <span class="text-nowrap">(app/Services/RefreshTokenService.php:117)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code> <em>(útvonal-paraméter)</em> <em>(ág: #2, #3, #4, #5)</em><span class="doc-op-note">A bejelentett hiba megkeresése aláírás (signature) alapján: ugyanaz a hiba egy sorba vonódik. <span class="text-nowrap">(route model binding)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT reported_errors</code> <em>(útvonal-paraméter)</em> <em>(ág: #2, #3)</em><span class="doc-op-note">Új hiba rögzítése a hibabejelentések közé (a booker-node jelentette hiba). <span class="text-nowrap">(route model binding)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT logged_events WHERE (signature = ?) LIMIT 1</code> <em>(útvonal-paraméter)</em> <em>(ág: #2, #3, #4, #5)</em><span class="doc-op-note">Annak ellenőrzése, hogy a naplózott hiba/esemény már szerepel-e (aláírás alapján): a hibabejelentő egy sorba vonja az ismétlődőket. <span class="text-nowrap">(route model binding)</span></span></li>
<li><strong>MySQL</strong> <code>INSERT logged_events</code> <em>(útvonal-paraméter)</em> <em>(ág: #2, #3)</em><span class="doc-op-note">Új naplózott esemény (figyelmeztetés/hiba) rögzítése az admin "Exceptions" oldalhoz. <span class="text-nowrap">(route model binding)</span></span></li>
<li><strong>Redis</strong> <code>GET error_reporter:log:skipped:{hash}</code> <em>(útvonal-paraméter)</em> <em>(ág: #2, #3, #4, #5)</em><span class="doc-op-note">A hibanapló-fék számlálója: hányszor maradt ki ugyanannak a hibának az írása az utolsó mentés óta. <span class="text-nowrap">(route model binding)</span></span></li>
<li><strong>Redis</strong> <code>DEL error_reporter:log:skipped:{hash}</code> <em>(útvonal-paraméter)</em> <em>(ág: #2, #3, #4, #5)</em><span class="doc-op-note">A kihagyott (fékezett) hibanapló-írások számlálójának kiolvasása és törlése (<code>Cache::pull</code>), hogy a következő írás összesítve rögzítse őket. <span class="text-nowrap">(route model binding)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE logged_events SET occurrences, updated_at WHERE id = ?</code> <em>(útvonal-paraméter)</em> <em>(ág: #4)</em><span class="doc-op-note">Ismétlődő hiba/figyelmeztetés: a meglévő sor számlálójának növelése új sor helyett. <span class="text-nowrap">(route model binding)</span></span></li>
<li><strong>MySQL</strong> <code>UPDATE logged_events SET occurrences, last_seen_at, updated_at WHERE id = ?</code> <em>(útvonal-paraméter)</em> <em>(ág: #5)</em><span class="doc-op-note">Ismétlődő esemény: a számláló és az utolsó előfordulás frissítése új sor helyett. <span class="text-nowrap">(route model binding)</span></span></li>
<li><strong>Redis</strong> <code>GET {hash}:timer</code> <em>(throttle)</em> <em>(ág: #8)</em><span class="doc-op-note">A throttle-ablak lejáratának olvasása (a 429-es válasz <code>Retry-After</code> fejlécéhez).</span></li>
</ul>
<h4 id="r-post-api-internal-chat-push-fallback">POST /api/internal/chat/push-fallback <a class="doc-back" href="#sum-api" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Átmeneti: csak a régi booker-node-verzió hívja (FCM push új üzenetről, ha a címzett nincs websocketen). 2026-10-13 óta a Laravel a <code>PUBLISH</code> eredményéből maga dönt a push-ról.</p>
<ul>
<li><strong>Controller:</strong> <code>Internal\ChatPushController&#64;notifyNewMessage</code></li>
<li><strong>Middleware:</strong> <code>internal.secret</code></li>
<li><strong>Mérés:</strong> 6 kérés, 6 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2, Redis 4 (2 írás), Queue 1</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 2, Queue 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 2 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 7 miss esetén / 3 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_it_queues_the_push_on_the_external_queue_for_a_valid_pair</code></span></td>
<td>2 / 0</td>
<td>–</td>
<td>4 / 2</td>
<td>–</td>
<td>1</td>
<td>2</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_it_reports_user_not_found_for_an_unknown_recipient</code></span></td>
<td>2 / 1</td>
<td>–</td>
<td>3 / 2</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>+MySQL <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code>; −job <code>job: SendChatPushJob</code></td>
</tr>
<tr>
<td>3</td>
<td>sikeres (200), tiltott (403), validációs hiba (422)<br><span class="text-muted small">pl. <code>test_a_request_without_the_secret_header_is_rejected</code> · 4 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET auth_user:{id}</code>; −job <code>job: SendChatPushJob</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Models/User.php:253)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code> <em>(miss esetén)</em><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(app/Models/User.php:263)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Models/User.php:267)</span></span></li>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Models/User.php:253)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code> <em>(miss esetén)</em><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(app/Models/User.php:263)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Models/User.php:267)</span></span></li>
<li><strong>Queue</strong> <code>job: SendChatPushJob</code> <em>(alap sor)</em></li>
</ol>
<h4 id="r-post-api-internal-errors-report">POST /api/internal/errors/report <a class="doc-back" href="#sum-api" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Csak a booker-node hívja: a node-oldali hibák jelentése.</p>
<ul>
<li><strong>Controller:</strong> <code>Internal\ExternalErrorReportController&#64;store</code></li>
<li><strong>Middleware:</strong> <code>internal.secret</code></li>
<li><strong>Mérés:</strong> 6 kérés, 5 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 2 (1 írás), tranzakció 1</li>
<li><strong>Ugyanez, találat esetén:</strong> MySQL 2 (1 írás), tranzakció 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 1 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 4 miss esetén / 4 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200) <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_it_creates_a_reported_error_with_source_booker_node</code> · 2 kérés</span></td>
<td>2</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200) <em>(a tesztben hiba/figyelmeztetés naplózódott)</em><br><span class="text-muted small">pl. <code>test_repeated_reports_with_the_same_class_file_and_line_do_not_duplicate</code></span></td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>BEGIN</code>; −MySQL <code>INSERT reported_errors</code>; −MySQL <code>COMMIT</code></td>
</tr>
<tr>
<td>3</td>
<td>tiltott (403), validációs hiba (422)<br><span class="text-muted small">pl. <code>test_a_request_without_the_secret_header_is_rejected</code> · 3 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−MySQL <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code>; −MySQL <code>BEGIN</code>; −MySQL <code>INSERT reported_errors</code>; −MySQL <code>COMMIT</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>MySQL</strong> <code>SELECT reported_errors WHERE (signature = ?) LIMIT 1</code><span class="doc-op-note">A bejelentett hiba megkeresése aláírás (signature) alapján: ugyanaz a hiba egy sorba vonódik. <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
<li><strong>MySQL</strong> <code>BEGIN … COMMIT</code><span class="doc-op-note">Adatbázis-tranzakció: a <code>BEGIN</code> és a <code>COMMIT</code> két külön kör az adatbázishoz; a köztes lépések együtt (atomian) érvényesülnek vagy maradnak el. <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span>
<ul>
<li><strong>MySQL</strong> <code>INSERT reported_errors</code><span class="doc-op-note">Új hiba rögzítése a hibabejelentések közé (a booker-node jelentette hiba). <span class="text-nowrap">(app/Repositories/EloquentErrorRepository.php:15)</span></span></li>
</ul>
</li>
</ol>
<h4 id="r-post-api-internal-notifications-push-fallback">POST /api/internal/notifications/push-fallback <a class="doc-back" href="#sum-api" title="Vissza az összesítő táblázathoz">&uarr; összesítő</a></h4>
<p>Átmeneti: csak a régi booker-node-verzió hívja (FCM push értesítésről, ha a címzett nincs websocketen).</p>
<ul>
<li><strong>Controller:</strong> <code>Internal\NotificationPushController&#64;pushFallback</code></li>
<li><strong>Middleware:</strong> <code>internal.secret</code></li>
<li><strong>Mérés:</strong> 6 kérés, 6 teszt, 3 ág</li>
<li><strong>Legteljesebb sikeres ág, miss esetén:</strong> MySQL 1, Redis 2 (1 írás), Queue 1</li>
<li><strong>Ugyanez, találat esetén:</strong> Redis 1, Queue 1</li>
<li><strong>MySQL reader/writer</strong> (sticky, miss esetén, a közös rétegekkel): 1 olvasás a readerről, 0 olvasás a writerről, 0 írás</li>
<li><strong>A kérés összes I/O-köre</strong> (közös rétegekkel, throttle-lel, queue-pusht is számolva): 4 miss esetén / 2 találat esetén</li>
</ul>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Ág</th>
<th>MySQL</th>
<th>PostgreSQL</th>
<th>Redis</th>
<th>DynamoDB</th>
<th>Queue</th>
<th>Írás</th>
<th>Eltérés a legteljesebb ághoz képest</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_it_queues_the_push_on_the_external_queue_for_a_known_recipient</code></span></td>
<td>1 / 0</td>
<td>–</td>
<td>2 / 1</td>
<td>–</td>
<td>1</td>
<td>1</td>
<td>ez a fő ág (lent a teljes műveletsor)</td>
</tr>
<tr>
<td>2</td>
<td>sikeres (200)<br><span class="text-muted small">pl. <code>test_it_reports_user_not_found_for_an_unknown_recipient</code></span></td>
<td>1</td>
<td>–</td>
<td>1</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>+MySQL <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code>; −job <code>job: SendNotificationPushJob</code></td>
</tr>
<tr>
<td>3</td>
<td>sikeres (200), tiltott (403), validációs hiba (422)<br><span class="text-muted small">pl. <code>test_a_request_without_the_secret_header_is_rejected</code> · 4 kérés</span></td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>–</td>
<td>−Redis <code>GET auth_user:{id}</code>; −job <code>job: SendNotificationPushJob</code></td>
</tr>
</tbody>
</table></div>
<p><strong>Műveletsor (1. ág):</strong></p>
<ol>
<li><strong>Redis</strong> <code>GET auth_user:{id}</code><span class="doc-op-note">A bejelentkezett user betöltése a cache-ből (<code>PrefetchingUserProvider</code>), hogy a kérések többségén ne kelljen a users táblát lekérdezni. <span class="text-nowrap">(app/Models/User.php:253)</span></span></li>
<li><strong>MySQL</strong> <code>SELECT users WHERE id = ? AND deleted_at IS NULL LIMIT 1</code> <em>(miss esetén)</em><span class="doc-op-note">Egy user betöltése azonosító alapján a MySQL-ből: route model binding (<code>{user}</code> paraméter), a webhook vagy az audit-kontextus, illetve a user-cache miss esetén. <span class="text-nowrap">(app/Models/User.php:263)</span></span></li>
<li><strong>Redis</strong> <code>SETEX auth_user:{id}</code> <em>(miss esetén)</em><span class="doc-op-note">A user cache-be írása (belépéskor, illetve cache-miss után), hogy a következő kérések már innen olvassanak. <span class="text-nowrap">(app/Models/User.php:267)</span></span></li>
<li><strong>Queue</strong> <code>job: SendNotificationPushJob</code> <em>(alap sor)</em></li>
</ol>
