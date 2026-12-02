<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>Az AI token használat oldal azt mutatja, hogy a jelenlegi hónapban mennyit használt fel az alkalmazás az AI-szolgáltatás (Claude) havi <strong>token-keretéből</strong>, funkciónként bontva, és hogyan alakult az elmúlt hat hónap. Az AI költséges, használat-alapon számlázott szolgáltatás, ezért ez a költség-kontroll felület.</p>
<p>Az AI-t ezek a funkciók használják: ügyfélszolgálati chatbot, felhasználói bejelentések előszűrése (triázs), tiltás elleni fellebbezés válaszvázlata és fordítása, support jegyek fordítása, napi üzemeltetési összefoglaló, AWS infrastruktúra-tanácsadó. Részletek: <a href="{{ route('admin.docs.ai-integrations') }}">AI integrációk</a>.</p>

<h3>Mikor kell használni</h3>
<ul>
<li>Havonta egyszer, a költségek áttekintéséhez, vagy ha kaptál "AI keret" figyelmeztető e-mailt.</li>
<li>Ha hirtelen megugrott a költség, és tudni akarod, melyik funkció a ludas.</li>
<li>Új AI-funkció bevezetése vagy a használat növekedése után, a keret felülvizsgálatához.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>A tetején látod a havi keretet, a felhasznált tokeneket és a százalékos kihasználtságot, valamint a riasztási küszöböt.</li>
<li>A "funkciónként" táblázat bemeneti, kimeneti és összes tokent mutat az aktuális hónapra.</li>
<li>A "havi alakulás" az utolsó hat hónap összesített token-számát adja.</li>
<li>A keret és a küszöb nem itt, hanem a szerver beállításaiban módosítható (lásd lent) - a fejlesztővel.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li>Az oldal csak olvas.</li>
<li>A keret <strong>figyelmeztető érték, nem kemény korlát</strong>: elérésekor az AI-funkciók nem állnak le, csak e-mail riasztás megy (havonta legfeljebb egy).</li>
<li>Csak a <strong>sikeres</strong> AI-hívások kerülnek naplózásra; a hibás hívások tokenjei itt nem látszanak.</li>
<li>A szolgáltatói számlán (Anthropic) a tényleges költség a mérvadó; az itt látott tokenszám irányadó, de nem a pénzügyi bizonylat.</li>
<li>Ha az AI-kulcs érvénytelen vagy elfogyott a kredit, az AI-funkciók rövid időre "nincs beállítva" állapotba kerülnek (a chatbot el is tűnik), az oldal pedig ilyenkor nem mutat új használatot.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li>A pénzügyi felelőssel a havi AI-költségkeretről; a fejlesztővel a keret és a küszöb módosításáról, illetve a funkciók (pl. chatbot) korlátozásáról.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route: <code>GET /admin/ai-usage</code> (<code>admin.ai-usage.index</code>); kontroller: <code>AdminAiUsageController</code>; middleware: <code>auth</code> + <code>admin</code> (csak Superadmin).</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><strong>Naplózás:</strong> a <code>ClaudeClient::complete()</code> minden sikeres hívásnál egy <code>AiTokenUsageLog</code> sort ír (funkció, bemeneti/kimeneti/összes token). Minden hívó köteles megadni egy <code>AiUsageFeature</code> értéket: <code>support_chat</code>, <code>report_triage</code>, <code>appeal_draft</code>, <code>appeal_translate</code>, <code>ticket_translate</code>, <code>ops_digest</code>, <code>infra_advisor</code>.</li>
<li><strong>Összesítés:</strong> <code>AiTokenUsageService</code>: az aktuális hónapra <code>SUM(total_tokens)</code>, funkciók szerint csoportosítva, az utolsó 6 hónapra külön-külön; a százalék 100-ra korlátozott (<code>min(100, …)</code>), 0 keretnél 0%.</li>
<li><strong>Riasztás:</strong> <code>ai-usage:check-budget</code> naponta 08:05-kor (<code>routes/console.php</code>): a küszöb elérésekor <code>AiTokenUsageAlert</code> e-mail a <code>MAIL_ERROR_ADDRESSES</code> címekre; a <code>ai_usage_alert_sent:YYYY-MM</code> cache-kulcs a hónap végéig megakadályozza az ismételt levelet. Ha nincs címzett, csak a parancs kimenete jelez.</li>
<li><strong>Beállítások</strong> (<code>config/ai-usage.php</code>): <code>AI_MONTHLY_TOKEN_BUDGET</code> (alap 2 000 000) és <code>AI_USAGE_ALERT_THRESHOLD_PERCENT</code> (alap 80).</li>
<li><strong>Védekezés kiesés ellen:</strong> 401 vagy "credit balance" hiba esetén a <code>ClaudeClient</code> <code>hard_failure_cooldown_minutes</code> ideig (<code>config/services.php</code>) "nincs beállítva" állapotot jelez (<code>isConfigured()</code> hamis); átmeneti hibánál (kapcsolat, 429, 5xx) újrapróbál.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>MySQL <code>ai_token_usage_logs</code>; külső szolgáltatás: Anthropic API (kulcs: <code>services.anthropic.api_key</code>); Cache a riasztás-jelzőhöz.</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Services/AiTokenUsageService.php</code>, <code>app/Services/ClaudeClient.php</code>, <code>app/Console/Commands/CheckAiTokenUsageBudgetCommand.php</code>, <code>app/Enums/AiUsageFeature.php</code>, <code>app/Models/AiTokenUsageLog.php</code>, <code>config/ai-usage.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li><strong>Nincs automatikus leállás a kereten.</strong> A 100% fölötti használat is folytatódik; a valódi költséghatárt az AI-szolgáltatónál (Anthropic) kell beállítani, ez az oldal csak jelzés.</li>
<li>A riasztás havonta egyszer megy; ha a küszöb elérése után a használat tovább nő, új levelet nem kapsz - nézd az oldalt rendszeresen.</li>
<li>A százalék nem megy 100% fölé, így a tényleges túllépés mértéke a token-számból olvasható ki (a "felhasznált" érték).</li>
<li>Az AI-nak átadott szövegek (pl. support jegyek, bejelentések) harmadik félhez kerülnek; a használat növelése adatvédelmi kérdéseket is felvet (lásd AI integrációk).</li>
<li>A hibával visszatért hívások nincsenek mérve; az infra-tanácsadó és az ops-összefoglaló tokenjei viszont beleszámítanak a keretbe.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Beállított <code>ANTHROPIC_API_KEY</code> (nélküle az AI-funkciók ki vannak kapcsolva, és az oldal nulla használatot mutat), futó scheduler a riasztáshoz, és <code>MAIL_ERROR_ADDRESSES</code> a levélhez.</li>
<li>Jogosultság: Superadmin szerepkör (+ MFA).</li>
</ul>
