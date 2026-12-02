<p>Ez a dokumentum azt írja le, <strong>miért</strong> és <strong>hogyan</strong> különül el a "cég saját,
önkéntes visszatérítési policy-ja" a "jogszabály által kikényszerített
visszatérítéstől", és hogyan kell ezt a kódban használni. A jogi tartalom
forrása egy külön kutatási dokumentum (lásd 6. pont) - ez a fájl csak azt
dokumentálja, ami abból <strong>kódba lett öntve</strong>.</p>
<blockquote class="doc-note">
<p><strong>Bekötési állapot:</strong></p>
<ul>
<li><code class="doc-ref" title="app/Http/Controllers/SubscriptionController.php">SubscriptionController::cancel()</code> -
<strong>be van kötve</strong>: a sima "Lemondás" gomb csak a megújulást állítja le
(Cashier <code>cancel()</code> → <code>cancel_at_period_end</code>), refund nélkül.</li>
<li><code class="doc-ref" title="app/Services/VoluntaryRefundService.php">VoluntaryRefundService::refundCurrentPeriod()</code> -
<strong>be van kötve</strong> (az ismételt vásárló-jelek esetén letiltva, lásd 7. pont): a self-service "Lemondás és visszatérítés" gomb ma
ténylegesen a <code>RefundPolicyResolver</code> → <code>DefaultRefundPolicy</code>-n
keresztül számol (<code>RefundReason::Goodwill</code>), és minden refundot
naplóz a <code>refunds</code> táblába.</li>
<li><code class="doc-ref" title="app/Http/Controllers/Admin/AdminRefundController.php">AdminRefundController</code> -
<strong>be van kötve, "javaslat, nem automata" módban</strong>: az admin
kiválaszt egy <code>RefundReason</code>-t; jogszabályi oknál (elállás, hibás
szolgáltatás, jogosulatlan terhelés, áremelés) egy külön
<code>calculate()</code> endpoint (a nézeten a "Számítás" gomb) lefuttatja rá a
<code>RefundPolicyResolver</code>-t/<code>RefundPolicy</code>-t, és a javasolt összeggel
előtölti az <code>amount</code> mezőt - de a <strong>ténylegesen beküldött összeg
mindig admin-diszkréció marad</strong>, kézzel felülírható. A <code>calculate()</code>
maga <strong>nem indít Stripe-hívást és nem ír DB-be</strong> - csak számol. Lásd
5.1 pont.</li>
</ul>
</blockquote>
<h2>1. Üzleti háttér - miért nem elég egy globális képlet</h2>
<p>A kézenfekvő megoldás egyetlen szabály lenne:</p>
<blockquote class="doc-note">
<p>"Ha a user lemond, visszakapja a hátralévő, fel nem használt időszak
arányos részét."</p>
</blockquote>
<p>Ez <strong>önkéntes cégpolitikaként</strong> teljesen rendben van, és ma pontosan ezt
csinálja a <code class="doc-ref" title="app/Services/VoluntaryRefundService.php">VoluntaryRefundService::refundCurrentPeriod()</code>
(lásd <code>DefaultRefundPolicy</code> a 3. pontban). A probléma ott kezdődik, hogy
néhány joghatóságban a visszatérítés <strong>nem cégdöntés, hanem jogszabályi
kötelezettség</strong>, és nem is mindig ugyanaz a képlet:</p>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Helyzet</th>
<th>Példa</th>
<th>Ki dönt az összegről?</th>
</tr>
</thead>
<tbody>
<tr>
<td>Normál lemondás, "meggondoltam magam"</td>
<td>User leállítja az előfizetést</td>
<td><strong>A cég</strong> (goodwill policy)</td>
</tr>
<tr>
<td>EU 14 napos elállási jog</td>
<td>User 5 nappal a fizetés után eláll</td>
<td><strong>Jogszabály</strong> (2011/83/EU)</td>
</tr>
<tr>
<td>Hibás/nem-konform digitális szolgáltatás</td>
<td>A funkció napokig nem működött</td>
<td><strong>Jogszabály</strong> ((EU) 2019/770)</td>
</tr>
<tr>
<td>Jogosulatlan terhelés</td>
<td>Kártya lejárt hozzájárulás nélkül terhelve</td>
<td><strong>Jogszabály</strong>, államonként eltérő (pl. Maine: 3×)</td>
</tr>
<tr>
<td>Áremelés bejelentés nélkül</td>
<td>Előfizetés áremelve, user nem hagyta jóvá</td>
<td><strong>Jogszabály</strong> (pl. NY GBL §527-a)</td>
</tr>
</tbody>
</table></div>
<p>Ha mindezt egyetlen <code>remaining_days / total_days × price</code> képletbe
gyömöszöljük, két irányban hibázhatunk: vagy <strong>túl keveset</strong> fizetünk
vissza egy jogszabályi esetben (jogi kockázat), vagy <strong>túl sokat</strong> egy
sima "meggondoltam magam" lemondásnál (felesleges bevétel-kiesés). Ezért a
kód a <strong>visszatérítés okát</strong> (<code>RefundReason</code>) és a <strong>joghatóságot</strong>
(ország/állam) <strong>együtt</strong> használja fel a döntéshez - nem elég csak az
országot nézni.</p>
<h3>Üzleti szabály a sima "Lemondás" gombra</h3>
<p>A jogi kutatás (6. pont) egyértelmű ajánlása induláshoz:</p>
<pre class="doc-code"><code class="language-text">User megnyomja: Lemondás
        │
        ▼
