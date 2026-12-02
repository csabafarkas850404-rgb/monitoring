@include('admin.docs.partials.aws-ref', ['services' => ['s3', 'dynamodb']])
<h2>Üzleti leírás</h2>

<h3>Mire jó</h3>
<p>A Felhasználók oldal az ügyfélszolgálat (support) fő eszköze egyetlen felhasználó fiókjának kezelésére. Egy e-mail cím (vagy annak részlete) illetve egy felhasználói azonosító alapján megkeresi a fiókot, megmutatja az alapadatait és a profilját (név, e-mail, megerősítettség, regisztráció ideje, szerepkör, nyelv, jogi régió, korlátozott/felfüggesztett állapot, nem és születési dátum), és innen indíthatók a fiókon végezhető műveletek.</p>
<p>Ugyanitt hozható létre kézzel új fiók (pl. telefonon vagy e-mailben intézett regisztrációnál).</p>

<h3>Mikor kell használni</h3>
<ul>
<li>A felhasználó nem kapta meg a megerősítő e-mailt (az <strong>aktiválás kötelező</strong>: amíg nem erősíti meg a címét, semmit nem tud használni, csak az aktiváló oldalt, a fiókbeállításokat és a hibabejelentést), vagy elfelejtette a jelszavát.</li>
<li>A felhasználó a hibabejelentésében azt írja, hogy valamit "rosszul lát" (pl. elavult név, profilkép, olvasatlan-számláló) - ilyenkor a <em>Cache ürítése</em> segíthet.</li>
<li>Meg kell nézni, pontosan "mit lát" a felhasználó: ehhez az <em>Átjelentkezés</em> való.</li>
<li>Admin jogosultságot kell adni vagy elvenni (<em>Szerepkör</em>).</li>
<li>A felhasználó kéri a fiókja törlését, és ezt nem tudja saját maga elvégezni.</li>
</ul>

<h3>Hogyan kell használni</h3>
<ol>
<li>Írd be a keresőbe az e-mail címet (vagy annak egy részletét) vagy a felhasználó azonosítóját, majd nyomd meg a <em>Keresés</em> gombot. Szám esetén pontos e-mail- vagy azonosító-egyezést keres; szöveg esetén előbb pontos e-mail-egyezést, utána azokat a fiókokat, amelyek e-mail címe tartalmazza a beírt szöveget. Ha több ilyen van, egy jelöltlista jelenik meg (legfeljebb 20, e-mail szerint rendezve), és a <em>Megnyitás</em> gombbal választod ki a fiókot - a műveleti gombok csak egy egyértelműen kiválasztott fiókon látszanak.</li>
<li>Ellenőrizd az adatokat, majd válaszd a megfelelő műveletet az <em>Műveletek</em> kártyán:
<ul>
<li><strong>Aktiválás</strong>: az e-mail címet megerősítettre állítja e-mail küldése nélkül (csak megerősítetlen fióknál látszik). Akkor használd, ha az ügyfél más úton igazolta a címét. A felhasználó a következő oldalbetöltéstől használhatja az oldalt. <em>Példa:</em> az ügyfél azt írja, hogy a regisztrációkor kapott levél nem érkezett meg (spam, hibás szűrő). Megkérdezed tőle telefonon vagy a hibajegyben a regisztrált címét, megkeresed, bejelölöd a „Ellenőriztem, hogy az e-mail-cím tulajdonosa kéri az aktiválást” jelölőnégyzetet, az Aktiválás gombbal megerősíted, és szólsz neki, hogy frissítse az oldalt. A jelölőnégyzet nélkül a gomb nem működik, a gomb mellett pedig a fiók belépési módjai (jelszó, telefonszám, közösségi fiókok) is látszanak: aktiválatlan fiókot bárki létrehozhat idegen e-mail-címre, és az aktiválás a regisztráló belépési módjaival együtt adja át a fiókot. Az aktiválás <code>admin_email_activated</code> audit-bejegyzést ír az admin azonosítójával.</li>
<li><strong>Aktiváló e-mail küldése</strong>: újra elküldi a megerősítő levelet (60 percig érvényes, aláírt link); a link csak a címzett fiókjával belépve erősít meg. Kijelentkezve a belépés oldalára visz, belépés után magától aktivál; másik fiókkal (pl. a saját admin fiókoddal) belépve nem aktivál, ezért az ügyfél fiókját ne a saját böngésződben próbáld ki - erre az <em>Aktiválás</em> gomb való.</li>
<li><strong>Jelszó-emlékeztető küldése</strong>: elküldi a jelszó-visszaállító levelet.</li>
<li><strong>Cache ürítése</strong>: a felhasználóhoz tartozó gyorsítótár-bejegyzések törlése; a következő kérésnél minden frissen töltődik be.</li>
<li><strong>Átjelentkezés</strong>: az adminisztrátor a felhasználó nevében, a felhasználó szemével használja az oldalt, amíg a sárga sávon a <em>Visszalépés</em> gombot meg nem nyomja.</li>
<li><strong>Fiók törlése</strong>: a felhasználó adatainak törlése/anonimizálása (lásd lent a következményeket).</li>
</ul></li>
<li>A <em>Szerepkör</em> kártyán a legördülőből válaszd ki az új szerepkört, és mentsd.</li>
<li>Új fiók létrehozásához töltsd ki a <em>Fiók létrehozása</em> űrlapot (név, e-mail, ország, opcionálisan profil nemmel és születési dátummal); a rendszer jelszó-beállító levelet küld a címre.</li>
</ol>

