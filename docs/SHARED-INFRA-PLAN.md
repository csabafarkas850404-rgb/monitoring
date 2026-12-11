# Közös infrastruktúra a SaaS-családnak - terv

Állapot: **TERV, jóváhagyásra vár** (2026-12-11; az 1.5 pont szerinti olcsó "Lite" profil az első éles lépés, a 2-12. pont a növekedési lépcső). Még semmi nem épült meg, és AWS-hez sem nyúltunk.
Az AWS-oldali munka a ROADMAP szerint a tulajdonossal közös: itt a "mit, miből, milyen sorrendben" áll, a döntések az 11. pontban.

## 1. Cél

A `monitoring` (és a jövőbeli saas-projects oldalak) kapjanak a bookerhez hasonló **dev + éles infrastruktúrát és telepítőt**
(Terraform + deploy-szkriptek + CI/CD), de úgy, hogy **az oldalak ugyanazokon a drága, fix költségű erőforrásokon osztoznak**
(adatbázis-cluster, Redis, hálózat, load balancer), ahol csak lehet. A booker saját infrája (`booker-infra`, `booker-infra-dev`,
`booker-commands`) **változatlan marad**, és nem is érintjük.

## 1.5 Első kör: olcsó "Lite" éles profil (egyetlen EC2 gép)

A teljes terv (ECS Fargate + Aurora + ALB + NAT, a 2-12. pont) kb. $200-240/hó fix költség. Induláskor, kis forgalomnál és elfogadott rövid
(akár egy órás) kieséssel ez **felesleges**. Ezért az első éles környezet a **Lite profil**: egyetlen EC2 gép, rajta ugyanaz a Docker-es
felépítés, mint a helyi fejlesztésben. A teljes (HA) architektúra a **növekedési lépcső** marad (lásd 1.6).

### Felépítés
- **Egy EC2 gép** (javasolt: `t4g.medium`, 2 vCPU/4 GB, ARM; kisebb forgalomnál `t4g.small`, 2 GB), **Elastic IP-vel**: ez egyben a monitoring
  **fix kimenő IP-je** (a `/bot` oldalra és a `MONITORING_OUTBOUND_IPS`-be), NAT Gateway ($38/hó) nélkül.
- **Docker Compose** a gépen, a production image-ekkel (a `docker/production/Dockerfile` már megvan): `web` (nginx+php-fpm), `queue-worker`,
  `checks-worker`, `scheduler` (pontosan egy példány), **Redis**. A MySQL nem a gépen fut, hanem kis RDS-en (lásd lent).
- **Reverse proxy** (Caddy: automatikus HTTPS/Let's Encrypt, host alapú routing az appok között), vagy Cloudflare elé téve (ingyenes TLS, az
  eredeti szerver IP-je rejtve). Nincs ALB (~$25-30/hó megtakarítás).
- **Adatbázis (döntés: kis RDS):** **RDS MySQL 8.4 `db.t4g.micro`, egy AZ**, 20 GB gp3 (automatikus növekedéssel), titkosítva, **7 napos automatikus
  mentéssel és időpontra visszaállítással**, automatikus kisebb verziófrissítéssel. Nem nyilvános: a security group csak az EC2 gép security
  groupjától engedi a 3306-ot. **Appenként külön adatbázis és felhasználó** (ugyanaz az elszigetelés, mint az 5. pontban; a felhasználókat egy
  `scripts/create-app-db.sh` hozza létre), `max_user_connections` appenként. A gép RAM-ja így nem fogy a MySQL-re, ezért a `t4g.small` is elég lehet
  egy app mellett. Redis appenként külön logikai DB-vel és előtaggal. A későbbi költözés az Aurorára dump/restore (vagy RDS-ből snapshot-migráció)
  és env-csere, nem újraírás.
  Megjegyzés: az RDS subnet group legalább két AZ-ban kér subnetet; ez az alapértelmezett VPC-ben adott, és nem kerül pluszba (egy AZ-ban fut
  az instance, a másik subnet csak a szabály miatt kell).