cancel_at_period_end = true
        │
        ├── az előfizetés a period végéig aktív marad
        ├── nincs újabb terhelés
        └── NINCS automatikus visszatérítés
</code></pre>
<p>Ezt a sima <strong>"Lemondás"</strong> gomb
(<code class="doc-ref" title="app/Http/Controllers/SubscriptionController.php">SubscriptionController::cancel()</code>)
már pontosan így valósítja meg. Ettől <strong>külön</strong> van a "Lemondás és
visszatérítés" gomb (<code>VoluntaryRefundService::refundCurrentPeriod()</code>: azonnali
<code>cancelNow()</code> + arányos refund) - ez a <strong>"Voluntary support refund"</strong>
kategóriát valósítja meg (lásd a kutatás 11. szakaszát: "Use one global
company policy, e.g. prorated unused-period refund"). Ez önmagában rendben
van, csak fontos tudni, hogy ez egy <strong>üzleti döntés</strong>, nem jogszabályi
minimum - tehát bármikor szigoríthatod/lazíthatod anélkül, hogy jogi
problémát okozna.</p>
<h2>2. A négy visszatérítési kategória</h2>
<ol>
<li><strong>Normál lemondás</strong> - nincs refund, csak jövőbeli megújulás leállítása.</li>
<li><strong>Önkéntes (goodwill) refund</strong> - cég saját policy-ja, ma: arányos rész.</li>
<li><strong>Jogszabályi refund</strong> - elállás, hibás teljesítés, jogosulatlan
terhelés, be nem jelentett áremelés - államonként/országonként eltérő
képlet és jogosultsági feltétel.</li>
<li><strong>Admin diszkrecionális refund</strong> - support-eset (pl. téves duplikált
terhelés), tetszőleges összeg, emberi döntés
(<code class="doc-ref" title="app/Http/Controllers/Admin/AdminRefundController.php">AdminRefundController</code>) -
az admin ma egy <code>RefundReason</code> legördülőből <strong>kategorizálja</strong>, miért
adja a refundot (audit/riport célra), de az <strong>összeget továbbra is ő
adja meg</strong> - ez <strong>szándékosan kívül marad</strong> a képlet-alapú döntésen,
nem a <code>RefundPolicyResolver</code> számolja ki.</li>
</ol>
<h2>3. Architektúra</h2>
<pre class="doc-code"><code class="language-text">                    Refund kérés
                          │
                RefundReason (miért kéri)
                          │
             ┌────────────┴────────────┐
             │                         │
      önkéntes (goodwill)      jogszabályi igény
             │                         │
     DefaultRefundPolicy      RefundPolicyResolver
             │                         │
      arányos visszatérítés   ország/state + ok alapján
                                       │
                          ┌────────────┼────────────────────┐
                          │            │                    │
                EuWithdrawal   EuDigitalNonConformity   UsMaine / UsNewYork / UsIllinois
                          │            │                    │
                          └────────────┴────────────┬───────┘
                                                      ▼
                                              RefundDecision
                                          (eligible, összeg, rule_code)
                                                      │
                                                      ▼
                                          Stripe refund + audit log
</code></pre>
<p><code>RefundPolicy</code> interface mögött minden konkrét szabály ugyanazt az egy
metódust implementálja: <code>calculate(RefundContext): RefundDecision</code>. A
<code>RefundPolicyResolver</code> dönti el, MELYIK implementáció fusson - a hívó kód
(controller/service) sosem instantiál közvetlenül konkrét policy-t.</p>
<h3>3.1 Fájltérkép</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Réteg</th>
<th>Fájl</th>
<th>Szerep</th>
</tr>
</thead>
<tbody>
<tr>
<td>Enum</td>
<td><code class="doc-ref" title="app/Enums/RefundReason.php">app/Enums/RefundReason.php</code></td>
<td>Miért kér valaki refundot</td>
</tr>
<tr>
<td>Enum</td>
<td><code class="doc-ref" title="app/Enums/RefundRuleCode.php">app/Enums/RefundRuleCode.php</code></td>
<td>Melyik konkrét szabály hozta a döntést (audithoz)</td>
</tr>
<tr>
<td>DTO</td>
<td><code class="doc-ref" title="app/DTOs/RefundContext.php">app/DTOs/RefundContext.php</code></td>
<td>Egy döntés összes bemenete</td>
</tr>
<tr>
<td>DTO</td>
<td><code class="doc-ref" title="app/DTOs/RefundDecision.php">app/DTOs/RefundDecision.php</code></td>
<td>Egy döntés kimenete</td>
</tr>
<tr>
<td>Contract</td>
<td><code class="doc-ref" title="app/Contracts/RefundPolicy.php">app/Contracts/RefundPolicy.php</code></td>
<td><code>calculate(RefundContext): RefundDecision</code></td>
</tr>
<tr>
<td>Policy</td>
<td><code class="doc-ref" title="app/Services/RefundPolicies/DefaultRefundPolicy.php">app/Services/RefundPolicies/DefaultRefundPolicy.php</code></td>
<td>Önkéntes, arányos - a <code>VoluntaryRefundService::refundCurrentPeriod()</code> képlete</td>
</tr>
<tr>
<td>Policy</td>
<td><code class="doc-ref" title="app/Services/RefundPolicies/EuWithdrawalRefundPolicy.php">app/Services/RefundPolicies/EuWithdrawalRefundPolicy.php</code></td>
<td>EU 14 napos elállás (2011/83/EU)</td>
</tr>
<tr>
<td>Policy</td>
<td><code class="doc-ref" title="app/Services/RefundPolicies/EuDigitalNonConformityRefundPolicy.php">app/Services/RefundPolicies/EuDigitalNonConformityRefundPolicy.php</code></td>
<td>EU hibás digitális szolgáltatás ((EU) 2019/770)</td>
</tr>
<tr>
<td>Policy</td>
<td><code class="doc-ref" title="app/Services/RefundPolicies/UsMaineUnauthorizedRefundPolicy.php">app/Services/RefundPolicies/UsMaineUnauthorizedRefundPolicy.php</code></td>
<td>Maine, 10 M.R.S. §1210-D - jogosulatlan terhelés 3×-osa</td>
</tr>
<tr>
<td>Policy</td>
<td><code class="doc-ref" title="app/Services/RefundPolicies/UsNewYorkPriceIncreaseRefundPolicy.php">app/Services/RefundPolicies/UsNewYorkPriceIncreaseRefundPolicy.php</code></td>
<td>New York, GBL §527-a - áremelés utáni arányos refund</td>
</tr>
<tr>
<td>Policy</td>
<td><code class="doc-ref" title="app/Services/RefundPolicies/UsIllinoisRenewalErrorRefundPolicy.php">app/Services/RefundPolicies/UsIllinoisRenewalErrorRefundPolicy.php</code></td>
<td>Illinois, 815 ILCS 601 - teljes refund hibás megújulásnál</td>
</tr>
<tr>
<td>Resolver</td>
<td><code class="doc-ref" title="app/Services/RefundPolicyResolver.php">app/Services/RefundPolicyResolver.php</code></td>
<td>Ország/state + ok → policy</td>
</tr>
<tr>
<td>Model</td>
<td><code class="doc-ref" title="app/Models/Refund.php">app/Models/Refund.php</code></td>
<td>Audit-rekord egy ténylegesen elindított visszatérítésről</td>
</tr>
<tr>
<td>Migráció</td>
<td><code class="doc-ref" title="database/migrations/2026_09_10_150000_create_refunds_table.php">2026_09_10_150000_create_refunds_table.php</code></td>
<td>A <code>refunds</code> tábla sémája (a kutatás 10. szakasza alapján)</td>
</tr>
<tr>
<td>Config</td>
<td><code class="doc-ref" title="config/us-states.php">config/us-states.php</code></td>
<td>US állam-kód → név lista (billing form dropdown + <code>RefundPolicyResolver</code> state-hez)</td>
</tr>
<tr>
<td>DTO mező</td>
<td><code class="doc-ref" title="app/DTOs/BillingAddressData.php">app/DTOs/BillingAddressData.php</code> <code>$state</code></td>
<td>A számlázási cím opcionális US állam-kódja - ez a <code>stateCode</code> forrása</td>
</tr>
</tbody>
</table></div>
<h3>3.2 Miért nincs 27+50 külön ország/állam osztály</h3>
<p>A jogi kutatás explicit módon leszögezi, hogy a 27 EU-tagállam mind
ugyanazt az EU-bázist követi - nincs érdemi eltérés a <strong>refund-képletben</strong>,
csak a nemzeti szöveg-formalitásokban. Ezért <strong>egyetlen</strong> <code>EuWithdrawalRefundPolicy</code>
és <code>EuDigitalNonConformityRefundPolicy</code> fedi le mind a 27 tagállamot,
régió-kód alapján (<code>EU</code>), nem országkódonként.</p>
<p>Az USA 50 államából 47-nél a kutatás explicit "No general prorata rule
identified"-et ír - vagyis ott <strong>nincs</strong> machine-actionable refund-képlet,
csak cancellation-mechanizmus előírás (pl. "a lemondásnak online is
lehetségesnek kell lennie"), ami más feladat, nem ennek a rétegnek a
dolga. Csak 3 államhoz van tényleges, kódolható <strong>refund-képlet</strong>: Maine,
New York, Illinois - ezért csak ezekhez készült policy. Kitalálni egy
formulát ott, ahol a forrás nem ad meg formulát, hamis biztonságérzetet
adna.</p>
<h3>3.3 Az ország→régió feloldás újrahasznosítása</h3>
<p>A <code>RefundPolicyResolver</code> <strong>nem</strong> épít saját ország→régió táblát. A
projektben már létezik ez a mechanizmus a <code>legal-compliance</code> csomagban
(<code class="doc-ref" title="app/Models/LegalCountry.php">app/Models/LegalCountry.php</code>) - ugyanaz
a <code>LegalCountry::getRegionsForCountries()</code> (cache-elt) hívás dönti el,
hogy egy országkód <code>'EU'</code> régióba esik-e, mint amit a jogi dokumentumok
(ÁSZF, adatvédelmi tájékoztató) országonkénti kiválasztása is használ. Ez
azért fontos, mert így <strong>egy helyen</strong> kell karbantartani, mely országok
számítanak EU-nak, nem kettőn.</p>
<h2>4. Az egyes szabályok lényege</h2>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Rule code</th>
<th>Jogosultsági feltétel</th>
<th>Összeg</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>DEFAULT_GOODWILL_PRORATA</code></td>
<td>Mindig (fallback)</td>
<td>Hátralévő idő aránya × befizetett összeg</td>
</tr>
<tr>
<td><code>EU_WITHDRAWAL_14D</code></td>
<td><code>contractStartedAt</code> + 14 napon belüli <code>withdrawalRequestedAt</code></td>
<td>Ha nem volt rögzített "azonnali teljesítés" kérés: <strong>teljes összeg</strong>. Ha volt (a checkout minden EU-s usernél rögzíti): hátralévő idő aránya (mint a goodwill policy), az automatikus elállási visszatérítés is ezt használja</td>
</tr>
<tr>
<td><code>EU_WITHDRAWAL_REPEAT_PRORATA</code></td>
<td>Mint az <code>EU_WITHDRAWAL_14D</code>, de <strong>ismételt vásárló</strong> (<code>repeatPurchaseDetected</code>: az e-mail vagy a kártya egy korábbi, vásárlással rendelkező, törölt fiókhoz tartozott a megőrzési időn belül) és <strong>nincs</strong> rögzített "azonnali teljesítés" elfogadás</td>
<td>Hátralévő idő aránya (a teljes összeg helyett). Csak <em>javaslat</em>: az admin a végső összeget egyedileg dönti el. Ha van elfogadás, a szabály az <code>EU_WITHDRAWAL_14D</code> marad (az is arányos)</td>
</tr>
<tr>
<td><code>EU_DIGITAL_NONCONFORMITY</code></td>
<td><code>nonConformingSinceAt</code> meg van adva</td>
<td>A hiba kezdetétől a period végéig eső időarány × befizetett összeg</td>
</tr>
<tr>
<td><code>US_ME_UNAUTHORIZED_3X</code></td>
<td><code>stateCode === 'ME'</code>, ok = jogosulatlan terhelés</td>
<td><code>unauthorizedAmountMinor × 3</code> (ha nincs megadva: a befizetett összeg × 3)</td>
</tr>
<tr>
<td><code>US_NY_PRICE_INCREASE_PRORATA</code></td>
<td><code>stateCode === 'NY'</code>, <code>priceIncreaseChargedAt</code> + 14 napon belül</td>
<td>Hátralévő idő aránya × befizetett összeg</td>
</tr>
<tr>
<td><code>US_IL_RENEWAL_ERROR_FULL_CREDIT</code></td>
<td><code>stateCode === 'IL'</code>, ok = jogosulatlan/hibás megújulás</td>
<td>Teljes <code>paidAmountMinor</code></td>
</tr>
<tr>
<td><code>NOT_ELIGIBLE</code></td>
<td>A policy nem tudta kiszámolni (hiányzó dátum) vagy lejárt a határidő</td>
<td>0</td>
</tr>
<tr>
<td><code>ADMIN_DISCRETIONARY</code></td>
<td>Nem policy-eredmény: az admin "Számítás" nélkül (vagy attól eltérő összeggel) adta le a kézi refundot</td>
<td>Amit az admin megadott - ez a marker jelzi az audit logban, hogy az összeget ember adta meg, nem képlet</td>
</tr>
</tbody>
</table></div>
<p>Minden <code>RefundDecision</code> tartalmaz egy <code>explanation</code> szöveget és a
<code>ruleCode</code>-ot - ez kerül majd a <code>refunds</code> tábla <code>rule_code</code> oszlopába
(lásd 6. pont), hogy support/jogi felülvizsgálat utólag is
lássa, <strong>pontosan miért</strong> akkora összeg ment vissza, nem csak azt, hogy
"prorata volt".</p>
<h2>5. Kik és mik használják, és hogyan</h2>
<p>A réteg egy része már be van kötve (lásd a fájl tetején a "Bekötési
állapot" dobozt). Az alábbi két alfejezet azt írja le, (a) technikailag
melyik kódrészlet hívja ma, és melyiket hívná majd egy jövőbeli
"statutory refund" felület, és (b) üzletileg melyik ember/szerepkör
kerül vele kapcsolatba.</p>
<h3>5.1 Programozásilag - ki hívja meg, milyen sorrendben</h3>
<pre class="doc-code"><code class="language-text">HTTP kérés (user vagy admin)
        │
        ▼
Controller (pl. SubscriptionController / egy jövőbeli StatutoryRefundController)
        │  - összeállítja a RefundContext-et (period, összeg, ország, dátumok)
        ▼
RefundPolicyResolver::resolve($countryCode, $stateCode, $reason)
        │  - LegalCountry::getRegionsForCountries()-t hívja (cache-elt)
        │  - eldönti, MELYIK konkrét *RefundPolicy osztály illik
        ▼
konkrét RefundPolicy::calculate($context)
        │  - tisztán számol, nincs I/O, nincs DB/Stripe hívás
        ▼
RefundDecision (eligible, amountMinor, ruleCode, explanation)
        │
        ▼
Controller: ha eligible → Cashier::stripe()-&gt;refunds-&gt;create(...)
                        → PaymentRecordService / InvoiceService naplózás
                        → $decision-&gt;ruleCode audit célra elmentve
</code></pre>
<p>A <code>*RefundPolicy</code> osztályok <strong>sosem</strong> hívnak Stripe-ot vagy DB-t - csak
számolnak, ezért egyszerűen unit tesztelhetők (lásd a policy-k saját
docblockjait). A Stripe-hívás és a naplózás mindig a hívó controller/service
dolga, nem a policy-é - ugyanaz a felelősség-elválasztás, mint amit az
<code>InvoiceProvider</code> réteg is követ (<a href="{{ route('admin.docs.invoicing') }}">{{ __('admin-docs.pages.invoicing.title', [], 'hu') }}</a>).</p>
<p>Ma ténylegesen ez fut le a self-service gombnál
(<code class="doc-ref" title="app/Services/VoluntaryRefundService.php">VoluntaryRefundService::refundCurrentPeriod()</code>):</p>
<pre class="doc-code"><code class="language-php">// a számlázási cím országa/állama, cím hiányában a regisztrált ország - ugyanez
// a szabály az elállásnál (WithdrawalRefundService) és az admin "Számítás"-nál
[$jurisdictionCountry, $jurisdictionState] = $refundPolicyResolver-&gt;jurisdictionOf($user);

$policy = $refundPolicyResolver-&gt;resolve($jurisdictionCountry, $jurisdictionState, RefundReason::Goodwill);

// az időszak minden kifizetése (díj + csomagváltások különbözete), mindegyik a
// saját Stripe-számlája tételeinek időszakával (covered_from - covered_until)
foreach ($payments as $payment) {
    $decision = $policy-&gt;calculate(new RefundContext(
        reason: RefundReason::Goodwill,
        paidAmountMinor: $payment['amount'],
        currency: $payment['currency'],
        periodStart: $payment['covered_from'],
        periodEnd: $payment['covered_until'],
        now: $now,
        countryCode: $jurisdictionCountry,
        stateCode: $jurisdictionState,
    ));

    if ($decision-&gt;eligible &amp;&amp; $decision-&gt;amountMinor &gt; 0) {
        $stripeRefund = Cashier::stripe()-&gt;refunds-&gt;create(
            ['payment_intent' =&gt; $payment['payment_intent_id'], 'amount' =&gt; $decision-&gt;amountMinor],
            ['idempotency_key' =&gt; 'voluntary_refund:'.$payment['payment_intent_id']],
        );
        // ... utána rögtön Refund::create([...]) és helyesbítő számla
    }
}
// ... végül a lemondás
</code></pre>
<p>Csomagváltás után az időszaknak több kifizetése van: az időszak díja (a teljes időszakra) és a váltás
különbözete (a váltástól az időszak végéig). Mindkettő a saját fel nem használt arányában térül vissza, így
összesen a jelenlegi csomag árának hátralévő része jár vissza. Korábban csak a legutóbbi kifizetésből, a
különbözetből számolt.</p>
<p>Egy kifizetésre (payment_intent) <strong>legfeljebb egy önkiszolgáló visszatérítés</strong> jár. Ezt három védelem biztosítja: a folyamat userenkénti <code>Cache::lock()</code> alatt fut (a dupla kattintás és a két fülről indított kérés sorban fut, nem párhuzamosan); a visszautalás előtt megnézzük, van-e már <code>Refund</code> sor az időszak bármelyik kifizetésére (bármilyen okból, adminisztrátori visszatérítéssel is), és ha igen, a user az „erre az időszakra már indítottunk visszatérítést” üzenetet kapja; végül a Stripe idempotency key 24 órán belül akkor is kiszűri a második visszautalást, ha a <code>Refund</code> sor mentése elmaradt. Ez a második ellenőrzés azért kell, mert az összeg mindig a teljes kifizetésből számolódik: korábban egy elhasalt lemondás után (az előfizetés érvényes maradt) egy újabb kattintás ugyanazt az időszakot még egyszer visszatérítette.</p>
<p>A visszautalás utáni lemondás <strong>időarányos Stripe-jóváírás nélkül</strong> fut (<code>noProrate()-&gt;cancelNow()</code>): korábban a lemondás a fel nem használt időre jóváírást is adott, amit a user következő számlája még egyszer levont. Ha a lemondás elhasal, a <code>CancelSubscriptionJob</code> a háttérben újrapróbálja (az elállásnál is), és ha végleg elbukik, a hibajelentő jelez - korábban az előfizetés ilyenkor tovább futott, és a következő hónapban újra terhelt. Az előfizetéses számlákon a PaymentIntent a Stripe-számla kifizetéséből kerül a számlára (lásd <a href="{{ route('admin.docs.payment') }}">{{ __('admin-docs.pages.payment.title', [], 'hu') }}</a> 1.4): korábban hiányzott, így az elállás automatikus visszatérítése, az admin visszatérítés és a helyesbítő számla nem találta az előfizetéses számlákat. Az appon kívül (Stripe Dashboardon) indított visszatérítés helyesbítő számláját a <code>DocumentExternalRefundsJob</code> készíti el (lásd <a href="{{ route('admin.docs.invoicing') }}">{{ __('admin-docs.pages.invoicing.title', [], 'hu') }}</a> 12.4).</p>
<p>Ez a hívás ma mindig <code>RefundReason::Goodwill</code>-ra fut, tehát mindig a
<code>DefaultRefundPolicy</code>-t kapja vissza a resolver - a jogszabályi ágak
(EU elállás, EU nem-konformitás, US állami szabályok) <strong>kódilag
készen állnak</strong>, de <strong>egyetlen UI sem engedi kiválasztani</strong> más okot
ezen a self-service felületen. Ehhez kellene egy jövőbeli "statutory
refund" felület, ahol a user/support kiválasztja a jogcímet
(<code>RefundReason::StatutoryWithdrawal</code> stb.) és megadja a hozzá tartozó
extra dátumokat (<code>contractStartedAt</code>, <code>withdrawalRequestedAt</code>,
<code>immediatePerformanceAcknowledged</code> - ez utóbbi forrása még nincs
bekötve, lásd 6. pont).</p>
<p>Az admin felület (<code class="doc-ref" title="resources/views/admin/refunds/index.blade.php">admin/refunds/index.blade.php</code>)
ma így hívja meg a jogszabályi ágakat - <strong>kizárólag support/admin
oldalon</strong>, self-service felületen (még) nem:</p>
<pre class="doc-code"><code class="language-text">Admin kiválaszt egy RefundReason-t
        │
        ▼ (JS: csak jogszabályi oknál jelenik meg)
Extra mezők: ország/state, elszámolási időszak, a jogcímhez tartozó dátumok
        │
        ▼ "Számítás" gomb (JS fetch)
POST /admin/refunds/{invoice}/calculate
        │  - AdminRefundController::calculate()
        │  - RefundPolicyResolver → *RefundPolicy::calculate()
        │  - NEM ír DB-be, NEM hív Stripe-ot
        ▼
JSON: {eligible, amount_minor, rule_code, explanation}
        │
        ▼ (JS előtölti, de nem submitolja)
amount mező + egy rejtett computed_rule_code mező
        │
        ▼ admin ellenőriz, szükség esetén felülír, majd submitol
POST /admin/refunds/{invoice} (store()) - lásd 5.2 pont
</code></pre>
<p>Így <strong>a support ki tudja választani a konkrét jogcímet és meg tudja adni a
hozzá tartozó dátumokat</strong>, a rendszer pedig kiszámolja, mit javasol a
<code>RefundPolicyResolver</code> - de a végső döntés (összeg) emberi kézben marad,
összhangban a <a href="{{ route('admin.docs.refund-prelaunch-legal-checklist') }}">{{ __('admin-docs.pages.refund-prelaunch-legal-checklist.title', [], 'hu') }}</a>
13. pontjával ("kell-e emberi jóváhagyás minden statutory refundhoz
induláskor").</p>
<p><strong>Fontos korlát</strong>: a Maine 3×-os szabály (és elméletileg bármely más
policy) olyan összeget is javasolhat, ami <strong>meghaladja</strong> az adott
számláról Stripe-on keresztül egyáltalán visszatéríthető összeget (Stripe
egy PaymentIntentre nem fogad el az eredeti terhelésnél nagyobb
refundot). A <code>calculate()</code> ezt NEM rejti el - a válasz tartalmazza mind a
javasolt (<code>amount_minor</code>), mind a ténylegesen visszatéríthető
(<code>refundable_amount</code>) összeget, és a UI figyelmeztet, ha az előbbi
nagyobb. A különbözet rendezése (pl. banki átutalással) ezen a rétegen
kívül eső, könyvelési kérdés - lásd
<a href="{{ route('admin.docs.refund-prelaunch-legal-checklist') }}">{{ __('admin-docs.pages.refund-prelaunch-legal-checklist.title', [], 'hu') }}</a>.</p>
<p>Lehetséges további hívási pont:</p>
<ul>
<li><strong>Self-service statutory refund</strong> (user maga jelenti be az elállást/hibás
szolgáltatást, admin közreműködése nélkül): ma nincs ilyen felület - a
fenti admin-oldali eszköz kifejezetten support-használatra készült,
ahol egy ember látja és jóváhagyja a javaslatot.</li>
</ul>
<h3>5.2 Üzletileg - ki érintett, és mit lát/csinál</h3>
<div class="table-responsive"><table class="table table-sm align-middle doc-table">
<thead>
<tr>
<th>Szerepkör</th>
<th>Mikor kerül kapcsolatba a réteggel</th>
<th>Mit lát / mit csinál</th>
</tr>
</thead>
<tbody>
<tr>
<td><strong>Végfelhasználó</strong></td>
<td>Lemondáskor / refund-kérésnél választja ki az okot (pl. "eláltam a szerződéstől", "a szolgáltatás nem működött")</td>
<td>A <code>RefundReason</code> értékei jelennek meg neki emberi nyelven (pl. "Elállás", "Hibás szolgáltatás") - ő nem lát rule_code-ot vagy jogi hivatkozást</td>
</tr>
<tr>
<td><strong>Ügyfélszolgálat / support</strong></td>
<td>Amikor manuális support-refundot indít az <code>/admin/refunds</code> felületen</td>
<td>Egy <code>RefundReason</code> legördülőből választja ki, miért ad refundot. Jogszabályi oknál kitölti a hozzá tartozó dátumokat és megnyomja a "Számítás" gombot - a rendszer megmutatja, mit javasol a <code>RefundPolicyResolver</code> (összeg + <code>rule_code</code> + indoklás), ezt előtölti az összeg mezőbe, de <strong>a végső, beküldött összeget saját maga adja meg/hagyja jóvá</strong> - a rendszer sosem submitol automatikusan</td>
</tr>
<tr>
<td><strong>Billing/finance csapat</strong></td>
<td>Utólagos elszámoláskor, riportoláskor</td>
<td>A <code>rule_code</code> alapján tudja szűrni/összesíteni, mennyi ment ki "goodwill" vs. "jogszabályi kötelezettség" címén - ez fontos különbség a pénzügyi tervezésben, mert a jogszabályi refund nem opcionális kiadás</td>
</tr>
<tr>
<td><strong>Jogi / compliance felülvizsgáló</strong></td>
<td>Auditnál, vagy ha egy hatóság/felhasználó vitatja a döntést</td>
<td>A <code>rule_code</code> + <code>explanation</code> + a <code>RefundContext</code> bemenetei (dátumok, ország) pontosan visszakereshetővé teszik, MELYIK jogszabályi szöveg és MILYEN bemenet alapján számolt a rendszer - ez a papírnyom, amire panasz/jogvita esetén szükség van</td>
</tr>
<tr>
<td><strong>Termékfejlesztő / te</strong></td>
<td>Új ország/állam bevezetésekor, vagy ha egy jogszabály változik</td>
<td>Csak egy új <code>*RefundPolicy</code> osztályt kell írni és felvenni a <code>RefundPolicyResolver::resolve()</code> match-ágai közé - a meglévő policy-kat, a controllereket és a Stripe-hívást nem kell módosítani</td>
</tr>
</tbody>
</table></div>
<p>A lényeg üzleti szempontból: <strong>a rendszer sosem "automatikusan dönt"
jogi kérdésben ember nélkül</strong> - a support/billing csapat mindig látja a
<code>explanation</code>-t és felül tudja bírálni. A réteg célja nem a döntés
kiváltása, hanem az, hogy a döntés <strong>konzisztens, dokumentált és utólag
visszakereshető</strong> legyen, ahelyett hogy minden support-ügyintéző fejben
számolna vagy eltérő képletet használna.</p>
<h2>6. Ismert korlátok / még hiányzó adat</h2>
<ul>
<li><strong>US state gyűjtése MEGOLDVA, de opcionális és nem minden usernél van
meg.</strong> A <code>/billing</code> (számlázási adatok) form
(<code class="doc-ref" title="app/Http/Controllers/BillingController.php">BillingController.php</code>,
<code class="doc-ref" title="resources/views/billing/edit.blade.php">billing/edit.blade.php</code>)
most már kér egy <code>state</code> mezőt, ha <code>country_code === 'US'</code>, és ez
<code>App\DTOs\BillingAddressData::$state</code>-ként kerül a <code>billing_accounts.billing_address</code>
JSON oszlopba. <strong>DE</strong>: ez csak azoknál a usereknél van kitöltve, akik
már jártak a <code>/billing</code> oldalon (pl. mert vásároltak) - a regisztráció
maga nem kér state-et, és a mezőt visszamenőleg sem töltöttük ki a már
létező US billing account-oknál. Amíg egy usernek nincs kitöltött
<code>billing_address</code>-e, a <code>RefundPolicyResolver</code> a <code>default_country_code</code>-ra
esik vissza countryhez, state-hez pedig <code>null</code>-ra - tehát a
Maine/New York/Illinois policy-k ilyenkor továbbra sem illeszkednek, a
resolver csendben a <code>DefaultRefundPolicy</code>-ra esik vissza. Ezt tudatosan
kell kezelni, mielőtt bárki ezekre a szabályokra hivatkozna
support-ügyben.</li>
<li><strong><code>immediatePerformanceAcknowledged</code> forrása: a fizetési rekord, és be van kötve.</strong>
A csomagválasztó „Fizetés indítása” szekciója az EU-s usernél minden fizetéskor, az ÁSZF-módtól függetlenül kötelező
checkbox-szal rögzíti az azonnali teljesítés kérését (<code>immediate_performance_acknowledged_at</code>,
<code>immediate_performance_plan</code> a DynamoDB fizetési rekordon, lásd
<code>PaymentController::immediatePerformanceAttributes()</code>), és visszaigazoló e-mailt küld a nyilatkozat szövegével
(<code>ImmediatePerformanceConfirmationNotification</code>). Ezt olvassa az automatikus elállási visszatérítés
(<code>WithdrawalRefundService::refund()</code>: rögzített kérésnél arányos, nélküle teljes összeg), és ezzel
előre ki van pipálva az admin „Számítás” űrlapjának jelölőnégyzete is. Ami még nyitott: a nyilatkozat pontos szövege és a
levonás számítása ügyvédi jóváhagyásra vár (lásd az ellenőrzőlistákat).</li>
<li><strong><code>refunds</code> tábla LÉTREHOZVA és HASZNÁLATBAN.</strong> Migráció:
<code class="doc-ref" title="database/migrations/2026_09_10_150000_create_refunds_table.php">2026_09_10_150000_create_refunds_table.php</code>,
modell: <code class="doc-ref" title="app/Models/Refund.php">app/Models/Refund.php</code>. Mindkét
meglévő refund-útvonal (<code class="doc-ref" title="app/Services/VoluntaryRefundService.php">VoluntaryRefundService::refundCurrentPeriod()</code>,
<code class="doc-ref" title="app/Http/Controllers/Admin/AdminRefundController.php">AdminRefundController::store()</code>)
ír bele egy-egy sort, a meglévő <code>PaymentRecordService</code> (DynamoDB,
szabad formátumú) naplózás MELLETT, nem helyette. A <code>provider_refund_id</code> unique: az admin űrlap dupla
beküldésekor a második kérés a Stripe idempotency key (<code>manual_refund:{refund_token}</code>) miatt ugyanazt a
visszatérítést kapja vissza, a <code>Refund</code> sor beírása elbukik, és az admin „már rögzítettük” üzenetet kap - a
helyesbítő számla, a fizetési napló és az elállási kérelem lezárása nem fut le még egyszer.</li>
</ul>
<h2>7. Törlés, jel-megőrzés és ismételt elállás</h2>
<p>A fiók törlése az előfizetést azonnal, visszatérítés nélkül szünteti meg; a törvényi elállási jogát a user a
törlés <strong>előtt</strong>, az Előfizetés oldal <em>Elállok</em> gombjával gyakorolhatja (a törlési ablak a jogosultaknak
ide linkel, lásd lent).</p>
<p>A "használ, töröl, újraregisztrál, újra elál" ciklus ellen a vásárlással rendelkező, törölt fiók <strong>e-mail-címe és bankkártyája</strong>
(Stripe ujjlenyomat) hash-ként marad meg 12 hónapig (<code>config('abuse-blocklist.retention_months')</code>). Az újraregisztrációt ez nem tiltja, de:</p>
<ul>
<li>az egyező e-mail-címmel vagy kártyával rendelkező új fiók <strong>nem kérhet önkiszolgáló visszatérítést</strong> (<code>VoluntaryRefundService::refundCurrentPeriod()</code>: az
<code>AbuseSignalService::repeatPurchaseSignalKinds()</code> nem üres → <code>subscription.refund_repeat_blocked</code> üzenet; kikapcsolható: <code>abuse-blocklist.deny_repeat_refund</code>);</li>
<li>az <strong>admin</strong> visszatérítések oldalán figyelmeztetés látszik az egyező jel fajtájával, és a "Számítás" a törvényi elállásnál <strong>az arányos részt javasolja</strong> a teljes összeg helyett (<code>EU_WITHDRAWAL_REPEAT_PRORATA</code>), ha nincs rögzített "azonnali teljesítés" elfogadás. A végső összeget az admin egyedileg dönti el (az <code>AdminRefundController</code> semmit nem tilt le).</li>
</ul>
<p>Az elállás beadása az Előfizetés oldal <em>Elállok</em> gombjával történik (<code>WithdrawalRequestService</code>, <code>withdrawal_requests</code> tábla), és csak annak jelenik meg, akit a jogszabály megillet (EU). A nyilatkozat azonnal megszünteti az előfizetést, e-mailben visszaigazol, és a <strong>visszajáró összeget automatikusan, admin nélkül visszautalja</strong> (<code>WithdrawalRefundService</code>, szabálykód <code>EU_WITHDRAWAL_14D</code>): a rögzített azonnali teljesítés kérés mellett a fel nem használt időszak arányos részét, kérés nélkül a teljes összeget. Kivétel az ismételt vásárló és a hibás/nem lehetséges automatikus visszatérítés: ott a nyilatkozat függő, és az admin a Visszatérítések oldalon számolja és utalja. A függő kérelmek számát és a legrégebbi korát a napi üzemeltetési összefoglaló (<code>ops:daily-digest</code>) is jelzi, a 14 napos határidő miatt. Előfizetésenként egy nyilatkozat lehet (<code>withdrawal_requests</code> unique: <code>user_id</code> + <code>stripe_subscription_id</code>): két egyidejű beküldésből a második a már rögzített nyilatkozatot kapja vissza, második lemondás, visszautalás és értesítés nélkül. Lásd <a href="{{ route('admin.docs.account-deletion') }}#s4-5b">{{ __('admin-docs.pages.account-deletion.title', [], 'hu') }} 4.5b</a>.</p>
<p>Lépésről lépésre példa (Anna: törlés, újraregisztráció, elutasított gomb, új e-mail/kártya variánsok): <a href="{{ route('admin.docs.account-deletion') }}#s4-1">{{ __('admin-docs.pages.account-deletion.title', [], 'hu') }} 4.1</a>.</p>
<p>Telefon-jelet vásárlásos törlésnél szándékosan nem őrzünk (újraosztott számnál ártatlan user visszatérítését tiltanánk). A teljes leírás:
<a href="{{ route('admin.docs.account-deletion') }}">{{ __('admin-docs.pages.account-deletion.title', [], 'hu') }}</a>.</p>
<h2>8. Forrás</h2>
<p>A jogi tartalom kutatási alapja: <code>subscription_refund_consumer_law_EU_US_2026.md</code>
(2026-09-10, a user által mellékelve). A forrás explicit módon leszögezi,
hogy <strong>kutatási/mérnöki referencia, nem jogi tanácsadás</strong>, és éles
indulás előtt ügyvédi validációt javasol - különösen a nemzeti EU-s
implementációkra és a CA/NY/MA/CO/MD/VA/ME/IL/CT állami szabályokra.</p>

