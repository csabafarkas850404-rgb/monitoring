<?php

// Az admin "Útmutatók" oldalai (App\Http\Controllers\Admin\
// AdminGuideController) - a 'guides' kulcsai a route paraméterei
// (admin/guides/{guide}). Szakaszonként: 'items' (lépések/pontok, sorrendben),
// opcionális 'code' (másolható kódrészlet) és 'note' (kiemelt figyelmeztetés).

return [
    'guides' => [
        'first-steps' => [
            'title' => 'Első lépések kirakás után',
            'icon' => 'bi-rocket-takeoff',
            'summary' => 'Mit kell az adminnak beállítania az első éles kirakás után, mielőtt a felhasználók regisztrálhatnak.',
            'intro' => 'Az első éles kirakáskor a rendszer automatikusan létrehozza a kezdő Superadmin fiókot (config/auth.php initial_admin). Az alábbi lépéseket ebben a sorrendben érdemes elvégezni, mielőtt valódi forgalmat engedsz a rendszerre.',
            'sections' => [
                [
                    'title' => '1. Belépés és a fiók védelme',
                    'items' => [
                        'Lépj be a kezdő admin email címével: a "Belépés Google-lel" gombbal (az email már ellenőrzöttként van rögzítve), vagy az "Elfelejtett jelszó" linkkel állíts be jelszót. Ha az INITIAL_ADMIN_PASSWORD env be volt állítva, azzal is beléphetsz.',
                        'Ha az MFA be van kapcsolva, a belépés után a rendszer kéri a második faktort. Állítsd be a Google Authenticatort (Fiók → Kétlépcsős azonosítás); az email kód tartaléknak jó.',
                        'Töltsd ki a profilodat (legalább a nemet), mert enélkül a rendszer minden oldalról a profiloldalra irányít.',
                        'Ha INITIAL_ADMIN_PASSWORD-öt használtál, belépés után változtasd meg a jelszót, és töröld az env-ből.',
                    ],
                ],
                [
                    'title' => '2. Jogi régiók és országok',
                    'items' => [
                        'Admin → Jogi megfelelőség → Régiók: vegyél fel legalább egy régiót (pl. név: "Európai Unió", kód: EU). A régió határozza meg, melyik ÁSZF-verzió vonatkozik a felhasználóra.',
                        'Admin → Jogi megfelelőség → Országok: vedd fel azokat az országokat, ahonnan regisztrálni lehet (pl. HU), és rendeld őket a régióhoz. Az országkód a Cloudflare által küldött X-Country-Code fejléc értéke (ISO 3166-1 alpha-2).',
                        'Az ország felvétele után a rendszer egyszer rákérdez a saját alapértelmezett régiódra is - válaszd ki.',
                    ],
                ],
                [
                    'title' => '3. Jogi dokumentumok feltöltése és publikálása',
                    'items' => [
                        'Admin → Jogi megfelelőség → Dokumentumok. A típusok: adatkezelési tájékoztató (privacy_policy, minden régióra egy közös), ÁSZF (terms, régiónként külön) és opcionálisan marketing hozzájárulás (marketing_consent).',
                        'Hozz létre egy új verziót (piszkozat), és töltsd ki országonként a címet és a tartalmat a szövegszerkesztőben.',
                        'Nyomd meg a "Publikál" gombot. A rendszer ekkor országonként S3-ra tölti fel a dokumentumot (ehhez működő AWS kulcs/S3 bucket kell - ha a feltöltés hibázik, a dokumentum publikálatlan marad, és hibaüzenetet kapsz). Innentől a regisztrációnál ezt kell elfogadni, a már regisztrált felhasználók pedig a következő oldalbetöltéskor egy elfogadó oldalt (checkpoint) kapnak.',
                        'Az elfogadás módja a LEGAL_COMPLIANCE_ACCEPTANCE_MODE env-ben állítható: "checkboxes" (kötelező pipák) vagy "implicit" (tájékoztató szöveg a gomb mellett).',
                    ],
                    'note' => 'Publikálás előtt ellenőriztesd a szövegeket jogásszal. Egy módosításhoz új verziót kell kiadni, amit minden felhasználónak újra el kell fogadnia - ezért csak véglegesített szöveget publikálj.',
                ],
                [
                    'title' => '4. Tartalom és támogatás',
                    'items' => [
                        'Admin → GYIK szerkesztése: töltsd fel a gyakori kérdéseket kategóriánként; ezek jelennek meg a hibabejelentő oldalon a support chatbot előtt.',
                        'Ellenőrizd, hogy a MAIL_ERROR_ADDRESSES be van-e állítva: ide mennek a hibariasztások, a napi üzemeltetési összefoglaló és az AI keret-riasztás.',
                    ],
                ],
                [
                    'title' => '5. Fizetés és belépés ellenőrzése',
                    'items' => [
                        'Admin → Teszt → Stripe fizetés: futtass le egy tesztfizetést, és nézd meg, hogy a webhook feldolgozta-e (Tranzakciók, Külső API napló).',
                        'Admin → Teszt → Social login: ellenőrizd a Google és a Facebook belépést az éles domainen (a visszairányítási URL-eknek a providereknél is az éles domainre kell mutatniuk).',
                        'Nézd meg a Számla egyeztetés oldalt: a Billingo számlák létrejönnek-e a fizetésekhez.',
                    ],
                ],
                [
                    'title' => '6. Monitorozás és további adminok',
                    'items' => [
                        'Admin → AWS monitorozás: állítsd be az AWS_MONITORING_* env változókat és a csak-olvasó IAM jogot (lásd az oldal Beállítás kártyáját).',
                        'Admin → AI token használat: állítsd be a havi keretet (AI_MONTHLY_TOKEN_BUDGET).',
                        'További adminokat az Admin → Felhasználók oldalon, a szerepkör módosításával hozhatsz létre (Superadmin, felhasználó-admin vagy számlázási admin). Mindegyikükre vonatkozik az MFA.',
                    ],
                ],
                [
                    'title' => '7. Élesítés előtti utolsó lépések',
                    'items' => [
                        'Ha a teszteléshez be volt állítva a Basic Auth (TESTING_BASIC_AUTH_USER/PASSWORD secretek), töröld, és deployolj újra.',
                        'Állítsd be a Cloudflare-t és az engedélyezett országokat (lásd az "Országok megnyitása" útmutatót).',
                        'Nézd át a /admin/docs/deploy-production ellenőrzőlistáját.',
                    ],
                ],
            ],
        ],

        'countries' => [
            'title' => 'Országok megnyitása (Cloudflare)',
            'icon' => 'bi-globe-europe-africa',
            'summary' => 'Hogyan engedélyezd a rendszert további országokra: Cloudflare ország-szűrés, ország-fejléc, jogi dokumentumok, árak és adózás.',
            'intro' => 'A rendszer az országot a Cloudflare által minden kéréshez hozzáadott X-Country-Code fejlécből ismeri (config/legal-compliance.php). Ebből dől el, melyik jogi dokumentumot kell elfogadni, milyen pénznemben jelennek meg az árak, és hogy a látogató egyáltalán beléphet-e. Egy új ország megnyitása ezért két részből áll: a Cloudflare beállításából és az alkalmazás beállításából.',
            'sections' => [
                [
                    'title' => '1. Cloudflare alapbeállítás (egyszeri)',
                    'items' => [
                        'Hozz létre egy Cloudflare zónát a domainhez, és delegáld a domain névszervereit a Cloudflare-re (a regisztrátornál).',
                        'A DNS-ben az alkalmazás rekordja legyen "Proxied" (narancs felhő). Csak így megy át a forgalom a Cloudflare-en, és csak így kerül bele az ország-fejléc.',
                        'SSL/TLS mód: Full (strict).',
                        'A booker-infra repóban van előkészített Terraform (cloudflare.tf, enable_cloudflare=false alapból). A ruleset-schemát alkalmazás előtt vesd össze a Cloudflare provider aktuális dokumentációjával.',
                    ],
                ],
                [
                    'title' => '2. Az X-Country-Code fejléc beállítása',
                    'items' => [
                        'Rules → Transform Rules → Modify Request Header → Create rule.',
                        'Feltétel: minden bejövő kérés (All incoming requests).',
                        'Művelet: Set dynamic, fejléc neve X-Country-Code, értéke az alábbi kifejezés.',
                        'Opcionálisan ugyanebben a szabályban egy második fejléc: X-Region-Code = ip.src.subdivision_1_iso_code. Ezzel az USA-ban és Kanadában államonként ellenőrizhető a nagykorúság (config/adult-age.php); nélküle az ország legszigorúbb korhatára érvényes (USA: 21, Kanada: 19).',
                    ],
                    'code' => 'ip.src.country',
                    'note' => 'A fejléc nélkül az alkalmazás minden látogatót a config/legal-compliance.php test_country_code értékének (HU) tekint. Élesítés előtt ellenőrizd, hogy a fejléc tényleg megérkezik (pl. egy külföldi VPN-nel a /payment oldalon más pénznem jelenik meg).',
                ],
                [
                    'title' => '3. Az origin lezárása (kötelező biztonsági lépés)',
                    'items' => [
                        'Az AWS load balancer security groupja CSAK a Cloudflare IP-tartományaiból fogadjon HTTPS forgalmat (https://www.cloudflare.com/ips/). Különben bárki megkerülheti a Cloudflare-t, és saját maga küldhet hamis X-Country-Code fejlécet, így kijátszhatja az ország-szűrést és a jogi dokumentum-választást.',
                        'Opcionálisan kapcsold be az Authenticated Origin Pulls-t is (kliens-tanúsítvány a Cloudflare és az origin között).',
                    ],
                ],
                [
                    'title' => '4. Engedélyezett országok szűrése (WAF)',
                    'items' => [
                        'Security → WAF → Custom rules → Create rule, művelet: Block (vagy Managed Challenge, ha a határesetekben a látogató ellenőrzés után továbbengedhető).',
                        'A kifejezés a nem engedélyezett országokat blokkolja, de átengedi a Stripe webhookot (a Stripe szerverei az USA-ból hívnak) és az ellenőrzött keresőrobotokat (SEO).',
                        'Új ország megnyitásakor csak az országkódot kell a listához adni (pl. {"HU" "AT" "DE"}).',
                    ],
                    'code' => '(not ip.src.country in {"HU"} and not http.request.uri.path eq "/stripe/webhook" and not cf.client.bot)',
                    'note' => 'Ha külföldről is adminisztrálsz, vedd fel a saját IP-címedet kivételként (and not ip.src in {...}), vagy védd az /admin útvonalat Cloudflare Access-szel - különben utazás közben kizárod magad.',
                ],
                [
                    'title' => '5. Az ország felvétele az alkalmazásban',
                    'items' => [
                        'Admin → Jogi megfelelőség → Országok: vedd fel az országot, és rendeld a megfelelő régióhoz. EU-s országnál ez általában a meglévő EU régió; EU-n kívül (pl. USA) érdemes új régiót létrehozni saját ÁSZF-fel.',
                        'Admin → Jogi megfelelőség → Dokumentumok: az új országhoz töltsd ki a dokumentumok országonkénti szövegét (az ország nyelvén), és publikálj egy új verziót, ha a meglévő nem fedi le az országot.',
                        'Árak: a config/pricing.php currency_by_country listájában rendeld az országot pénznemhez, és a Stripe Dashboardon a Price-okhoz add hozzá az adott pénznemet (Add another currency). Enélkül a Price alap pénzneme jelenik meg.',
                        'Adózás: kapcsold be a Stripe Tax-et, és vidd fel az adó-regisztrációkat (EU: OSS; USA: államonkénti nexus; Ausztrália: GST). Azt, hogy külföldi vevőnél a Billingo-számla megfelelő-e, egyeztesd a könyvelővel.',
                        'Nyelv: a felület jelenleg hu, en, de, fr, es és ar nyelven érhető el. Új nyelvhez a lang/ könyvtárban új fordítás kell.',
                    ],
                ],
                [
                    'title' => '6. Jogi és üzleti ellenőrzés',
                    'items' => [
                        'Az adott ország társkereső-szolgáltatásokra vonatkozó szabályai (korhatár, adatvédelem, fogyasztóvédelem, elállási jog) - egyeztess jogásszal.',
                        'Ügyfélszolgálat: a GYIK-et és a support válaszokat az ország nyelvén is elő kell készíteni.',
                        'Ha az ország másik AWS régióból lesz kiszolgálva (pl. US), a deploymentnek saját APP_REGION-je van (config/region-guard.php); a régiók közötti chat a region-guard Redis-kapcsolatain keresztül működik.',
                        'A teljes teendőlista (üzlet, jog, adó, kód, infra): Dokumentáció → "Új ország meglévő régióban", illetve új régiónál "Új régió indítása".',
                    ],
                ],
                [
                    'title' => '7. Tesztelés',
                    'items' => [
                        'Egy VPN-nel, az adott országból nézd meg: a blokkolás/átengedés működik, a helyes pénznem jelenik meg a /payment oldalon, és a regisztrációnál a helyes jogi dokumentumokat kell elfogadni.',
                        'A Cloudflare Security → Events oldalán látod a blokkolt kéréseket; ha legitim forgalmat blokkol, finomítsd a szabályt.',
                    ],
                ],
            ],
        ],

        'advertising' => [
            'title' => 'Reklámozás (Google, Facebook)',
            'icon' => 'bi-megaphone',
            'summary' => 'Hogyan hirdesd az alkalmazást a Google Ads-ben és a Meta (Facebook, Instagram) felületein, mire figyelj társkereső hirdetésnél.',
            'intro' => 'A társkereső szolgáltatások hirdetése mindkét platformon korlátozott kategória: külön szabályok vonatkoznak rájuk, és a Metán előzetes engedély is kell. A szabályok gyakran változnak, ezért kampányindítás előtt mindig nézd meg a platform aktuális irányelveit.',
            'sections' => [
                [
                    'title' => '1. Előkészítés (mindkét platformhoz)',
                    'items' => [
                        'Céloldal: a hirdetés egy gyors, mobilra optimalizált oldalra vigyen, egyértelmű regisztrációs gombbal. Az ÁSZF-nek és az adatkezelési tájékoztatónak elérhetőnek kell lennie.',
                        'Konverziómérés: a rendszer már küld GA4 eseményt a regisztrációról ("sign_up") és a sikeres fizetésről ("purchase"); ezeket kell a hirdetési felületeken konverzióként használni.',
                        'Süti-hozzájárulás: az EGT-ben a Google Consent Mode v2 és a Meta Pixel is csak a felhasználó hozzájárulása után mérhet. A meglévő süti-banner jelenleg nem küld Consent Mode jelzést a Google-nek - a hirdetések indítása előtt ezt be kell kötni (fejlesztési feladat).',
                        'UTM paraméterek: minden hirdetési linkre tegyél utm_source, utm_medium és utm_campaign paramétert, hogy a GA4-ben szétválaszthatók legyenek a kampányok.',
                        'Célzás: csak azokat az országokat célozd, amelyek a Cloudflare-ben engedélyezve vannak, és amelyekhez van publikált jogi dokumentum.',
                    ],
                ],
                [
                    'title' => '2. Google Ads',
                    'items' => [
                        'Hozz létre Google Ads fiókot, és végezd el a hirdető-ellenőrzést (Advertiser verification).',
                        'Kapcsold össze a GA4 property-t a Google Ads fiókkal, és importáld a "sign_up" és a "purchase" eseményt konverzióként (a "purchase" legyen az elsődleges).',
                        'Szabályok: a társkereső hirdetések a "Dating and companionship" korlátozott kategóriába esnek. Kiskorúakat célozni tilos, szexuális tartalom nem lehet, és egyes országokban további korlátozások vannak.',
                        'Kampánytípusok: kezdésnek egy Search kampány a márkanévre és a szándékot jelző kulcsszavakra (pl. "társkereső [város]"), mellé egy Performance Max vagy Demand Gen kampány képes/videós kreatívokkal.',
                        'Költségkeret: kezdj kicsiben (pl. napi 5-10 ezer Ft kampányonként). 2-3 hét tanulási idő után a regisztrációnkénti és a fizetésenkénti költség (CPA) alapján skálázz.',
                        'Ha lesz mobilalkalmazás, az App kampányok külön csatornát adnak (telepítésre optimalizálva).',
                    ],
                ],
                [
                    'title' => '3. Meta (Facebook, Instagram)',
                    'items' => [
                        'Hozz létre Meta Business Portfoliót és hirdetési fiókot, és hitelesítsd a domaint (Business Settings → Brand Safety → Domains).',
                        'A társkereső hirdetésekhez a Metán előzetes írásos engedély kell ("Dating" irányelv): a Meta hirdetési irányelvei között található jelentkezési űrlapon kérvényezd. Engedély nélkül a hirdetéseket elutasítják, és a fiókot is korlátozhatják.',
                        'Mérés: a Meta Pixel és a Conversions API jelenleg nincs beépítve az alkalmazásba. Ez fejlesztést igényel (hozzájárulás-kezeléssel együtt); addig a kampány csak kattintásra vagy UTM-alapú GA4 mérésre optimalizálható.',
                        'Célzás: 18+ korosztály, az engedélyezett országok. A Meta a társkereső hirdetéseknél korlátozhatja a részletes célzást; ilyenkor a széles célzás és a jó kreatív a kulcs.',
                        'Kreatívok: rövid, függőleges videók (Reels, Stories) és valódi, hozzájárulással használt képek. Szexuális utalás, "kattints és randizz ma" jellegű ígéret és álprofilnak tűnő kép nem lehet.',
                        'Kampánycél: kezdésnek Leads vagy Traffic, mérés beépítése után Sales/Conversions a regisztrációra vagy a fizetésre.',
                    ],
                ],
                [
                    'title' => '4. Mérés és optimalizálás',
                    'items' => [
                        'Kövesd hetente: megjelenés → kattintás (CTR), kattintás → regisztráció, regisztráció → fizetés, és a CPA csatornánként.',
                        'Egyszerre egy dolgot tesztelj (kreatív, célcsoport vagy céloldal), különben nem derül ki, mi hozta a változást.',
                        'Nézd a Napi statisztika és a Tranzakciók admin oldalakat is: a hirdetési felület által mért konverziók és a valódi fizetések között eltérés lehet.',
                        'Egy nagyobb kampány előtt nézd meg az AWS monitorozás oldalt és az ott leírt kapacitás-teendőket, hogy a megugró forgalmat a rendszer is bírja.',
                    ],
                ],
                [
                    'title' => '5. Jogi szempontok',
                    'items' => [
                        'A hirdetésben tett ígéreteknek (pl. ingyenes regisztráció, árak) egyezniük kell az ÁSZF-fel és a tényleges árakkal.',
                        'Marketing emailt csak marketing hozzájárulással (marketing_consent dokumentum) küldj.',
                        'A felhasználói képeket és történeteket csak kifejezett, írásos hozzájárulással használd hirdetésben.',
                    ],
                ],
            ],
        ],
    ],
];