<h3>Függőségek és következmények</h3>
<ul>
<li><strong>Új fiók:</strong> a felhasználó jelszó nélkül jön létre (véletlen, soha nem közölt jelszóval), az e-mail címe megerősítettnek számít, mert a jelszó-beállító linket csak a postafiók birtokosa kapja meg. A jogi dokumentumokat (ÁSZF stb.) <strong>nem</strong> az admin fogadja el helyette: a felhasználó az első belépésnél a jogi checkpoint-oldalon teszi meg. A születési dátumnak meg kell felelnie a választott ország nagykorúsági szabályának.</li>
<li><strong>Átjelentkezés:</strong> az átjelentkezés alatt végzett minden módosítás a megszemélyesített felhasználó nevében, de az admin azonosítójával (impersonator) kerül az audit naplóba; az átjelentkezés kezdete és vége külön audit-esemény. Átjelentkezés alatt a felhasználó által látható és módosítható minden adat valódi adat. A felhasználó saját döntését igénylő műveletek átjelentkezés alatt <strong>tiltottak</strong> (<code>not-impersonating</code> route-middleware, <code>App\Http\Middleware\PreventDuringImpersonation</code>): checkout és csomagváltás (a mentett kártyát azonnal terhelné), lemondás, visszatérítés, elállás, Stripe-portál, számlázási adatok, fióktörlés, marketing-hozzájárulás és a jogi dokumentumok elfogadása - ilyenkor hibaüzenettel visszairányít (JSON-kérésre 403).</li>
<li><strong>Szerepkör:</strong> a <em>Superadmin</em> mindent elér, a <em>UserAdmin</em> csak a Felhasználók oldalt, a <em>BillingAdmin</em> a pénzügyi oldalakat (lásd a Programozói leírást). A nem <em>Regular</em> szerepkörű fiókoknál a belépés után kötelező a kétlépcsős azonosítás (MFA), tehát a szerepkör kiosztása után a felhasználónak be kell állítania azt (TOTP) vagy e-mail kódot kell használnia.</li>
<li><strong>Fiók törlése (visszavonhatatlan):</strong> az aktív előfizetés azonnal lemondásra kerül a Stripe-nál; a közösségi fiók-összekötések, a helyadat, a profilkép és a profil személyes adatai törlődnek; a chat-üzenetek és matchek a háttérben törlődnek DynamoDB-ből; a korábbi audit-bejegyzésekből a személyes adatok kitakarásra kerülnek. A user sor nem törlődik fizikailag, hanem anonimizálódik (név, e-mail <code>deleted-{id}@deleted.local</code>) és soft-delete-et kap. A számlák és fizetési napló számviteli megőrzési kötelezettség miatt megmaradnak. Felfüggesztett, illetve vásárlással rendelkező fióknál az e-mail-cím (és a kártya, tiltottnál az eszköz) hash-e is megmarad (tiltott: a tiltás feloldásáig, vásárlásos: 12 hónapig) - lásd <a href="{{ route('admin.docs.account-deletion') }}">{{ __('admin-docs.pages.account-deletion.title', [], 'hu') }}</a>.</li>
<li><strong>Aktiválás / jelszó-emlékeztető:</strong> az aktiválás után a felhasználó azonnal beléphet; a jelszó-visszaállítás (amint a felhasználó végrehajtja) egyben visszavonja a mobil (API) refresh tokenjeit; a már kiadott access tokenek a lejáratukig (alapból 5 percig) még élnek.</li>
</ul>

