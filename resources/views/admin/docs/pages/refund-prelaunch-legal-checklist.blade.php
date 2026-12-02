@include('admin.docs.partials.legal-disclaimer')
<p>Ez az oldal <strong>nyitott kérdések listája</strong>, amit érdemes <strong>ügyvéddel és
könyvelővel átbeszélni, mielőtt</strong> a <a href="{{ route('admin.docs.refund-policy') }}">{{ __('admin-docs.pages.refund-policy.title', [], 'hu') }}</a>-ben
leírt réteget élesben bekötöd, és mielőtt EU-n kívüli/USA-s userektől
valódi pénzt fogadsz el. A kódba beépített szabályok forrása egy kutatási
dokumentum (<code>subscription_refund_consumer_law_EU_US_2026.md</code>), ami saját
maga is leszögezi: <em>"not legal advice and not a substitute for a lawyer's
country/state-by-state review"</em>.</p>
<p>A belépési módok (e-mail kód, SMS, social login) adatkezelésének
egyeztetési listája külön fájlban van:
<a href="{{ route('admin.docs.login-privacy-checklist') }}">{{ __('admin-docs.pages.login-privacy-checklist.title', [], 'hu') }}</a>.</p>
<h2>Miért pont most</h2>
<p>A kód (<code class="doc-ref" title="app/Services/RefundPolicies">app/Services/RefundPolicies/</code>)
már tartalmaz konkrét képleteket és határidőket (pl. "14 nap",
"3×-os visszatérítés", "arányos rész") - ezek <strong>jogi állítások</strong>, amiket
egy kutatási dokumentumból emeltünk át. Amíg ezeket ember (ügyvéd) nem
hagyja jóvá a ténylegesen célzott piacokra, addig ez a réteg <strong>nem
köthető be</strong> olyan flow-ba, ahol valódi pénz mozog jogszabályi hivatkozás
alapján - a <code>DefaultRefundPolicy</code> (önkéntes, cég-döntésű) ág ettől
függetlenül bekötheted, mert az nem jogszabályi állítás.</p>
<hr>
<h2>1. Ügyvéddel egyeztetendő</h2>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Téma</th>
<th>Miért fontos</th>
<th>Kapcsolódó kód/dok</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td><strong>Melyik országokba/államokba adtok el ténylegesen indulásnál?</strong></td>
<td>Ez determinálja, mely szabályokat egyáltalán kell implementálni. A kutatás mind a 27 EU-tagállamot és mind az 50 US államot lefedi, de ha induláskor pl. csak HU+DE+US-ből 2-3 állam a cél, feleslegesen nagy scope-ot tartani karban</td>
<td><code class="doc-ref" title="config/pricing.php">config/pricing.php</code> <code>currency_by_country</code> (ma: EU-27 + HU + US + AU szerepel díjszabásban - ez nem jelenti, hogy jogilag validálva van mindegyik)</td>
</tr>
<tr>
<td>2</td>
<td><strong>Az EU 14 napos elállási jog nemzeti implementációinak validálása</strong> országonként, ahol ténylegesen értékesíttek</td>
<td>A kutatás (3.2. szakasz) explicit mondja: minden tagállam transzponálta az EU-direktívát, de "national legislation can add procedural requirements... that are more protective" - az <code>EuWithdrawalRefundPolicy</code> egy egységes EU-képletet használ, ami lehet, hogy egyes országokban nem elég</td>
<td><code class="doc-ref" title="app/Services/RefundPolicies/EuWithdrawalRefundPolicy.php">EuWithdrawalRefundPolicy.php</code></td>
</tr>
<tr>
<td>3</td>
<td><strong>Az "azonnali teljesítés" tájékoztatás pontos, jogilag megfelelő szövege</strong>, és hogy elegendő-e egy egyszerű checkbox-napló bizonyítéknak</td>
<td>Ha ez a tájékoztatás/elfogadás nem felel meg a formai követelményeknek, a trader nem hivatkozhat az arányos-levonás kivételre - lásd <a href="{{ route('admin.docs.refund-aszf-checklist') }}">{{ __('admin-docs.pages.refund-aszf-checklist.title', [], 'hu') }}</a> 1. pontja</td>
<td><code class="doc-ref" title="app/Services/RefundPolicies/EuWithdrawalRefundPolicy.php">EuWithdrawalRefundPolicy.php</code>, <code>immediatePerformanceAcknowledged</code></td>
</tr>
<tr>
<td>4</td>
<td><strong>Az EU elállási nyilatkozat mintaformátumának</strong> (2011/83/EU melléklet) beépítése a termékbe</td>
<td>Ez a direktíva által előírt forma, nem szabadon megfogalmazható szöveg</td>
<td><a href="{{ route('admin.docs.refund-aszf-checklist') }}">{{ __('admin-docs.pages.refund-aszf-checklist.title', [], 'hu') }}</a> 2. pontja</td>
</tr>
<tr>
<td>5</td>
<td><strong>A <code>DefaultRefundPolicy</code> (önkéntes, arányos goodwill-refund) jogi kockázata</strong> - nem kelt-e "szerzett jogot"/elvárást, ha mindig ugyanazt a képletet alkalmazzátok, és szabadon módosítható marad-e</td>
<td>A kutatás explicit különválasztja az önkéntes és a jogszabályi ágat - érdemes ezt ügyvéddel megerősíttetni, mielőtt ÁSZF-be kerül a szöveg</td>
<td><code class="doc-ref" title="app/Services/RefundPolicies/DefaultRefundPolicy.php">DefaultRefundPolicy.php</code></td>
</tr>
<tr>
<td>6</td>
<td><strong>US állami "online lemondási mechanizmus" előírások</strong> (CA, CO, IL, MA, MD, VA, CT, AR, ME - a kutatás 12. szakasza szerint ez 10 állam 2026-ban) - ez cancellation-UX kérdés, nem refund-képlet, de ide tartozik, mert enélkül a nem-megfelelő lemondási flow saját magában refund-kötelezettséget generálhat</td>
<td>Ez a projektben <strong>jelenleg egyáltalán nincs implementálva</strong> - a lemondás gomb működése nem lett vizsgálva ebből a szempontból</td>
<td><code>VoluntaryRefundService::refundCurrentPeriod()</code>, <code>AdminRefundController</code></td>
</tr>
<tr>
<td>7</td>
<td><strong>Mikor minősül egy terhelés "unauthorized"-nak</strong> az appban (Maine 3×-os szabályhoz és általában) - pl. lejárt kártya utáni automatikus retry, vagy trial-utáni első terhelés számít-e annak</td>
<td>Az <code>UsMaineUnauthorizedRefundPolicy</code> (<code class="doc-ref" title="app/Services/RefundPolicies/UsMaineUnauthorizedRefundPolicy.php">UsMaineUnauthorizedRefundPolicy.php</code>) csak akkor fut le, ha valaki (support) ezt a jogcímet választja - a kritérium jogi meghatározása nélkül ez emberi találgatás marad</td>
<td></td>
</tr>
<tr>
<td>8</td>
<td><strong>A NY GBL §527-a "áremelés" definíciójának hatóköre</strong> - vonatkozik-e egy promóciós/bevezető ár utáni normál árra való visszaállásra, vagy csak tényleges, meghirdetett áremelésre</td>
<td><code class="doc-ref" title="app/Services/RefundPolicies/UsNewYorkPriceIncreaseRefundPolicy.php">UsNewYorkPriceIncreaseRefundPolicy.php</code></td>
<td></td>
</tr>
<tr>
<td>9</td>
<td><strong>Az Illinois "error defense" (815 ILCS 601) proaktív vs. védekező alkalmazása</strong> - proaktívan ajánljátok fel a teljes refundot minden megújulási hibánál, vagy csak ha panasz érkezik</td>
<td><code class="doc-ref" title="app/Services/RefundPolicies/UsIllinoisRenewalErrorRefundPolicy.php">UsIllinoisRenewalErrorRefundPolicy.php</code></td>
<td></td>
</tr>
<tr>
<td>10</td>
<td><strong>Washington SB 5207 és az FTC "Click-to-Cancel" szabály jelenlegi státuszának követése</strong> - mindkettő függőben van (a kutatás szerint 2026-09-10-én egyik sincs hatályban), de bármikor változhat</td>
<td>A kutatás 4.1 és 6. szakasza - valakinek (jogi felelős) rendszeresen kell figyelnie</td>
<td></td>
</tr>
<tr>
<td>11</td>
<td><strong>Dating/társkereső-app szektor-specifikus extra szabályozás</strong></td>
<td>A kutatás kifejezetten kizárja a scope-ból ("does not exhaust every special industry-specific cancellation rule") - egy társkereső app esetén érdemes külön rákérdezni, van-e ilyen (pl. néhány országban vannak társkereső-platformra vonatkozó extra fogyasztóvédelmi vagy platform-szabályok)</td>
<td>Kutatás 1. szakasz, "Scope"</td>
</tr>
<tr>
<td>12</td>
<td><strong>A checkout/ÁSZF szövegek végső jóváhagyása</strong></td>
<td>Lásd a teljes listát: <a href="{{ route('admin.docs.refund-aszf-checklist') }}">{{ __('admin-docs.pages.refund-aszf-checklist.title', [], 'hu') }}</a></td>
<td></td>
</tr>
<tr>
<td>13</td>
<td><strong>Kell-e emberi jóváhagyás minden statutory refundhoz induláskor</strong> (kockázatcsökkentés), vagy automatizálható-e teljesen</td>
<td>Amíg a fenti pontok nincsenek lezárva, javasolt, hogy a <code>RefundPolicyResolver</code> jogszabályi ágai <strong>support-jóváhagyással</strong> fussanak, ne teljesen automatikusan</td>
<td><code class="doc-ref" title="app/Services/RefundPolicyResolver.php">RefundPolicyResolver.php</code></td>
</tr>
</tbody>
</table></div>
<h2>2. Könyvelővel egyeztetendő</h2>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Téma</th>
<th>Miért fontos</th>
<th>Kapcsolódó kód/dok</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td><strong>Részleges refund ÁFA/VAT-kezelése</strong>, különösen EU-n belüli, országhatáron átnyúló digitális szolgáltatásnál (OSS - One-Stop-Shop séma)</td>
<td>A helyesbítő számla folyamat már megvan (<code class="doc-ref" title="app/Services/InvoiceService.php">InvoiceService::createPendingPartialCreditNote()</code>, <code class="doc-ref" title="app/Jobs/CreatePartialCreditNoteJob.php">CreatePartialCreditNoteJob</code>) - könyvelő nézze át, hogy ez megfelel-e a statutory refund eseteknek is, nem csak a mai goodwill-refundnak</td>
<td></td>
</tr>
<tr>
<td>2</td>
<td><strong>US sales tax / digital services tax</strong> - kell-e egyes államokban forgalmi adót felszámítani digitális előfizetésre, és ez hogyan módosul refundnál</td>
<td>Ma a projektben <code>US</code> csak EUR-hoz hasonlóan egy pénznem-kód (<code class="doc-ref" title="config/pricing.php">config/pricing.php</code>), sales tax kezelés nincs látható nyoma</td>
<td></td>
</tr>
<tr>
<td>3</td>
<td><strong>A Maine 3×-os visszatérítés könyvelési besorolása</strong> - a "büntetés"-jellegű extra kétszeres rész bevétel-korrekció, vagy inkább kötbér/bírság-jellegű ráfordítás, és ez hogyan hat az adóalapra</td>
<td><code class="doc-ref" title="app/Services/RefundPolicies/UsMaineUnauthorizedRefundPolicy.php">UsMaineUnauthorizedRefundPolicy.php</code> - ez az egyetlen szabály, ahol a visszatérítendő összeg <strong>meghaladja</strong> az eredetileg befizetett összeget</td>
<td></td>
</tr>
<tr>
<td>4</td>
<td><strong>Stripe tranzakciós díj kezelése részleges refundnál</strong> - a Stripe a díjat nem mindig adja vissza arányosan, ez befolyásolja a nettó elszámolást és a <code>refundAmount</code> számítás bemenetét</td>
<td><code>VoluntaryRefundService::refundCurrentPeriod()</code>, <code>Cashier::stripe()-&gt;refunds-&gt;create()</code> hívások</td>
<td></td>
</tr>
<tr>
<td>5</td>
<td><strong>"Goodwill" és "jogszabályi" refundok elkülönített könyvelési kódja/kategóriája</strong> a pénzügyi riportban</td>
<td>Ehhez pontosan a <code>RefundRuleCode</code> (<code class="doc-ref" title="app/Enums/RefundRuleCode.php">RefundRuleCode.php</code>) ad alapot - könyvelő mondja meg, milyen bontásban kéri ezt exportálva</td>
<td></td>
</tr>
<tr>
<td>6</td>
<td><strong>Deviza-árfolyam kezelés refundnál</strong> (EUR/USD/AUD/HUF) - az eredeti terheléskori és a refund-kori árfolyam eltérése</td>
<td><code class="doc-ref" title="app/Services/LocalizedPriceService.php">LocalizedPriceService.php</code>, <code>config/pricing.php</code> <code>locale_by_currency</code></td>
<td></td>
</tr>
<tr>
<td>7</td>
<td><strong>Bizonylat-megőrzési idő</strong> - a refund audit-adatok (<code>rule_code</code>, a döntés bemenetei: dátumok, ország) megőrzési kötelezettsége összhangban legyen a számviteli törvény szerinti megőrzési idővel (Magyarországon jellemzően 8 év)</td>
<td>Kapcsolódik <a href="{{ route('admin.docs.refund-policy') }}#s6">{{ __('admin-docs.pages.refund-policy.title', [], 'hu') }}</a> 6. pontjához (a <code>refunds</code> tábla már létezik; a megőrzési idő jogi egyeztetése még hátra van)</td>
<td></td>
</tr>
<tr>
<td>8</td>
<td><strong>Kell-e VAT OSS / US state sales tax regisztráció</strong> azokban az országokban/államokban, ahova ténylegesen értékesíttek</td>
<td>Ugyanaz a piac-lista kérdés, mint az 1. táblázat 1. pontja - érdemes egyszerre, közösen a jogásszal és a könyvelővel tisztázni</td>
<td></td>
</tr>
</tbody>
</table></div>
<hr>
<h2>3. Fióktörlés és visszaélés elleni jelek</h2>
<p>Részletek: <a href="{{ route('admin.docs.account-deletion') }}">{{ __('admin-docs.pages.account-deletion.title', [], 'hu') }}</a>.</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Téma</th>
<th>Miért fontos</th>
<th>Kapcsolódó kód/dok</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td><strong>Törölt/tiltott fiók e-mail-címének és bankkártya-ujjlenyomatának hash-ként való megőrzése</strong> (tiltott: a tiltás feloldásáig; vásárlással rendelkező törölt: 12 hónap)</td>
<td>Jogos érdek (visszaélés-megelőzés) alapon; a hash álnevesített személyes adat, ezért az adatkezelési tájékoztatóba be kell írni, és érdekmérlegelési feljegyzés kell. Az arányosság és a megőrzési idő ügyvédi jóváhagyást igényel</td>
<td><code class="doc-ref" title="app/Services/AbuseBlocklistService.php">AbuseBlocklistService</code>, <code>config/abuse-blocklist.php</code></td>
</tr>
<tr>
<td>1b</td>
<td><strong>Igazolt telefonszám hash-ének megőrzése a tiltott felhasználóknál</strong> (a tiltás feloldásáig): új, ugyanezt a számot igazoló fiók korlátozott állapotba kerül</td>
<td>A telefonszám hash-e is személyes adat (álnevesített); jogos érdek (visszaélés-megelőzés) alapon, de az adatkezelési tájékoztatóba és az érdekmérlegelésbe be kell írni. Az újraosztott számok hamis találatot adhatnak, ezért admin dönt. Eszköz-süti nincs, sütilista-bejegyzés és "szükséges süti" besorolási kérdés sem</td>
<td><code class="doc-ref" title="app/Services/AbuseSignalService.php">AbuseSignalService</code></td>
</tr>
<tr>
<td>1c</td>
<td><strong>Automatikus korlátozás jel-egyezésnél</strong> (tiltott fiók kártyája/telefonszáma): a fiók korlátozott állapotba kerül, admin dönt (nem automatikus tiltás)</td>
<td>A kizárólag automatizált, érdemi következményű döntés (GDPR 22. cikk) kerülése: a korlátozás csak új matchet tilt, a végleges döntés emberi (hamis találat / felfüggesztés + fellebbezési lehetőség). Jogász erősítse meg, hogy ez a megoldás elegendő-e, és szükséges-e külön tájékoztatás</td>
<td><code class="doc-ref" title="app/Services/AbuseSignalService.php">AbuseSignalService</code>, <a href="{{ route('admin.docs.admin-reports') }}">{{ __('admin-docs.pages.admin-reports.title', [], 'hu') }}</a></td>
</tr>
<tr>
<td>2</td>
<td><strong>Ismételt elállás elleni szabály:</strong> az újraregisztrált fiók a megőrzési időn belül nem kér önkiszolgáló visszatérítést</td>
<td>A törvényi elállási jog nem zárható ki; az önkiszolgáló gomb korlátozása és az admin figyelmeztetés jogi szempontból megfelelő-e. Az elálló a már igénybe vett időszak arányos részét fizeti (2011/83/EU 14. cikk (3)) - ellenőrizendő, hogy az <code>EuWithdrawalRefundPolicy</code> ezt számolja-e. A szabály a <code>deny_repeat_refund</code> kapcsolóval kikapcsolható</td>
<td><code class="doc-ref" title="app/Services/VoluntaryRefundService.php">VoluntaryRefundService::refundCurrentPeriod()</code></td>
</tr>
<tr>
<td>3</td>
<td><strong>ÁSZF/checkout szöveg:</strong> a fióktörlés megszünteti az előfizetést visszatérítés nélkül; az elállási jogot törlés előtt kell jelezni</td>
<td>A törlési ablak szövege az ÁSZF-fel legyen összhangban</td>
<td><a href="{{ route('admin.docs.refund-aszf-checklist') }}">{{ __('admin-docs.pages.refund-aszf-checklist.title', [], 'hu') }}</a></td>
</tr>
<tr>
<td>4</td>
<td><strong>Tiltott / felfüggesztett felhasználó előfizetése:</strong> felfüggesztés alatt a számlázás szünetel; elutasított fellebbezésnél, vagy a felfüggesztés 30 napnál hosszabb tartásakor (fellebbezés nélkül) az előfizetés lemondásra kerül, és a <strong>kifizetett időszak díját nem térítjük vissza</strong></td>
<td>A "nincs visszatérítés kizárásnál" kikötés a fogyasztói szerződésekben tisztességtelen lehet, ha aránytalan; ügyvéddel tisztázandó a megfogalmazás (csak súlyos szabályszegés miatti, véglegessé vált kizárásra?), a 30 napos határidő, a jogtalan felfüggesztés utáni rendezés, és hogy a törvényi 14 napos elállás a felfüggesztett felhasználónak is megmarad (ez ma így van)</td>
<td><code class="doc-ref" title="app/Services/SuspensionBillingService.php">SuspensionBillingService</code>, <a href="{{ route('admin.docs.refund-aszf-checklist') }}">{{ __('admin-docs.pages.refund-aszf-checklist.title', [], 'hu') }}</a> 11-12. pont</td>
</tr>
</tbody>
</table></div>
<hr>
<h2>Javasolt következő lépés</h2>
@include('admin.docs.partials.legal-followup')
<p>Utána a <a href="{{ route('admin.docs.refund-policy') }}#s5">{{ __('admin-docs.pages.refund-policy.title', [], 'hu') }}</a> 5. pontja szerint kötendő be a réteg a tényleges controllerekbe.</p>
