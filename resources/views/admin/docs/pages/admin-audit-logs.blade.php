@include('admin.docs.partials.aws-ref', ['services' => ['s3', 'dynamodb', 'sqs']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>Az Audit napló azt mutatja meg, hogy <strong>ki, mikor, honnan és mit módosított</strong> az alkalmazás fontos adatain: felhasználók, profilok, számlázási adatok, számlák, előfizetések, visszatérítések, jogi elfogadások és dokumentumok, tiltások, bejelentések, support jegyek, GYIK, lejáratok. Minden módosításnál látszik a régi és az új érték, az érintett felhasználó (vagy az admin, aki a nevében eljárt), az IP-cím és a böngésző. Ezen kívül a belépési eseményeket is rögzíti (sikertelen belépés, zárolás, hibás SMS-kód, érvénytelen belépési link, sikertelen közösségi bejelentkezés).</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Ha egy felhasználó azt állítja, hogy "nem én módosítottam" (pl. e-mail cím, számlázási adat), vagy egy változás okát kell kideríteni.</li>
<li>Ha gyanús belépési kísérleteket vizsgálsz (egy e-mail címhez tartozó sikertelen belépések).</li>
<li>Panasz, jogvita, adatvédelmi kérés vagy hatósági megkeresés esetén bizonyítékként.</li>
<li>Admin által végzett módosítások (pl. visszatérítés, felhasználói jogosultság) utólagos ellenőrzéséhez.</li>
</ul>

<h3>Hogyan kell használni</h3>
<p>Két fül van:</p>
<ol>
<li><strong>Típus és azonosító</strong>: válaszd ki a rekord típusát (pl. Felhasználó, Számla) és add meg a rekord azonosítóját (auth-események esetén az e-mail címet, "phone:…" azonosítót stb.). Megjelenik a rekord teljes előzménye, legújabb elöl.</li>
<li><strong>Felhasználóra keresés</strong>: add meg a felhasználó e-mail címét vagy azonosítóját, és válaszd ki a típust (vagy "Mind"). Az oldal a felhasználóhoz kapcsolódó összes rekord (pl. az összes számla) előzményét összefésülve mutatja.</li>
<li>Az eredményt <strong>CSV-ként</strong> is letöltheted (a teljes találati halmaz, lapozás nélkül; Excelben ékezethelyesen nyílik).</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Az oldal csak olvas; a naplóbejegyzések nem módosíthatók és nem törölhetők a felületről.</li>
<li>A gyors keresőben (DynamoDB) csak az <strong>elmúlt 30 nap</strong> látszik; a régebbi események a hosszú távú S3-archívumban vannak (ezt az oldal nem olvassa), ahol a megőrzési idő beállítástól függ.</li>
<li>A jelszavak, tokenek és hasonló titkok <strong>soha nem kerülnek be az értékekbe</strong> (helyette <code>[REDACTED]</code> áll, de a mező megváltozásának ténye látszik). Hosszú szövegek (pl. jogi dokumentum) helyett csak az ujjlenyomatuk (hash) szerepel.</li>
<li>Fiók törlésekor (GDPR) az érintett felhasználó azonosító adatai a naplóból utólag kitakarásra kerülnek, a bejegyzés ténye megmarad.</li>
<li>A CSV-ben személyes adat (IP-cím, e-mail, böngészőazonosító, régi/új értékek) szerepel, ezért a letöltés adatkezelési felelősséggel jár.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>Adatvédelmi tisztviselővel / jogásszal a napló kiadása, exportja vagy hatóságnak átadása előtt.</li>
<li>A fejlesztővel, ha egy esemény hiányzik a naplóból vagy gyanús az időrend.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>GET /admin/audit-logs</code> (<code>admin.audit-logs.index</code>) és <code>GET /admin/audit-logs/export</code> (<code>admin.audit-logs.export</code>); kontroller: <code>AdminAuditLogController</code>. Middleware: <code>auth</code> + <code>admin</code> (csak Superadmin).</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><strong>Írás:</strong> az auditált modellek (<code>HasQueuedAudits</code>) <code>created</code>/<code>updated</code>/<code>deleted</code> eseményei egy <code>RecordHybridAuditLogJob</code>-ot dispatch-elnek az <code>audit_logs</code> queue-ra (<code>afterCommit()</code>: tranzakción belül csak a commit után, így egy visszagördült változásról nem marad bejegyzés) (az aktor és az IP az <code>AuditContext</code>-ből, queue-ban is a jobot indító kérésé). Az <code>updated</code> csak a ténylegesen változott mezőket naplózza (az <code>updated_at</code> és a modell <code>auditIgnoredAttributes()</code> mezői kivételével: a User-nél a <code>remember_token</code>, mert a belépés/kilépés külön auditált; egy csak a tokent cserélő mentés nem indít jobot). Az értékeket az <code>AuditRedaction</code> tisztítja (a <code>$hidden</code> lista és kulcsnév-minták alapján <code>[REDACTED]</code>).</li>
<li>A job kétfelé ír: (A) <strong>DynamoDB</strong> <code>audit_logs</code> tábla, alapból 30 napos TTL-lel (<code>AUDIT_DYNAMODB_TTL_DAYS</code>, <code>config/audit.php</code>; csak az új tételekre hat) (<code>audit_id</code> miatt idempotens újrapróbálás); (B) <strong>S3 archívum</strong> (Hive-partícionált JSON, Athena-kompatibilis): a payload egy Redis-pufferbe (<code>audit_logs:s3_buffer</code>) kerül, amit az <code>audit-logs:flush-s3</code> parancs 5 percenként ürít egyetlen S3 objektumba; az <code>audit-logs:prune-s3</code> naponta törli az <code>AUDIT_S3_RETENTION_DAYS</code>-nál régebbi napi partíciókat (alapból, üres vagy 0 értéknél is 365 nap). A puffer hosszát a flush UTÁN (hibával megszakadva is) ellenőrzi a parancs: ha az <code>AUDIT_S3_BUFFER_ALERT_LENGTH</code> küszöbnél (alapból 5000, 0 = kikapcsolva) több elem marad, óránként egyszer hibát jelent a hibabejelentőn át; az aktuális hossz az <code>ops:daily-digest</code> levélben is szerepel (a primary régió Redise, a puffer régiónként helyi).</li>
<li><strong>Olvasás - "Típus és azonosító":</strong> <code>AuditLogService::historyFor(típus, azonosító)</code>: egyetlen DynamoDB <code>Query</code> a <code>auditable_key</code> partícióra, csökkenő rendezéssel.</li>
<li><strong>Olvasás - "Felhasználóra keresés":</strong> <code>User::findByEmailOrId</code> → <code>UserAuditTrailService::historyForType|historyForAllTypes</code>: a felhasználóhoz tartozó összes rekordra (pl. minden számlára) külön Query, majd PHP-ban összefésülve (ezt használja a GDPR-export és a törléskori kitakarás is).</li>
<li>Lapozás a memóriába betöltött találatokon (50/oldal; a DynamoDB nem támogat offsetet). A CSV-export <code>streamDownload</code>-dal, UTF-8 BOM-mal; a képletként értelmezhető cellák (<code>=</code>, <code>+</code>, <code>-</code>, <code>@</code>, tab, CR) elé aposztróf kerül (CSV-injekció ellen).</li>
<li>Auth-események: a <code>UserAuditTrailService::AUTH_EVENT_TYPE</code> pszeudo-típus; az azonosító az e-mail cím, <code>phone:{hash}</code>, <code>login_link</code> vagy <code>social:{provider}</code>.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>DynamoDB <code>audit_logs</code> (TTL 30 nap), Redis puffer, S3 archívum (Athena); MySQL csak a felhasználó-kereséshez; queue: <code>audit_logs</code>.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Traits/HasQueuedAudits.php</code>, <code>app/Jobs/RecordHybridAuditLogJob.php</code>, <code>app/Services/AuditLogService.php</code>, <code>app/Services/UserAuditTrailService.php</code>, <code>app/Support/AuditRedaction.php</code>, <code>app/Support/AuditContext.php</code>, <code>app/Models/DynamoAuditLog.php</code>, <code>config/audit.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li><strong>30 napos ablak.</strong> Ami régebbi, itt nem látszik - egy hónapnál régebbi vitához az S3 archívumból (Athena) kell lekérdezni. Ne várd, hogy "nincs találat" = "nem történt semmi".</li>
<li>A naplózás <strong>aszinkron</strong>: ha az <code>audit_logs</code> queue worker nem fut, vagy a DynamoDB/Redis nem elérhető, az események késnek vagy kimaradnak (a job 5-ször újrapróbál). Friss változás pár másodperccel később jelenhet meg.</li>
<li>Nem minden adatváltozás audit-köteles: csak a <code>HasQueuedAudits</code>-ot használó modellek és a felsorolt auth-események szerepelnek. Közvetlen adatbázis-módosítás (pl. kézi SQL) nem naplózódik.</li>
<li>Az exportban személyes adatok vannak - a fájlt ne tárold megosztott helyen, és ne küldd el titkosítatlanul.</li>
<li>Egy nagyon sokat módosított rekord (vagy "Mind" típus egy aktív felhasználónál) <strong>sok DynamoDB-lekérdezést</strong> indít, és lassú lehet; a találatok mind a memóriába töltődnek.</li>
<li>Az S3 archívum megőrzése 365 nap (<code>AUDIT_S3_RETENTION_DAYS</code>, 2026-11-12 óta): egy év elég a biztonsági események és a később nyíló vitás ügyek (pl. bankkártya-vitatás) kivizsgálására; a számviteli megőrzés a számlákra vonatkozik, nem erre a naplóra.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Futó queue worker az <code>audit_logs</code> sorhoz, Redis, DynamoDB <code>audit_logs</code> tábla, S3 audit-bucket és futó scheduler (<code>audit-logs:flush-s3</code>).</li>
<li>Jogosultság: Superadmin szerepkör (+ MFA).</li>
</ul>