<h3>Kikkel érdemes egyeztetni</h3>
<ul>
<li><strong>Fiók törlése:</strong> ha számlázási vagy visszatérítési ügy van folyamatban, előbb a pénzügyi felelőssel (BillingAdmin); jogi/adatvédelmi kérdésnél (GDPR 17. cikk) az adatvédelmi felelőssel vagy a jogásszal.</li>
<li><strong>Szerepkör-módosítás:</strong> a Superadmin jogosultságot (amit csak Superadmin adhat) adó döntés előtt a rendszer tulajdonosával; a BillingAdmin szerepkörnél a könyvelővel/pénzügyi vezetővel.</li>
<li><strong>Átjelentkezés:</strong> a felhasználó személyes adatait látod - csak support-célra, az adatvédelmi szabályok szerint használd, lehetőleg a felhasználó tudtával.</li>
</ul>

<h2>Programozói leírás</h2>

<h3>Belépési pont és jogosultság</h3>
<ul>
<li>Route-ok: <code>routes/web.php</code> <code>admin/users</code> csoport (<code>admin.users.*</code>), kontroller: <code>App\Http\Controllers\Admin\AdminUserController</code>, nézet: <code>resources/views/admin/users/index.blade.php</code>.</li>
<li><strong>Törölt fiók ellenőrzése</strong> (<code>admin.users.deleted-data</code>, nézet: <code>resources/views/admin/users/deleted-data.blade.php</code>): egy törölt fiók után megmaradt adatok tárhelyenként, kitakarva - lásd a Fióktörlés oldal 1.1 szakaszát. Az admin által indított fióktörlés után ide irányít át a rendszer, így a törlés eredménye azonnal látszik.</li>
<li>Middleware: <code>auth</code> + <code>admin.permission:users</code> (<code>EnsureUserHasAdminPermission</code>): <code>Role::Superadmin</code> és <code>Role::UserAdmin</code> éri el (<code>config/admin-roles.php</code>). A kontrollerben szándékosan nincs saját konstruktor-middleware, mert az <code>admin</code> (superadmin-only) middleware felülírná a tágabb route-jogosultságot.</li>
<li>Az admin userek (<code>role != Regular</code>) minden kérését megelőzi az <code>EnsureMfaVerified</code> middleware (<code>config/mfa.php</code>): igazolt második faktor nélkül nem érik el az admin felületet.</li>
</ul>