- **AWS szolgáltatások használat szerint:** S3 (fájlok, auditnapló, mentések), DynamoDB (on-demand, tábla-előtaggal), SES (levelek),
  Secrets Manager vagy SSM Parameter Store (a `.env` titkai). A gép **IAM instance profile**-t kap az app saját erőforrásaira szűkítve, nincs
  hosszú életű hozzáférési kulcs a gépen.
- **Queue:** Redis (a gépen); az SQS nem kell, a `checks` queue külön worker konténer.
- **Hozzáférés:** nincs nyitott SSH, a gép **SSM Session Manager**-en át érhető el; a security group csak a 80/443-at engedi (vagy csak a
  Cloudflare címtartományokat).
- **Deploy:** GitHub Actions: teszt, image build, push (ECR vagy GHCR), majd SSM-en át `docker compose pull && docker compose up -d`; a migráció a
  csere előtt fut egyszeri konténerben. A csere alatt néhány másodperc kiesés lehet, ami az elfogadott.
- **Mentés:** az RDS 7 napos automatikus mentése (időpontra visszaállítás) + éjszakai `mysqldump` appenként az S3-ba (élettartam-szabállyal; egy app külön visszaállításához), plusz napi EBS-snapshot a gép lemezéről (AWS DLM; a Redis és a Compose-fájlok miatt); a visszaállítást ki kell próbálni.
- **Gép felügyelete:** automatikus biztonsági frissítések (`unattended-upgrades`), külső figyelő (ingyenes szolgáltatás) a `/health/monitoring`-ra, mert a
  saját monitorozó rendszert nem a saját gépe figyelheti.

### Költségbecslés (Frankfurt, becslés, nem árajánlat)

| Tétel | Becslés/hó |
|---|---|
| EC2 `t4g.medium` (vagy `t4g.small`: ~$14) | ~$27 |
| Elastic IP (publikus IPv4) | ~$3,65 |
| EBS gp3 40 GB + snapshotok | ~$5 |
| S3 + DynamoDB + SES + Secrets (kis forgalom) | ~$2-6 |
| Route 53 zóna (ha nem Cloudflare a DNS) | ~$0,50 |
| RDS `db.t4g.micro` egy AZ + 20 GB gp3 + mentés (a 7 napos automatikus mentés a tároló méretéig ingyenes) | ~$16-18 |
| **Összesen, `t4g.small` + RDS (induló kör, javasolt)** | **kb. $40-48/hó** |
| Összesen, `t4g.medium` + RDS (ha több app vagy nagyobb `checks` terhelés) | kb. $52-63/hó |
| (Összehasonlítás: MySQL a gépen, RDS nélkül) | $25-30 (`t4g.small`), $35-45 (`t4g.medium`) |

Ez a teljes terv `starter` profiljának **kb. egyötöde**. További appok ugyanarra a gépre kerülnek (több RAM kell: `t4g.large`, 8 GB, ~$55/hó, 3-4 kisebb appra),
ezért a közös költség itt is megoszlik.

### Amit elfogadunk (kompromisszumok)
- Egy gép, egy AZ: a gép vagy az AZ kiesésekor az oldal áll, amíg új gépet nem indítunk (a Terraformból és a mentésből ez kb. 30-60 perc). A monitoring termékben
  ez kimaradó ellenőrzéseket és késő riasztásokat jelent; induló, kis ügyfélkörnél vállalható, a külső figyelő jelzi.
- Nincs automatikus skálázás; a terhelést a gép mérete korlátozza (a ROADMAP szerinti 500 monitoros terhelési próba a gépen újrafuttatandó).
- OS-frissítés, Docker és a mentések ellenőrzése kézi/félautomata feladat.
- Az RDS egy AZ-s (nincs automatikus feladatátvétel): AZ-kiesés esetén az időpontra visszaállítás kb. 20-40 perc. A tárhely-, CPU- és kapcsolatszám-riasztás
  CloudWatch-on beállítandó (a `db.t4g.micro` 1 GB RAM-ja a szűk keresztmetszet, ha az appok száma nő).
