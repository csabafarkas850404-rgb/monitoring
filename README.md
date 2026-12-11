# Monitoring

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
docker compose exec monitoring-php composer install
npm ci && npm run build
docker compose exec monitoring-php php artisan key:generate
docker compose exec monitoring-php php artisan migrate
docker compose exec monitoring-php php artisan dynamodb:create-tables
docker compose exec monitoring-php php artisan db:seed
```

Az artisan-parancsok és a tesztek a `monitoring-php-container` konténerben futnak (a hoston nincs MySQL/PostgreSQL driver).
A `monitoring` előtag az `.env` `APP_SLUG` kulcsából jön (alapérték: `monitoring`), lásd lent az "Új termék indítása" szakaszt.
A `make help` listázza a gyakori parancsokat.

## Tesztek

```bash
make test           # teljes PHPUnit-csomag (SQLite, ~8 perc, 2G memória)
make test-mysql     # ugyanez MySQL-en, mint a CI
make test-dusk      # böngészőtesztek (Selenium), ~11 perc
make test-js        # Vitest (a hoston)
```

Egy fájl: `docker exec monitoring-php-container php artisan test --compact tests/Feature/SomeTest.php`.

## Dokumentáció

A projekt dokumentációja a **`/admin/docs`** oldalakon él (forrás: `resources/views/admin/docs/pages`, jegyzék:
`config/admin-docs.php`): üzemeltetés és telepítés, adatbázisok, AWS, modulok (belépés, értesítések, fizetés,
számlázás, kimenő levelek), jogi ellenőrzőlisták és a nyitott teendők. A fejlesztői és AI-asszisztens
konvenciókat az `AGENTS.md` foglalja össze (a projekt-specifikus rész forrása: `.ai/guidelines/monitoring.md`).

## Új termék indítása

A projektnév egyetlen forrása az `.env` `APP_SLUG` kulcsa (kebab-case, idézőjel nélkül; alapérték: `monitoring`),
a megjelenített név az `APP_NAME`. PHP-ban `config('app.slug')` / `config('app.slug_snake')`, a Docker-,
Makefile- és shell-oldalon ugyanez a kulcs adja a konténer- és network-neveket.

1. Klónozd a bázist, és nevezd át a remote-ot, hogy a későbbi frissítések behúzhatók maradjanak:

   ```bash
   git clone <monitoring-repo-url> my-product && cd my-product
   git remote rename origin upstream
   git remote add origin <a-termek-sajat-repoja>     # a saját repo az origin
   ```

2. Az `.env`-ben (másolat az `.env.example`-ből) állítsd be: `APP_SLUG=my-product`, `APP_NAME="My Product"`,
   `APP_URL`, `DB_DATABASE=my_product` (snake_case), `SESSION_COOKIE=my_product_session`, szükség esetén
   `JWT_AUDIENCE`. A MySQL-adatbázis neve a compose-ban a `DB_DATABASE`-ből jön.
3. Fájlok, amiket kézzel át kell írni (a Docker/nginx nem tud változót behelyettesíteni): `docker/nginx/default.conf`
   (`server_name` és a tanúsítvány fájlnevei), `docker/mysql/init.sql` (adatbázisnév), valamint a `/etc/hosts`
   bejegyzés és az mkcert tanúsítvány a `<slug>.test` névre. A `docker-compose.yml` service-nevei
   (`monitoring-php`, `monitoring-mysql` stb.) belső DNS-nevek, a termék nevét viselik (a compose nem interpolálja őket):
   új terméknél egyetlen keresés-csere kell a repóban (`monitoring-` → `<slug>-`, `monitoring_` → `<slug_snake>_`), lásd `docs/NEW-PRODUCT.md`.
4. Új termék indításához a monitoring kódja az alap: lásd `docs/NEW-PRODUCT.md` (mit kell kivenni, mit kell átírni).
5. Bázis-frissítés behúzása:

   ```bash
   git fetch upstream && git merge upstream/<branch>
   ```

A részletes helyi indítás: `/admin/docs/deploy-local`.
