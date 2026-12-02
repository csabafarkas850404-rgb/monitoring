# Base SaaS

Helyalapú ismerkedési webalkalmazás: a **Felfedezés** a közelben lévő, egymásnak megfelelő felhasználókat mutatja, a
kölcsönös lájkból **match** lesz, a matchelt felek **chatelhetnek**. Személyes találkozáskor **QR-meghívóval** azonnal
összekapcsolódhatnak. Előfizetéses csomagok (Stripe), számlázás (Billingo), öt nyelv (hu, en, de, fr, es; az arab fordítások megvannak, de RTL nélkül nincs engedélyezve).

## Technológia

| Réteg | Mi |
| --- | --- |
| Alkalmazás | Laravel 13, PHP 8.5, Blade + Turbo, Vite, Bootstrap/Tailwind |
| Relációs adat | MySQL (élesben Aurora), primary/replica |
| Helyadat | PostgreSQL + PostGIS (`locations` kapcsolat) |
| Nagy forgalmú adat | DynamoDB (chat, matchek, lájkok, értesítések, fizetési napló, audit, jogi elfogadások) |
| Cache, session, pub/sub | Redis |
| Queue | Redis lokálisan, SQS élesben (`mail`, `default`, `audit-logs`, `cross-region-messages`, `external`) |
| Valós idő | `booker-node` (websocket, külön repó) |
| Fizetés, számla | Stripe (Laravel Cashier), Billingo |

Kapcsolódó repók: `booker-node` (real-time réteg), `booker-infra` / `booker-infra-dev` (Terraform), `booker-commands`
(deploy szkriptek).

## Helyi indítás röviden

A teljes, lépésenkénti útmutató (előfeltételek, privát composer-csomagok, tanúsítványok, hibaelhárítás) az alkalmazáson
belül van: **`/admin/docs/deploy-local`** (Superadmin belépés kell). A lényeg:

```bash
cp .env.example .env                       # majd APP_URL és a szükséges kulcsok
./start-docker.sh                          # MySQL primary/replica, Redis, DynamoDB Local, PostGIS, nginx, PHP
docker compose exec base-saas-php composer install
npm ci && npm run build
docker compose exec base-saas-php php artisan key:generate
docker compose exec base-saas-php php artisan migrate
docker compose exec base-saas-php php artisan dynamodb:create-tables
docker compose exec base-saas-php php artisan locations:create-table
docker compose exec base-saas-php php artisan db:seed
```

Az artisan-parancsok és a tesztek a `base-saas-php-container` konténerben futnak (a hoston nincs MySQL/PostgreSQL driver).
A `make help` listázza a gyakori parancsokat.

## Tesztek

```bash
make test           # teljes PHPUnit-csomag (SQLite, ~8 perc, 2G memória)
make test-mysql     # ugyanez MySQL-en, mint a CI
make test-dusk      # böngészőtesztek (Selenium), ~11 perc
make test-js        # Vitest (a hoston)
```

Egy fájl: `docker exec base-saas-php-container php artisan test --compact tests/Feature/SomeTest.php`.

## Dokumentáció

A projekt dokumentációja a **`/admin/docs`** oldalakon él (forrás: `resources/views/admin/docs/pages`, jegyzék:
`config/admin-docs.php`): üzemeltetés és telepítés, adatbázisok, AWS, modulok (Felfedezés, belépés, chat, értesítések,
fizetés, számlázás, kimenő levelek), jogi ellenőrzőlisták és a nyitott teendők. A fejlesztői és AI-asszisztens
konvenciókat az `AGENTS.md` foglalja össze (a projekt-specifikus rész forrása: `.ai/guidelines/base-saas.md`).