- **SES éles hozzáférés** kérése (kimenő levelek a sandbox korlátján túl) legalább egy napot vesz igénybe, érdemes korán kérni.

### 1.6 Mikor lépjünk tovább a teljes (ECS + Aurora) architektúrára
Indikátorok (bármelyik): a gép tartósan >60-70% CPU/memória, az ügyfelek/bevétel már indokolják a HA-t (pl. fizető ügyfelek SLA-t várnak), a harmadik-negyedik app
is megérkezik, vagy a gép már nem elég egy app `checks` terhelésére. A költözés: ugyanazok az image-ek, az env értékek cseréje, adatbázis
dump/restore az Aurorára, DNS átállítás; a költözés alatt kb. egy óra kiesés, ami az elfogadott.

## 2. Kiinduló helyzet

| | booker | monitoring (most) |
|---|---|---|
| Terraform (éles) | `booker-infra`, egy projektre (`project_name`, `db_name`, egy Aurora, egy Redis...) | nincs |
| Terraform (dev) | `booker-infra-dev` (RDS a drága Aurora helyett) | csak a helyi `docker-compose.yml` |
| Deploy | `booker-commands` (`deploy.sh` + ECS task definition JSON-ok) | nincs |
| CI/CD | `tests.yml`, `deploy-production.yml`, `deploy-development.yml`... az app repóban | **nincs `.github/`** |
| Production image | `docker/production/Dockerfile` | megvan (a base-saasból): nginx+php-fpm egy konténerben, `start.sh` |

A booker-infra fix havi költsége (a saját `PRICES.md`-je szerint, becslés): teljes éles profil kb. **$700-850/hó**, a `starter` profil kb.
**$210-240/hó**. Ha minden SaaS-nak saját ilyen stack kellene, a költség az oldalak számával szorzódna. A közös réteg lényege, hogy
ez a fix rész **egyszer** fizetendő.

## 3. Alapelvek

1. **Új, különálló repó a családnak** (javasolt név: `saas-platform-infra`), a booker repói érintetlenek.
2. **Két réteg:** egy *közös* (shared) stack és egy újrahasznosítható *app-modul*, amit minden oldal egy hívással használ.
3. **Egy parancs egy új oldalhoz:** `scripts/new-app.sh <slug> <domain>` létrehozza az app konfigurációját, az adatbázist, a titok-konténert,
   és kiírja, mit kell a GitHub repóban beállítani.
4. **Dev és éles ugyanabból a kódból**, méretprofilokkal (a booker `tiers/*.tfvars` mintájára), nem két külön kódbázisból.
5. **Titok nem kerül a Terraform state-be:** csak a konténer készül el, az értéket kézzel/CI-vel töltjük fel (mint a booker `secrets.tf`).
6. **Terraform nem fut automatikusan** (`plan-guard.sh` mintára: a `plan` megnézése után `apply`).
7. A közös erőforrásokon belül **az appok el vannak szigetelve** (saját DB-felhasználó, saját Redis-tartomány, saját IAM-jogok).

## 4. Mi közös és mi appenkénti

### 4.1 Közös (egyszer fizetjük)

| Erőforrás | Megjegyzés |
|---|---|
| VPC, subnetek, gateway endpointok (S3, DynamoDB) | 2 AZ |
| NAT Gateway + Elastic IP-k | a monitoring fix kimenő IP-i miatt kell (lásd 7.) |
| ECS cluster (Fargate + Fargate Spot) | minden app service-e ide kerül |
| ALB, HTTPS listener | **host alapú routing**: egy target group és szabály appenként, több tanúsítvány (ACM) a domainekhez |
| **Aurora MySQL cluster** (Serverless v2) | egy cluster, **appenként külön adatbázis és külön DB-felhasználó** |
| RDS Proxy (opcionális, később) | a `starter` profilban nincs (mint a booker starterben) |
| **Redis (ElastiCache)** | egy csoport, appenként külön kulcs-előtag és logikai DB (lásd 5.2) |
| SES | domain identity appenként, közös konfiguráció és riasztás |
| GitHub OIDC provider | egy, az egyes app-repók role-jai erre épülnek |
| CloudWatch / SNS riasztási topic | közös (Redis, Aurora, ALB riasztások) |

