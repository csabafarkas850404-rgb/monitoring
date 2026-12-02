<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Visszatérítések oldalon az ügyfélszolgálat <strong>kézzel, tetszőleges összegben</strong> indíthat visszatérítést egy felhasználó korábbi, kifizetett számlájára. A rendszer a pénzt a Stripe-on keresztül visszautalja a vásárló kártyájára, és a számlázó rendszerben (Billingo) helyesbítő számlát vagy teljes sztornót állít ki.</p>
<p>Ez a szakember-eszköz azokra az esetekre, amikor az önkiszolgáló "Lemondás és visszatérítés" gomb nem elég: téves dupla terhelés, jóindulati gesztus, jogvita rendezése, vagy jogszabály által kötelezővé tett visszatérítés (pl. elállási jog). Jogszabályi okoknál egy <em>Számítás</em> gomb javaslatot ad az összegre - de a végleges összeget mindig te adod meg.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>A felhasználó duplán fizetett, vagy tévesen terhelték.</li>
<li>A felhasználó élt az EU 14 napos elállási jogával, vagy hibás szolgáltatásra, jogosulatlan terhelésre, be nem jelentett áremelésre hivatkozik.</li>
<li>Méltányossági visszatérítést döntöttetek el.</li>
<li>Nem akkor, ha csak lemondani szeretne: a lemondást a felhasználó önkiszolgálóan is megteheti (az időszak végéig aktív marad, visszatérítés nélkül).</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Keresd meg a felhasználót a <strong>pontos e-mail címével vagy azonosítójával</strong>.</li>
<li>A <em>Számlák</em> táblázat a felhasználó kiállított számláit mutatja a visszatéríthető összeggel; egy kis nyíl-ikon jelzi, ha már volt visszatérítés. Azon a soron, ahol van még visszatéríthető összeg, nyomd meg a <em>Visszatérítés</em> gombot.</li>
<li>A felugró ablakban válaszd ki a <strong>visszatérítés okát</strong> (kategória audit/riport célra; a jobb oldali súgó leírja az egyes okokat).</li>
<li>Jogszabályi oknál (elállás, hibás szolgáltatás, jogosulatlan terhelés, áremelés) megjelennek a kiegészítő mezők (ország/állam, elszámolási időszak, szerződés kezdete, elállás dátuma, hogy volt-e kifejezett elfogadás az azonnali teljesítésre, stb.). Töltsd ki őket, és nyomd meg a <em>Számítás</em> gombot: a rendszer megmutatja, jár-e visszatérítés, mennyi, melyik szabály szerint és miért - és előtölti az összeg mezőt. Ez csak javaslat.</li>
<li>Ellenőrizd vagy írd át az <strong>összeget</strong> (a legkisebb pénznemegységben, pl. HUF-nál fillérben; az input mellett látod a "≈ forint" átváltást), és írd meg a <strong>belső indoklást</strong>.</li>
<li>Nyomd meg a <em>Visszatérítés indítása</em> gombot, és erősítsd meg a kérdést. Ez valós pénzmozgást indít.</li>
<li>Az oldal alján a <em>Visszatérítések</em> lista a rendszeren keresztül indított korábbi visszatérítéseket mutatja (ok, szabálykód, összeg, állapot).</li>
</ol>

<h3>Példa: elállási nyilatkozat feldolgozása</h3>
<p>A jogszabályi elállási joggal rendelkező (EU) felhasználó az Előfizetés oldalon az <em>Elállok a szerződéstől</em> gombbal elállt; az előfizetése megszűnt, és a visszajáró összeget (a fel nem használt időszak arányos részét, rögzített azonnali teljesítés kérés nélkül a teljes összeget) a rendszer <strong>automatikusan visszautalta</strong>, ezek a kérelmek nem jelennek meg a függő listában. A listában csak azok a kérelmek vannak, amelyek nem rendeződtek automatikusan: ismételt vásárló, nincs visszatéríthető számla, vagy a Stripe elutasította (a sorban a megjegyzés mutatja az okot). Az oldal tetején sárga <em>Függő elállási nyilatkozatok</em> kártya jelenik meg (a lista keresés nélkül is látszik). Az adott soron a <em>Megnyitás</em> gomb behozza a felhasználót: az ok előre <em>Jogszabályi elállás</em>, a szerződéskötés és az elállás dátuma, valamint az elszámolási időszak kitöltve. Az azonnali teljesítés jelölőnégyzet előre ki van pipálva, ha a checkout rögzítette a vásárló kérését (különben csak akkor pipáld be, ha az elfogadás bizonyítható), nyomd meg a <em>Számítás</em> gombot, ellenőrizd az összeget, és küldd el. A függő nyilatkozat ekkor <em>feldolgozott</em> lesz. Ha nincs mit visszautalni (pl. határidőn túli kérés), a sorban kötelező megjegyzéssel zárd le a nyilatkozatot a <em>Lezárás visszatérítés nélkül</em> gombbal. Ha a felhasználó az elállás után <strong>törölte a fiókját</strong>, a sor ugyanúgy megjelenik (a név helyén a törölt fiók helyőrzője), a <em>Megnyitás</em> az azonosító alapján behozza, egy kék sáv jelzi a törlést, és a visszatérítés a szokásos módon indítható - a 14 napos határidő a fióktörléstől független.</p>

