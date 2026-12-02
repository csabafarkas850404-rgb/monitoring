@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A DynamoDB-napló azt mutatja meg, hogy egy oldalbetöltés vagy API-kérés során az alkalmazás milyen DynamoDB-műveleteket (olvasás, írás, keresés, törlés) hajtott végre, melyik táblán, mennyi ideig tartott, és hibázott-e. A DynamoDB-t a chat, a fizetési napló, a hozzájárulások, az értesítések és még több funkció használja, a használata pedig költségtényező (olvasási/írási egységek) - ezért érdemes tudni, melyik kérés hány műveletet generál.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Ha egy funkció lassú, és gyanítod, hogy túl sok vagy túl nagy DynamoDB-olvasást végez (pl. Scan, sok Query).</li>
<li>Új funkció fejlesztésekor/ellenőrzésekor, hogy a műveletek száma elfogadható-e.</li>
<li>DynamoDB-hiba (hozzáférés, hiányzó tábla, throttling) okának kereséséhez.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Hajts végre a felületen egy műveletet a fejlesztői/staging környezetben.</li>
<li>Nyisd meg a DynamoDB-naplót: a lista a legújabb kérésekkel kezdődik, mindegyiknél látszik a végpont és a műveletek száma.</li>
<li>A részletekben minden művelet: típus (pl. Query, PutItem), tábla, időtartam (ms), a felhasznált kapacitás, a találatszám és az átvizsgált elemek száma, hiba esetén az üzenet.</li>
<li>Az "Összes törlése" gombbal kiürítheted.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Csak olvasható megfigyelés, a DynamoDB-adatokat nem módosítja.</li>
<li>A kérések listája csak azokat tartalmazza, amelyek legalább egy DynamoDB-műveletet végeztek.</li>
<li>Ugyanazt a kérést a <a href="{{ route('admin.docs.admin-request-log') }}">Kérés-napló</a> egyesített nézetben a DB/cache-műveletekkel együtt is látod (közös trace azonosító).</li>
<li>A napló 7 napig (konfigurálható) marad meg, utána a napi takarító parancs törli.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A fejlesztővel a költség- és teljesítmény-értelmezésről; az infrastruktúra-felelőssel, ha throttling vagy hozzáférési hiba látszik.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>GET /admin/dynamodb-log</code> (<code>admin.dynamodb-log.index</code>), <code>GET /admin/dynamodb-log/{traceId}</code> (<code>.show</code>), <code>DELETE /admin/dynamodb-log</code> (<code>.clear</code>). Kontroller: <code>AdminDynamoDbLogController</code>. Middleware: <code>auth</code> + <code>admin</code> (csak Superadmin).</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li>Gyűjtés: a <code>DynamoDbAdminLogServiceProvider</code> a <code>DynamoDbClientInterface</code>-t a <code>LoggingDynamoDbClientService</code>-szel dekorálja, amely minden AWS SDK-parancsra beilleszt egy middleware-t: rögzíti a parancs nevét, a táblát (vagy a batch tábláit), a <strong>teljes paramétertömböt</strong> (<code>$command->toArray()</code>), az eredmény-metaadatokat (<code>Count</code>, <code>ScannedCount</code>, <code>ConsumedCapacity</code>), az időtartamot és hibát.</li>
<li>Mentés: a <code>TrackDynamoDbRequestLifecycle::terminate()</code> kérésenként egy JSON-t ír a <code>storage/dynamodb-admin-log/</code> alá (a <code>DynamoDbLogStorage</code>-ben; nem-UTF8 bináris mezők <code>JSON_INVALID_UTF8_SUBSTITUTE</code>-tal), csak ha volt legalább egy művelet. A trace azonosító és az indulási idő az SQL/cache napló <code>SqlCacheRequestContext</code>-jéből származik, így a DB-naplóval közös.</li>
<li>Hatókör: a dekorálás és a middleware csak <code>APP_ENV</code> = <code>local</code> vagy <code>staging</code> esetén aktív (a <code>testing</code> és az éles szándékosan kimarad); kapcsoló: <code>DYNAMODB_ADMIN_LOG_ENABLED</code> (alapból be).</li>
<li>Megőrzés: a <code>dynamodb-admin-log:prune-logs</code> naponta (<code>routes/console.php</code>), <code>DYNAMODB_ADMIN_LOG_RETENTION_DAYS</code> (alapból 7).</li>
<li>Az <code>/admin*</code> kérések nem naplózódnak.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>Fájlrendszer (<code>storage/dynamodb-admin-log</code>); megfigyelt rendszer: DynamoDB (AWS SDK). Nem hoz létre extra DynamoDB-hívást.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Support/DynamoDbAdminLog/*</code>, <code>app/Providers/DynamoDbAdminLogServiceProvider.php</code>, <code>app/Http/Middleware/TrackDynamoDbRequestLifecycle.php</code>, <code>config/dynamodb-admin-log.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>A napló a <strong>műveletek teljes paramétereit</strong> tárolja (kulcsok, elemek tartalma - pl. tranzakciós adatok, azonosítók, üzenet-metaadatok), tehát személyes adatot tartalmazhat. Éles környezetben ezért nincs bekapcsolva; ne engedélyezd, és a fájlokat ne oszd meg.</li>
<li>Kiszolgálónként helyi fájlok: több szerveren csak az aktuális szerver naplója látszik.</li>
<li>A dekorálás minden DynamoDB-híváshoz extra réteget ad (memória, idő) - ezért tesztkörnyezetben szándékosan ki van kapcsolva.</li>
<li>Az "Összes törlése" nem visszavonható. Élesben az oldal üres, ez nem hiba; éles DynamoDB-forgalmat az AWS monitorozás oldal és a CloudWatch mutat.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li><code>APP_ENV=local</code> vagy <code>staging</code>, <code>DYNAMODB_ADMIN_LOG_ENABLED</code> nincs kikapcsolva, írható <code>storage/dynamodb-admin-log</code>, futó scheduler a takarításhoz.</li>
<li>Jogosultság: Superadmin szerepkör (+ MFA).</li>
</ul>