### 4.2 Appenkénti (az app-modul hozza létre)

| Erőforrás | Megjegyzés |
|---|---|
| ECR repó | `<slug>` image, lifecycle: utolsó 20 |
| ECS service-ek | `web`, `queue-worker`, `scheduler` (+ opcionális `stripe-webhook`, a monitoringnál még `checks-worker`) |
| Task és execution IAM role | **csak az app saját** S3/SQS/DynamoDB/Secrets erőforrásaira |
| S3 bucketek | `general`, `audit-logs`, `invoices`, előtag: `<slug>-<env>-...` |
| SQS queue-k + DLQ | pl. `<slug>-<env>-default`, `<slug>-<env>-checks` |
| DynamoDB táblák | a meglévő `DYNAMODB_TABLE_PREFIX` szerint (`monitoring_...`), jogok az előtagra szűkítve |
| Secrets Manager titok | `<slug>/<env>/env` (csak a konténer, érték nélkül) |
| MySQL adatbázis + felhasználó | a `db-bootstrap` lépés hozza létre (5.1) |
| Autoscaling, log group, riasztások | az app-modulban, profilonként |
| ALB szabály + target group, DNS rekord | a domain az appé |

## 5. Elszigetelés a közös erőforrásokon

### 5.1 Adatbázis
- Egy Aurora MySQL cluster, **appenként egy adatbázis** (`monitoring`, `app2`, ...) és **egy felhasználó**, amelynek csak a saját
  adatbázisára van joga (`GRANT ... ON monitoring.*`), plusz `max_user_connections` korlát, hogy egy app ne fogyassza el a kapcsolatokat.
- Az adatbázist és a felhasználót nem Terraform mysql-provider hozza létre (ahhoz a Terraformnak el kellene érnie az Aurorát a VPC-ből),
  hanem egy **egyszeri ECS task** (`db-bootstrap`), ami a cluster admin titkával létrehozza őket, és a generált jelszót az app
  titok-konténerébe írja. Ez ugyanaz a minta, mint a booker kézi DynamoDB/Postgres bootstrap lépései, de szkriptelve.
- Az olvasó (replica) végpont közös; az appok `DB_READ_HOST`-ja erre mutat (a kód már támogatja az írás/olvasás szétválasztást).
- Mentés: az Aurora automatikus snapshotja az **egész clusterre** szól, egy app adatbázisának visszaállításához új clusterre kell
  visszaállítani és abból dumpolni. Ezért appenkénti **éjszakai logikai mentés** (`mysqldump` S3-ba) is kell; a meglévő `booker-db-backups`
  mintáját érdemes követni.

### 5.2 Redis
- Alapból minden app **saját kulcs-előtagot** kap (`REDIS_PREFIX`, `CACHE_PREFIX`) **és saját logikai DB-számot** (`REDIS_DB`, `REDIS_CACHE_DB`).
  A DB-szám azért kell, mert a Laravel `cache:clear` Redis-en `FLUSHDB`-t hív: közös DB-n ez más appok session-jeit és számlálóit is törölné.
- Egy nem-cluster ElastiCache 16 logikai DB-t ad: appenként 2 (alap + cache) DB-vel **kb. 7 app fér egy csoportra**. Utána új Redis csoport
  jön, vagy áttérés Redis ACL/RBAC felhasználókra (appenként előtag-korlátozott felhasználó, a `FLUSHDB` tiltva).
- **Javítva (0. fázis):** a monitoring `REDIS_PREFIX`-e a booker örökölt `bk:`-járól `mon:`-ra változott (`.env.example`, `config/database.php`
  alapérték, docs). Minden új appnak saját, rövid előtag jár (`new-app.sh` állítja).