<h3>Háttérfolyamatok</h3>
<ul>
<li><strong>Keresés:</strong> <code>User::searchByEmailOrId()</code>: szám esetén pontos e-mail vagy azonosító; egyébként pontos e-mail, ha nincs, <code>LIKE %...%</code> (a <code>%</code> és <code>_</code> escape-elve) <code>ORDER BY email LIMIT 21</code>. Egy találatnál a profil eager-load és a fiók-nézet, többnél jelöltlista (<code>candidates</code>, 20 felett <code>candidatesTruncated</code>), a jelöltek ID-re linkelnek. A részlet-keresés az e-mail-indexet olvassa végig, de 21 találatnál megáll.</li>
<li><strong>Létrehozás (<code>store</code>):</strong> validáció (<code>unique:users</code>, <code>exists:legal_countries,code</code>, <code>AdultBirthdate</code>), a jogi régió a <code>LegalCountry::getRegionsForCountries()</code>-ből, <code>User::create()</code> véletlen jelszóval, opcionális <code>Profile::create()</code>, majd <code>Password::sendResetLink()</code>.</li>
<li><strong>Kötelező aktiválás:</strong> az <code>EnsureEmailIsVerified</code> globális web-middleware (<code>bootstrap/app.php</code>, a felfüggesztés-ellenőrzés után) minden <code>auth</code>-os route-ról az <code>/email/verify</code> oldalra irányítja az aktiválatlan usert (XHR/JSON kérésre 403). Kivételek: <code>verification.*</code>, <code>logout</code>, <code>impersonate.stop</code>, <code>appeal.*</code>, <code>mfa.*</code>, <code>password.*</code>, <code>account.*</code>, <code>support.*</code>, <code>legal-compliance::*</code>, <code>region-guard.*</code>; a háttér poll-végpontok (<code>$pollingEndpointExclusions</code>) és a publikus oldalak nem érintettek. Nincs <code>.env</code> kapcsoló. A mobil (API) belépés aktiválatlan usernek 403-at ad (<code>ApiLoginRequest</code>). A social regisztráció nem igazolt provider-címnél, és a telefonos regisztráció is megerősítő levelet küld; <code>admin:set-role</code> admin szerepkörnél automatikusan aktivál (különben az admin kizárná magát).</li>
<li><strong>Aktiválás / aktiváló e-mail / jelszó-emlékeztető:</strong> <code>email_verified_at</code> beállítása; <code>User::sendEmailVerificationNotification()</code> (60 perces aláírt URL); <code>Password::sendResetLink()</code>. A levélküldés queue-n keresztül megy (lásd a Queue worker dokumentációt).</li>
<li><strong>Cache ürítése:</strong> <code>UserCacheClearingService::clear()</code>: törli a <code>auth_user:{id}</code>, <code>user_name_cache:{id}</code>, <code>user_region:{id}</code>, <code>profile:{id}</code>, <code>user_acceptance:{id}</code> kulcsokat, a QR- és esemény-meghívó számlálókat és csomag-cache-t, a havi match-számlálót és a matchelt user ID-k cache-ét, a chat- és értesítés-olvasatlan számlálót (a user régiójának Redisében).</li>
<li><strong>Átjelentkezés:</strong> <code>impersonation_started</code> audit-esemény (<code>RecordHybridAuditLogJob</code>), a session-be kerül az admin ID (<code>AuditContext::IMPERSONATOR_SESSION_KEY</code>), <code>Auth::login($user)</code>. A visszalépés a <code>POST /impersonate/stop</code> (<code>ImpersonateController</code>), ami szándékosan nem az admin route-csoportban van (átjelentkezés alatt az <code>Auth::user()</code> nem admin). A <code>LogSuccessfulLogin</code> az átjelentkezést nem számolja belépésnek.</li>
<li><strong>Szerepkör:</strong> <code>User::$role</code> mentése (a <code>role</code> szándékosan nincs a fillable-ben); saját magad szerepkörét nem módosíthatod. Hasonló CLI: <code>php artisan admin:set-role</code>.</li>
<li><strong>Törlés:</strong> <code>AccountDeletionService::deleteAccount()</code>: audit-ID-k feloldása, <code>cancelNow()</code> az aktív előfizetésre (Stripe hiba esetén megszakad, a törlés nem folytatódik), social fiókok törlése, <code>UserLocationService::clearLocation()</code> (PostgreSQL), <code>DeleteUserDynamoDataJob</code> (chat/match, mindkét régió) és <code>RedactUserAuditTrailJob</code> a queue-n, profilkép törlése az <code>s3_avatars</code> diszkről, a user sor anonimizálása.</li>
</ul>

<h3>Adatok és külső rendszerek</h3>
<ul>
<li>MySQL: <code>users</code>, <code>profiles</code>, <code>social_accounts</code>, <code>subscriptions</code>; PostgreSQL <code>user_locations</code>; DynamoDB <code>messages</code>/<code>matches</code>/<code>audit_logs</code>; Redis (cache-ek, queue); Stripe (előfizetés lemondása); e-mail szolgáltató; S3 (<code>s3_avatars</code>).</li>
</ul>

