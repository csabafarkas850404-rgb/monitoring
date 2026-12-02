<?php

// Az /admin/aws-monitoring felület szövegei és a szervertípusonkénti
// üzemeltetési útmutató - a 'components' kulcsai megegyeznek a
// config/aws-monitoring.php komponens-kulcsaival. Az AI tanácsadó (App\
// Services\AwsInfraAdvisorService) is ebből a (magyar) útmutatóból kapja a
// háttértudást. A terhelhetőségi számok irányszámok - terheléses teszt
// nélkül nem garanciák.

return [
    'title' => 'AWS monitorozás',
    'refresh' => 'Frissítés',
    'fetched_at' => 'Frissítve: :time',
    'cache_note' => 'Az adatok :seconds másodpercig gyorsítótárazva vannak; a CloudWatch 1-5 perces késéssel frissül.',
    'trend_note' => 'Utolsó :hours óra, :minutes perces periódusok',
    'latest' => 'Aktuális',
    'peak' => 'Csúcs',
    'thresholds' => 'Figyelmeztetés: :warning, kritikus: :critical',
    'thresholds_below' => 'Figyelmeztetés alatta: :warning, kritikus alatta: :critical',
    'ecs_tasks' => 'Futó taskok: :running / :desired',
    'ecs_pending' => '(:pending induló)',
    'no_metrics' => 'Ehhez a komponenshez még nem érkezett adat.',
    'not_configured_component' => 'Nincs beállítva - lásd a lenti beállítási lépéseket.',

    'status' => [
        'ok' => 'Rendben',
        'warning' => 'Figyelmeztetés',
        'critical' => 'Kritikus',
        'no_data' => 'Nincs adat',
        'info' => 'Tájékoztató',
        'not_configured' => 'Nincs beállítva',
    ],

    'units' => [
        'percent' => '%',
        'seconds' => 's',
        'milliseconds' => 'ms',
        'count' => 'db',
        'per_period' => 'db / 5 perc',
        'rcu_per_period' => 'RCU / 5 perc',
        'wcu_per_period' => 'WCU / 5 perc',
        'acu' => 'ACU',
        'megabytes' => 'MB',
        'gigabytes' => 'GB',
    ],

    'metrics' => [
        'cpu' => 'CPU kihasználtság',
        'memory' => 'Memória kihasználtság',
        'requests' => 'Kérések száma',
        'response_time_p95' => 'Válaszidő (p95)',
        'target_5xx' => 'Alkalmazás 5xx hibák',
        'elb_5xx' => 'Load balancer 5xx hibák',
        'acu' => 'Aktuális kapacitás (ACU)',
        'acu_utilization' => 'ACU kihasználtság (a maximumhoz képest)',
        'connections' => 'Kapcsolatok',
        'replica_lag' => 'Replika késés',
        'free_memory' => 'Szabad memória',
        'free_storage' => 'Szabad tárhely',
        'engine_cpu' => 'Redis motor CPU',
        'evictions' => 'Kiszorított kulcsok (evictions)',
        'read_throttles' => 'Olvasási throttle',
        'write_throttles' => 'Írási throttle',
        'consumed_read' => 'Elfogyasztott olvasási kapacitás',
        'consumed_write' => 'Elfogyasztott írási kapacitás',
        'visible' => 'Várakozó üzenetek',
        'oldest_age' => 'Legrégebbi üzenet kora',
        'bounce_rate' => 'Visszapattanási arány',
        'complaint_rate' => 'Panaszarány',
    ],

    'setup' => [
        'title' => 'Beállítás',
        'disabled' => 'Az AWS monitorozás ebben a környezetben nincs bekapcsolva, ezért nincs élő adat. Az útmutató és az AI tanácsadó ettől függetlenül használható.',
        'error' => 'Az AWS metrikák lekérdezése nem sikerült: :error',
        'steps_intro' => 'Élesítéshez állítsd be a következőket a környezet .env-jében (deployolt környezetben a GitHub repository variable-ök közt az APP_EXTRA_ENV_JSON-ban - lásd az admin dokumentáció AWS oldalát):',
        'iam_intro' => 'A web task role (vagy a megadott kulcs) kapja meg ezt a csak-olvasó IAM policy-t:',
        'credentials_note' => 'Élesben ne adj meg AWS_MONITORING_ACCESS_KEY_ID-t: ilyenkor az ECS task role jogosultságai érvényesek, ami biztonságosabb.',
    ],

    'runbook' => [
        'title' => 'Üzemeltetési útmutató',
        'intro' => 'Szervertípusonként: mire való, mit figyelj, mit tegyél bizonyos helyzetekben, meddig terhelhető és hogyan skálázható. A terhelhetőségi számok irányszámok; a valós határt terheléses teszt (pl. k6, Artillery) adja meg.',
        'role' => 'Mire való',
        'watch' => 'Mit figyelj',
        'scenarios' => 'Mi a teendő, ha...',
        'capacity' => 'Meddig terhelhető',
        'scaling' => 'Skálázási lépések',
    ],

    'advisor' => [
        'title' => 'AI tanácsadó',
        'intro' => 'Kérdezz bármit az infrastruktúráról. A tanácsadó látja a fenti friss metrikákat és az útmutatót, és ezek alapján konkrét javaslatot ad.',
        'placeholder' => 'Pl.: Bírja-e a rendszer a jelenlegi forgalom háromszorosát?',
        'send' => 'Küldés',
        'thinking' => 'Gondolkodik...',
        'unavailable' => 'Az AI tanácsadó most nem érhető el (nincs beállítva API kulcs, vagy a hívás hibázott).',
        'error' => 'A kérdés elküldése nem sikerült, próbáld újra.',
        'clear' => 'Beszélgetés törlése',
        'disclaimer' => 'Az AI javaslatait éles változtatás előtt mindig ellenőrizd - különösen a költséget vagy leállást okozó lépéseket.',
        'suggestions' => [
            'Mi a legnagyobb kockázat most az infrastruktúrában?',
            'Bírja-e a rendszer a jelenlegi forgalom háromszorosát? Mit állítsak át előtte?',
            'Lassúak az oldalak - hol kezdjem a hibakeresést?',
            'Hogyan csökkenthetném a havi AWS költséget kockázat nélkül?',
        ],
    ],

    'components' => [
        'web' => [
            'title' => 'Web (ECS Fargate)',
            'role' => 'A Laravel alkalmazást (nginx + PHP-FPM) futtató Fargate taskok a load balancer mögött - minden oldalletöltés és API hívás itt fut le.',
            'watch' => [
                'CPU: tartósan 70% felett a taskok már nem bírják a csúcsokat, a válaszidő nőni kezd.',
                'Memória: 90% felett az ECS OOM miatt leállíthatja a taskot (a PHP-FPM worker-ek memóriája adódik össze).',
                'Futó vs. kívánt taskok száma: ha kevesebb fut, a taskok újraindulási ciklusban lehetnek (hibás deploy, sikertelen health check).',
                'A load balancer p95 válaszideje és 5xx hibái: ezek mutatják meg a felhasználó által érzékelt állapotot.',
            ],
            'scenarios' => [
                ['when' => 'Tartósan magas a CPU (70-85% felett)', 'do' => 'Rövid távon növeld a kívánt taskszámot (ECS service → Update → Desired tasks). Hosszabb távon kapcsold be az ECS Service Auto Scalinget (célkövetés CPU 60%-ra), és nézd meg a lassú végpontokat (Kérés napló, DB lekérdezés napló): N+1 lekérdezés, hiányzó cache.'],
                ['when' => 'Magas vagy folyamatosan növekvő memória', 'do' => 'Ellenőrizd a PHP-FPM pm.max_children beállítását a task memóriájához képest (worker-enként kb. 40-80 MB). Ha a memória lassan, folyamatosan nő, memóriaszivárgásra utal: állítsd be a pm.max_requests-et (pl. 500), vagy növeld a task memóriáját.'],
                ['when' => 'A futó taskok száma kevesebb a kívántnál', 'do' => 'ECS konzol → service → Events és a leállított taskok "Stopped reason" mezője. Tipikus okok: sikertelen health check (pl. hibás env, elérhetetlen adatbázis), OOM, hibás image. Szükség esetén görgess vissza az előző task definition revízióra.'],
                ['when' => 'Deploy után hirtelen 5xx hibák', 'do' => 'Nézd meg az Exceptions adminoldalt és a CloudWatch Logs-ot, és ha a hiba a friss kódban van, azonnal görgess vissza az előző task definitionre. Gyakori ok: lefuttatlan migráció vagy elavult config cache.'],
            ],
            'capacity' => 'Irányszám: egy 1 vCPU / 2 GB-os task OPcache-sel tipikus Laravel oldalakon kb. 15-30 kérés/mp-et bír (50-150 ms CPU-idő kérésenként). 2 task tehát kb. 30-60 kérés/mp, ami nagyjából 500-1500 egyidejűleg aktív felhasználó (5-10 mp-enként 1 kérés/fő). A pontos érték a legdrágább végpontokon múlik (Discover, chat), ezt terheléses teszttel kell kimérni.',
            'scaling' => [
                'Minimum 2 task, két rendelkezésre állási zónában (egy AZ kiesése ne okozzon leállást).',
                'ECS Service Auto Scaling: célkövetés CPU 60%-ra, vagy ALB RequestCountPerTarget-re; scale-out cooldown 60 s, scale-in 300 s.',
                'Előre látható csúcs (kampány, esemény) előtt emeld előre a minimum taskszámot; az auto scaling 2-4 perc alatt reagál.',
                'Ha egy task CPU-ja kevés, válts nagyobb méretre (2 vCPU / 4 GB), és ehhez igazítsd a pm.max_children-t.',
                'Figyelj arra, hogy több task több adatbázis- és Redis-kapcsolatot jelent (lásd Aurora kapcsolatok, RDS Proxy).',
            ],
        ],

        'queue_worker' => [
            'title' => 'Queue worker (ECS Fargate)',
            'role' => 'A háttérfeladatokat (audit log, számlázás/Billingo, emailek, push értesítések, AI triázs) feldolgozó taskok - SQS-ből és Redisből olvasnak.',
            'watch' => [
                'SQS várakozó üzenetek és a legrégebbi üzenet kora: ha nő, a workerek nem győzik.',
                'CPU/memória: tartósan magas érték a workerek alulméretezését jelzi.',
                'Sikertelen jobok (failed_jobs tábla, Exceptions admin).',
            ],
            'scenarios' => [
                ['when' => 'Nő a sor, de a CPU alacsony', 'do' => 'A jobok valószínűleg külső API-ra várnak (Billingo, Stripe, FCM) vagy hibára futnak. Nézd meg a Külső API naplót és a failed_jobs-ot; több taskkal ilyenkor csak akkor segítesz, ha a külső fél bírja a párhuzamos hívásokat.'],
                ['when' => 'Nő a sor, és magas a CPU', 'do' => 'Emeld a queue-worker taskok számát. Tartós terhelésre állíts be auto scalinget az SQS ApproximateNumberOfMessagesVisible metrikájára (pl. taskonként 100 üzenet a cél).'],
                ['when' => 'Ugyanaz a job újra és újra lefut', 'do' => 'Az SQS visibility timeout rövidebb, mint a job futási ideje, ezért az üzenet újra láthatóvá válik. Emeld a visibility timeoutot a leghosszabb job timeoutja fölé, és ellenőrizd, hogy a jobok idempotensek-e.'],
            ],
            'capacity' => 'Egy 0,5 vCPU-s task jellemzően másodpercenként több tucat rövid jobot dolgoz fel (audit log, értesítés). A külső API-t hívó jobokat (számlázás) a külső fél sebessége korlátozza, nem a CPU.',
            'scaling' => [
                'Skálázz a sor hossza alapján (SQS backlog per task), ne CPU alapján.',
                'A lassú, külső API-s jobokat érdemes külön sorra és külön worker service-re tenni, hogy ne tartsák fel a gyors jobokat.',
                'Tarts be egy felső korlátot, hogy a workerek ne terheljék túl az adatbázist vagy a külső API rate limitjét.',
            ],
        ],

        'scheduler' => [
            'title' => 'Scheduler (ECS Fargate)',
            'role' => 'Az ütemezett feladatokat (php artisan schedule:work: napi összesítők, napló-takarítás, AI keret-ellenőrzés, egyeztetések) futtató, PONTOSAN EGY példányban futó task.',
            'watch' => [
                'Futó taskok száma: mindig pontosan 1 legyen. Ha 0, az ütemezett feladatok nem futnak; ha 2, duplán futnak.',
                'Memória csúcs: a nagyobb napi jobok (riportok, takarítás) rövid ideig sok memóriát használhatnak.',
            ],
            'scenarios' => [
                ['when' => 'Nem fut a scheduler (0 task)', 'do' => 'Indítsd újra a service-t, és nézd meg a leállás okát (Stopped reason). Utána ellenőrizd, hogy a kimaradt napi feladatok (pl. számla-egyeztetés, napi összesítő) pótlandók-e kézzel.'],
                ['when' => 'Memória 90% felett a csúcsoknál', 'do' => 'A nagy adatmennyiséget feldolgozó parancsok chunk()/lazy() használatával dolgozzanak; ha ez már így van, emeld a task memóriáját.'],
            ],
            'capacity' => 'Nem forgalomfüggő: a terhelését az ütemezett feladatok mennyisége adja, nem a felhasználók száma.',
            'scaling' => [
                'SOHA ne skálázd egynél több példányra; ha mégis kell, a feladatokon legyen ->onOneServer() és ->withoutOverlapping().',
                'Ha egy ütemezett feladat túl hosszú, tedd queue jobba, hogy a queue worker dolgozza fel.',
            ],
        ],

        'load_balancer' => [
            'title' => 'Application Load Balancer',
            'role' => 'Minden bejövő HTTPS forgalom belépési pontja; szétosztja a kéréseket a web taskok között, és health check-kel kiveszi a hibás taskokat.',
            'watch' => [
                'p95 válaszidő: 0,8 s felett a felhasználók érzékelhetően lassúnak élik meg az oldalt, 2 s felett komoly a baj.',
                'Alkalmazás 5xx (Target 5XX): az app dob hibát, lásd Exceptions admin.',
                'Load balancer 5xx (ELB 5XX): 502/503/504 - nincs egészséges target, vagy időtúllépés történt. Ez szinte mindig azonnali beavatkozást igényel.',
                'Kérések száma: a forgalom alakulása, ehhez viszonyítsd a többi metrikát.',
            ],
            'scenarios' => [
                ['when' => 'Nő a p95 válaszidő', 'do' => 'Ha közben a web CPU magas, skálázd a web taskokat. Ha a CPU alacsony, a szűk keresztmetszet az adatbázis, a Redis vagy egy külső API: nézd meg az Aurora CPU-t/ACU-t és a Kérés naplót.'],
                ['when' => 'ELB 502/503 hibák', 'do' => 'Nincs egészséges target: nézd meg, fut-e web task, és miért bukik a health check. 504 esetén valamelyik kérés tovább tart, mint az ALB idle timeout (alapból 60 s).'],
                ['when' => 'Hirtelen, szokatlan forgalomnövekedés', 'do' => 'Nézd meg, valódi forgalom-e vagy támadás (Kérés napló, IP-k). Támadásnál az AWS WAF rate-based szabálya és a bot védelem segít; valódi forgalomnál skálázd előre a web és az adatbázis kapacitását.'],
            ],
            'capacity' => 'Az ALB automatikusan skálázódik, és másodpercenként több tízezer kérést is kezel; a gyakorlatban nem ez a szűk keresztmetszet, hanem a mögötte lévő taskok és adatbázis.',
            'scaling' => [
                'Nem igényel kézi skálázást. Extrém, pillanatszerű csúcs (pl. TV-reklám) előtt az AWS Support kérésére "előmelegíthető".',
                'A health check útvonala legyen könnyű, és ne függjön külső API-tól, különben egy külső hiba az összes taskot kiveheti.',
            ],
        ],

        'aurora' => [
            'title' => 'Aurora Serverless v2 (MySQL)',
            'role' => 'A fő relációs adatbázis (felhasználók, profilok, számlázás, jelentések stb.), író példánnyal és olvasó replikával, RDS Proxy-n keresztül. A kapacitás ACU-ban (1 ACU ≈ 2 GiB RAM + arányos CPU) automatikusan skálázódik a beállított minimum és maximum között.',
            'watch' => [
                'ACU kihasználtság: 90% felett a klaszter a beállított maximum ACU közelében fut, nem tud tovább nőni.',
                'CPU: tartósan 70% felett lassú lekérdezésekre vagy túl alacsony maximum ACU-ra utal.',
                'Kapcsolatok: a max_connections a maximum ACU-tól függ; ha közelít hozzá, új kérések kapcsolódási hibát kapnak.',
                'Replika késés: 1 s felett az olvasó replikáról elavult adat jöhet (a Laravel sticky beállítása csak az ugyanabban a kérésben írt adatot védi).',
            ],
            'scenarios' => [
                ['when' => 'ACU kihasználtság tartósan 90% felett', 'do' => 'Emeld a maximum ACU-t (RDS konzol → cluster → Modify → Capacity range). Ez leállás nélkül történik, de a költség felső határát is emeli. Közben keresd meg a legdrágább lekérdezéseket (Performance Insights).'],
                ['when' => 'Magas CPU, de a forgalom nem nőtt', 'do' => 'Egy új vagy megváltozott lekérdezés hiányzó indexszel fut. A Performance Insights "Top SQL" nézete és a DB lekérdezés napló megmutatja, melyik az; adj hozzá indexet migrációval.'],
                ['when' => 'Kapcsolatok a limit közelében', 'do' => 'Ellenőrizd, hogy minden task az RDS Proxy-n keresztül kapcsolódik-e. Csökkentsd a PHP-FPM worker-ek számát taskonként, vagy emeld a minimum ACU-t (ez emeli a max_connections-t).'],
                ['when' => 'Nő a replika késés', 'do' => 'Az író példány túl sok írást kap (pl. tömeges import vagy háttérjob). Lassítsd vagy darabold az írásokat; ha tartós, emeld a replika ACU-ját.'],
            ],
            'capacity' => 'A kapacitást a maximum ACU szabja meg. Irányszám: egy jól indexelt Laravel alkalmazásnál 4-8 ACU több száz lekérdezés/mp-et bír. Egy oldal átlagosan 5-20 lekérdezést futtat, így 50 kérés/mp forgalom kb. 250-1000 lekérdezés/mp-et jelent.',
            'scaling' => [
                'A maximum ACU-t úgy állítsd be, hogy a csúcsforgalomnál is legyen 25-30% tartalék.',
                'A minimum ACU-t ne vidd 0,5-re élesben, mert a hideg skálázás a forgalom elején lassulást okoz; 1-2 ACU ajánlott.',
                'Olvasás-igényes terhelésnél adj hozzá még egy olvasó replikát (az olvasások a DB_READ_HOST-ra mennek).',
                'Minden esetben az RDS Proxy fogja össze a kapcsolatokat; több web task előtt ez kötelező.',
            ],
        ],

        'locations_db' => [
            'title' => 'Helyadatbázis (PostgreSQL + PostGIS)',
            'role' => 'A felhasználók utolsó ismert pozícióját tároló, külön Postgres adatbázis ("locations" kapcsolat), amely a Discover közelségi szűrését (ST_DWithin) szolgálja ki.',
            'watch' => [
                'CPU: a közelségi keresés és a helyzet-heartbeat írásai terhelik.',
                'Szabad memória: ha 256 MB alá esik, a lekérdezések lemezre szorulnak és lassulnak.',
                'Szabad tárhely: ha elfogy, az adatbázis csak olvashatóvá válik.',
                'Kapcsolatok száma.',
            ],
            'scenarios' => [
                ['when' => 'Magas CPU', 'do' => 'Ellenőrizd, hogy a user_locations.geo oszlopon van-e GiST index (EXPLAIN a Discover lekérdezésre). Ha az írások okozzák, emeld a config/location.php min_update_interval_minutes értékét (ritkább heartbeat).'],
                ['when' => 'Fogy a tárhely', 'do' => 'Kapcsold be a storage autoscalinget az RDS példányon, és nézd meg, nem nőnek-e felesleges táblák vagy WAL fájlok (pl. beragadt replikációs slot).'],
                ['when' => 'Kevés a szabad memória', 'do' => 'Válts nagyobb példányosztályra. Ez rövid, 1-2 perces kieséssel jár (Multi-AZ esetén failoverrel), ezért alacsony forgalmú időszakban csináld.'],
            ],
            'capacity' => 'Felhasználónként egyetlen sor van, amit a heartbeat néhány percenként frissít. 10 000 aktív felhasználó 5 perces heartbeattel kb. 33 írást jelent másodpercenként, ezt egy kis (db.t4g.medium) példány is bírja. A szűk keresztmetszet inkább a Discover keresések száma.',
            'scaling' => [
                'Vertikális skálázás (nagyobb példányosztály) rövid kieséssel.',
                'Olvasó replika a Discover keresésekhez, ha a CPU-t az olvasások viszik.',
                'Ritkább heartbeat (min_update_interval_minutes): kevesebb írás, cserébe kevésbé friss pozíció.',
            ],
        ],

        'redis' => [
            'title' => 'ElastiCache (Redis)',
            'role' => 'Cache, sessionök, presence (ki van online), rate limit és a Redis alapú sorok tárolója. Ha elérhetetlen, a felhasználók kijelentkeznek, és az oldal is lelassul.',
            'watch' => [
                'Memória: 90% felett a Redis kulcsokat kezd kiszorítani. Ha sessionök kerülnek kiszorításra, a felhasználók váratlanul kijelentkeznek.',
                'Kiszorított kulcsok (evictions): bármilyen tartós érték azt jelenti, hogy kevés a memória.',
                'Motor CPU: a Redis egy szálon fut; 85% felett minden művelet lassul.',
                'Kapcsolatok: minden PHP-FPM worker és queue worker saját kapcsolatot nyit.',
            ],
            'scenarios' => [
                ['when' => 'Magas memória vagy evictions', 'do' => 'Nézd meg, mely kulcsminták foglalják a helyet (hosszú TTL-ű vagy TTL nélküli cache kulcsok). Rövid távon válts nagyobb node típusra (ElastiCache → Modify, rövid kieséssel); hosszabb távon a sessionöket és a cache-t külön Redisre lehet bontani.'],
                ['when' => 'Magas motor CPU', 'do' => 'Keress drága parancsokat (KEYS *, nagy SMEMBERS/HGETALL, nagy értékek) a SLOWLOG-ban. A KEYS parancsot SCAN-re kell cserélni.'],
                ['when' => 'A Redis elérhetetlen', 'do' => 'Ellenőrizd az ElastiCache eseményeit (failover, karbantartás). Replika (Multi-AZ) esetén a failover automatikus, és kb. 1 percig tart.'],
            ],
            'capacity' => 'Egy cache.t4g.small node másodpercenként több tízezer egyszerű műveletet bír; a korlátot jellemzően a memória adja, nem a CPU. Egy session kb. 1-5 KB, így 100 000 aktív session is csak néhány száz MB.',
            'scaling' => [
                'Vertikálisan: nagyobb node típus (több memória).',
                'Magas rendelkezésre állás: legalább 1 replika, Multi-AZ automatikus failoverrel.',
                'Nagy terhelésnél a cache, a session és a sor külön Redis klaszterre bontható.',
            ],
        ],

        'dynamodb' => [
            'title' => 'DynamoDB',
            'role' => 'A nagy volumenű, kulcs alapú adatok (chat üzenetek, matchek, értesítések, audit log, fizetési napló, jogi elfogadások, FCM tokenek) tárolója.',
            'watch' => [
                'Olvasási/írási throttle: a kérések egy részét a DynamoDB elutasítja. Az SDK ugyan újrapróbálja, de a válaszidő nő, és hiba is lehet a vége.',
                'Elfogyasztott kapacitás: a forgalom és a költség alakulása táblánként.',
            ],
            'scenarios' => [
                ['when' => 'Throttle on-demand táblán', 'do' => 'On-demand módban throttle akkor lép fel, ha a forgalom hirtelen a korábbi csúcs kétszerese fölé ugrik, vagy egy partíciókulcs túl "forró" (pl. egyetlen beszélgetésbe érkezik rengeteg üzenet). Ellenőrizd a kulcseloszlást (CloudWatch Contributor Insights).'],
                ['when' => 'Throttle provisioned táblán', 'do' => 'Emeld a provisioned kapacitást, vagy kapcsold be rá az auto scalinget; kiszámíthatatlan forgalomnál válts on-demand módra.'],
                ['when' => 'Váratlanul magas fogyasztás', 'do' => 'Keress Scan műveleteket és nagy lekérdezéseket (DynamoDB napló az adminban); a Scan-t indexelt Query-re kell cserélni.'],
            ],
            'capacity' => 'On-demand módban gyakorlatilag korlátlanul skálázódik, egy partíció azonban legfeljebb 3000 olvasási és 1000 írási egységet bír másodpercenként. A tervezésnél a kulcsok egyenletes eloszlása számít.',
            'scaling' => [
                'Kiszámíthatatlan forgalomnál on-demand, stabil és nagy forgalomnál provisioned mód auto scalinggel (ez olcsóbb).',
                'Tervezett nagy csúcs előtt on-demand táblán is érdemes a warm throughputot előre emelni.',
                'A régi adatot TTL-lel töröld (a messages és notifications táblákon már van TTL).',
            ],
        ],

        'sqs' => [
            'title' => 'SQS sor',
            'role' => 'Az éles háttérfeladatok sora (pl. audit log jobok); a queue worker taskok dolgozzák fel.',
            'watch' => [
                'Várakozó üzenetek: ha tartósan nő, a workerek nem győzik.',
                'Legrégebbi üzenet kora: ha 5 perc fölé nő, a felhasználók késést érzékelhetnek (pl. késő email).',
            ],
            'scenarios' => [
                ['when' => 'Folyamatosan nő a sor', 'do' => 'Lásd a Queue worker útmutatóját: több worker, vagy a hibás jobok javítása. Ellenőrizd a dead-letter queue-t (DLQ) is.'],
                ['when' => 'Üzenetek a dead-letter queue-ban', 'do' => 'Ezek többször is elbuktak. Nézd meg a hibaokot (Exceptions, failed_jobs), javítsd, majd a DLQ redrive funkcióval küldd vissza őket a fő sorba.'],
            ],
            'capacity' => 'A standard SQS sor gyakorlatilag korlátlan átvitelt bír, a korlát a workerek feldolgozási sebessége.',
            'scaling' => [
                'Nem kell skálázni; a queue worker taskokat kell a sor hosszához igazítani.',
                'Legyen DLQ a fő sorhoz (maxReceiveCount 3-5), és a visibility timeout haladja meg a leghosszabb job timeoutját.',
            ],
        ],

        'ses' => [
            'title' => 'SES (email küldés)',
            'role' => 'Tranzakciós emailek (regisztráció, jelszó, értesítések, számlák, riasztások) küldése.',
            'watch' => [
                'Visszapattanási arány: 5% felett az AWS figyelmeztet, 10% felett felfüggesztheti a küldést.',
                'Panaszarány: 0,1% felett figyelmeztetés, 0,5% felett felfüggesztés veszélye.',
            ],
            'scenarios' => [
                ['when' => 'Nő a visszapattanási arány', 'do' => 'Érvénytelen címekre küldünk. Kezeld az SES bounce értesítéseket (SNS), és a tartósan visszapattanó címekre ne küldj tovább (suppression list). Ellenőrizd a regisztrációs email-validációt.'],
                ['when' => 'Nő a panaszarány', 'do' => 'A felhasználók spamnek jelölik a leveleket. Nézd meg, mely levéltípusnál történik ez; a marketing jellegű leveleket csak hozzájárulással küldd, és legyen bennük egyértelmű leiratkozási lehetőség.'],
            ],
            'capacity' => 'A küldési keretet (napi maximum, másodpercenkénti ráta) az SES konzol "Account dashboard" oldala mutatja; ha közelítesz hozzá, kérj emelést az AWS Supporttól.',
            'scaling' => [
                'Keretemelés AWS Support kéréssel (1-2 nap).',
                'Tömeges küldést queue-n keresztül, rátakorlátozással végezz, hogy ne lépd túl a másodpercenkénti keretet.',
            ],
        ],
    ],
];
