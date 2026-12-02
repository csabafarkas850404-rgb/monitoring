<?php

/**
 * A GYIK induló tartalma magyarul - ez a mesterpéldány: a kategóriák és a
 * kérdések sorrendjét, valamint a kulcsokat ez a fájl adja, a többi nyelvi
 * fájlnak (en, de, fr, es, ar) pontosan ugyanezeket a kulcsokat kell
 * tartalmaznia (lásd Database\Seeders\FaqSeeder, Tests\Feature\FaqSeederTest).
 *
 * A ":placeholder" alakú értékeket a seeder a futáskori konfigurációból tölti
 * ki (pl. :radius_km, :chat_ttl_minutes, :limit_free) - így a szöveg mindig az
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
                'answer' => 'Ez egy ismerkedési alkalmazás: a <strong>Felfedezés</strong> oldalon azokat a felhasználókat mutatjuk, akik a közeledben (:radius_km km-es körzetben) vannak. Ha két ember kölcsönösen lájkolja egymást, létrejön a <strong>match</strong>, és ettől kezdve üzenhetnek egymásnak. Akivel személyesen találkoztál, azzal QR-kóddal is azonnal összekapcsolódhatsz.',
            ],
            'is-it-free' => [
                'question' => 'Ingyenes a használat?',
                'answer' => 'Igen, a regisztráció és az alapfunkciók ingyenesek. Az ingyenes (Free) csomaggal havonta :limit_free lájkot adhatsz le. Ha ennél többre van szükséged, választhatsz fizetős csomagot (Standard, Premium vagy Platinum) - ezek nagyobb vagy korlátlan havi keretet, a Platinum pedig kézi helyzetválasztást is ad. Az árakat a saját pénznemedben a nevedre kattintva, az <strong>„Előfizetéseim”</strong> oldal <strong>„Csomagok megtekintése”</strong> gombjával éred el.',
            ],
            'minimum-age' => [
                'question' => 'Hány évesen használhatom az oldalt?',
                'answer' => 'Csak nagykorúak regisztrálhatnak. A korhatár alapesetben :min_age év, de néhány országban vagy államban magasabb (például 19 vagy 21 év) - a regisztrációkor a kiválasztott ország szabálya alapján ellenőrizzük. Ha kiskorúnak tűnő felhasználóval találkozol, jelentsd be a „Kiskorú felhasználó” indokkal: az ilyen bejelentés azonnal korlátozza a fiókot, amíg meg nem vizsgáljuk.',
            ],
            'devices' => [
                'question' => 'Milyen eszközön és böngészőben működik?',
                'answer' => 'Az oldal böngészőben működik, számítógépen, tableten és mobilon is. Egy modern böngésző (Chrome, Firefox, Safari, Edge) friss verzióját ajánljuk, bekapcsolt JavaScripttel és sütikkel. A helyzetmegosztáshoz és a push értesítésekhez a böngésző engedélye is kell - ezt az első bekapcsoláskor kéri.',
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
            'required-data' => [
                'question' => 'Milyen adatokat kell megadnom?',
                'answer' => 'A regisztrációhoz: becenév, születési dátum, e-mail cím, jelszó (e-mailes regisztrációnál) és ország. Utána a profil kitöltésénél a nemed megadása kötelező, a „Kit keresel?” beállítás és a profilkép nem kötelező. Más felhasználók csak a becenevedet és a profilképedet látják.',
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
            'after-registration' => [
                'question' => 'Mi a teendőm a regisztráció után?',
                'answer' => '<ol><li>Erősítsd meg az e-mail címedet a kiküldött levélben lévő linkkel (:verify_link_minutes percig érvényes).</li><li>Töltsd ki a profilodat - a nemed megadása kötelező, enélkül a többi oldal nem érhető el.</li><li>Kapcsold be a helyzetmegosztást, hogy a <strong>Felfedezés</strong> oldalon lásd a közeledben lévőket, és ők is lássanak téged.</li></ol>',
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
            'complete-profile-first' => [
                'question' => 'Miért irányít mindig a Profil oldalra?',
                'answer' => 'Az oldal használatához előbb ki kell töltened a profilodat: legalább a nemedet meg kell adnod, és a <strong>„Mentés”</strong> gombbal el kell mentened. Amíg ez nincs meg, minden más oldal ide irányít vissza.',
            ],
            'what-others-see' => [
                'question' => 'Mit látnak rólam a többiek?',
                'answer' => 'A Felfedezésben, a Matchek között és az Üzenetekben a becenevedet és a profilképedet (vagy az illusztrált avatarodat). A matcheid ezen felül azt is látják, hogy épp online vagy-e. Az e-mail címedet, a telefonszámodat, a születési dátumodat, a nemedet és a pontos helyzetedet senki sem látja.',
            ],
            'change-nickname' => [
                'question' => 'Hogyan változtathatom meg a becenevemet?',
                'answer' => 'Kattints a nevedre, majd a <strong>„Profilom”</strong> menüpontra, írd át a <strong>„Becenév”</strong> mezőt, és kattints a <strong>„Mentés”</strong> gombra. Bármikor módosíthatod; a matcheid az új nevet látják.',
            ],
            'upload-photo' => [
                'question' => 'Hogyan tölthetek fel profilképet?',
                'answer' => 'A <strong>„Profilom”</strong> oldal <strong>„Profilkép”</strong> részén húzz be egy képet, vagy kattints a tallózáshoz. A <strong>„Nagyítás”</strong> csúszkával és a kép mozgatásával állítsd be a kör alakú kivágást, majd kattints a <strong>„Mentés”</strong> gombra. Elfogadott formátumok: JPG, PNG, GIF, BMP, WEBP és AVIF, legfeljebb 8 MB és 2048 × 2048 pixel.',
            ],
            'photo-upload-failed' => [
                'question' => '„Nem sikerült feltölteni a képet.” Mi lehet a gond?',
                'answer' => '<ul><li>A kép túl nagy: legfeljebb 8 MB és 2048 × 2048 pixel lehet - kicsinyítsd le, vagy készíts róla képernyőképet.</li><li>A formátum nem támogatott (például az iPhone HEIC képei): mentsd el JPG-ként.</li><li>Rövid idő alatt túl sok képet töltöttél fel: várj néhány percet.</li></ul>',
            ],
            'illustrated-avatar' => [
                'question' => 'Választhatok fénykép helyett illusztrált avatart?',
                'answer' => 'Igen. A <strong>„Profilom”</strong> oldalon a <strong>„...vagy válassz egy illusztrált avatart”</strong> résznél a „Férfiak” és „Nők” fülön, a „Klasszikus” és „Pajkos” csoportokból választhatsz - egy kattintással beállítja.',
            ],
            'remove-photo' => [
                'question' => 'Törölhetem a profilképemet?',
                'answer' => 'Igen. A <strong>„Profilom”</strong> oldalon a profilkép alatt kattints a <strong>„Profilkép eltávolítása”</strong> gombra, és erősítsd meg. A feltöltött képet a tárhelyről is töröljük, és helyette a neved kezdőbetűje jelenik meg. Ha csak cserélni szeretnéd, tölts fel új képet vagy válassz illusztrált avatart - a régi képet ilyenkor is töröljük.',
            ],
            'photo-rules' => [
                'question' => 'Milyen képet tölthetek fel?',
                'answer' => 'Csak saját magadról készült, vállalható képet. Tilos a meztelenséget, erőszakot vagy sértő tartalmat ábrázoló kép, valamint más ember fényképe. Az ilyen profilokat a felhasználók bejelenthetik, és a szabályszegés a fiók felfüggesztésével járhat.',
            ],
            'change-gender' => [
                'question' => 'Megváltoztathatom a nememet a profilban?',
                'answer' => 'A nemet a profil első kitöltésekor egyszer lehet megadni, utána a felületen nem módosítható. Ha tévesen adtad meg, írj nekünk a <strong>„Hibabejelentés”</strong> oldalon a „Profil” kategóriában.',
            ],
            'looking-for' => [
                'question' => 'Mire való a „Kit keresel?” beállítás?',
                'answer' => 'Itt adhatod meg, kiket szeretnél látni: „Férfit”, „Nőt” vagy „Bárkit”. A szűrés kölcsönös: csak olyanokat mutatunk, akiknek a neme megfelel a te beállításodnak, és akiknek a beállítása a te nemedet is elfogadja. „Nincs megadva” esetén a te oldaladról nem szűrünk. Bármikor módosíthatod, a Felfedezés a következő betöltéskor már az új beállítással működik.',
            ],
            'change-birthdate' => [
                'question' => 'Megváltoztathatom a születési dátumomat?',
                'answer' => 'Nem, a születési dátum a regisztráció után nem módosítható. Ha elírtad, írj nekünk a <strong>„Hibabejelentés”</strong> oldalon a „Profil” kategóriában.',
            ],
            'profile-not-saved' => [
                'question' => 'Nem menti a profilomat. Mi a hiba?',
                'answer' => 'Nézd meg a mezők alatt megjelenő hibaüzeneteket: a becenév kötelező, és első kitöltéskor a nem is. Ha az oldal sokáig nyitva volt, előfordulhat, hogy a munkamenet lejárt - ilyenkor frissítsd az oldalt, és mentsd újra.',
            ],
        ],
    ],

    'location' => [
        'title' => 'Helyzetmegosztás',
        'items' => [
            'why-share' => [
                'question' => 'Miért kell megosztanom a helyzetemet?',
                'answer' => 'A <strong>Felfedezés</strong> a tárolt helyzetedtől számított :radius_km km-es körzetben mutat ismerkedő-jelölteket. Tárolt helyzet nélkül a Felfedezés üres marad („Oszd meg a helyzeted, hogy lásd a közeledben lévőket.”), és te sem jelensz meg mások Felfedezésében. A meglévő matcheidhez és üzeneteidhez nem kell helyzetmegosztás.',
            ],
            'how-to-enable' => [
                'question' => 'Hogyan kapcsolom be a helyzetmegosztást?',
                'answer' => 'Kattints a nevedre, majd az <strong>„Értesítések és helyzetmegosztás”</strong> menüpontra, és kapcsold be a <strong>„Helyzet megosztása”</strong> kapcsolót - vagy a Felfedezés oldalon kattints a <strong>„Helyzet megosztása”</strong> gombra. A böngésző ilyenkor engedélyt kér: válaszd az „Engedélyezés” lehetőséget.',
            ],
            'who-sees-location' => [
                'question' => 'Ki látja a pontos helyzetemet?',
                'answer' => 'Senki. A helyzetedet kizárólag a szerveren használjuk arra, hogy kiszámoljuk, kik vannak a körzetedben. A többiek sem a helyzetedet, sem a tőled mért távolságot nem látják.',
            ],
            'update-frequency' => [
                'question' => 'Milyen gyakran frissül a helyzetem?',
                'answer' => 'Amíg az oldal nyitva van a böngésződben és a megosztás be van kapcsolva, kb. :location_interval_minutes percenként ellenőrizzük, és csak akkor mentjük el, ha legalább 1 km-t mozdultál (helyben maradva naponta egyszer frissítjük az időpontját). Ha az oldal be van zárva, nem követjük a helyzetedet.',
            ],
            'per-device' => [
                'question' => 'Minden eszközön külön be kell kapcsolnom?',
                'answer' => 'Igen, a helyzetmegosztás beállítását böngészőnként tároljuk, ezért minden eszközön (és böngészőben) külön kell bekapcsolnod és engedélyezned.',
            ],
            'browser-blocked' => [
                'question' => '„A böngésződben le van tiltva a helyzet-hozzáférés.” Mit tegyek?',
                'answer' => 'Korábban megtagadtad az engedélyt. Kattints a címsor melletti lakat (vagy beállítások) ikonra, a webhely-beállításoknál engedélyezd a helyhozzáférést, majd töltsd újra az oldalt. Telefonon azt is ellenőrizd, hogy a készülék helymeghatározása be van-e kapcsolva, és a böngésző hozzáférhet-e.',
            ],
            'browser-unsupported' => [
                'question' => '„A böngésződ nem támogatja a helyzet-megosztást.” Mit tegyek?',
                'answer' => 'Használj egy modern böngészőt (Chrome, Firefox, Safari, Edge) friss verzióban. A helymeghatározás csak biztonságos (https://) kapcsolaton működik.',
            ],
            'turn-off' => [
                'question' => 'Mi történik, ha kikapcsolom a helyzetmegosztást?',
                'answer' => 'A tárolt helyzetedet azonnal töröljük (a kézzel beállított Platinum-helyzetet is): kikerülsz mások Felfedezéséből, és a te Felfedezésed is üres lesz. A meglévő matcheid és beszélgetéseid megmaradnak. A böngésző helyhozzáférési engedélye ettől megmarad - ha azt is vissza szeretnéd vonni, a címsor melletti lakat ikonnál teheted meg.',
            ],
            'not-visible-after-break' => [
                'question' => 'Régóta nem használtam az oldalt. Miért nem látnak a többiek?',
                'answer' => 'Akinek a helyzete :location_max_age_days napnál régebben frissült, az kimarad a Felfedezésből. Nyisd meg az oldalt bekapcsolt helyzetmegosztással - a következő frissítéssel újra megjelensz.',
            ],
            'inaccurate-location' => [
                'question' => 'Pontatlan a helyzetem. Miért?',
                'answer' => 'A helyzetet a böngésződ határozza meg (GPS, Wi-Fi vagy hálózat alapján). Számítógépen ez akár több kilométert is tévedhet. VPN használata torzíthatja. Telefonon kapcsold be a pontos helymeghatározást, és engedélyezd a böngészőnek.',
            ],
            'manual-location' => [
                'question' => 'Megadhatom kézzel, hol vagyok (például utazás előtt)?',
                'answer' => 'Platinum csomaggal igen: az <strong>„Értesítések és helyzetmegosztás”</strong> oldal <strong>„Helyzet módosítása”</strong> részén válassz országot, keress rá a városra, válaszd ki, majd kattints a <strong>„Helyzet beállítása”</strong> gombra. Ettől kezdve a Felfedezés és a matchelés a választott várostól számítja a :radius_km km-es körzetet, és a többiek is ott látnak. A <strong>„Vissza a valódi helyzetemhez”</strong> gombbal bármikor visszaállhatsz. Más csomaggal a <strong>„Csomagok megtekintése”</strong> gomb látszik.',
            ],
            'manual-location-after-platinum' => [
                'question' => 'Mi lesz a kézzel beállított helyzetemmel, ha lejár a Platinum csomagom?',
                'answer' => 'A következő helyzetfrissítéskor automatikusan a valódi helyzeted lép érvénybe. A <strong>„Vissza a valódi helyzetemhez”</strong> gomb csomagtól függetlenül mindig elérhető.',
            ],
            'city-not-listed' => [
                'question' => 'Nem találom a városomat a kézi helyzet listájában.',
                'answer' => 'A listában csak a nagyobb városok szerepelnek. Válaszd a hozzád legközelebbi nagyobb várost - a Felfedezés úgyis :radius_km km-es körzetben keres.',
            ],
        ],
    ],

    'discover' => [
        'title' => 'Felfedezés',
        'items' => [
            'how-it-works' => [
                'question' => 'Hogyan működik a Felfedezés?',
                'answer' => 'A <strong>Felfedezés</strong> oldalon a közeledben lévő felhasználók kártyáit látod (becenév és profilkép). Ha rákattintasz egy kártyára (szívecske), lájkolod az illetőt, és a kártya eltűnik. Ha ő korábban már téged is lájkolt, azonnal létrejön a match („Új match!”); ha még nem, a „Lájkoltad!” üzenetet látod, és a match akkor jön létre, amikor ő is lájkol téged.',
            ],
            'who-appears' => [
                'question' => 'Kiket mutat a Felfedezés?',
                'answer' => 'Azokat, akik:<ul><li>a tárolt helyzetedtől :radius_km km-en belül vannak, és az elmúlt :location_max_age_days napban frissült a helyzetük,</li><li>kitöltötték a profiljukat,</li><li>kölcsönösen megfelelnek egymás „Kit keresel?” beállításának,</li><li>nincsenek felfüggesztve.</li></ul>Nem jelennek meg, akikkel már matcheltél, akiket már lájkoltál, és akikkel bármelyikőtök letiltotta a másikat. A sorrend véletlenszerű, egyszerre legfeljebb :discover_max_candidates profilt töltünk be.',
            ],
            'empty-list' => [
                'question' => '„Nincs több felfedezhető profil.” Miért üres a lista?',
                'answer' => 'Valószínűleg mindenkit lájkoltál már, aki a körzetedben megfelel a feltételeknek, vagy épp kevés felhasználó van a közeledben. Ellenőrizd a „Kit keresel?” beállításodat, nézz vissza később (új felhasználók folyamatosan érkeznek), Platinum csomaggal pedig egy másik városból is kereshetsz.',
            ],
            'location-required' => [
                'question' => '„Oszd meg a helyzeted, hogy lásd a közeledben lévőket.” Mit tegyek?',
                'answer' => 'Nincs tárolt helyzeted. Kattints az alatta lévő <strong>„Helyzet megosztása”</strong> gombra, és engedélyezd a böngészőben a helyhozzáférést. Ha hibaüzenetet kapsz, olvasd el a „Helyzetmegosztás” részt.',
            ],
            'undo-like' => [
                'question' => 'Visszavonhatom a lájkomat?',
                'answer' => 'Nem, a lájk nem vonható vissza. Ha a másik fél nem viszonozza, a lájk :like_ttl_days nap után lejár, és utána újra megjelenhettek egymásnak. Ha már létrejött a match, a Matchek oldalon leválaszthatod vagy letilthatod az illetőt.',
            ],
            'skip-profile' => [
                'question' => 'Hogyan léphetek tovább valakin, aki nem tetszik?',
                'answer' => 'Egyszerűen ne kattints rá. Nincs külön „nem tetszik” gomb, és a másik fél semmit sem tud meg erről. Az oldal újratöltésekor véletlenszerű sorrendben kapsz jelölteket.',
            ],
            'who-liked-me' => [
                'question' => 'Megtudhatom, ki lájkolt engem?',
                'answer' => 'Nem. A lájkok titkosak - csak akkor értesültök, ha kölcsönös, vagyis létrejön a match.',
            ],
            'like-notification' => [
                'question' => 'Értesül a másik, ha lájkolom?',
                'answer' => 'Nem, a lájkról nem kap értesítést. Csak a match létrejöttekor értesítjük: aki korábban lájkolt, az értesítést kap (a harang ikonnál és push értesítésben, ha bekapcsolta), aki pedig a matchet létrehozta, azonnal látja az „Új match!” üzenetet.',
            ],
            'monthly-limit' => [
                'question' => '„Elérted a havi maximális match limitet.” Mit jelent?',
                'answer' => 'A havi keret a leadott lájkokat számolja: minden új lájk egy egységet használ el, akkor is, ha nem lesz belőle match (egy QR-meghívó elfogadása is egy egység). A keret csomagonként: Free :limit_free, Standard :limit_standard, Premium :limit_premium, Platinum korlátlan. A számláló minden naptári hónap elején nullázódik; nagyobb csomagra váltva az új keret azonnal érvényes.',
            ],
            'cannot-match' => [
                'question' => '„Nem hozható létre match ezzel a felhasználóval.” Miért?',
                'answer' => 'Az illető időközben kikerülhetett a körzetedből, megváltozhatott a beállítása, letilthatta valamelyikőtök a másikat, vagy a fiókja korlátozás alatt áll. Adatvédelmi okból a pontos okot nem áruljuk el. Töltsd újra az oldalt a friss listáért.',
            ],
            'same-person-again' => [
                'question' => 'Miért látok újra valakit, akit már lájkoltam vagy akivel matcheltem?',
                'answer' => 'Két oka lehet: a viszonzatlan lájkod :like_ttl_days nap után lejárt, vagy a köztetek lévő matchet valamelyikőtök leválasztotta - ilyenkor újra megjelenhettek egymás Felfedezésében.',
            ],
            'filters' => [
                'question' => 'Szűrhetek életkor vagy távolság szerint?',
                'answer' => 'Jelenleg nem. A körzet mindenkinek :radius_km km, a nem szerinti szűrést pedig a Profil oldalon a „Kit keresel?” beállítással adhatod meg.',
            ],
            'new-candidates' => [
                'question' => 'Hogyan kapok új jelölteket?',
                'answer' => 'Töltsd újra a Felfedezés oldalt: minden betöltéskor friss, véletlenszerű listát kapsz a körzetedben elérhető, még nem lájkolt felhasználókból.',
            ],
        ],
    ],

    'matches' => [
        'title' => 'Matchek',
        'items' => [
            'what-is-match' => [
                'question' => 'Mi az a match?',
                'answer' => 'A match akkor jön létre, ha két felhasználó kölcsönösen lájkolja egymást a Felfedezésben, vagy ha valaki elfogadja a másik QR-meghívóját. Ezután üzenetet küldhettek egymásnak.',
            ],
            'where-are-matches' => [
                'question' => 'Hol látom a matcheimet?',
                'answer' => 'A <strong>„Matchek”</strong> menüpontban: az újakat „Új” címke jelöli. Az <strong>„Üzenetek”</strong> oldal felső sávjában azok a matcheid látszanak, akikkel még nem beszélgettél, a bal oldali listában pedig a folyamatban lévő beszélgetések.',
            ],
            'new-match-notification' => [
                'question' => 'Honnan tudom, hogy új matchem van?',
                'answer' => 'Ha te lájkoltál előbb, értesítést kapsz a harang ikonnál (és push értesítést, ha bekapcsoltad). Ha a te lájkod hozta létre a matchet, azonnal megjelenik az „Új match!” üzenet. A Matchek oldalon az új matcheket „Új” címke jelöli.',
            ],
            'unmatch' => [
                'question' => 'Hogyan szüntethetek meg egy matchet?',
                'answer' => 'A <strong>„Matchek”</strong> oldalon nyisd meg a kártya menüjét, és válaszd a <strong>„Leválasztás”</strong> lehetőséget, majd erősítsd meg. A match és a teljes beszélgetésetek mindkettőtöknél törlődik, és nem tudtok többé üzenni egymásnak. Később a Felfedezésben újra találkozhattok; ha ezt sem szeretnéd, válaszd a <strong>„Letiltás”</strong> lehetőséget.',
            ],
            'unmatch-vs-block' => [
                'question' => 'Mi a különbség a leválasztás és a letiltás között?',
                'answer' => '<ul><li><strong>Leválasztás:</strong> megszűnik a match, és törlődik a beszélgetés, de később újra lájkolhatjátok egymást.</li><li><strong>Letiltás:</strong> ugyanez, és ezen felül többé nem jelentek meg egymás Felfedezésében, nem matchelhettek és nem üzenhettek egymásnak - mindkét irányban.</li></ul>A másik felet egyik esetben sem értesítjük külön.',
            ],
            'match-disappeared' => [
                'question' => 'Eltűnt egy matchem. Mi történt?',
                'answer' => 'A másik fél leválasztotta vagy letiltotta a matcheteket, törölte a fiókját, vagy a fiókját felfüggesztettük. Adatvédelmi okból nem áruljuk el, melyik történt. A beszélgetés ilyenkor nem állítható vissza.',
            ],
            'match-limit' => [
                'question' => 'Van korlátja a matchek számának?',
                'answer' => 'A matchek számának nincs korlátja, a havi keret a leadott lájkokra (és a QR-meghívók elfogadására) vonatkozik. A Matchek és az Üzenetek oldal a legutóbbi aktivitás szerinti legfrissebb :max_listed_matches matchet listázza.',
            ],
            'rematch' => [
                'question' => 'Újra matchelhetünk egy leválasztás után?',
                'answer' => 'Igen, ha mindketten újra lájkoljátok egymást a Felfedezésben (és a körzetetekben vagytok). A korábbi beszélgetés ilyenkor sem jön vissza. Letiltás után erre nincs lehetőség.',
            ],
        ],
    ],

    'chat' => [
        'title' => 'Üzenetek',
        'items' => [
            'who-can-message' => [
                'question' => 'Kinek írhatok üzenetet?',
                'answer' => 'Csak a matcheidnek. Ha nincs match köztetek (vagy valamelyikőtök letiltotta a másikat), nem küldhettek egymásnak üzenetet.',
            ],
            'start-conversation' => [
                'question' => 'Hogyan kezdhetek beszélgetést?',
                'answer' => 'Nyisd meg az <strong>„Üzenetek”</strong> oldalt, és a felső sávban kattints arra a matchedre, akivel még nem beszélgettél. Írd be az üzenetet („Írj üzenetet...”), majd kattints a <strong>„Küldés”</strong> gombra, vagy nyomj Entert.',
            ],
            'messages-disappeared' => [
                'question' => 'Miért tűntek el az üzeneteim?',
                'answer' => 'Az üzenetek a magánszféra védelmében az elküldésük után :chat_ttl_minutes perccel automatikusan törlődnek - ilyenkor a beszélgetéslistában „Az üzenetek lejártak” felirat látszik. A beszélgetés akkor is törlődik, ha valamelyikőtök leválasztja vagy letiltja a másikat. A törölt üzenetek nem állíthatók vissza.',
            ],
            'save-messages' => [
                'question' => 'Elmenthetem a beszélgetést?',
                'answer' => 'Külön mentés funkció nincs. Az <strong>„Adataim letöltése”</strong> (Fiókom oldal) a letöltés pillanatában még meglévő üzeneteidet is tartalmazza, de az üzenetek :chat_ttl_minutes perc után amúgy is törlődnek.',
            ],
            'message-length' => [
                'question' => 'Milyen hosszú lehet egy üzenet, és küldhetek képet?',
                'answer' => 'Egy üzenet legfeljebb 2000 karakter lehet. Az emoji gombbal hangulatjeleket is beszúrhatsz. Képet, fájlt vagy hangüzenetet jelenleg nem lehet küldeni.',
            ],
            'cannot-send' => [
                'question' => '„Nem sikerült elküldeni az üzenetet.” Mit tegyek?',
                'answer' => 'Ellenőrizd az internetkapcsolatodat, és töltsd újra az oldalt. Ha a hiba azt írja, hogy nem vagytok matchelve, vagy hogy valamelyikőtök letiltotta a másikat, akkor a match időközben megszűnt - ilyenkor nem küldhető több üzenet.',
            ],
            'read-receipts' => [
                'question' => 'Látja a másik, hogy elolvastam az üzenetét?',
                'answer' => 'Nem, olvasási visszaigazolást nem mutatunk. Az olvasatlan üzenetek számát csak te látod a saját oldaladon; egy beszélgetés megnyitásakor az abban lévő üzenetek olvasottá válnak.',
            ],
            'unread-badge' => [
                'question' => 'Mit jelent a szám az Üzenetek menüpont mellett?',
                'answer' => 'Az olvasatlan üzeneteid számát. Amikor megnyitod az adott beszélgetést, a szám csökken.',
            ],
            'online-status' => [
                'question' => 'Mit jelent az „Online” és az „Offline” jelzés?',
                'answer' => 'Az „Online” azt jelenti, hogy a matched épp nyitva tartja az oldalt valamelyik böngészőben (bármelyik oldalon); a bezárás után néhány percen belül vált „Offline”-ra. Az állapotodat csak a matcheid látják, és nem lehet elrejteni. Ha egy matchednél egyik jelzés sem látszik, akkor az állapota nem ismert - például mert egy másik földrajzi régióban (pl. Európán kívül) használja az alkalmazást, vagy mert a valós idejű szolgáltatás épp nem érhető el.',
            ],
            'realtime-unavailable' => [
                'question' => '„A real-time szolgáltatás jelenleg nem elérhető.” Mit jelent?',
                'answer' => 'Átmenetileg nem érhető el az azonnali üzenetkézbesítés. Az üzenetek ilyenkor is elküldhetők és megérkeznek, csak a lista nem azonnal, hanem kb. 20 másodpercenként frissül, és az online állapot sem látszik. Általában magától helyreáll - később töltsd újra az oldalt.',
            ],
            'new-message-notification' => [
                'question' => 'Kapok értesítést az új üzenetekről, ha nem vagyok az oldalon?',
                'answer' => 'Igen, ha bekapcsoltad a push értesítéseket (<strong>„Értesítések és helyzetmegosztás”</strong> oldal, vagy az Üzenetek oldalon az <strong>„Értesítések engedélyezése”</strong> gomb). Egy beszélgetésről legfeljebb :push_coalesce_seconds másodpercenként küldünk egy értesítést, hogy ne árasszunk el. Az új üzenetek nem a harang ikonnál, hanem az Üzenetek menüpont melletti számnál jelennek meg.',
            ],
            'older-messages' => [
                'question' => 'Hogyan látom a korábbi üzeneteket egy beszélgetésben?',
                'answer' => 'Görgess felfelé a beszélgetésben - a korábbi üzenetek automatikusan betöltődnek. Csak a még nem lejárt (:chat_ttl_minutes percnél frissebb) üzenetek érhetők el.',
            ],
            'report-from-chat' => [
                'question' => 'Hogyan jelenthetek vagy tilthatok le valakit egy beszélgetésből?',
                'answer' => 'A beszélgetés fejlécében nyisd meg a beszélgetés menüjét, és válaszd a <strong>„Bejelentés”</strong> vagy a <strong>„Letiltás”</strong> lehetőséget. Részletek a „Biztonság: letiltás és bejelentés” részben.',
            ],
        ],
    ],

    'notifications' => [
        'title' => 'Értesítések',
        'items' => [
            'bell' => [
                'question' => 'Mit mutat a harang ikon?',
                'answer' => 'Az olvasatlan értesítéseidet: az új matcheket és a csapatunktól érkező üzeneteket. Egy értesítésre kattintva megnyílik a hozzá tartozó oldal, az <strong>„Összes megjelölése olvasottként”</strong> gombbal pedig egyszerre mindet olvasottá teheted. Az új chatüzenetek nem itt, hanem az Üzenetek menüpont melletti számnál jelennek meg.',
            ],
            'read-notifications' => [
                'question' => 'Hol találom a már elolvasott értesítéseket?',
                'answer' => 'Az elolvasott értesítéseket nem őrizzük meg: amint megnyitsz egy értesítést (vagy az <strong>„Összes megjelölése olvasottként”</strong> gombra kattintasz), töröljük. Az olvasatlan értesítések :notification_ttl_days nap után automatikusan törlődnek. Az új matcheidet a <strong>„Matchek”</strong> oldalon mindig megtalálod.',
            ],
            'enable-push' => [
                'question' => 'Hogyan kapcsolhatom be a push értesítéseket?',
                'answer' => 'Kattints a nevedre, majd az <strong>„Értesítések és helyzetmegosztás”</strong> menüpontra, és kapcsold be a <strong>„Push értesítések”</strong> kapcsolót; a böngésző engedélyt kér - válaszd az „Engedélyezés” lehetőséget. Az Üzenetek oldalon az <strong>„Értesítések engedélyezése”</strong> gomb ugyanezt teszi. A beállítás böngészőnként érvényes, minden eszközön külön kell bekapcsolni.',
            ],
            'push-content' => [
                'question' => 'Miről kapok push értesítést?',
                'answer' => 'Új üzenetről (beszélgetésenként legfeljebb :push_coalesce_seconds másodpercenként egyről), új matchről és a csapatunk üzeneteiről - akkor, amikor épp nincs nyitva az oldal. Ha nyitva van, az újdonságokat azonnal az oldalon látod, ilyenkor nem küldünk push értesítést.',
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
                'answer' => 'Az <strong>„Értesítések és helyzetmegosztás”</strong> oldalon a <strong>„Push értesítések”</strong> kapcsolóval: utána nem küldünk több push értesítést erre az eszközre. A böngésző engedélye ettől megmarad - ha azt is vissza szeretnéd vonni, a címsor melletti lakat ikonnál teheted meg. Ha a böngészőben tiltod le az értesítéseket, a kapcsoló ezt automatikusan követi.',
            ],
            'emails' => [
                'question' => 'Milyen e-maileket küldtök?',
                'answer' => 'Csak a fiókoddal kapcsolatos leveleket: e-mail megerősítés, belépési link, jelszó-visszaállítás, e-mail cím módosítás, megerősítő kódok, fizetési problémák és a fizetés megerősítése, számlák, elállás visszaigazolása, válasz a hibabejelentésedre, bejelentésed eredménye, felfüggesztés és fellebbezési döntés. Ezek nem kapcsolhatók ki. Reklámlevelet csak a külön marketing hozzájárulásod esetén küldhetünk. A marketing hozzájárulásodat a <strong>„Fiókom”</strong> oldalon bármikor visszavonhatod.',
            ],
        ],
    ],

    'qr' => [
        'title' => 'Meghívás QR-kóddal',
        'items' => [
            'what-is-qr' => [
                'question' => 'Mire jó a QR-kódos meghívás?',
                'answer' => 'Ha személyesen találkozol valakivel, megmutathatod neki a QR-kódodat: ha beolvassa és elfogadja, azonnal matchet alkottok - a Felfedezésre, a távolságra és a „Kit keresel?” beállításra nincs szükség.',
            ],
            'generate-qr' => [
                'question' => 'Hogyan hozhatok létre QR-kódot?',
                'answer' => 'Kattints a nevedre, majd a <strong>„Meghívás QR kóddal”</strong> menüpontra. Itt látod, hány kódot hozhatsz még létre ma és ebben a hónapban; az <strong>„Igen, kérem a QR kódot”</strong> gombra megjelenik a kód. A másik fél a telefonja kamerájával olvassa be.',
            ],
            'accept-qr' => [
                'question' => 'Hogyan fogadhatok el egy QR-meghívót?',
                'answer' => 'Olvasd be a kódot a telefonod kamerájával, és nyisd meg a linket. Ha nem vagy bejelentkezve, előbb lépj be vagy regisztrálj - utána visszaviszünk a meghívóhoz. Kattints az <strong>„Elfogadom”</strong> gombra: a match létrejön, és a Matchek oldalra kerülsz.',
            ],
            'qr-validity' => [
                'question' => 'Meddig érvényes egy QR-kód?',
                'answer' => '60 percig, és csak egyszer fogadható el. Az <strong>„Új QR-kód generálása”</strong> gombbal újat hozhatsz létre - ez is felhasznál egyet a keretedből.',
            ],
            'qr-limits' => [
                'question' => 'Hány QR-kódot hozhatok létre?',
                'answer' => 'Csomagonként:<ul><li>Free: naponta :qr_daily_free, havonta :qr_monthly_free,</li><li>Standard: naponta :qr_daily_standard, havonta :qr_monthly_standard,</li><li>Premium: naponta :qr_daily_premium, havonta :qr_monthly_premium,</li><li>Platinum: naponta :qr_daily_platinum, havonta korlátlan.</li></ul>Minden létrehozott kód (az újragenerált is) beleszámít. A napi keret éjfélkor, a havi a hónap első napján nullázódik.',
            ],
            'qr-invalid' => [
                'question' => '„A QR-kód érvénytelen, vagy már lejárt/felhasználták.” Mit tegyek?',
                'answer' => 'A kód lejárt (60 perc után), már valaki elfogadta, vagy a meghívó újat generált helyette. Kérd meg, hogy hozzon létre egy új kódot.',
            ],
            'own-qr' => [
                'question' => '„Ez a saját QR-kódod.” Mit jelent?',
                'answer' => 'A saját meghívódat olvastad be - ezt annak kell megmutatnod, akivel kapcsolódni szeretnél. A saját meghívó nem fogadható el.',
            ],
            'qr-counts-to-limit' => [
                'question' => 'Beleszámít a QR-meghívó elfogadása a havi keretembe?',
                'answer' => 'Igen, az elfogadó fél havi keretéből egy egységet használ (ugyanabból, amelyből a lájkok is). Ha a kereted elfogyott, a meghívót addig nem tudod elfogadni, amíg a keret új hónapban nem nullázódik, vagy nagyobb csomagra nem váltasz.',
            ],
            'already-connected' => [
                'question' => '„Ezzel a felhasználóval már korábban összekapcsolódtatok.” Mit jelent?',
                'answer' => 'Már van köztetek match, ezért nincs mit elfogadni - keresd meg őt a Matchek vagy az Üzenetek oldalon.',
            ],
            'cannot-connect' => [
                'question' => '„Nem hozható létre kapcsolat ezzel a felhasználóval.” Miért?',
                'answer' => 'Valamelyikőtök letiltotta a másikat, vagy valamelyik fiók korlátozás alatt áll. Adatvédelmi okból a pontos okot nem áruljuk el.',
            ],
        ],
    ],

    'safety' => [
        'title' => 'Biztonság: letiltás és bejelentés',
        'items' => [
            'how-to-block' => [
                'question' => 'Hogyan tilthatok le valakit?',
                'answer' => 'A <strong>„Matchek”</strong> oldalon a kártya menüjében, vagy egy beszélgetés menüjében válaszd a <strong>„Letiltás”</strong> lehetőséget, és erősítsd meg.',
            ],
            'block-effects' => [
                'question' => 'Mi történik, ha letiltok valakit?',
                'answer' => 'Megszűnik a matchetek, törlődik a beszélgetésetek, és többé nem tudtok üzenni egymásnak, nem jelentek meg egymás Felfedezésében, és nem matchelhettek újra - mindkét irányban. Az online állapotodat sem látja tovább. Külön értesítést nem kap a letiltásról. A letiltást később a <strong>„Fiókom”</strong> oldal <strong>„Letiltott felhasználók”</strong> részén oldhatod fel.',
            ],
            'unblock' => [
                'question' => 'Visszavonhatom a letiltást?',
                'answer' => 'Igen. Kattints a nevedre, nyisd meg a <strong>„Fiókom”</strong> oldalt, és a <strong>„Letiltott felhasználók”</strong> kártyán kattints a <strong>„Letiltott felhasználók kezelése”</strong> gombra. A listában az illető mellett a <strong>„Letiltás feloldása”</strong> gombbal oldhatod fel a letiltást. Utána újra megjelenhettek egymás Felfedezésében, de a korábbi match és beszélgetés nem áll vissza.',
            ],
            'how-to-report' => [
                'question' => 'Hogyan jelenthetek be valakit?',
                'answer' => 'A <strong>„Matchek”</strong> oldalon a kártya menüjében a <strong>„Jelentés”</strong>, vagy egy beszélgetés menüjében a <strong>„Bejelentés”</strong> lehetőséggel. Válaszd ki az okot (Spam, Zaklatás, Hamis profil, Nem megfelelő tartalom, Kiskorú felhasználó, Egyéb), ha szeretnéd, írd le röviden, mi történt (legfeljebb 2000 karakter), majd kattints a <strong>„Bejelentés küldése”</strong> gombra.',
            ],
            'who-can-be-reported' => [
                'question' => 'Kit jelenthetek be?',
                'answer' => 'Akivel matchet alkottok, vagy aki a környékeden lévő felhasználóként megjelenhet neked. Más esetben a „Csak olyan felhasználót jelenthetsz be, akivel matchelted egymást, vagy aki a környékeden van.” üzenetet kapod.',
            ],
            'after-report' => [
                'question' => 'Mi történik a bejelentésem után?',
                'answer' => 'A moderátoraink megvizsgálják. Hogy akkor is legyen bizonyíték, ha az üzenetek közben automatikusan törlődnek, a bejelentéskor a köztetek lévő legutóbbi (legfeljebb :evidence_limit) üzenetet elmentjük a vizsgálathoz. A vizsgálat eredményéről e-mailt kapsz: vagy intézkedtünk az érintettel szemben, vagy nem találtunk szabályszegést.',
            ],
            'is-report-anonymous' => [
                'question' => 'Megtudja a bejelentett, hogy én jelentettem?',
                'answer' => 'Nem. A bejelentő kilétét nem áruljuk el; egy esetleges felfüggesztésnél az érintett csak a bejelentés okának kategóriáját látja.',
            ],
            'block-after-report' => [
                'question' => 'A bejelentés le is tiltja az illetőt?',
                'answer' => 'Nem, a bejelentés nem jár automatikus letiltással. Ha nem szeretnél vele kapcsolatban maradni, tiltsd le külön is.',
            ],
            'when-reported' => [
                'question' => 'Mi történik, ha engem jelentenek be?',
                'answer' => 'A bejelentést a moderátoraink megvizsgálják. Ha :auto_restrict_days napon belül legalább :auto_restrict_reporters különböző felhasználó jelent be, vagy valaki kiskorúság miatt jelent be, a fiókod a vizsgálat idejére automatikusan korlátozás alá kerül: nem adhatsz új lájkot és nem jöhet létre új match, de a meglévő beszélgetéseid működnek. Ha a bejelentés alaptalan, a korlátozás megszűnik; szabályszegés esetén a fiókod felfüggeszthetjük - erről e-mailt kapsz.',
            ],
            'safety-tips' => [
                'question' => 'Milyen biztonsági tanácsokat érdemes betartani?',
                'answer' => '<ul><li>Soha ne adj meg senkinek jelszót, belépési linket vagy kódot - mi sem kérünk ilyet.</li><li>Ne küldj pénzt vagy ajándékkártyát olyannak, akit csak online ismersz.</li><li>Az első találkozót nyilvános helyen tartsd, és szólj egy ismerősödnek, hová mész.</li><li>Ne ossz meg korán személyes adatokat (lakcím, munkahely).</li><li>Gyanús viselkedést jelents be, és tiltsd le az illetőt.</li></ul>',
            ],
            'in-danger' => [
                'question' => 'Mit tegyek, ha veszélyben érzem magam?',
                'answer' => 'Közvetlen veszély esetén azonnal hívd a 112-es segélyhívó számot. Utána jelentsd be és tiltsd le az érintett felhasználót, hogy megvizsgálhassuk az esetet.',
            ],
            'scam-suspicion' => [
                'question' => 'Mit tegyek, ha hamis profilt vagy csalót gyanítok?',
                'answer' => 'Jelentsd be a „Hamis profil” vagy a „Spam” indokkal, és tiltsd le. Soha ne küldj pénzt, és ne kattints gyanús linkekre, amiket egy ismeretlen küld.',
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
                'answer' => 'A <strong>„Fiókom”</strong> oldalon az <strong>„Adataim letöltése”</strong> gombbal egy JSON fájlt kapsz a fiókodhoz tárolt adatokról: profil, bejelentkezési módok, elfogadott jogi nyilatkozatok, számlázási adatok, számlák, előfizetések, fizetési előzmények, matchek és a még meglévő üzenetek, valamint a leadott lájkok. Óránként legfeljebb 3 alkalommal kérhető.',
            ],
            'delete-account' => [
                'question' => 'Hogyan törölhetem a fiókomat?',
                'answer' => 'A <strong>„Fiókom”</strong> oldal alján, a <strong>„Veszélyzóna”</strong> részen kattints a <strong>„Fiók törlése”</strong> gombra, olvasd el a tájékoztatót, pipáld be, hogy megértetted, és erősítsd meg (ehhez kérhetjük a jelszavadat vagy egy e-mailes kódot). A személyes adataid (név, e-mail cím, telefonszám, profil, kép, helyzet) törlődnek vagy anonimizálódnak, a matcheid, üzeneteid és lájkjaid törlődnek, és többé nem tudsz belépni. A törlés nem vonható vissza.',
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
            'pause-account' => [
                'question' => 'Szüneteltethetem a fiókomat törlés helyett?',
                'answer' => 'Külön szüneteltetés nincs, de hasonló eredményt érsz el, ha kikapcsolod a helyzetmegosztást (így kikerülsz mások Felfedezéséből), kikapcsolod a push értesítéseket, és lemondod az előfizetésedet. A fiókod és a matcheid így megmaradnak.',
            ],
        ],
    ],

    'subscription' => [
        'title' => 'Csomagok és előfizetés',
        'items' => [
            'plans' => [
                'question' => 'Milyen csomagok vannak, és mit tudnak?',
                'answer' => '<ul><li><strong>Free</strong> (ingyenes): havonta :limit_free lájk, QR-meghívó naponta :qr_daily_free, havonta :qr_monthly_free.</li><li><strong>Standard:</strong> havonta :limit_standard lájk, QR-meghívó naponta :qr_daily_standard, havonta :qr_monthly_standard.</li><li><strong>Premium:</strong> havonta :limit_premium lájk, QR-meghívó naponta :qr_daily_premium, havonta :qr_monthly_premium.</li><li><strong>Platinum:</strong> korlátlan lájk, QR-meghívó naponta :qr_daily_platinum, havonta korlátlan, és kézi helyzetválasztás (más városból is kereshetsz).</li></ul>Az aktuális havidíjakat a saját pénznemedben a Csomagok oldalon látod.',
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
                'answer' => 'Visszakerülsz a Free csomag kereteire. A matcheid és a beszélgetéseid megmaradnak. Ha Platinummal kézi helyzetet használtál, a következő helyzetfrissítéskor a valódi helyzeted lép érvénybe.',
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
                'answer' => 'Csak a fellebbezési oldalt éred el: itt fellebbezést nyújthatsz be, kijelentkezhetsz, és ha jogosult vagy, elállhatsz az előfizetésedtől. A felfüggesztés alatt nem jelensz meg mások Felfedezésében, és nem jöhet létre veled új match.',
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
            'restricted' => [
                'question' => 'Nem tudok új lájkot adni („Nem hozható létre match ezzel a felhasználóval”), de a régi beszélgetéseim működnek. Miért?',
                'answer' => 'Valószínűleg a fiókod ideiglenes korlátozás alatt áll, mert bejelentések érkeztek rád, és ezeket még vizsgáljuk. Ez idő alatt nem jöhet létre új match, a meglévő beszélgetéseid viszont működnek. Ha a bejelentések alaptalannak bizonyulnak, a korlátozás magától megszűnik.',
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
            'what-data' => [
                'question' => 'Milyen adatokat tároltok rólam?',
                'answer' => 'A regisztrációs és profiladataidat (becenév, e-mail cím, születési dátum, nem, preferencia, profilkép, esetleg telefonszám), a helyzetedet (ha megosztod), a matcheidet, a lájkjaidat, a még le nem járt üzeneteidet, a jogi elfogadásaidat, valamint vásárlás esetén a számlázási és fizetési adataidat. A pontos listát az <strong>„Adataim letöltése”</strong> fájlban, a részleteket az Adatkezelési Nyilatkozatban találod.',
            ],
            'data-sharing' => [
                'question' => 'Továbbadjátok az adataimat?',
                'answer' => 'Nem adjuk el az adataidat. A szolgáltatás működtetéséhez szerződött adatfeldolgozókat veszünk igénybe (például a kártyás fizetéshez a Stripe-ot, a számlázáshoz egy számlázó szolgáltatót, az SMS-ek kézbesítéséhez az Amazon Web Services-t). A Google-től és a Facebooktól csak az azonosítódat és az e-mail címedet kapjuk meg, és a nevedben sosem posztolunk. Részletek az Adatkezelési Nyilatkozatban.',
            ],
            'gdpr-rights' => [
                'question' => 'Hogyan élhetek az adatvédelmi jogaimmal?',
                'answer' => '<ul><li><strong>Hozzáférés, adathordozhatóság:</strong> „Adataim letöltése” a Fiókom oldalon.</li><li><strong>Helyesbítés:</strong> a Profil és a Fiókom oldalon, illetve amit ott nem tudsz módosítani, azt a Hibabejelentésen keresztül.</li><li><strong>Törlés:</strong> „Fiók törlése” a Fiókom oldalon.</li><li><strong>Tiltakozás, korlátozás, egyéb kérés:</strong> írj nekünk a Hibabejelentés oldalon.</li></ul>A részleteket az Adatkezelési Nyilatkozat tartalmazza.',
            ],
            'message-privacy' => [
                'question' => 'Ki látja az üzeneteimet?',
                'answer' => 'Csak te és a beszélgetőpartnered. Az üzenetek :chat_ttl_minutes perc után automatikusan törlődnek. Kivétel: ha valamelyikőtök bejelenti a másikat, a bejelentéskor a legutóbbi (legfeljebb :evidence_limit) üzenetet elmentjük a moderátorok számára.',
            ],
        ],
    ],

    'travel' => [
        'title' => 'Utazás és régióváltás',
        'items' => [
            'temporary-or-permanent' => [
                'question' => 'Külföldön vagyok, és azt kérdezi, ideiglenesen vagy tartósan tartózkodom-e itt. Mit válasszak?',
                'answer' => 'A jogi dokumentumok régiónként eltérhetnek, ezért kérdezzük. Ha csak utazol, válaszd az <strong>„Ideiglenesen tartózkodom.”</strong> lehetőséget: továbbra is a saját régiód dokumentumai érvényesek, és hazatérve ez automatikusan visszaáll. Ha végleg ide költöztél, válaszd a <strong>„Tartós tartózkodási helyem.”</strong> lehetőséget - ilyenkor az itteni dokumentumok vonatkoznak rád, és lehet, hogy el kell fogadnod őket.',
            ],
            'region-blocked' => [
                'question' => '„Ez a régió átmenetileg nem elérhető.” Mit jelent?',
                'answer' => 'Az alkalmazás földrajzi régiónként (például Európában és Amerikában) külön szervereken fut. Ha a fiókod a valóságban lehetségesnél gyorsabban vált régiót, óvatosságból az új régióból :region_cooldown_minutes percig korlátozzuk a hozzáférést (a legutóbbi váltástól számítva). Az oldalon látod, mikortól használhatod; addig az előző régiódban korlátozás nélkül használhatod. Gyakran VPN okozza - kapcsold ki.',
            ],
            'vpn' => [
                'question' => 'Használhatok VPN-t?',
                'answer' => 'Nem tiltjuk, de nem ajánljuk: a VPN miatt rossz országot érzékelhetünk, ami felesleges régiós kérdéseket, más jogi dokumentumokat és pénznemet, ideiglenes régiós korlátozást, valamint pontatlan helyzetet okozhat.',
            ],
            'discover-abroad' => [
                'question' => 'Kiket mutat a Felfedezés utazás közben?',
                'answer' => 'Bekapcsolt helyzetmegosztás mellett a jelenlegi helyzeted :radius_km km-es körzetében lévőket. Platinum csomaggal utazás előtt kézzel is beállíthatod a célvárost az <strong>„Értesítések és helyzetmegosztás”</strong> oldal <strong>„Helyzet módosítása”</strong> részén.',
            ],
            'chat-other-region' => [
                'question' => 'Beszélgethetek olyan matchemmel, aki másik régióban van?',
                'answer' => 'Igen, az üzenetek ilyenkor is megérkeznek. Az online állapota viszont nem mindig látszik.',
            ],
            'currency-abroad' => [
                'question' => 'Külföldön más pénznemben látom az árakat. Miért?',
                'answer' => 'Amíg nincs megadott számlázási címed, a pénznemet a jelenlegi tartózkodási helyed alapján választjuk. Ha a számlázási adataidat elmented, attól kezdve a számlázási címed országa határozza meg.',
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