<h3>Fájlok és tesztek</h3>
<ul>
<li><code>app/Http/Controllers/Admin/AdminUserController.php</code>, <code>app/Http/Controllers/ImpersonateController.php</code>, <code>app/Services/AccountDeletionService.php</code>, <code>app/Services/UserCacheClearingService.php</code>, <code>app/Enums/Role.php</code>, <code>app/Http/Middleware/EnsureUserHasAdminPermission.php</code>, <code>app/Console/Commands/SetRoleCommand.php</code>.</li>
<li>Tesztek: <code>tests/Feature/AdminUserControllerTest.php</code>, <code>tests/Feature/AdminAuthorizationTest.php</code>, <code>tests/Feature/AccountDeletionServiceTest.php</code>.</li>
</ul>

<h2>Vigyázat és előfeltételek</h2>
<div class="doc-callout doc-callout-warning">
<strong>Mire vigyázz</strong>
<ul>
<li><strong>A fiók törlése visszavonhatatlan</strong>, és azonnal lemondja a Stripe előfizetést. Törlés előtt győződj meg róla, hogy a megtalált fiók valóban az, amit törölni akarsz (részlet-keresésnél több találat esetén a listából választod ki).</li>
<li><strong>Szerepkör-jogosultság (jogosultság-emelés elleni szűkítés):</strong> a <em>UserAdmin</em> csak <em>Regular</em> fiókba jelentkezhet át és csak <em>Regular</em> fiókot törölhet; más admin (Superadmin, BillingAdmin) fiókján ezt kizárólag Superadmin teheti. Szerepkört a UserAdmin legfeljebb a saját szintjéig adhat (<em>Regular</em> ↔ <em>UserAdmin</em>), Superadmint vagy BillingAdmint nem, és Superadmin/BillingAdmin szerepkörét nem módosíthatja (<code>Role::canManageAccountOf()</code>, <code>assignableRoles()</code>, <code>canChangeRoleOf()</code>). A UserAdmin így is delegálhat további UserAdmin jogot, ezért csak teljesen megbízható személynek add. Ha a Superadmin admin jogú fiókba jelentkezik át, az MFA-kapu az ő fiókjára kér második faktort.</li>
<li>Az <strong>Átjelentkezés</strong> alatt végzett műveletek valódiak (üzenetet küldhetsz, fizethetsz, törölhetsz a felhasználó nevében) - csak megtekintésre használd, és ne felejts el visszalépni.</li>
<li>Az <strong>Aktiválás</strong> e-mail-ellenőrzés nélkül megerősítettnek jelöli a címet: csak akkor, ha a tulajdonjogot más módon igazoltad. Mivel az aktiválás kötelező, ez azonnal teljes hozzáférést ad a fiókhoz.</li>
<li>Az aktiválatlan <strong>admin</strong> kizárná magát (az admin oldalak is a megerősítésre irányítanak). Új admint ezért a <code>php artisan admin:set-role</code> paranccsal vagy a Felhasználók oldalon előbb aktiválj.</li>
<li>Önmagadat nem törölheted, nem személyesítheted meg és a szerepkörödet sem módosíthatod.</li>
</ul>
</div>
<h3>Előfeltételek</h3>
<ul>
<li>Működő levélküldés (<code>MAIL_MAILER</code>, queue worker) az aktiváló/jelszó-emlékeztető/új fiók levelekhez.</li>
<li>Működő Stripe kapcsolat (<code>STRIPE_SECRET</code>) a fióktörléshez, ha a felhasználónak aktív előfizetése van; hibánál a törlés megszakad.</li>
<li>Futó queue worker a törlés háttérfolyamataihoz (<code>DeleteUserDynamoDataJob</code>, <code>RedactUserAuditTrailJob</code>) és az audit naplóhoz.</li>
<li>Új fiókhoz az országnak szerepelnie kell a jogi országok között (<code>legal_countries</code>, lásd a Jogi megfelelőség oldalt).</li>
</ul>
