@include('admin.docs.partials.legal-disclaimer')
<p>Ez az oldal <strong>nem jogi szöveg</strong>, és nem is helyettesíti a
<a href="{{ route('admin.docs.refund-prelaunch-legal-checklist') }}">{{ __('admin-docs.pages.refund-prelaunch-legal-checklist.title', [], 'hu') }}</a>-ban
felsorolt ügyvédi/könyvelői egyeztetést. Célja csak annyi, hogy
összegyűjtse: a <a href="{{ route('admin.docs.refund-policy') }}">{{ __('admin-docs.pages.refund-policy.title', [], 'hu') }}</a>-ben leírt
kódolt döntési logika mely pontjai <strong>igényelnek emberi olvasható szöveget
valahol a terméken</strong>, és az a szöveg <strong>hol</strong> él ténylegesen ebben a
projektben - mert enélkül a kód egyes ágai (pl.
<code>immediatePerformanceAcknowledged</code>) sosem lesznek bizonyíthatóak, tehát
a jogilag kedvezőbb (userre nézve drágább) ág fog mindig lefutni.</p>
<h2>Hol él ma a jogi szöveg ebben a projektben</h2>
<p>A <code>terms</code>/<code>privacy_policy</code> dokumentumok <strong>nem statikus fájlok</strong>, hanem az
<code>/admin/compliance</code> felületen szerkesztett, verziózott
<code>LegalDocument</code>/<code>LegalDocumentCountry</code> rekordok
(<code class="doc-ref" title="app/Models/LegalDocument.php">app/Models/LegalDocument.php</code>,
<code class="doc-ref" title="app/Services/LegalDocumentPublisher.php">app/Services/LegalDocumentPublisher.php</code>).
A dev seeder (<code class="doc-ref" title="database/seeders/LegalComplianceSeeder.php">database/seeders/LegalComplianceSeeder.php</code>)
csak egy <code>EU</code> régiót és <code>HU</code> országot hoz létre placeholder szöveggel -
<strong>éles tartalmat ott kell majd rögzíteni</strong>, az alábbi checklist tételei
ebbe a szerkesztőbe kerülnek, nem a kódba.</p>
<h2>Checklist</h2>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>#</th>
<th>Tartalmi elem</th>
<th>Miért kell (melyik kódhoz kapcsolódik)</th>
<th>Hova kerüljön</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td>Kifejezett szöveg + jelölőnégyzet a checkoutnál: <em>"Kérem, hogy a szolgáltatás azonnal, a 14 napos elállási határidő letelte előtt induljon el; tudomásul veszem, hogy ha elállok, a már igénybe vett időszak arányos díja engem terhel."</em></td>
<td>Enélkül az <code>EuWithdrawalRefundPolicy</code> (lásd <code class="doc-ref" title="app/Services/RefundPolicies/EuWithdrawalRefundPolicy.php">EuWithdrawalRefundPolicy.php</code>) csak akkor vonhat le arányos díjat, ha van bizonyíték a kifejezett kérésre → ha nincs, a usernek kedvezőbb (teljes refund) ág fut le. <strong>Megvalósítva:</strong> a csomagválasztó kötelező checkbox-a és a visszaigazoló e-mail rögzíti és igazolja (lásd <a href="{{ route('admin.docs.payment') }}">Fizetés</a>); a szöveg ügyvédi jóváhagyása és az ÁSZF-be emelése hátravan</td>
<td>Checkout UI (jelölőnégyzet szövege, kész) <strong>+</strong> ÁSZF "Elállási jog" szakasza <strong>+</strong> az elfogadás naplózása (kész: a fizetési rekord, lásd <a href="{{ route('admin.docs.refund-policy') }}#s6">{{ __('admin-docs.pages.refund-policy.title', [], 'hu') }}</a> 6. pont)</td>
</tr>
<tr>
<td>2</td>
<td>Az EU 14 napos elállási jog teljes leírása: kire vonatkozik, hogyan gyakorolható (e-mail cím vagy űrlap megadása kötelező), és <strong>a 2011/83/EU melléklete szerinti minta elállási nyilatkozat</strong></td>
<td><code>EuWithdrawalRefundPolicy</code> jogosultsági feltétele</td>
<td>ÁSZF önálló szakasza + gyakran egy külön letölthető/kitölthető "Elállási nyilatkozat minta" melléklet - ezt kifejezetten ügyvédnek kell megfogalmaznia, a direktíva formaszöveget ír elő</td>
</tr>
<tr>
<td>3</td>
<td>A sima lemondás gomb szövege: <em>"A lemondás a jelenlegi fizetett időszak végéig aktív marad, ezután nem újul meg. A lemondás önmagában nem jár automatikus visszatérítéssel."</em></td>
<td>Ez a <a href="{{ route('admin.docs.refund-policy') }}#s1">{{ __('admin-docs.pages.refund-policy.title', [], 'hu') }}</a> 1. pontjában leírt üzleti szabály (<code>cancel_at_period_end</code>, refund nélkül) - a "Lemondás" gomb (<code>SubscriptionController::cancel()</code>) már így működik, a szöveg ne ígérjen automatikus refundot</td>
<td>ÁSZF előfizetés/felmondás szakasza + a lemondás gomb melletti UI-szöveg</td>
</tr>
<tr>
<td>4</td>
<td>Az önkéntes ("goodwill") arányos visszatérítési policy <strong>explicit, "ez nem jogi kötelezettség, hanem saját üzletpolitikánk, bármikor módosítható" jellegű</strong> megfogalmazása</td>
<td><code>DefaultRefundPolicy</code> - fontos, hogy ez a szöveg NE keltsen olyan látszatot, mintha jogszabályi kötelezettség lenne, mert az korlátozná a cég szabadságát ezt később szigorítani</td>
<td>ÁSZF "Visszatérítés" szakasza</td>
</tr>
<tr>
<td>5</td>
<td>Hibás/nem-konform digitális szolgáltatás bejelentésének módja és a jogkövetkezmény (árleszállítás vagy felmondás + a nem-konform időszaktól számított visszatérítés) leírása</td>
<td><code>EuDigitalNonConformityRefundPolicy</code> (<code class="doc-ref" title="app/Services/RefundPolicies/EuDigitalNonConformityRefundPolicy.php">EuDigitalNonConformityRefundPolicy.php</code>) - enélkül a user nem is tudja, hogy ez a jogcím létezik és hogyan kell rá hivatkozni</td>
<td>ÁSZF + Súgó/support felület ("Hibás szolgáltatás bejelentése")</td>
</tr>
<tr>
<td>6</td>
<td>Jogosulatlan/téves terhelés bejelentési csatornája (panasz e-mail/form)</td>
<td><code>UsMaineUnauthorizedRefundPolicy</code> és a <code>UnauthorizedRenewal</code> ok általában - ezt a jogcímet valakinek be kell jelentenie ahhoz, hogy egyáltalán elinduljon a folyamat</td>
<td>ÁSZF + Súgó/support felület</td>
</tr>
<tr>
<td>7</td>
<td>Áremelés esetén kötelező előzetes értesítés szövege és a hozzájárulás/lemondási lehetőség leírása</td>
<td><code>UsNewYorkPriceIncreaseRefundPolicy</code> (<code class="doc-ref" title="app/Services/RefundPolicies/UsNewYorkPriceIncreaseRefundPolicy.php">UsNewYorkPriceIncreaseRefundPolicy.php</code>) - de ez NY-on túl is jó gyakorlat, több más állam automatikus-megújulás törvénye is megköveteli az előzetes értesítést</td>
<td>Külön e-mail sablon (áremelés-értesítő) + ÁSZF</td>
</tr>
<tr>
<td>8</td>
<td>A visszatérítési döntés emberi nyelvű indoklásának szövegkészlete (a <code>RefundRuleCode</code> értékeihez tartozó, usernek mutatható mondatok)</td>
<td>A user-facing felület nem mutathatja a <code>ruleCode</code>-ot nyers formában (pl. <code>US_ME_UNAUTHORIZED_3X</code>) - kell hozzá emberi fordítás, ahogy a projekt más enumjainál is <code>lang/hu/...php</code> fájlokban vannak a feliratok (pl. <code class="doc-ref" title="lang/hu/subscription.php">lang/hu/subscription.php</code> mintájára)</td>
<td>Egy jövőbeli, user-facing fordítási fájl (ma csak az admin-oldali magyarázatok vannak meg: <code>admin.refunds.policy_explanations.*</code>, <code>lang/*/admin.php</code>)</td>
</tr>
<tr>
<td>9</td>
<td>Az elfogadási bizonyítékok (checkout időpontja, elfogadott ÁSZF-verzió, ár, "azonnali teljesítés" jelölőnégyzet állapota) megőrzési ideje és célja</td>
<td>Ez adatkezelés - a <code>LegalAcceptance</code> napló mintájára (<code class="doc-ref" title="app/Models/LegalAcceptance.php">app/Models/LegalAcceptance.php</code>) bővülne egy új mezővel, ha az 1. pont bekötésre kerül</td>
<td>Adatvédelmi tájékoztató (a <code>privacy_policy</code> document type)</td>
</tr>
<tr>
<td>10</td>
<td>Országonkénti/régiónkénti eltérés jelzése az ÁSZF-ben (pl. <em>"Ha Ön az Európai Unióban lakik, az alábbi kiegészítő jogok illetik meg... Ha Ön az Amerikai Egyesült Államok egyes tagállamaiban lakik..."</em>)</td>
<td>A <code>RefundPolicyResolver</code> régió/state alapján más-más szabályt alkalmaz - a usernek látnia kell, hogy rá melyik vonatkozik</td>
<td>ÁSZF szerkezete - ez már illeszkedik ahhoz, hogy a <code>terms</code> document type ma is régió-szintű (<code>legal_region_id</code>) a <code class="doc-ref" title="app/Models/LegalDocument.php">LegalDocument.php</code> szerint; <strong>de USA-ra ma nincs <code>LegalRegion</code> létrehozva</strong> a seederben, csak <code>EU</code> - ha kell USA-specifikus ÁSZF-szöveg, azt admin oldalról kell felvenni région/országonként</td>
</tr>
<tr>
<td>11</td>
<td><strong>Felfüggesztés és kizárás következménye az előfizetésre.</strong> Mit tartalmazzon: (a) felfüggesztés alatt az előfizetés számlázása szünetel, nem terheljük a felhasználót; (b) a fellebbezés jóváhagyásakor a hozzáférés és a számlázás folytatódik; (c) ha a fellebbezést elutasítjuk, vagy a felfüggesztés <code>MODERATION_SUSPENSION_CANCEL_AFTER_DAYS</code> (alapból 30) napnál tovább tart elbírálandó fellebbezés nélkül, az előfizetést lemondjuk, és a <strong>már kifizetett időszak díját nem térítjük vissza</strong>; (d) a törvényi 14 napos elállási jog ettől függetlenül megmarad</td>
<td><code class="doc-ref" title="app/Services/SuspensionBillingService.php">SuspensionBillingService</code>: a szüneteltetés, a lemondás és a visszatérítés nélküliség kódban megvan, de a felhasználóval szembeni alapja az ÁSZF. A kikötés tisztességtelennek minősülhet, ha minden felfüggesztésre kiterjed: súlyos szabályszegés miatti, véglegessé vált kizárásra érdemes szűkíteni</td>
<td>ÁSZF (<code>terms</code>), a moderációs / "fiók felfüggesztése" fejezet. A felfüggesztési e-mail és a fellebbezési oldal már ezt a szöveget mondja (<code>lang/*/appeal.php</code> <code>billing_notice</code>, <code>mail-notifications.php</code> <code>account_suspended.billing_note</code>) - az ÁSZF-nek ezzel egyeznie kell</td>
</tr>
<tr>
<td>12</td>
<td><strong>Jogtalan felfüggesztés</strong> (a fellebbezést jóváhagyják): a felhasználó hozzáférése és számlázása folytatódik; ha közben már lemondtuk az előfizetését (hosszú felfüggesztés), új előfizetés kell - szükséges-e kompenzáció vagy az időszak jóváírása?</td>
<td>A 11. pont (c) ága az elutasított fellebbezés után lemond; ha egy későbbi újabb fellebbezést jóváhagynak, az előfizetés már nincs meg. Jogi/üzleti döntés, hogy ilyenkor mi jár</td>
<td>ÁSZF + belső szabály</td>
</tr>
</tbody>
</table></div>
<h2>Fontos technikai függőség, amit a szövegezőnek tudnia kell</h2>
<p>A <code>terms</code> dokumentumtípus <strong>régió-szinten</strong> (nem országonként) egységes
(<code class="doc-ref" title="config/legal-compliance.php">config/legal-compliance.php</code> <code>regional_document_types</code>).
Ez azt jelenti, hogy ha az USA-n belül <strong>állam-szinten</strong> akarsz eltérő
ÁSZF-szöveget mutatni (pl. Maine/New York/Illinois specifikus mondatokkal),
az a mai <code>legal-compliance</code> architektúrával <strong>nem oldható meg
automatikusan</strong> - ahhoz vagy egy közös, minden államra érvényes,
legáltalánosabb megfogalmazást kell írni ("Egyes tagállamokban további
jogok illethetik Önt, lásd az adott állam fogyasztóvédelmi szabályozását"),
vagy külön fejlesztői munkával kellene state-szintű bontást bevezetni a
<code>legal-compliance</code> csomagba. Ezt érdemes az ügyvéddel + a
<a href="{{ route('admin.docs.refund-prelaunch-legal-checklist') }}">{{ __('admin-docs.pages.refund-prelaunch-legal-checklist.title', [], 'hu') }}</a>
alapján eldönteni, mielőtt bárki megírja a szöveget.</p>