### 5.3 Hálózat és hozzáférés
- Security group-ok appenként a task-oknak; a DB és a Redis csak az appok task SG-iből érhető el.
- Az ALB host-szabályai appenként; egy app target group-ja nem látja a másikét.
- IAM: az app task role-ja a saját S3/SQS/DynamoDB/Secrets erőforrásaira szűkítve; a GitHub OIDC role appenként külön (a repó neve alapján).

## 6. Repó felépítés (javasolt)

```
saas-platform-infra/
  bootstrap/                 # Terraform state bucket + zárolás (egyszeri)
  stacks/
    shared/                  # 4.1: VPC, NAT, ECS cluster, ALB, Aurora, Redis, SES, OIDC, riasztások
    apps/
      monitoring/            # egy modulhívás + az app változói
      <slug>/
  modules/
    saas-app/                # 4.2: ECR, ECS service-ek, IAM, S3, SQS, secrets, ALB szabály, autoscaling
    db-bootstrap/            # egyszeri ECS task: adatbázis + felhasználó + jelszó a titokba
  tiers/                     # starter / growth / scale (mint a booker-infra/tiers)
  deploy/
    deploy.sh                # generikus: APP=<slug> ENVIRONMENT=... IMAGE_TAG=...
    task-definitions/        # web, queue-worker, scheduler (+checks-worker) sablonok
  scripts/
    new-app.sh               # új oldal létrehozása (a "telepítő")
    plan-guard.sh            # a booker-infra mintájára: apply előtt a terv ellenőrzése
  README.md, COSTS.md
```

**A "telepítő":** `scripts/new-app.sh <slug> <domain>` 1) legenerálja a `stacks/apps/<slug>` fájljait, 2) lefuttatja a `db-bootstrap`-ot,
3) létrehozza a titok-konténert, 4) kiírja a GitHub repóba beállítandó változókat (régió, cluster, ECR repó, OIDC role).

**Az app oldalán** (a `base-saas` sablonba is bekerül, hogy minden új oldal megkapja): `tests.yml` és `deploy-production.yml`/`deploy-development.yml`
workflow, ami teszt után image-et épít, ECR-be tölt, és a platform repó `deploy.sh`-ját hívja `APP=<slug>`-gal. A production Dockerfile már megvan.

## 7. A monitoring speciális igényei

- **Külön `checks` queue és worker service**, a queue mélysége szerint skálázva (SQS), külön a többi háttérmunkától (ROADMAP).
- **Pontosan egy scheduler task** (`desired_count = 1`, nincs autoscaling), hogy a percenkénti kiküldés ne duplázódjon.
- **Fix kimenő IP-k:** (Lite profilban az EC2 gép Elastic IP-je, NAT nélkül.) A teljes stackben a közös NAT Gateway Elastic IP-i. Már **1 NAT** is elég az induláshoz (1 IP, kb. +$38/hó), a későbbi 2. AZ-s NAT
  második IP-t ad. Az IP-ket a `MONITORING_OUTBOUND_IPS` env-be és a nyilvános `/bot` oldalra kell írni. Mivel a NAT közös, a többi
  app kimenő forgalma is ezekről az IP-kről megy; ez a monitoringnak nem baj, de dokumentálni kell. **A `starter` profil "NAT nélkül"
  beállítása a monitoringnál nem használható.**
- **Önfelügyelet:** külső figyelő a `/health/monitoring` végpontra (nem a saját infránkon), CloudWatch riasztás a `checks` queue késésére.
- **DynamoDB táblák:** a `DYNAMODB_TABLE_PREFIX=monitoring_` mellett a tábla-létrehozó parancsok (`dynamodb:create-*-table`) futtatása a
  deploy része, mint a booker development stackjében (`DYNAMODB_CREATE_TABLES`); az AGENTS.md "új táblánál a booker-infra is" szabályát
  erre a repóra kell átírni.
- **Stripe webhook:** induláskor a web task szolgálja ki; külön service csak ha kell (a booker `stripe_webhook_desired_count = 0` mintája).

## 8. Környezetek