<h3>Példa: ismételt vásárló figyelmeztetése</h3>
<p>Anna januárban vásárolt, majd törölte a fiókját. Februárban új fiókot nyitott, ugyanazzal a kártyával előfizetett, és az ügyfélszolgálatnak azt írja, hogy 14 napon belül elállna. Te megkeresed az új fiókját; a felhasználói kártya fölött ezt látod: <em>"Figyelem: ez a fiók (egyező jel: e-mail-cím, bankkártya) korábban egy vásárlással rendelkező, törölt fiókhoz tartozott…"</em>. Ez azt jelenti, hogy a korábbi fiókja is vásárolt és törölt. A törvényi elállást ettől még te bírálod el. A "Számítás" ilyenkor (ha nem pipáltad be az azonnali teljesítés elfogadását) <strong>az arányos részt javasolja</strong> a teljes összeg helyett (szabálykód <code>EU_WITHDRAWAL_REPEAT_PRORATA</code>); az összeget a mezőben felülírhatod. Az önkiszolgáló gomb számára ilyenkor le van tiltva, ezért fordul hozzád. Több példa: <a href="{{ route('admin.docs.account-deletion') }}#s4-1">{{ __('admin-docs.pages.account-deletion.title', [], 'hu') }} 4.1 és 4.5</a>.</p>

