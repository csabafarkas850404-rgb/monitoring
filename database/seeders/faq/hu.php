<?php

/**
 * A GYIK induló tartalma magyarul - ez a mesterpéldány: a kategóriák és a
 * kérdések sorrendjét, valamint a kulcsokat ez a fájl adja, a többi nyelvi
 * fájlnak (en, de, fr, es, ar) pontosan ugyanezeket a kulcsokat kell
 * tartalmaznia (lásd Database\Seeders\FaqSeeder, Tests\Feature\FaqSeederTest).
 *
 * A ":placeholder" alakú értékeket a seeder a futáskori konfigurációból tölti
 * ki (pl. :min_age, :session_minutes, :withdrawal_days) - így a szöveg mindig az
 * aktuális beállításokat mutatja. A válaszokban csak a Trix-szerkesztő és a
 * App\Services\LegalDocumentSanitizer által is elfogadott HTML szerepelhet
 * (strong, em, ul, ol, li, a[href]), hogy az admin felületen szerkeszthető
 * maradjon.
 */
return [
    'general' => [
        'title' => 'Általános tudnivalók',
        'items' => [
            'what-is-it' => [
                'question' => 'Mire való ez az oldal?',
                'answer' => 'Ez egy webalkalmazás, amit fiók létrehozása után használhatsz. Állítsd be a profilodat, használd a csomagod funkcióit, a fiókodat, az előfizetésedet és a számlázási adataidat pedig a fiókmenüből kezelheted.',
            ],
            'is-it-free' => [
                'question' => 'Ingyenes a használat?',
                'answer' => 'Igen, a regisztráció és az alapfunkciók ingyenesek (Free csomag). Ha többre van szükséged, fizetős csomagot (Standard, Premium vagy Platinum) választhatsz, magasabb korlátokkal és további funkciókkal. Az árakat a saját pénznemedben a csomagválasztó oldalon láthatod.',
            ],
            'minimum-age' => [
                'question' => 'Hány évesen használhatom az oldalt?',
                'answer' => 'Csak nagykorúak regisztrálhatnak. A korhatár alapesetben :min_age év, de néhány országban vagy államban magasabb (például 19 vagy 21 év) - a regisztrációkor a kiválasztott ország szabálya alapján ellenőrizzük. Ha kiskorúnak tűnő felhasználóval találkozol, jelentsd be a „Kiskorú felhasználó” indokkal: az ilyen bejelentés azonnal korlátozza a fiókot, amíg meg nem vizsgáljuk.',
            ],
            'devices' => [
                'question' => 'Milyen eszközön és böngészőben működik?',
                'answer' => 'Az oldal számítógépen, táblagépen és telefonon is működik webböngészőben. Javasoljuk egy modern böngésző (Chrome, Firefox, Safari, Edge) naprakész verzióját, bekapcsolt JavaScripttel és sütikkel. A push értesítésekhez a böngésző engedélye is kell - ezt az első bekapcsoláskor kéri.',
            ],
            'language' => [
                'question' => 'Hogyan változtathatom meg a nyelvet?',
                'answer' => 'Első látogatáskor a böngésződ nyelvét használjuk, ha az a támogatottak (magyar, angol, német, francia, spanyol) között van - különben magyarul jelenik meg az oldal. Bármikor válthatsz az oldal alján lévő nyelvválasztóval (bejelentkezés nélkül is), illetve bejelentkezve a <strong>„Fiókom”</strong> oldal <strong>„Megjelenés és nyelv”</strong> részén: a nyelv kiválasztásakor az oldal azonnal átvált. A választásodat megjegyezzük, és a fiókoddal kapcsolatos e-maileket is ezen a nyelven küldjük.',
            ],
            'dark-mode' => [
                'question' => 'Van sötét mód?',
                'answer' => 'Igen. A <strong>„Fiókom”</strong> oldalon, a <strong>„Megjelenés és nyelv”</strong> résznél a <strong>„Sötét/világos mód váltása”</strong> gombbal válthatsz. A beállítás az adott böngészőben marad meg, ezért minden eszközön külön kell kiválasztanod. Alapértelmezetten a világos mód látszik.',
            ],
            'cookies' => [
                'question' => 'Hogyan módosíthatom a sütibeállításaimat?',
                'answer' => 'Az oldal alján található <strong>„Süti beállítások”</strong> gombbal bármikor megnyithatod a beállításokat. A kötelező sütik az oldal működéséhez kellenek, ezek nem kapcsolhatók ki; az analitikai és a marketing sütiket külön-külön engedélyezheted vagy tilthatod le, illetve egy kattintással mindet elfogadhatod vagy elutasíthatod.',
            ],
            'session-expired' => [
                'question' => 'Mit jelent „Az oldal munkamenete lejárt” üzenet?',
                'answer' => 'Biztonsági okból minden űrlaphoz egy időben korlátozott azonosító tartozik. Ha egy oldal nagyon sokáig nyitva volt (például a gép alvó állapotba került), ez lejárhat. Ilyenkor az oldal frissül - küldd el újra az űrlapot. Normál használat mellett az oldal ezt a háttérben magától frissen tartja.',
            ],
            'logged-out' => [
                'question' => 'Miért jelentkeztetett ki a rendszer?',
                'answer' => 'Ha nem jelölted be az <strong>„Emlékezz rám”</strong> lehetőséget, :session_minutes perc inaktivitás után a munkamenet lejár, és újra be kell lépned. Kijelentkezést okozhat az is, ha törlöd a böngésző sütijeit, vagy privát (inkognitó) ablakot használsz és bezárod. A Google- vagy Facebook-belépés automatikusan megjegyzi a bejelentkezést.',
            ],
            'where-to-get-help' => [
                'question' => 'Hol kérhetek segítséget, ha itt nem találom a választ?',
                'answer' => 'Az oldal alján lévő <strong>„Hibabejelentés”</strong> linkre kattintva válaszd ki, melyik részt érinti a problémád. Előbb a kapcsolódó gyakori kérdéseket mutatjuk, majd (bejelentkezve, ha elérhető) az AI-asszisztenst, végül egy űrlapon írhatsz nekünk. A beküldött bejelentéseidet és a válaszokat a nevedre kattintva az <strong>„Észrevételeim/Panaszaim”</strong> oldalon követheted.',
            ],
        ],
    ],

    'registration' => [
        'title' => 'Regisztráció',
        'items' => [
            'how-to-register' => [
                'question' => 'Hogyan tudok regisztrálni?',
                'answer' => 'Kattints a <strong>„Regisztráció”</strong> menüpontra. Választhatsz:<ul><li>Google- vagy Facebook-fiókkal (<strong>„Google belépés”</strong>, <strong>„Facebook belépés”</strong>),</li><li>telefonszámmal, ha az oldalon látod a <strong>„Regisztráció telefonszámmal”</strong> gombot,</li><li>vagy e-mail címmel és jelszóval az űrlapon.</li></ul>Mindegyik esetben megadod a becenevedet, a születési dátumodat és azt az országot, amelynek jogi dokumentumait elfogadod. E-mailes regisztráció után a fiókodat a kiküldött levélben lévő linkkel kell aktiválnod.',
            ],
            'password-rules' => [
                'question' => 'Milyen jelszót kell megadnom?',
                'answer' => 'Legalább 8 karakter, amelyben van kisbetű, nagybetű, szám és speciális karakter (például !, @, #). A jelszavadat titkosítva tároljuk, így még mi sem látjuk.',
            ],
            'why-birthdate' => [
                'question' => 'Miért kell megadnom a születési dátumomat?',
                'answer' => 'A nagykorúságod ellenőrzéséhez. A születési dátumot más felhasználók nem látják. Később nem módosítható, ezért figyelmesen add meg.',
            ],
            'wrong-birthdate' => [
                'question' => 'Rossz születési dátumot adtam meg. Javítható?',
                'answer' => 'A felületen nem, mert a születési dátum a regisztráció után nem módosítható. Írj nekünk a <strong>„Hibabejelentés”</strong> oldalon (a „Profil” kategóriában), és a helyes dátum igazolása után javítjuk.',
            ],
            'minimum-age-error' => [
                'question' => 'Miért írja, hogy legalább X évesnek kell lennem?',
                'answer' => 'A regisztrációhoz el kell érned a kiválasztott ország (illetve állam) nagykorúsági korhatárát. Ez alapesetben :min_age év, de néhány helyen magasabb, például egyes amerikai államokban és kanadai tartományokban 19 vagy 21 év. Ha még nem érted el, sajnos nem regisztrálhatsz.',
            ],
            'which-country' => [
                'question' => 'Melyik országot válasszam a regisztrációnál?',
                'answer' => 'Azt az országot, ahol élsz. Ez határozza meg, hogy az Adatkezelési Nyilatkozat és az Általános Szerződési Feltételek melyik változata vonatkozik rád. Az oldal alapból a jelenlegi tartózkodási helyed alapján ajánl országot.',
            ],
            'email-taken' => [
                'question' => 'Azt írja, hogy az e-mail címemhez már tartozik fiók. Mit tegyek?',
                'answer' => 'Ezzel az e-mail címmel már regisztráltak. Lehetőségeid:<ul><li>lépj be a <strong>„Bejelentkezés”</strong> oldalon,</li><li>ha nem emlékszel a jelszavadra (vagy Google-, Facebook- vagy telefonos regisztrációnál sosem volt), kérj újat az <strong>„Elfelejtetted a jelszavad?”</strong> linken,</li><li>vagy lépj be jelszó nélkül a <strong>„Belépés e-mailben kapott linkkel”</strong> gombbal.</li></ul>',
            ],
            'email-rejected' => [
                'question' => 'Miért nem fogadja el az e-mail címemet?',
                'answer' => 'Ellenőrizd, hogy hibátlanul írtad-e be. Ideiglenes (eldobható) e-mail-szolgáltatók címeivel nem lehet regisztrálni, és visszaélés miatt letiltott címekkel sem. Használd a valódi, rendszeresen olvasott e-mail címedet - ide küldjük a fiókodhoz kapcsolódó fontos leveleket.',
            ],
            'social-registration' => [
                'question' => 'Regisztrálhatok Google- vagy Facebook-fiókkal?',
                'answer' => 'Igen. A Google-től vagy a Facebooktól csak az azonosítódat és az e-mail címedet kapjuk meg, a nevedet és a profilképedet nem, és a nevedben sosem posztolunk. A belépés után még meg kell adnod a becenevedet, a születési dátumodat és az országodat, és el kell fogadnod a dokumentumokat; ha a szolgáltató nem adta át az e-mail címedet, azt is bekérjük. Ha már van megerősített fiókod ugyanezzel az e-mail címmel, a Google- vagy Facebook-fiókot automatikusan hozzákapcsoljuk.',
            ],
            'social-email-exists' => [
                'question' => 'Google- vagy Facebook-regisztrációnál azt írja, hogy az e-mail címhez már tartozik fiók. Miért?',
                'answer' => 'Ezzel az e-mail címmel már van fiók, de annak e-mail címe még nincs megerősítve. Biztonsági okból ilyenkor nem kapcsoljuk össze automatikusan a két belépési módot. Lépj be a meglévő fiókba (jelszóval vagy e-mailben kapott linkkel - ez egyben meg is erősíti a címet), utána a Google- vagy Facebook-belépés már automatikusan ehhez a fiókhoz kapcsolódik.',
            ],
            'phone-registration' => [
                'question' => 'Regisztrálhatok telefonszámmal?',
                'answer' => 'Ha a bejelentkezési vagy regisztrációs oldalon látod a telefonszámos gombot, igen. Add meg a mobilszámodat, beírod az SMS-ben kapott kódot, majd ha még nincs fiókod, megadod a becenevedet, a születési dátumodat, az e-mail címedet és az országodat. Az e-mail címet a kiküldött linkkel meg kell erősítened. Jelenleg csak bizonyos országok (például Magyarország) mobilszámaira tudunk SMS-t küldeni.',
            ],
            'robot-check' => [
                'question' => 'A regisztráció „nem vagy robot” hibával vagy túl sok próbálkozás miatt nem sikerül. Mit tegyek?',
                'answer' => 'Frissítsd az oldalt, és próbáld újra. Ha reklám- vagy követésblokkolót, illetve VPN-t használsz, ideiglenesen kapcsold ki. Ugyanarról a hálózatról percenként csak néhány regisztrációs kísérlet engedélyezett - ha elérted, várj egy percet.',
            ],
            'marketing-consent' => [
                'question' => 'Kötelező elfogadni a marketing hozzájárulást?',
                'answer' => 'Nem. Az Adatkezelési Nyilatkozat és az Általános Szerződési Feltételek elfogadása kötelező, a marketing hozzájárulás viszont önkéntes - nélküle is teljes értékűen használhatod az oldalt. Ha van közzétett marketing nyilatkozat, később a <strong>„Fiókom”</strong> oldal <strong>„Marketing hozzájárulás”</strong> kártyáján bármikor megadhatod vagy visszavonhatod.',
            ],
        ],
    ],

    'activation' => [
        'title' => 'Fiók aktiválása (e-mail megerősítés)',
        'items' => [
            'why-verify' => [
                'question' => 'Miért kell megerősítenem az e-mail címemet?',
                'answer' => 'Így tudjuk, hogy a cím valóban a tiéd, és csak te kapod meg a fiókoddal kapcsolatos leveleket. Amíg nem erősíted meg, belépés után csak a megerősítést kérő oldalt, a <strong>„Fiókom”</strong> oldalt (például egy elírt e-mail cím javításához), az új jelszó igénylését és a hibabejelentést éred el. Ha segítségre van szükséged, a <strong>„Hibabejelentés”</strong> oldalon, a „Fiók aktiválása” kategóriában írhatsz nekünk - bejelentkezve és kijelentkezve is.',
            ],
            'email-not-received' => [
                'question' => 'Nem jött meg a megerősítő e-mail. Mit tegyek?',
                'answer' => '<ul><li>Várj néhány percet, és nézd meg a levélszemét (spam), illetve a „Promóciók” mappát is.</li><li>A megerősítést kérő oldalon ellenőrizd, jó címre küldtük-e („A megerősítő linket erre a címre küldtük:”). Ha elírtad, a <strong>„Fiókom”</strong> oldalon kijavíthatod.</li><li>Kérj új levelet az <strong>„Új link kérése”</strong> gombbal.</li><li>Ha így sem érkezik meg, a megerősítést kérő oldalon az <strong>„igényelj új jelszót”</strong> linkkel kérj új jelszót, vagy kijelentkezve lépj be e-mailben kapott linkkel - mindkettő egyben aktiválja is a fiókodat.</li></ul>',
            ],
            'link-expired' => [
                'question' => 'Lejárt vagy nem működik a megerősítő link. Mit tegyek?',
                'answer' => 'A megerősítő link :verify_link_minutes percig érvényes. Lépj be, és a megerősítést kérő oldalon az <strong>„Új link kérése”</strong> gombbal kérj újat. Mindig a legutoljára kapott levélben lévő linket használd.',
            ],
            'typo-in-email' => [
                'question' => 'Elírtam az e-mail címemet a regisztrációnál. Mit tegyek?',
                'answer' => 'Nem kell újra regisztrálnod - a <strong>„Fiókom”</strong> oldal megerősítés előtt is elérhető. Bejelentkezve kattints a nevedre, nyisd meg a <strong>„Fiókom”</strong> oldalt, az <strong>„Email-cím”</strong> résznél add meg a helyes címet, és erősítsd meg a jelszavaddal. Az új címre megerősítő linket küldünk: ha rákattintasz, a cím módosul, és a fiókod egyben aktiválva is lesz. Ha elakadsz, írj nekünk a <strong>„Hibabejelentés”</strong> oldalon a „Fiók aktiválása” kategóriában.',
            ],
            'other-device' => [
                'question' => 'Másik eszközön vagy böngészőben nyitottam meg a megerősítő linket. Gond ez?',
                'answer' => 'Nem. A megerősítő link bármelyik eszközön működik, bejelentkezés nélkül is. Megerősítés után a bejelentkezési oldalra kerülsz (vagy ha ott be voltál lépve, a főoldalra).',
            ],
            'resend-limit' => [
                'question' => 'Hányszor kérhetek új megerősítő levelet?',
                'answer' => 'Percenként néhányszor. Ha „túl sok próbálkozás” üzenetet kapsz, várj egy percet. A sok levél nem gyorsítja a kézbesítést - inkább a spam mappát nézd meg.',
            ],
            'social-phone-verification' => [
                'question' => 'Google-, Facebook- vagy telefonos regisztrációnál is meg kell erősítenem az e-mail címemet?',
                'answer' => 'Google- vagy Facebook-regisztrációnál általában nem, mert a szolgáltató már megerősítette a címedet; ha viszont nem adta át (és te adtad meg), azt meg kell erősítened. Telefonos regisztrációnál a megadott e-mail címre küldött linkkel mindig meg kell erősítened.',
            ],
        ],
    ],

    'login' => [
        'title' => 'Bejelentkezés',
        'items' => [
            'login-methods' => [
                'question' => 'Milyen módokon tudok belépni?',
                'answer' => 'A <strong>„Bejelentkezés”</strong> oldalon:<ul><li>e-mail címmel és jelszóval,</li><li>Google- vagy Facebook-fiókkal,</li><li>jelszó nélkül, e-mailben kapott egyszeri linkkel,</li><li>telefonszámmal és SMS-kóddal, ha ez a lehetőség elérhető.</li></ul>Hogy a fiókodhoz mely módok tartoznak, a <strong>„Fiókom”</strong> oldal <strong>„Bejelentkezési módok”</strong> részén látod.',
            ],
            'wrong-credentials' => [
                'question' => '„Helytelen e-mail cím, vagy jelszó!” hibát kapok. Mit tegyek?',
                'answer' => 'Ellenőrizd az e-mail címet és a jelszót (a Caps Lock állapotát is) - a jelszómező melletti szem ikonnal megnézheted, mit írtál be. Ha Google-, Facebook- vagy telefonszámos regisztrációval jöttél létre, a fiókodnak nincs jelszava: lépj be ugyanazzal a móddal, vagy állíts be jelszót az <strong>„Elfelejtetted a jelszavad?”</strong> linken.',
            ],
            'too-many-attempts' => [
                'question' => '„Túl sok bejelentkezési kísérlet történt” üzenetet kapok. Mit jelent?',
                'answer' => 'Néhány sikertelen próbálkozás után a fiókod védelmében rövid időre letiltjuk a további kísérleteket. Várd ki az üzenetben jelzett időt (általában egy percet), vagy addig lépj be e-mailben kapott linkkel, illetve kérj új jelszót.',
            ],
            'forgot-password' => [
                'question' => 'Elfelejtettem a jelszavam. Hogyan állíthatok be újat?',
                'answer' => 'A bejelentkezési oldalon kattints az <strong>„Elfelejtetted a jelszavad?”</strong> linkre, add meg az e-mail címedet, majd a <strong>„Jelszó-visszaállító link küldése”</strong> gombot. A levélben lévő link :reset_link_minutes percig érvényes. Az új jelszó mentése után automatikusan beléptetünk, és ha a fiókod még nem volt aktiválva, azt is elintézzük.',
            ],
            'reset-email-not-received' => [
                'question' => 'Nem jön meg a jelszó-visszaállító e-mail. Mit tegyek?',
                'answer' => 'Nézd meg a spam mappát, és ellenőrizd, hogy a regisztrációkor használt címet adtad-e meg (ha a címhez nincs fiók, ezt az oldal jelzi). Új levelet kb. egy perc múlva kérhetsz. Ha a fiókod Google-, Facebook- vagy telefonszámos regisztrációval jött létre egy másik e-mail címmel, azzal a címmel próbáld.',
            ],
            'reset-link-invalid' => [
                'question' => '„Ez a jelszó-visszaállító link érvénytelen.” Mit tegyek?',
                'answer' => 'A link lejárt (:reset_link_minutes perc után), már felhasználták, vagy azóta újabbat kértél. Kérj egy új linket az <strong>„Elfelejtetted a jelszavad?”</strong> oldalon, és mindig a legutolsó levélben lévőt használd.',
            ],
            'login-link' => [
                'question' => 'Hogyan működik a belépés e-mailben kapott linkkel?',
                'answer' => 'Kattints a <strong>„Belépés e-mailben kapott linkkel”</strong> gombra, add meg az e-mail címedet, és küldünk egy belépési linket. A link :login_link_minutes percig érvényes és csak egyszer használható; új link kérésekor a korábbi érvényét veszti. Nyisd meg abban a böngészőben vagy eszközön, ahol be szeretnél lépni, majd kattints a <strong>„Belépés”</strong> gombra (erre azért van szükség, mert egyes levelezőrendszerek automatikusan megnyitják a linkeket). Közösségi vagy telefonos regisztrációjú fiókkal is működik, és egyben aktiválja is a még nem aktivált fiókot.',
            ],
            'login-link-not-received' => [
                'question' => 'Nem kaptam meg a belépési linket. Mit tegyek?',
                'answer' => 'Biztonsági okból akkor is ugyanazt az üzenetet mutatjuk, ha a címhez nem tartozik fiók - ilyenkor levelet sem küldünk. Ellenőrizd a címet és a spam mappát, majd :login_link_resend_seconds másodperc után kérhetsz új linket az <strong>„Új link küldése”</strong> gombbal, vagy a <strong>„Másik e-mail cím”</strong> gombbal megadhatsz másikat.',
            ],
            'login-link-invalid' => [
                'question' => '„Ez a belépési link érvénytelen, lejárt vagy már felhasználták.” Mit tegyek?',
                'answer' => 'Kérj új linket - mindig csak a legutoljára kért link érvényes, :login_link_minutes percig és egyszer. A <strong>„Belépés”</strong> gombot ugyanabban a böngészőben nyomd meg, ahol a linket megnyitottad.',
            ],
            'phone-login' => [
                'question' => 'Hogyan lépek be telefonszámmal?',
                'answer' => 'Ha elérhető, kattints a <strong>„Belépés vagy regisztráció telefonszámmal”</strong> gombra, és add meg a mobilszámodat nemzetközi (+36 30 123 4567) vagy belföldi (06 30 123 4567) formában. Az SMS-ben kapott kód :sms_code_minutes percig érvényes és egyszer használható. Meglévő fiókba csak akkor lépsz be így, ha a számot előtte hozzáadtad a fiókodhoz (<strong>„Fiókom”</strong> → <strong>„Telefonszám hozzáadása”</strong>); különben a kód után új fiókot regisztrálhatsz.',
            ],
            'sms-not-received' => [
                'question' => 'Nem érkezik meg az SMS-kód. Mit tegyek?',
                'answer' => '<ul><li>Ellenőrizd, hogy jól adtad-e meg a számot, és van-e térerő.</li><li>:sms_resend_seconds másodperc után kérj új kódot az <strong>„Új kód küldése”</strong> gombbal.</li><li>Egy számra 24 óra alatt legfeljebb :sms_daily_limit SMS-t küldünk - ha elérted, holnap próbáld újra, vagy lépj be más módon.</li><li>Ha „Erre az országra jelenleg nem tudunk SMS-t küldeni” üzenetet kapsz, a számod országa nem támogatott.</li></ul>',
            ],
            'sms-code-invalid' => [
                'question' => '„A kód hibás vagy lejárt.” Mit tegyek?',
                'answer' => 'Mindig a legutoljára kapott kódot írd be, :sms_code_minutes percen belül. Néhány hibás próbálkozás után a kód érvényét veszti - ilyenkor kérj újat az <strong>„Új kód küldése”</strong> gombbal.',
            ],
            'social-login-failed' => [
                'question' => 'Nem sikerül a Google- vagy Facebook-belépés. Mit tegyek?',
                'answer' => 'Ha „A bejelentkezés sikertelen volt” üzenetet kapsz: engedélyezd a sütiket és a felugró ablakokat, ne szakítsd meg a Google/Facebook engedélykérő képernyőjét, és ellenőrizd, hogy a megfelelő Google- vagy Facebook-fiókba vagy-e belépve. Próbáld újra, vagy lépj be e-mailben kapott linkkel. Ha korábban jelszóval regisztráltál ugyanazzal a címmel, de még nem erősítetted meg, előbb azt kell megerősítened.',
            ],
            'password-for-social-account' => [
                'question' => 'Google-lel (vagy Facebookkal, telefonnal) regisztráltam, de jelszóval is szeretnék belépni. Hogyan?',
                'answer' => 'A <strong>„Fiókom”</strong> oldalon a <strong>„Jelszó beállítása”</strong> résznél: előbb egy e-mailben küldött kóddal megerősítjük, hogy te vagy az, utána beállíthatod a jelszót. Ugyanezt elérheted az <strong>„Elfelejtetted a jelszavad?”</strong> linken is. Ezután e-mail címmel és jelszóval is be tudsz lépni.',
            ],
            'remember-me' => [
                'question' => 'Mit jelent az „Emlékezz rám”?',
                'answer' => 'Bejelölve a böngésző bezárása után is bejelentkezve maradsz az adott eszközön, így nem kell minden alkalommal újra belépned. Csak a saját eszközödön kapcsold be, közös vagy nyilvános gépen soha.',
            ],
            'logout' => [
                'question' => 'Hogyan jelentkezem ki?',
                'answer' => 'Kattints a jobb felső sarokban a nevedre, majd a menü alján a <strong>„Kijelentkezés”</strong> pontra. Közös használatú eszközön mindig jelentkezz ki.',
            ],
            'redirected-after-login' => [
                'question' => 'Belépés után nem a főoldalra kerülök, hanem egy másik oldalra. Miért?',
                'answer' => 'Néhány teendőt előbb el kell intézned: az e-mail címed megerősítését, a profilod kitöltését, vagy a jogi dokumentumok új verziójának elfogadását. Ha „A fiókod felfüggesztve” oldalt látod, olvasd el a „Felfüggesztés és fellebbezés” részt; ha az „Ez a régió átmenetileg nem elérhető” oldalt, akkor az „Utazás és régióváltás” részt.',
            ],
        ],
    ],

    'profile' => [
        'title' => 'Profil',
        'items' => [
            'change-nickname' => [
                'question' => 'Hogyan változtathatom meg a becenevemet?',
                'answer' => 'Kattints a nevedre, majd a <strong>„Profilom”</strong> menüpontra, írd át a <strong>„Becenév”</strong> mezőt, és kattints a <strong>„Mentés”</strong> gombra. Bármikor módosíthatod.',
            ],
            'upload-photo' => [
                'question' => 'Hogyan tölthetek fel profilképet?',
                'answer' => 'A <strong>„Profilom”</strong> oldal <strong>„Profilkép”</strong> részén húzz be egy képet, vagy kattints a tallózáshoz. A <strong>„Nagyítás”</strong> csúszkával és a kép mozgatásával állítsd be a kör alakú kivágást, majd kattints a <strong>„Mentés”</strong> gombra. Elfogadott formátumok: JPG, PNG, GIF, BMP, WEBP és AVIF, legfeljebb 8 MB és 2048 × 2048 pixel.',
            ],
            'photo-upload-failed' => [
                'question' => '„Nem sikerült feltölteni a képet.” Mi lehet a gond?',
                'answer' => '<ul><li>A kép túl nagy: legfeljebb 8 MB és 2048 × 2048 pixel lehet - kicsinyítsd le, vagy készíts róla képernyőképet.</li><li>A formátum nem támogatott (például az iPhone HEIC képei): mentsd el JPG-ként.</li><li>Rövid idő alatt túl sok képet töltöttél fel: várj néhány percet.</li></ul>',
            ],
            'photo-rules' => [
                'question' => 'Milyen képet tölthetek fel?',
                'answer' => 'Csak saját magadról készült, vállalható képet. Tilos a meztelenséget, erőszakot vagy sértő tartalmat ábrázoló kép, valamint más ember fényképe. Az ilyen profilokat a felhasználók bejelenthetik, és a szabályszegés a fiók felfüggesztésével járhat.',
            ],
            'change-birthdate' => [
                'question' => 'Megváltoztathatom a születési dátumomat?',
                'answer' => 'Nem, a születési dátum a regisztráció után nem módosítható. Ha elírtad, írj nekünk a <strong>„Hibabejelentés”</strong> oldalon a „Profil” kategóriában.',
            ],
        ],
    ],

    'notifications' => [
        'title' => 'Értesítések',
        'items' => [
            'enable-push' => [
                'question' => 'Hogyan kapcsolhatom be a push értesítéseket?',
                'answer' => 'Kattints a nevedre, majd az <strong>„Értesítések”</strong> menüpontra, és kapcsold be a <strong>„Push értesítések”</strong> kapcsolót; a böngésző engedélyt kér - válaszd az „Engedélyezés” lehetőséget. A beállítás böngészőnként érvényes, minden eszközön külön kell bekapcsolni.',
            ],
            'push-denied' => [
                'question' => '„A böngésződben le vannak tiltva az értesítések ehhez az oldalhoz.” Mit tegyek?',
                'answer' => 'Korábban megtagadtad az engedélyt. Kattints a címsor melletti lakat ikonra, a webhely-beállításoknál engedélyezd az értesítéseket, majd töltsd újra az oldalt. Ellenőrizd az operációs rendszer értesítési beállításait is (például a „Ne zavarjanak” módot).',
            ],
            'push-unsupported' => [
                'question' => 'Miért nem tudom bekapcsolni a push értesítéseket?',
                'answer' => 'A push értesítésekhez biztonságos (https://) kapcsolat és ezt támogató böngésző kell. iPhone-on és iPaden a böngészők csak korlátozottan támogatják a webes push értesítéseket, ezért ott előfordulhat, hogy nem kapcsolható be. Ha az oldal azt írja, hogy a funkció nincs beállítva, átmenetileg nem érhető el - próbáld később.',
            ],
            'push-not-arriving' => [
                'question' => 'Bekapcsoltam a push értesítéseket, mégsem kapok semmit. Mit tegyek?',
                'answer' => '<ul><li>Ellenőrizd, hogy a böngésző engedélye nincs-e visszavonva (lakat ikon).</li><li>Kapcsold ki az operációs rendszer „Ne zavarjanak” vagy energiatakarékos módját.</li><li>Számítógépen a böngészőnek futnia kell.</li><li>Kapcsold ki, majd újra be a <strong>„Push értesítések”</strong> kapcsolót.</li></ul>',
            ],
            'disable-push' => [
                'question' => 'Hogyan kapcsolhatom ki a push értesítéseket?',
                'answer' => 'Az <strong>„Értesítések”</strong> oldalon a <strong>„Push értesítések”</strong> kapcsolóval: utána nem küldünk több push értesítést erre az eszközre. A böngésző engedélye ettől megmarad - ha azt is vissza szeretnéd vonni, a címsor melletti lakat ikonnál teheted meg. Ha a böngészőben tiltod le az értesítéseket, a kapcsoló ezt automatikusan követi.',
            ],
            'emails' => [
                'question' => 'Milyen e-maileket küldtök?',
                'answer' => 'Csak a fiókoddal kapcsolatos leveleket: e-mail megerősítés, belépési link, jelszó-visszaállítás, e-mail cím módosítás, megerősítő kódok, fizetési problémák és a fizetés megerősítése, számlák, elállás visszaigazolása, válasz a hibabejelentésedre, bejelentésed eredménye, felfüggesztés és fellebbezési döntés. Ezek nem kapcsolhatók ki. Reklámlevelet csak a külön marketing hozzájárulásod esetén küldhetünk. A marketing hozzájárulásodat a <strong>„Fiókom”</strong> oldalon bármikor visszavonhatod.',
            ],
        ],
    ],

    'account' => [
        'title' => 'Fiókbeállítások',
        'items' => [
            'where-settings' => [
                'question' => 'Hol találom a fiókbeállításaimat?',
                'answer' => 'Kattints a jobb felső sarokban a nevedre, majd a <strong>„Fiókom”</strong> menüpontra. Itt kezelheted az e-mail címedet, a bejelentkezési módjaidat, a jelszavadat, a megjelenést és a nyelvet, a letiltott felhasználóidat és a marketing hozzájárulásodat, letöltheted az adataidat, és törölheted a fiókodat.',
            ],
            'change-email' => [
                'question' => 'Hogyan módosíthatom az e-mail címemet?',
                'answer' => 'A <strong>„Fiókom”</strong> oldal <strong>„Email-cím”</strong> részén add meg kétszer az új címet (jelszavas fióknál a jelenlegi jelszavadat is), majd kattints az <strong>„Email-cím módosítása”</strong> gombra. Az új címre küldött link 60 percig érvényes; a módosítás csak a linkre kattintva lép életbe, addig a régi címed marad. A folyamatban lévő módosítást a <strong>„Mégse”</strong> gombbal visszavonhatod.',
            ],
            'email-change-link' => [
                'question' => 'Nem jött meg a megerősítő levél az új e-mail címemre, vagy lejárt a link. Mit tegyek?',
                'answer' => 'Nézd meg a spam mappát, és ellenőrizd, hogy jól írtad-e be a címet. A link 60 percig érvényes - ha lejárt, add meg újra az új címet. Ha közben egy másik fiók már használja ezt a címet, a módosítás nem véglegesíthető; ilyenkor adj meg másik címet.',
            ],
            'change-password' => [
                'question' => 'Hogyan változtathatom meg a jelszavamat?',
                'answer' => 'A <strong>„Fiókom”</strong> oldal <strong>„Jelszó”</strong> részén add meg a jelenlegi jelszavadat, majd kétszer az újat, és kattints a <strong>„Jelszó módosítása”</strong> gombra. Az új jelszónak legalább 8 karakterből kell állnia, és tartalmaznia kell kis- és nagybetűt, számot és speciális karaktert.',
            ],
            'set-password' => [
                'question' => 'Jelszó nélkül lépek be. Hogyan állíthatok be jelszót?',
                'answer' => 'A <strong>„Fiókom”</strong> oldal <strong>„Jelszó beállítása”</strong> részén előbb kattints a <strong>„Megerősítés e-mailes kóddal”</strong> gombra: egy 6 jegyű kódot küldünk az e-mail címedre (:confirm_code_minutes percig érvényes). A kód beírása után add meg kétszer az új jelszót, és kattints a <strong>„Jelszó beállítása”</strong> gombra. Ezután e-mail címmel és jelszóval is be tudsz lépni.',
            ],
            'reconfirm-identity' => [
                'question' => 'Miért kéri újra a jelszavamat, vagy miért küld kódot e-mailben?',
                'answer' => 'Érzékeny műveletek (e-mail cím módosítása, jelszó módosítása vagy beállítása, fiók törlése) előtt biztonsági okból még egyszer ellenőrizzük, hogy tényleg te vagy az: jelszavas fióknál a jelszavaddal, jelszó nélküli fióknál egy e-mailben küldött kóddal. Utána :reconfirm_minutes percig nem kérdezzük újra. Túl sok hibás kód után :confirm_lockout_minutes percig nem próbálkozhatsz.',
            ],
            'sign-in-methods' => [
                'question' => 'Hol látom, milyen módokon léphetek be?',
                'answer' => 'A <strong>„Fiókom”</strong> oldal <strong>„Bejelentkezési módok”</strong> részén: e-mail cím és jelszó, Google-fiók, Facebook-fiók, illetve a (részben elrejtett) telefonszámod, az összekötés dátumával.',
            ],
            'link-social' => [
                'question' => 'Hogyan kapcsolhatom össze a fiókomat a Google- vagy Facebook-fiókommal?',
                'answer' => 'Jelentkezz ki, majd a bejelentkezési oldalon lépj be Google-lel vagy Facebookkal. Ha a Google- vagy Facebook-fiókod e-mail címe megegyezik a fiókodéval (és az már meg van erősítve), automatikusan összekapcsoljuk őket. Eltérő e-mail címmel új fiók jönne létre, ezért ilyenkor ne fejezd be a regisztrációt.',
            ],
            'unlink-social' => [
                'question' => 'Leválaszthatom a Google- vagy Facebook-fiókomat?',
                'answer' => 'Igen. A <strong>„Fiókom”</strong> oldal <strong>„Bejelentkezési módok”</strong> részén kattints a Google- vagy Facebook-fiók melletti <strong>„Leválasztás”</strong> gombra, és erősítsd meg. Csak akkor választható le, ha marad más belépési módod (jelszó, másik közösségi fiók, telefonszám vagy az e-mailben kapott belépési link) - ha nem, előbb állíts be jelszót. Fontos: ha később újra ugyanazzal a Google- vagy Facebook-fiókkal lépsz be, a fiókod ismét összekapcsolódik vele. Ha a hozzáférést a Google vagy a Facebook oldaláról is meg szeretnéd vonni, azt ott, az alkalmazás-engedélyeknél teheted meg.',
            ],
            'add-phone' => [
                'question' => 'Hogyan adhatok hozzá telefonszámot a fiókomhoz?',
                'answer' => 'Ha a telefonos belépés elérhető, a <strong>„Fiókom”</strong> oldal <strong>„Bejelentkezési módok”</strong> részén kattints a <strong>„Telefonszám hozzáadása”</strong> gombra, add meg a számot, írd be az SMS-ben kapott kódot, majd kattints az <strong>„Ellenőrzés és mentés”</strong> gombra. A számot csak belépéshez használjuk, titkosítva tároljuk, és más felhasználók nem látják.',
            ],
            'phone-taken' => [
                'question' => '„Ez a telefonszám már egy másik fiókhoz tartozik.” Mit tegyek?',
                'answer' => 'Egy szám csak egy fiókhoz tartozhat. Ha a másik fiók is a tiéd, ott távolítsd el a számot, és utána add hozzá ehhez. Ha nem a tiéd, írj nekünk a <strong>„Hibabejelentés”</strong> oldalon.',
            ],
            'remove-phone' => [
                'question' => 'Hogyan törölhetem vagy cserélhetem le a telefonszámomat?',
                'answer' => 'A <strong>„Fiókom”</strong> oldalon a telefonszám mellett kattints az <strong>„Eltávolítás”</strong> gombra, és erősítsd meg. Ezzel a szám törlődik a fiókodból, és SMS-sel nem tudsz belépni. Új szám megadásához utána add hozzá újra a <strong>„Telefonszám hozzáadása”</strong> gombbal.',
            ],
            'export-data' => [
                'question' => 'Hogyan tölthetem le az adataimat?',
                'answer' => 'A <strong>„Fiókom”</strong> oldalon az <strong>„Adataim letöltése”</strong> gombbal egy JSON fájlt kapsz a fiókodhoz tárolt adatokról: profil, bejelentkezési módok, elfogadott jogi nyilatkozatok, számlázási adatok, számlák, előfizetések és fizetési előzmények. Óránként legfeljebb 3 alkalommal kérhető.',
            ],
            'delete-account' => [
                'question' => 'Hogyan törölhetem a fiókomat?',
                'answer' => 'A <strong>„Fiókom”</strong> oldal alján, a <strong>„Veszélyzóna”</strong> részen kattints a <strong>„Fiók törlése”</strong> gombra, olvasd el a tájékoztatót, pipáld be, hogy megértetted, és erősítsd meg (ehhez kérhetjük a jelszavadat vagy egy e-mailes kódot). A személyes adataid (név, e-mail cím, telefonszám, profil, kép) törlődnek vagy anonimizálódnak, és többé nem tudsz belépni. A törlés nem vonható vissza.',
            ],
            'delete-what-remains' => [
                'question' => 'Mi marad meg rólam a fiókom törlése után?',
                'answer' => 'A számlákat és a fizetési tranzakciók adatait a számviteli jogszabályok miatt meg kell őriznünk. Ha a fiókodnak volt vásárlása, visszaélés elleni védelemből az e-mail címed és a bankkártyád visszafordíthatatlan lenyomatát (hash) :abuse_retention_months hónapig megőrizzük.',
            ],
            'delete-with-subscription' => [
                'question' => 'Mi lesz az előfizetésemmel, ha törlöm a fiókomat?',
                'answer' => 'A törléssel az előfizetésed azonnal megszűnik, és a hátralévő, már kifizetett időszakra nem jár visszatérítés. Ha a vásárlás óta még nem telt el :withdrawal_days nap, és élni szeretnél az elállási jogoddal, ezt a törlés <strong>előtt</strong> tedd meg az <strong>„Előfizetéseim”</strong> oldalon - a törlés után már nem tudunk azonosítani. Ha csak fizetni nem szeretnél tovább, elég az előfizetést lemondani.',
            ],
            're-register' => [
                'question' => 'Regisztrálhatok újra ugyanazzal az e-mail címmel a fiókom törlése után?',
                'answer' => 'Igen. Ha azonban a törölt fiókodnak volt vásárlása, az új fiókra :abuse_retention_months hónapig nem adunk újabb önkiszolgáló visszatérítést (a törvényi elállási jogod ettől függetlenül megmarad - ilyenkor írj az ügyfélszolgálatnak).',
            ],
        ],
    ],

    'subscription' => [
        'title' => 'Csomagok és előfizetés',
        'items' => [
            'plans' => [
                'question' => 'Milyen csomagok vannak, és mit tudnak?',
                'answer' => '<ul><li><strong>Free:</strong> az alapfunkciók.</li><li><strong>Standard</strong>, <strong>Premium</strong> és <strong>Platinum:</strong> egyre magasabb korlátok és további funkciók.</li></ul>A jelenlegi havi árakat a saját pénznemedben a csomagválasztó oldalon láthatod.',
            ],
            'how-to-subscribe' => [
                'question' => 'Hogyan fizethetek elő?',
                'answer' => 'Kattints a nevedre, majd az <strong>„Előfizetéseim”</strong> menüpontra, és a <strong>„Csomagok megtekintése”</strong> gombra. Válaszd ki a csomagot a <strong>„Csomag kiválasztása”</strong> gombbal; ha még nem adtad meg a számlázási adataidat, előbb azokat kérjük, majd a Stripe biztonságos fizetési oldalán fizetsz. Utána visszairányítunk; a fizetés feldolgozása általában néhány másodperc.',
            ],
            'renewal' => [
                'question' => 'Hogyan újul meg az előfizetés?',
                'answer' => 'Havonta, automatikusan, ugyanazzal a fizetési móddal, egészen a lemondásig. Minden megújulásról számlát állítunk ki, amelyet a <strong>„Számláim”</strong> oldalon is megtalálsz.',
            ],
            'upgrade' => [
                'question' => 'Hogyan válthatok nagyobb csomagra?',
                'answer' => 'A Csomagok oldalon válaszd a nagyobb csomagot a <strong>„Csomag kiválasztása”</strong> gombbal. Ilyenkor csak a két csomag közti, a hátralévő időszakra eső díjkülönbözetet terheljük azonnal - nem a teljes új árat -, az új keret pedig rögtön érvényes. A megújulás napja nem változik.',
            ],
            'downgrade' => [
                'question' => 'Hogyan válthatok kisebb csomagra?',
                'answer' => 'Kisebb vagy azonos csomagra közvetlenül nem lehet váltani. Mondd le a jelenlegi előfizetésedet - az időszak végéig megmarad -, majd utána válaszd ki a kisebb csomagot a Csomagok oldalon.',
            ],
            'cancel' => [
                'question' => 'Hogyan mondhatom le az előfizetésemet?',
                'answer' => 'Az <strong>„Előfizetéseim”</strong> oldalon kattints az <strong>„Előfizetés lemondása”</strong> gombra, és erősítsd meg. Az előfizetésed a kifizetett időszak végéig aktív marad („lemondva - dátum-ig aktív”), utána nem újul meg, és nem terhelünk többet. A <strong>„Fizetési mód kezelése”</strong> gombbal, a Stripe felületén is lemondhatod.',
            ],
            'undo-cancel' => [
                'question' => 'Meggondoltam magam a lemondás után. Visszavonhatom?',
                'answer' => 'Külön visszavonás gomb nincs. A lemondott előfizetés a kifizetett időszak végéig él; ha addig nagyobb csomagra váltasz, az előfizetés újra automatikusan megújulóvá válik. Az időszak lejárta után a Csomagok oldalon bármelyik csomagra újra előfizethetsz.',
            ],
            'subscription-ended' => [
                'question' => 'Mi történik, amikor az előfizetésem megszűnik?',
                'answer' => 'Visszakerülsz a Free csomag kereteire.',
            ],
            'refund' => [
                'question' => 'Kérhetek visszatérítést?',
                'answer' => 'Aktív, még le nem mondott előfizetésnél az <strong>„Előfizetéseim”</strong> oldalon a <strong>„Visszatérítés kérése”</strong> gombbal: a jelenlegi időszak hátralévő részének arányos összegét visszautaljuk, az előfizetésed pedig azonnal lezárul. Ha az időszak már véget ért, nincs visszatérítendő összeg. Ha az e-mail címedhez vagy a bankkártyádhoz korábban már tartozott vásárlással rendelkező fiók, önkiszolgáló visszatérítést nem adhatunk - ilyenkor írj az ügyfélszolgálatnak.',
            ],
            'withdrawal' => [
                'question' => 'Elállhatok a vásárlástól a 14 napos elállási jog alapján?',
                'answer' => 'Ha a számlázási címed (ennek hiányában a regisztrációkor megadott országod) az Európai Unióban van, az előfizetés megkötésétől számított :withdrawal_days napon belül igen: az <strong>„Előfizetéseim”</strong> oldalon kattints az <strong>„Elállok a szerződéstől”</strong> gombra, és erősítsd meg. Az előfizetésed azonnal megszűnik, a teljes befizetett összeget levonás nélkül visszautaljuk a fizetéshez használt módon (a banktól függően néhány napon belül jelenik meg), és e-mailben visszaigazolást küldünk. A nyilatkozat beadása után az elállás nem vonható vissza.',
            ],
            'withdrawal-not-visible' => [
                'question' => 'Nem látom az „Elállok a szerződéstől” gombot. Miért?',
                'answer' => 'A gomb csak akkor jelenik meg, ha aktív előfizetésed van, a megkötése óta még nem telt el :withdrawal_days nap, a számlázási címed az Európai Unióban van, és még nem nyújtottál be rá elállási nyilatkozatot. Ha szerinted jogosult vagy, írj nekünk a <strong>„Hibabejelentés”</strong> oldalon.',
            ],
            'withdrawal-manual' => [
                'question' => 'Az elállás után azt írja, hogy a visszatérítést feldolgozzuk. Mikor kapom meg?',
                'answer' => 'Bizonyos esetekben (például ha az e-mail címedhez vagy a kártyádhoz korábban már tartozott vásárlás) a visszatérítést munkatársunk dolgozza fel. A jogszabály szerint legkésőbb 14 napon belül visszautaljuk a fizetéshez használt módon. Az állapotot az <strong>„Előfizetéseim”</strong> oldalon látod.',
            ],
        ],
    ],

    'billing' => [
        'title' => 'Fizetés és számlák',
        'items' => [
            'billing-details' => [
                'question' => 'Miért kell számlázási adatokat megadnom, és hol tehetem meg?',
                'answer' => 'Minden fizetésről számlát állítunk ki, ezért az első fizetés előtt meg kell adnod a számlázási adataidat. Kattints a nevedre, majd a <strong>„Számlázási adatok”</strong> menüpontra. Kötelező: név / cégnév, ország, irányítószám, város és cím (USA esetén az állam is). A számlázási e-mail nem kötelező - ha üresen hagyod, a fiókod e-mail címére küldjük a számlát.',
            ],
            'currency' => [
                'question' => 'Milyen pénznemben fizetek?',
                'answer' => 'A számlázási címed országa szerint: Magyarországon forintban (HUF), az Európai Unió többi országában euróban (EUR), az USA-ban dollárban (USD), Ausztráliában ausztrál dollárban (AUD), más országokban forintban. Amíg nem adtál meg számlázási címet, a jelenlegi tartózkodási helyed alapján mutatjuk az árakat. Ha a kártyád más pénznemű, az átváltást a bankod végzi.',
            ],
            'payment-methods' => [
                'question' => 'Hogyan fizethetek?',
                'answer' => 'A fizetés a Stripe biztonságos fizetési oldalán történik bankkártyával, illetve az ott az országodban felkínált egyéb fizetési módokkal. A kártyaadataidat a Stripe kezeli, mi nem látjuk és nem tároljuk őket.',
            ],
            'change-card' => [
                'question' => 'Hogyan cserélhetem le a bankkártyámat?',
                'answer' => 'Az <strong>„Előfizetéseim”</strong> oldalon kattints a <strong>„Fizetési mód kezelése”</strong> gombra: a Stripe biztonságos felületén cserélheted a kártyádat, és megnézheted a Stripe-oldali számláidat. Ez az első fizetésed után érhető el.',
            ],
            'invoices' => [
                'question' => 'Hol találom a számláimat?',
                'answer' => 'Kattints a nevedre, majd a <strong>„Számláim”</strong> menüpontra. Itt látod a számláidat és a sztornó (jóváíró) számláidat számlaszámmal és állapottal; a <strong>„Megtekintés”</strong> és a <strong>„Letöltés”</strong> (PDF) linkkel nyithatod meg őket. A számlát e-mailben is elküldjük a számlázási e-mail címedre (ennek hiányában a fiókod e-mail címére).',
            ],
            'wrong-invoice-data' => [
                'question' => 'Hibás adatokkal készült a számlám. Mit tegyek?',
                'answer' => 'A <strong>„Számlázási adatok”</strong> oldalon javítsd az adataidat - ez a következő számlákra érvényes. A már kiállított számla javításához írj nekünk a <strong>„Hibabejelentés”</strong> oldalon a számlaszám megadásával.',
            ],
            'company-invoice' => [
                'question' => 'Kérhetek céges számlát?',
                'answer' => 'A <strong>„Név / cégnév”</strong> mezőben megadhatod a cég nevét, és a címnél a cég címét. Adószám megadására jelenleg nincs külön mező - ha adószámos számlára van szükséged, a fizetés előtt írj nekünk a <strong>„Hibabejelentés”</strong> oldalon.',
            ],
            'payment-history' => [
                'question' => 'Hol látom a fizetéseimet?',
                'answer' => 'Kattints a nevedre, majd a <strong>„Fizetési előzmények”</strong> menüpontra. Itt minden fizetési eseményt látsz (előfizetés indítása, megújítása, csomagváltás, visszatérítés stb.) dátummal, összeggel és állapottal; egy tételre kattintva a tranzakció részleteit is.',
            ],
            'payment-processing' => [
                'question' => '„A fizetésed feldolgozása folyamatban van.” Meddig tart?',
                'answer' => 'Általában néhány másodpercig, az oldal magától frissül. Ha sokáig nem változik, nézd meg a <strong>„Fizetési előzmények”</strong> oldalt, vagy frissítsd az oldalt. Ne indíts új fizetést, amíg az előző állapota nem tisztázódott.',
            ],
            'payment-cancelled' => [
                'question' => 'Megszakítottam a fizetést. Terheltek?',
                'answer' => 'Nem. Ha a Stripe fizetési oldalán megszakítod a fizetést, „A fizetést megszakítottad.” üzenetet látod, és nem terhelünk semmit. Bármikor újrakezdheted a Csomagok oldalon.',
            ],
            'payment-failed' => [
                'question' => 'Nem sikerült a fizetés vagy a megújítás. Mit tegyek?',
                'answer' => 'Ha a megújításkor a kártyád elutasítja a terhelést, „Nem sikerült a fizetésed” tárgyú e-mailt küldünk. Ellenőrizd a kártyád egyenlegét, limitjét, és hogy engedélyezett-e rajta az internetes fizetés, majd az <strong>„Előfizetéseim”</strong> oldalon a <strong>„Fizetési mód kezelése”</strong> gombbal frissítsd a fizetési módot, hogy az előfizetésed ne szakadjon meg.',
            ],
            'payment-3ds' => [
                'question' => 'A bankom megerősítést kér a fizetéshez (3D Secure). Mit tegyek?',
                'answer' => 'Ilyenkor „Megerősítés szükséges a fizetésedhez” tárgyú e-mailt küldünk: kattints benne a <strong>„Fizetés megerősítése”</strong> gombra, és hagyd jóvá a fizetést a bankod alkalmazásában vagy SMS-kóddal. Megerősítés nélkül a fizetés nem teljesül.',
            ],
            'unknown-charge' => [
                'question' => 'Kétszer terheltek, vagy nem ismerek fel egy terhelést. Mit tegyek?',
                'answer' => 'Nézd meg a <strong>„Fizetési előzmények”</strong> és a <strong>„Számláim”</strong> oldalt - nagyobb csomagra váltáskor például egy külön, időarányos különbözeti terhelés jelenik meg. A bank által csak zárolt (függő) összegek néhány nap alatt maguktól felszabadulnak. Ha ezután is hibát látsz, írj nekünk a <strong>„Hibabejelentés”</strong> oldalon, mielőtt a bankodnál vitatnád a terhelést - így gyorsabban rendezhetjük.',
            ],
            'refund-arrival' => [
                'question' => 'Mikor érkezik meg a visszatérítés?',
                'answer' => 'A visszatérítést a fizetéshez használt módra indítjuk; a banktól függően általában néhány munkanap alatt jelenik meg a számládon. A visszatérítésről sztornó (jóváíró) számlát állítunk ki, ezt a <strong>„Számláim”</strong> oldalon találod.',
            ],
        ],
    ],

    'suspension' => [
        'title' => 'Felfüggesztés és fellebbezés',
        'items' => [
            'why-suspended' => [
                'question' => 'Miért függesztették fel a fiókomat?',
                'answer' => 'Egy bejelentés kivizsgálása vagy a felhasználási feltételek megszegése miatt. Az indokot a belépés után megjelenő „A fiókod felfüggesztve” oldalon és a felfüggesztésről küldött e-mailben látod.',
            ],
            'what-can-i-do' => [
                'question' => 'Mit tehetek a felfüggesztés alatt?',
                'answer' => 'Csak a fellebbezési oldalt éred el: itt fellebbezést nyújthatsz be, kijelentkezhetsz, és ha jogosult vagy, elállhatsz az előfizetésedtől.',
            ],
            'how-to-appeal' => [
                'question' => 'Hogyan fellebbezhetek?',
                'answer' => 'Lépj be: „A fiókod felfüggesztve” oldalon a <strong>„Fellebbezés szövege”</strong> mezőben írd le, miért gondolod, hogy tévedés történt (legfeljebb 2000 karakter), majd kattints a <strong>„Fellebbezés beküldése”</strong> gombra. Egyszerre csak egy fellebbezésed lehet elbírálás alatt. A döntésről e-mailt küldünk; ha elfogadjuk, a fiókod újra teljesen használható.',
            ],
            'appeal-denied' => [
                'question' => 'Elutasították a fellebbezésemet. Mit tehetek?',
                'answer' => 'Az elutasítás indoklását az e-mailben és a fellebbezési oldalon („Üzenet az előző fellebbezésed elbírálásáról”) látod. Ha új információval tudsz szolgálni, ugyanott új fellebbezést nyújthatsz be.',
            ],
            'billing-during-suspension' => [
                'question' => 'Mi lesz az előfizetésemmel a felfüggesztés alatt?',
                'answer' => 'Amíg a felfüggesztés tart, az előfizetésed számlázása szünetel, nem terhelünk. Ha a fellebbezésedet elutasítjuk, vagy a felfüggesztés :suspension_cancel_days napnál tovább tart elbírálás alatt álló fellebbezés nélkül, az előfizetésedet lemondjuk; a már kifizetett időszak díját ilyenkor nem térítjük vissza. A vásárlástól számított :withdrawal_days napon belül a törvényi elállási jogod a felfüggesztés alatt is megmarad („Elállás indítása”).',
            ],
        ],
    ],

    'legal' => [
        'title' => 'Jogi dokumentumok és adatvédelem',
        'items' => [
            'where-documents' => [
                'question' => 'Hol olvashatom el az ÁSZF-et és az Adatkezelési Nyilatkozatot?',
                'answer' => 'Az oldal alján lévő <strong>„Jogi dokumentumok”</strong> linken, a rád vonatkozó (országod, illetve régiód szerinti) aktuális változatban. A szolgáltató adatait az <strong>„Impresszum”</strong> linken találod.',
            ],
            'accept-again' => [
                'question' => 'Miért kéri újra a nyilatkozatok elfogadását?',
                'answer' => 'Ha az Adatkezelési Nyilatkozatnak vagy az Általános Szerződési Feltételeknek új változata jelenik meg, a további használathoz el kell fogadnod. Olvasd el őket, majd kattints a <strong>„Nyilatkozat(ok) Elfogadása”</strong> gombra. A marketing hozzájárulás továbbra is önkéntes.',
            ],
            'acceptance-history' => [
                'question' => 'Hol látom, mit és mikor fogadtam el?',
                'answer' => 'Bejelentkezve az oldal alján lévő <strong>„Jogi dokumentumok”</strong> oldalon az <strong>„Elfogadott nyilatkozataim”</strong> kártyán, vagy a <strong>„Fiókom”</strong> oldal <strong>„Jogi nyilatkozatok”</strong> részén. A naplóban látod a dátumot, a dokumentumot, a verziót, az országot, a nyelvet és az IP-címet - a marketing hozzájárulás visszavonása is itt szerepel. Ugyanez az <strong>„Adataim letöltése”</strong> fájlban is benne van.',
            ],
            'withdraw-marketing' => [
                'question' => 'Hogyan vonhatom vissza a marketing hozzájárulásomat?',
                'answer' => 'Kattints a nevedre, nyisd meg a <strong>„Fiókom”</strong> oldalt, és a <strong>„Marketing hozzájárulás”</strong> kártyán kattints a <strong>„Hozzájárulás visszavonása”</strong> gombra. A visszavonás azonnal érvényes, bekerül az elfogadott nyilatkozataid naplójába, és nem érinti a fiókodat vagy a szolgáltatás használatát. Ugyanitt később újra hozzájárulhatsz a <strong>„Hozzájárulok”</strong> gombbal. A kártya csak akkor látszik, ha az országodra van közzétett marketing nyilatkozat.',
            ],
            'data-sharing' => [
                'question' => 'Továbbadjátok az adataimat?',
                'answer' => 'Nem adjuk el az adataidat. A szolgáltatás működtetéséhez szerződött adatfeldolgozókat veszünk igénybe (például a kártyás fizetéshez a Stripe-ot, a számlázáshoz egy számlázó szolgáltatót, az SMS-ek kézbesítéséhez az Amazon Web Services-t). A Google-től és a Facebooktól csak az azonosítódat és az e-mail címedet kapjuk meg, és a nevedben sosem posztolunk. Részletek az Adatkezelési Nyilatkozatban.',
            ],
            'gdpr-rights' => [
                'question' => 'Hogyan élhetek az adatvédelmi jogaimmal?',
                'answer' => '<ul><li><strong>Hozzáférés, adathordozhatóság:</strong> „Adataim letöltése” a Fiókom oldalon.</li><li><strong>Helyesbítés:</strong> a Profil és a Fiókom oldalon, illetve amit ott nem tudsz módosítani, azt a Hibabejelentésen keresztül.</li><li><strong>Törlés:</strong> „Fiók törlése” a Fiókom oldalon.</li><li><strong>Tiltakozás, korlátozás, egyéb kérés:</strong> írj nekünk a Hibabejelentés oldalon.</li></ul>A részleteket az Adatkezelési Nyilatkozat tartalmazza.',
            ],
        ],
    ],

    'support' => [
        'title' => 'Hibabejelentés és ügyfélszolgálat',
        'items' => [
            'how-to-report-issue' => [
                'question' => 'Hogyan jelezhetek egy hibát vagy problémát?',
                'answer' => 'Kattints az oldal alján a <strong>„Hibabejelentés”</strong> linkre, és válaszd ki, melyik részt érinti a problémád. Előbb a kapcsolódó gyakori kérdéseket mutatjuk; ha nem segítettek, bejelentkezve (ha elérhető) megkérdezheted az AI-asszisztenst, vagy kitöltheted az űrlapot: tárgy (nem kötelező) és a probléma részletes leírása (legfeljebb 4000 karakter), majd <strong>„Hibabejelentés elküldése”</strong>.',
            ],
            'report-as-guest' => [
                'question' => 'Bejelentkezés nélkül is írhatok nektek?',
                'answer' => 'Igen, de csak regisztrációval, fiókaktiválással és bejelentkezéssel kapcsolatos (vagy „Egyéb”) problémát jelezhetsz, és meg kell adnod az e-mail címedet, hogy válaszolhassunk. Minden más témához lépj be.',
            ],
            'ai-assistant' => [
                'question' => 'Mit tud az AI-asszisztens?',
                'answer' => 'A választott témában rövid, gyakorlati segítséget ad, és azon a nyelven válaszol, amelyen írsz. A fiókodon nem tud módosítani, és visszatérítést sem tud adni - ilyenkor írj nekünk. Néhány (:ai_questions_before_email) kérdés után megjelenik az <strong>„Inkább írok emailt”</strong> gomb; a beszélgetést ilyenkor a bejelentésedhez csatoljuk, így nem kell mindent újra leírnod.',
            ],
            'my-tickets' => [
                'question' => 'Hol látom a bejelentéseimet és a válaszokat?',
                'answer' => 'Kattints a nevedre, majd az <strong>„Észrevételeim/Panaszaim”</strong> menüpontra. Itt látod a bejelentéseid állapotát („Új”, „Megválaszolva”, „Lezárva”), és megnyitva a válaszunkat is. A válaszról e-mailt is küldünk.',
            ],
            'response-time' => [
                'question' => 'Mennyi idő alatt kapok választ?',
                'answer' => 'Igyekszünk minden bejelentésre a lehető leghamarabb válaszolni. Amint válaszoltunk, e-mailt kapsz, és a válasz az „Észrevételeim/Panaszaim” oldalon is megjelenik.',
            ],
            'report-limit' => [
                'question' => 'Miért nem tudok újabb bejelentést küldeni?',
                'answer' => 'Visszaélések elleni védelemből óránként legfeljebb 5 bejelentés küldhető. Várj egy kicsit, vagy írd le az összes problémát egyetlen bejelentésben.',
            ],
            'report-language' => [
                'question' => 'Milyen nyelven írhatok?',
                'answer' => 'Bármelyik támogatott nyelven (magyar, angol, német, francia, spanyol) írhatsz, és a válaszról szóló e-mailt is a te nyelveden küldjük.',
            ],
            'error-page' => [
                'question' => '„Váratlan szerverhiba történt” oldalt kaptam. Mit tegyek?',
                'answer' => 'A hibáról automatikusan értesülünk. Próbáld újra később. Ha szeretnéd, hogy szóljunk, amikor kijavítottuk, kattints a hibaoldalon az <strong>„Értesítést kérek a hiba javításáról”</strong> gombra. A feliratkozásaidat és a hibák állapotát („Hibajavítás folyamatban”, „Hiba javítva”) a nevedre kattintva a <strong>„Saját hiba értesítéseim”</strong> oldalon követheted.',
            ],
            'complaint' => [
                'question' => 'Hogyan tehetek panaszt?',
                'answer' => 'A <strong>„Hibabejelentés”</strong> oldalon írd le részletesen a panaszodat (a legmegfelelőbb kategóriában), és válaszolunk. A beküldött panaszaidat az <strong>„Észrevételeim/Panaszaim”</strong> oldalon követheted. A szolgáltató elérhetőségeit az <strong>„Impresszum”</strong> oldalon találod.',
            ],
        ],
    ],
];