| | dev | éles |
|---|---|---|
| Cél | integrációs próba a valódi AWS-en (SES sandbox, SQS, S3, DynamoDB), teszt-adatokkal | valódi forgalom |
| Profil | `starter` (1 task/service, Fargate Spot a workereknek, 0,5-2 ACU) | `starter` -> `growth` -> `scale` leállásmentes váltással |
| State | külön state, külön tfvars | külön state |
| Cluster | külön ECS cluster és külön Aurora/Redis | külön |
| Domain | `dev.<domain>` (pl. HTTP basic auth védelemmel, mint a booker `testing_basic_auth_*`) | `<domain>` |

Javaslat: dev és éles **külön shared stack** (külön Aurora és Redis), hogy a dev kísérletei az élesre ne hassanak. Ha a költség ezt nem
engedi, a dev lehet egyetlen, kis RDS/Aurora a `booker-infra-dev` mintájára.

## 9. Költségbecslés

Becslés, az `booker-infra/PRICES.md` (Frankfurt, 2026 szept. árlista) számaiból és a Fargate árakból, **nem árajánlat**; a végleges számhoz az AWS Pricing Calculator kell.

| Tétel | Becslés |
|---|---|
| Közös `starter` stack (Aurora min. 0,5 ACU, 1 Redis node, ALB, 1 NAT, kis ECS) | kb. **$200-240/hó** (a booker starterből a Postgres elhagyva, 1 NAT hozzáadva) |
| Minden további app (web 0,5 vCPU/1 GB, scheduler 0,25 vCPU, worker Spot) | kb. **$40-70/hó** (+ forgalomarányos S3/SQS/DynamoDB/SES, általában néhány dollár) |
| Összehasonlításul: külön starter stack appenként | kb. **$210-240/hó appenként** |

Három appnál ez kb. $280-380 (közös) a kb. $630-720 (külön stackek) helyett. A `growth`/`scale` profil felé a közös rész nő
(reader, RDS Proxy, Redis csoportok, 2. NAT: +$100-400), de az appok között oszlik meg.

## 10. Kockázatok és ellenszerek

| Kockázat | Ellenszer |
|---|---|
| Egy app hibás migrációja, kapcsolatvihara vagy lassú lekérdezése az összes appot lassítja | appenkénti DB-felhasználó `max_user_connections`-szel, riasztás a kapcsolatszámra, `statement timeout`, később RDS Proxy |
| Egy közös Aurora-snapshot nem alkalmas egy app gyors visszaállítására | éjszakai appenkénti logikai mentés S3-ba (5.1) |
| `cache:clear`/`FLUSHDB` más app adatát törli | appenkénti logikai Redis DB, hosszabb távon Redis RBAC (5.2) |
| Egy hibás `terraform apply` a közös rétegen mindent érint | külön state a shared és az app stackeknek, `plan-guard.sh`, a shared stack ritkán változik |
| Az appok verziófrissítése (PHP, Aurora engine) közös ütemben megy | elfogadott kompromisszum; a MySQL főverziót az appok közösen követik |
| A booker és a SaaS-család összekeveredése | külön repó, külön state, külön erőforrás-előtag; a bookerhez nem nyúlunk |
| NAT közös kimenő IP-k | dokumentálni, és ha egy app más IP-ket kér, külön NAT/subnet később |

## 11. Döntések, amik a tulajdonosra várnak

0. **Lite profil az első kör: DÖNTVE (2026-12-11).** Egy EC2 gép + **kis RDS `db.t4g.micro`** (kb. $40-48/hó) a teljes stack ($200-240/hó) helyett, rövid kieséssel; a teljes stack a növekedési lépcső.
1. **AWS fiók:** ugyanabban a fiókban, mint a booker (egyszerűbb, de közös számla és közös jogosultság), vagy külön fiók (AWS Organizations)?
   Javaslat: legalább külön Terraform state és egységes címkézés; külön fiók, ha a booker éles működése miatt fontos az elkülönítés.