<h3>Függőségek és következmények</h3>
<ul>
<li><strong>Pénzmozgás:</strong> a Stripe a vásárló eredeti fizetési eszközére utal vissza. A visszatérítést a Stripe nem tudja visszavonni, és legfeljebb a számla még vissza nem térített összegéig engedi.</li>
<li><strong>Számla:</strong> a helyesbítés összege <strong>mindig pontosan a visszatérített összeg</strong>. Ha a számlához még nincs helyesbítés, és a visszatérítés a teljes összeget fedi, a számla <strong>teljes sztornója</strong> indul a Billingo-nál; minden más esetben (kisebb összeg, vagy egy korábbi részleges visszatérítés utáni maradék) <strong>részleges helyesbítő számla</strong> készül - a maradék tehát nem sztornózza újra a teljes eredeti számlát. Az utolsó részletnél a helyesbítés áfája a még el nem számolt maradék, így az összes helyesbítés áfája pontosan az eredeti számla áfája. Ezek a háttérben (queue) készülnek, és a NAV felé is jelentett pénzügyi dokumentumok. Ha a számlázó hívás elbukik, a napi egyeztetés (lásd a Számla-egyeztetés oldalt) újra megpróbálja és riaszt.</li>
<li><strong>Ismételt vásárló figyelmeztetése:</strong> ha a keresett felhasználó e-mail-címe vagy bankkártyája egy korábbi, <em>vásárlással rendelkező, törölt</em> fiókéval egyezik (12 hónapon belül), a kártya fölött sárga figyelmeztetés látszik az egyező jel fajtájával. Ez csak jelzés: a törvényi elállást továbbra is te bírálod el, a rendszer semmit nem tilt le. Lásd <a href="{{ route('admin.docs.account-deletion') }}">{{ __('admin-docs.pages.account-deletion.title', [], 'hu') }}</a>.</li>
<li><strong>Az előfizetést a visszatérítés NEM mondja le</strong>: ha a felhasználónak aktív előfizetése van, az tovább fut és megújuláskor újra terheli - külön kell lemondatni (a felhasználó vagy a Stripe-ban).</li>
<li>A visszatérítés bekerül a fizetési naplóba (felhasználó előzményei) és a strukturált <code>refunds</code> audit-táblába (ok, szabálykód, összeg, admin azonosítója, belső indoklás).</li>
<li>A <em>szabálykód</em> az audit-naplóban megmutatja, hogy a végösszeget a rendszer javaslata alapján vagy manuálisan (<code>ADMIN_DISCRETIONARY</code>) határoztad meg: ha a Számítás után módosítod az adatokat vagy az összeget, a javaslat érvényét veszti.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A pénzügyi/könyvelési felelőssel: a jogszabályi visszatérítések (elállás, 3×-os Maine szabály) könyvelési kezelése és az áfa/helyesbítő számla.</li>
<li>Jogásszal: a jogszabályi okok alkalmazásáról, amíg az ügyvédi jóváhagyás nincs meg (lásd a visszatérítési jogi checklisteket a dokumentációban).</li>
<li>Az ügyfélszolgálati vezetővel a méltányossági és vitás visszatérítések keretéről.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>admin/refunds</code> (<code>admin.refunds.index</code>, <code>store</code>, <code>calculate</code>); kontroller: <code>App\Http\Controllers\Admin\AdminRefundController</code>; kérés-validáció: <code>ManualRefundRequest</code>.</li>
<li>Middleware: <code>auth</code> + <code>admin.permission:billing</code>: <strong>Superadmin és BillingAdmin</strong> éri el. A kontrollerben szándékosan nincs saját konstruktor-middleware.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><strong>Függő elállási nyilatkozatok:</strong> a <code>WithdrawalRequest</code> (<code>status=pending</code>) lista az <code>index()</code>-ben mindig betöltődik; a keresett felhasználó függő kérése előtölti az ok-választót, a szerződéskötés/elállás dátumát és (ha nincs élő előfizetés) az elszámolási időszakot. A <code>store()</code> törvényi elállásnál a felhasználó függő kérelmeit <code>refunded</code>-re állítja (<code>handled_by</code>, <code>handled_at</code>); a <code>closeWithdrawal()</code> (<code>admin.refunds.withdrawals.close</code>) kötelező megjegyzéssel <code>closed</code>-ra.</li>
<li><strong>Figyelmeztetés:</strong> <code>AbuseSignalService::repeatPurchaseSignalKinds()</code> a keresett userre (e-mail- és kártya-hash egyezés aktív <code>deleted_with_purchase</code> bejegyzéssel); az <code>index()</code> a <code>repeatPurchaseSignalKinds</code> változót adja a nézetnek.</li>
<li><strong>Lista:</strong> <code>User::findByEmailOrId(..., withTrashed: true)</code> (pontos egyezés, szándékosan; a törölt fiókot is - az anonimizált e-mail miatt gyakorlatilag ID alapján), a függő lista <em>Megnyitás</em> gombja <code>user_id</code>-vel keres, és a <code>WithdrawalRequest::user()</code> reláció a törölt usert is visszaadja, a user <code>billingAccount</code> számlái (<code>InvoiceType::Invoice</code>), <code>refundableAmount()</code> = számla <code>total</code> - a már rögzített helyesbítő számlák (<code>creditNote</code>, negatív total) összege; a <code>refunds</code> sorok a felhasználóhoz.</li>
<li><strong><code>calculate()</code> (JSON, nem ír és nem hív Stripe-ot):</strong> validál (<code>refund_reason</code> enum, dátumok, <code>jurisdiction_country/state</code> - az ország- és államkód nagybetűsítve, az űrlap a <code>RefundPolicyResolver::jurisdictionOf()</code> értékével tölti elő -, <code>unauthorized_amount_minor</code> stb.), <code>RefundContext</code>-et épít a még visszatéríthető összegből, <code>RefundPolicyResolver::resolve()</code> → <code>RefundPolicy::calculate()</code> → <code>RefundDecision</code> (eligible, amount_minor, rule_code, explanation), plus a <code>refundable_amount</code>. A Maine 3×-os szabály az eredeti terhelést meghaladó összeget is javasolhat - ezt a Stripe nem tudja visszautalni (a UI figyelmeztet).</li>
<li><strong><code>store()</code>:</strong> csak <code>Issued</code>/<code>Sent</code> állapotú, <code>stripe_payment_intent_id</code>-s számlára; <code>amount</code> ≤ visszatéríthető összeg; <code>Cashier::stripe()->refunds->create()</code> <code>idempotency_key = manual_refund:{refund_token}</code> kulccsal (dupla kattintás védelem; a token az oldalbetöltéskor generált UUID); Stripe hiba → hibaüzenet, semmi nem íródik. Siker után az <code>InvoiceService::dispatchRefundDocument()</code> dönt (az ügyfél-oldali önkiszolgáló visszatérítés is ezt használja): ha a számlához még nincs helyesbítés és a visszatérítés fedi a teljes összeget, <code>CancelInvoiceJob</code> (teljes sztornó); egyébként <code>createPendingPartialCreditNote()</code> + <code>CreatePartialCreditNoteJob</code> (<code>external</code> queue), az utolsó részletnél a maradék áfával; <code>PaymentRecordService::log(TYPE_REFUND)</code> (DynamoDB); <code>Refund::create()</code> (<code>rule_code</code> = a Számításból érkezett <code>computed_rule_code</code> vagy <code>ADMIN_DISCRETIONARY</code>; <code>jurisdiction_country</code>/<code>jurisdiction_region</code> = az űrlapon beküldött, a Számításhoz használt ország - így a szabálykód és a joghatóság ugyanarra vonatkozik -, üres országnál a <code>RefundPolicyResolver::jurisdictionOfBillingAccount()</code> alapértéke; <code>metadata</code>: note, admin ID és a US-állam, mert annak nincs oszlopa). A naplózások hibája nem buktatja el a már lefutott Stripe-visszautalást (<code>report()</code>).</li>
<li>A részleteket lásd a visszatérítési szabályok, a fizetés és a számlázás dokumentációban.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>Stripe (Refunds API), Billingo (számla-sztornó/helyesbítő), MySQL (<code>invoices</code>, <code>invoice_items</code>, <code>refunds</code>, <code>billing_accounts</code>), DynamoDB <code>payments</code>, queue worker.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Http/Controllers/Admin/AdminRefundController.php</code>, <code>app/Services/RefundPolicyResolver.php</code>, <code>app/Services/RefundPolicies/*</code>, <code>app/Services/InvoiceService.php</code>, <code>app/Models/Refund.php</code>, <code>resources/views/admin/refunds/index.blade.php</code>.</li>
<li>Tesztek: <code>tests/Feature/Admin/AdminRefundControllerTest.php</code>, <code>tests/Feature/Refunds/</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li>A visszatérítés <strong>valós, nem visszavonható pénzmozgás</strong>, és hivatalos számlázási dokumentumot (sztornó/helyesbítő) generál. Ellenőrizd a felhasználót, a számlát és az összeget (legkisebb egységben: 1 Ft = 100!) indítás előtt.</li>
<li>Az <strong>előfizetés nem szűnik meg</strong> a visszatérítéssel - a következő megújuláskor újra terhel. Mondasd le az előfizetést, ha az a cél.</li>
<li>A <strong>Számítás</strong> csak javaslat, jogi szabályok kódolt változata, <strong>ügyvédi jóváhagyás nélkül nem tekinthető jogilag megbízhatónak</strong>; különösen az "azonnali teljesítés" jelölőnégyzetet (EU elállás): rögzített checkout-kérésnél előre ki van pipálva, egyébként csak akkor jelöld be, ha a felhasználó kifejezett elfogadása bizonyítható.</li>
<li>Az összeg mezőt a javaslat után átírva a szabálykód <code>ADMIN_DISCRETIONARY</code> lesz: a pénzügyi riportban ez "kézi döntésnek" számít.</li>
<li>Dupla kattintás ellen a rendszer véd (azonos token), de ha az oldalt újratöltöd és újra elküldöd, <em>új</em> visszatérítés indul.</li>
<li>A visszatérítések lista csak a 2026-09-10 óta a rendszeren keresztül indított visszatérítéseket mutatja; a régebbiek a számla melletti ikonon látszanak.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Élő Stripe kapcsolat (<code>STRIPE_SECRET</code>) és a számlához tartozó <code>stripe_payment_intent_id</code> (előfizetéses számlánál a webhook a Stripe-számla kifizetéséből tölti ki - korábban hiányzott, így előfizetéses számla innen nem volt visszatéríthető); számla állapota <em>kiállított</em> vagy <em>elküldött</em>.</li>
<li>Működő számlázó (Billingo) és futó queue worker a sztornóhoz/helyesbítőhöz (a napi egyeztetés a hibákat összeszedi).</li>
<li>Jogosultság: Superadmin vagy BillingAdmin szerepkör (+ MFA).</li>
</ul>
