# Közös infrastruktúra a SaaS-családnak - terv

Állapot: **TERV, jóváhagyásra vár** (2026-12-11). Még semmi nem épült meg, és AWS-hez sem nyúltunk.
Az AWS-oldali munka a ROADMAP szerint a tulajdonossal közös: itt a "mit, miből, milyen sorrendben" áll, a döntések az 11. pontban.

## 1. Cél

A `monitoring` (és a jövőbeli saas-projects oldalak) kapjanak a bookerhez hasonló **dev + éles infrastruktúrát és telepítőt**
(Terraform + deploy-szkriptek + CI/CD), de úgy, hogy **az oldalak ugyanazokon a drága, fix költségű erőforrásokon osztoznak**
(adatbázis-cluster, Redis, hálózat, load balancer), ahol csak lehet. A booker saját infrája (`booker-infra`, `booker-infra-dev`,
`booker-commands`) **változatlan marad**, és nem is érintjük.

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
- **Ismert hiba a monitoring `.env.example`-ben:** `REDIS_PREFIX=bk:` a booker előtagja maradt benne. Ezt `mon:`-ra kell cserélni, mielőtt
  bármi közös Redisre kerül (és a futó local `.env`-ben is).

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
- **Fix kimenő IP-k:** a közös NAT Gateway Elastic IP-i. Már **1 NAT** is elég az induláshoz (1 IP, kb. +$38/hó), a későbbi 2. AZ-s NAT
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
| 0. Felkészítés | A monitoring app előkészítése: `REDIS_PREFIX` javítása, `.github/` workflow-k (teszt + deploy), a deploy-hoz szükséges env-ek felsorolása, `base-saas` sablon frissítése | **asszisztens** | nincs |
| 1. Repó váz | `saas-platform-infra` váz: bootstrap, `modules/saas-app`, `stacks/shared`, `deploy/`, `scripts/`, tiers; `terraform validate`/`plan` helyben, AWS hozzáférés nélkül | **asszisztens** | nincs |
| 2. Dev | State bootstrap, shared stack `starter` profillal, monitoring app-modul, `db-bootstrap`, első deploy, smoke teszt, SES sandbox | **közösen** (apply a tulajdonosé) | kb. $200+/hó |
| 3. Éles | Shared éles stack, monitoring éles deploy, NAT IP-k a `/bot` oldalra, külső figyelő, terheléses próba (ROADMAP) | **közösen** | + éles költség |
| 4. Telepítő | `new-app.sh`, a második oldal felvétele próbaként, README és költségdokumentum, admin docs frissítése | asszisztens + tulajdonos | + $40-70/app |
| 5. (később, opcionális) | A booker és a család összevonásának mérlegelése | tulajdonos döntése | - |

A 0. és 1. fázis AWS nélkül, kockázatmentesen elvégezhető, és már ez is hasznos: a repó váza és a deploy-szkriptek review-zhatók, mielőtt
bármi költséget termelne.

## 13. Amit a döntés után az asszisztens azonnal elkezdhet

- 0. fázis: a monitoring repóban a Redis-előtag javítása, `.github/workflows/tests.yml` és `deploy-*.yml` a bookeréből adaptálva, `base-saas`
  sablonra átvezetve.
- 1. fázis: a `saas-platform-infra` repó váza, a `modules/saas-app` és `stacks/shared` Terraform kódja a `booker-infra` fájljaiból
  általánosítva (az `aurora.tf`, `redis.tf`, `ecs_*.tf`, `iam.tf`, `s3.tf`, `sqs.tf`, `ses.tf`, `autoscaling.tf` mintáira), a deploy-szkript
  általánosítása a `booker-commands/deploy/deploy.sh`-ból.