2. **Régió:** `eu-central-1` (Frankfurt) a booker mintájára?
3. **Dev környezet:** külön teljes shared stack (javasolt) vagy egy kis RDS a `booker-infra-dev` mintájára?
4. **Domainek:** melyik domain/DNS szolgáltató (Route53, Cloudflare) kezeli az appokét, és kész-e a termék végleges neve?
5. **Költségplafon:** mennyi az elfogadható havi AWS költség a `starter` profillal (becslés: $200-240 + appenként $40-70)?
6. **Redis:** elég az appenkénti logikai DB (kb. 7 app), vagy már most RBAC?
7. **Ki hozzáférése kell:** Terraform futtatásához AWS hitelesítés, a GitHub repó változóihoz/PAT-hoz admin jog.

## 12. Ütemezés

| Fázis | Tartalom | Ki | AWS-költség |
|---|---|---|---|
| 0. Felkészítés (**kész**) | A monitoring app előkészítése: `REDIS_PREFIX` javítva (`mon:`), `.github/` workflow-k (`tests.yml`, `security-audit.yml`, `deploy-production.yml`), a deploy env-ek felsorolása (`docs/DEPLOY-ENV.md`); a `base-saas` sablon frissítése még hátra | **asszisztens** | nincs |
| 1. Repó váz | `saas-platform-infra` váz: bootstrap, `modules/saas-app`, `stacks/shared`, `deploy/`, `scripts/`, tiers; `terraform validate`/`plan` helyben, AWS hozzáférés nélkül | **asszisztens** | nincs |
| 1b. Lite váz (**kész**, nem alkalmazva) | A `saas-platform-infra` repó (a `booker-infra` mellett, `~/Home/www/saas-platform-infra`): `stacks/lite` (EC2, EIP, RDS, S3, IAM, riasztások), `modules/lite-app`, `host/` (Compose, Caddy, deploy/db/mentés szkriptek), `scripts/new-app.sh`, deploy workflow-sablon; `terraform validate` és shellcheck zöld, AWS-en nem futott | **asszisztens** | nincs |
| 2. Lite dev/próba | A Lite gép + kis RDS felállítása (dev/próba domainen, `t4g.small`), első deploy, smoke teszt, időpontra visszaállítás kipróbálása, SES hozzáférés kérése | **közösen** (apply a tulajdonosé) | kb. $40-48/hó |
| 3. Lite éles | A monitoring élesítése a Lite gépen (`t4g.small`, szükség esetén `t4g.medium`), Elastic IP a `/bot` oldalra, külső figyelő, terheléses próba | **közösen** | kb. $40-63/hó |
| 3b. (később) Teljes stack | A shared ECS + Aurora stack a növekedési lépcsőn (1.6), a dev/próba gép kiváltható vele | **közösen** | kb. $200-240/hó + appenként $40-70 |
| 4. Telepítő | `new-app.sh`, a második oldal felvétele próbaként, README és költségdokumentum, admin docs frissítése | asszisztens + tulajdonos | + $40-70/app |
| 5. (később, opcionális) | A booker és a család összevonásának mérlegelése | tulajdonos döntése | - |

A 0. és 1. fázis AWS nélkül, kockázatmentesen elvégezhető, és már ez is hasznos: a repó váza és a deploy-szkriptek review-zhatók, mielőtt
bármi költséget termelne.

## 13. Amit a döntés után az asszisztens azonnal elkezdhet

- 0. fázis: a monitoring repóban a Redis-előtag javítása, `.github/workflows/tests.yml` és `deploy-*.yml` a bookeréből adaptálva, `base-saas`
  sablonra átvezetve.
- 1b. fázis (a Lite profil, ez az első éles lépés): `stacks/lite` + `modules/lite-host` Terraform, a Compose/Caddy sablonok, a mentési és deploy-szkriptek.
- 1. fázis: a `saas-platform-infra` repó váza, a `modules/saas-app` és `stacks/shared` Terraform kódja a `booker-infra` fájljaiból
  általánosítva (az `aurora.tf`, `redis.tf`, `ecs_*.tf`, `iam.tf`, `s3.tf`, `sqs.tf`, `ses.tf`, `autoscaling.tf` mintáira), a deploy-szkript
  általánosítása a `booker-commands/deploy/deploy.sh`-ból.
