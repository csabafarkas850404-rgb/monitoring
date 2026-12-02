@include('admin.docs.partials.aws-ref', ['services' => ['dynamodb']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Külső API napló azt rögzíti, hogy az alkalmazás milyen kommunikációt folytatott a fizetési és számlázó partnerekkel: a <strong>Stripe</strong>-pal (kimenő API-hívások és a bejövő webhookok) és a <strong>Billingo</strong>-val (kimenő számla-API hívások). Minden naplóbejegyzésnél látszik, hogy mit küldtünk, mit válaszoltak, milyen státusszal és mennyi idő alatt. Ez a "bizonyíték" arra, hogy egy fizetés vagy számla kiállítása hol akadt el.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Ha egy ügyfél fizetett, de a rendszerben nem látszik a fizetés, vagy nem kapott számlát: megnézheted, megérkezett-e a Stripe webhook, és mit válaszolt a Billingo a számla-kéréskor.</li>
<li>Ha a Számla-egyeztetés oldal hibás számlát jelez, és tudni akarod a pontos hibaüzenetet.</li>
<li>Stripe vagy Billingo hibakereséshez, ha a partner szerint "elküldtek valamit".</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Nyisd meg az oldalt: a legutóbbi kérések/jobok listája jelenik meg (legújabb elöl), mindegyiknél a hívások száma és a státusz.</li>
<li>Kattints egy sorra: a részletekben minden hívásnál látszik a szolgáltatás (Stripe/Billingo), az irány (kimenő/bejövő), a metódus és URL, a kérés és válasz törzse, a kitakart fejlécek, a státuszkód és az időtartam.</li>
<li>Régebbi bejegyzésekhez a "következő oldal" hivatkozást használd (a lista kurzoros, nincs oldalszám).</li>
<li>Az "Összes törlése" gombbal ürítheted a naplót.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Az oldal a fizetési/számlázási partnerforgalmat mutatja, ezért <strong>Superadmin és BillingAdmin</strong> éri el.</li>
<li>A bejegyzések <strong>csak 7 napig</strong> (konfigurálható) maradnak meg, utána automatikusan törlődnek (DynamoDB TTL) - ennél régebbi hívás nem vizsgálható.</li>
<li>Csak megfigyelés: az oldal nem hív Stripe-ot vagy Billingót, és nem módosít semmit a partnereknél.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A pénzügyi/könyvelési felelőssel és a fejlesztővel a hibás számlák és fizetések kivizsgálásakor.</li>
<li>A Stripe/Billingo ügyfélszolgálatával, ha a partner oldalán látszik hiba; a napló időpontjai és kérés-azonosítói ehhez adnak támpontot.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>GET /admin/external-api-log</code> (<code>admin.external-api-log.index</code>), <code>GET /admin/external-api-log/{traceId}</code> (<code>.show</code>), <code>DELETE /admin/external-api-log</code> (<code>.clear</code>). Kontroller: <code>AdminExternalApiLogController</code>. Middleware: <code>auth</code> + <code>admin.permission:billing</code> (Superadmin, BillingAdmin).</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><strong>Gyűjtés:</strong> kimenő Stripe-hívások: <code>LoggingStripeHttpClient</code> (a Stripe SDK HTTP-kliensét dekorálja, <code>ExternalApiLogServiceProvider</code>); kimenő Billingo-hívások: <code>LoggingGuzzleMiddleware</code> (a <code>BillingoInvoiceProvider</code> Guzzle-kliensén); bejövő Stripe webhook: a <code>TrackExternalApiRequestLifecycle</code> middleware naplózza (a ténylegesen kiküldött válasszal, nem Cashier-eseményre építve). Queue jobok (a Billingo-forgalom nagy része ilyen): a Service Provider <code>Queue::after()</code>/<code>failing()</code>/<code>JobExceptionOccurred</code> figyelői.</li>
<li><strong>Tárolás:</strong> DynamoDB <code>external_api_logs</code> tábla (<code>ExternalApiLogStorage</code>): hívásonként egy elem + egy kérés-összefoglaló (meta) elem utoljára írva (a lista csak ezt látja); legfeljebb 100 hívás/kérés (<code>MAX_ENTRIES</code>), törzsenként legfeljebb 32 KB (<code>MAX_BODY_BYTES</code>, csonkolás jelzéssel); a <code>ttl</code> attribútum a megőrzési időből (<code>EXTERNAL_API_LOG_RETENTION_DAYS</code>, alap 7) számolódik. Írás <code>DynamoBatchWrite</code>-tal; hiba esetén <code>saveOrReport()</code> a hibát jelenti, de a hívót sosem törheti meg.</li>
<li><strong>Lista:</strong> <code>day_bucket-index</code> GSI, napról napra visszafelé, kurzoros lapozás (<code>nextCursor</code>), a megőrzési időnél régebbi elemeket szűri (a DynamoDB TTL késve töröl).</li>
<li><strong>Kitakarás:</strong> a <code>authorization</code>, <code>x-api-key</code>, <code>set-cookie</code>, <code>cookie</code>, <code>stripe-signature</code> fejlécek értéke mindig kitakarásra kerül (<code>ExternalApiLogEntry::redactHeaders</code>); a törzsek <strong>nem</strong> kerülnek kitakarásra.</li>
<li><strong>Törlés:</strong> <code>clear()</code> teljes <code>Scan</code>-nel gyűjti ki a kulcsokat, majd batch-ben törli - nagy táblánál költséges.</li>
<li>Kapcsoló: <code>EXTERNAL_API_LOG_ENABLED</code> (alap be, <strong>élesben is</strong>); teszt-futásokban (<code>testing</code>, <code>dusk.local</code>) szándékosan kikapcsolt.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>DynamoDB (<code>external_api_logs</code>, TTL + <code>day_bucket-index</code> GSI), megfigyelt partnerek: Stripe, Billingo. A tábla létrehozása: <code>php artisan dynamodb:create-external-api-logs-table</code>.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Support/ExternalApiLog/*</code>, <code>app/Providers/ExternalApiLogServiceProvider.php</code>, <code>app/Http/Middleware/TrackExternalApiRequestLifecycle.php</code>, <code>app/Models/DynamoExternalApiLog.php</code>, <code>config/external-api-log.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>A kérés- és válasz<strong>törzsek személyes adatot</strong> tartalmaznak (számlázási név, cím, adószám, e-mail cím, a Stripe-ügyfél adatai). A naplót csak szükség esetén nézd, ne készíts róla képernyőképet/exportot, és ne állítsd a megőrzési időt a szükségesnél hosszabbra (GDPR). A hitelesítő fejlécek kitakartak, de a törzs nem.</li>
<li>Az "Összes törlése" <strong>minden</strong> bejegyzést töröl, és teljes táblaolvasást végez - csak indokolt esetben használd. Nem visszavonható.</li>
<li>7 napnál régebbi esemény nem vizsgálható; ha későbbi kivizsgálás várható, mentsd el időben az érintett bejegyzés lényegét (pl. a hibaüzenetet) a jegybe.</li>
<li>Ha a napló mentése hibázik (pl. hiányzó DynamoDB-jogosultság), a kérés ettől még működik, a bejegyzés viszont hiányzik, és a hiba az Error reporterben jelenik meg.</li>
<li>A 100 hívásos korlát miatt egy sok hívásos job (pl. egy nagy egyeztetés) végéről hiányozhat adat; az összefoglaló jelzi a kihagyott hívások számát.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Létező <code>external_api_logs</code> DynamoDB-tábla (TTL-lel és GSI-vel), és az alkalmazás IAM-jogosultsága a táblához (az infrastruktúra-kód része).</li>
<li>Jogosultság: Superadmin vagy BillingAdmin szerepkör (+ MFA).</li>
</ul>
