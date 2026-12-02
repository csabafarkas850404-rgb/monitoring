# Base SaaS

Újrahasznosítható alap (közös váz) SaaS-projektekhez: regisztráció és belépés (e-mail/jelszó, belépési link, telefon/SMS,
Google/Facebook/Apple, MFA), onboarding és profil, előfizetéses csomagok (Stripe), számlázás (Billingo), támogatás
(GYIK, AI-asszisztens, jegyek), értesítések (harang és push), jogi megfelelőség (ÁSZF/adatvédelmi elfogadás régiónként
és országonként, süti-hozzájárulás), felhasználó-biztonság (tiltás, jelentés, fellebbezés), GDPR-adatexport és fióktörlés,
admin felület, hibabejelentő, hat nyelv (hu, en, de, fr, es; az arab fordítások megvannak, de RTL nélkül nincs engedélyezve).

Az üzleti funkciókat (a saját termék moduljait) erre a vázra kell ráépíteni. A csomag-korlátok helye a
`App\Enums\SubscriptionPlan` enum.

## Technológia

| Réteg | Mi |
| --- | --- |
| Alkalmazás | Laravel 13, PHP 8.5, Blade + Turbo, Vite, Bootstrap/Tailwind |
| Relációs adat | MySQL (élesben Aurora), primary/replica |
| Nagy forgalmú adat | DynamoDB (értesítések, fizetési napló, audit, jogi elfogadások, push-tokenek) |
| Cache, session | Redis |
| Queue | Redis lokálisan, SQS élesben (`mail`, `default`, `audit-logs`, `external`) |
| Fizetés, számla | Stripe (Laravel Cashier), Billingo |

Kapcsolódó repók: `booker-infra` / `booker-infra-dev` (Terraform), `booker-commands` (deploy szkriptek).

## Helyi indítás röviden

A teljes, lépésenkénti útmutató (előfeltételek, privát composer-csomagok, tanúsítványok, hibaelhárítás) az alkalmazáson
belül van: **`/admin/docs/deploy-local`** (Superadmin belépés kell). A lényeg:

```bash
cp .env.example .env                       # majd APP_URL és a szükséges kulcsok
./start-docker.sh                          # MySQL primary/replica, Redis, DynamoDB Local, nginx, PHP
docker compose exec base-saas-php composer install
npm ci && npm run build
docker compose exec base-saas-php php artisan key:generate
docker compose exec base-saas-php php artisan migrate
docker compose exec base-saas-php php artisan dynamodb:create-tables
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
`config/admin-docs.php`): üzemeltetés és telepítés, adatbázisok, AWS, modulok (belépés, értesítések, fizetés,
számlázás, kimenő levelek), jogi ellenőrzőlisták és a nyitott teendők. A fejlesztői és AI-asszisztens
konvenciókat az `AGENTS.md` foglalja össze (a projekt-specifikus rész forrása: `.ai/guidelines/base-saas.md`).
