# Monitoring project rules

## Running things

- The app runs in Docker. Run Artisan, Composer, Pint and PHPUnit inside the PHP container: `docker exec monitoring-php-container php artisan ...`. The host PHP has no MySQL/PostgreSQL drivers.
- The `monitoring` prefix of container, network and DB names comes from `APP_SLUG` in `.env` (default `monitoring`; PHP: `config('app.slug')`, `config('app.slug_snake')`). The commands in these docs use the default; compose service names (`monitoring-php`, `monitoring-mysql`) are fixed.
- One test file: `docker exec monitoring-php-container php artisan test --compact tests/Feature/SomeTest.php`. The full suite needs more memory: `docker exec monitoring-php-container php -d memory_limit=2G vendor/bin/phpunit` (about 8 minutes, run it in the background).
- Static analysis (Larastan, level 5): `make stan`; CI fails on new errors. Fix new findings, do not grow `phpstan-baseline.neon`. Relations need `@return HasMany<Model, $this>` docblocks.
- Dusk: `make test-dusk [FILE=...]` (about 11 minutes for everything). It swaps `.env.dusk.local` in for `.env` during the run, so never run it in parallel with PHPUnit. After a JS change run `npm run build` first. Vitest runs on the host: `make test-js`.
- Never run `migrate:fresh`/`db:wipe` with `--env=testing` or without an explicit `-e DB_DATABASE=monitoring_test`: there is no `.env.testing`, so it falls back to `.env` and wipes the development database.

## Conventions

- Comments and docblocks are written in Hungarian; test method names in English.
- Every user-facing string goes through `__()` and exists in all six languages (`lang/{hu,en,de,fr,es,ar}`).
- Every new named, non-admin route needs a page name in `lang/*/route_names.php` (`ErrorReporterRouteNamesTest`).
- Middleware (`auth`, `guest`, `admin`, `bot-block`, throttles) is declared on the route in `routes/web.php`/`routes/api.php`, never in a controller constructor (the laravel/ui `Auth::routes()` scaffolding is the only exception). `RouteAuthenticationTest` requires route-level authentication; add a deliberately public route to its allowlist with a reason.
- Page-called JSON endpoints (axios) answer `expectsJson()` requests with JSON, never `redirect()->back()` (axios would follow it and download the referring page). Gate middleware redirects go through `App\Support\GateResponse`. Numeric route ids use `->whereId()` (max 18 digits), not `->whereNumber()`.
- Database schema: the project is pre-launch, every table has exactly one create migration. Change that file instead of adding an alter migration, and sync the local databases by hand.
- `suspended_at`, `restricted_at` and similar fields are not mass assignable. Update them with `forceFill()->save()` on a model instance, so the `User::booted()` cache-invalidation hooks run.
- Driver- or flag-selectable code paths (for example the DynamoDB legal-acceptance store) are not dead code. Do not delete them without asking.
- A new DynamoDB table needs: a `dynamodb:create-*-table` command, an entry in `DynamoDbCreateTables::COMMANDS` and in `DynamoDbTableProtection::tables()`, the `_dusk` cleanup in `tests/DuskTestCase.php`, and updates to the databases, deploy and request-io docs pages and to booker-infra.

## Documentation

- The project documentation is the `/admin/docs` pages: `resources/views/admin/docs/pages/{slug}.blade.php`, listed in `config/admin-docs.php`, with titles in `lang/{hu,en}/admin-docs.php`. When behaviour changes, update the relevant page in the same change. `AdminDocControllerTest` checks the consistency.
- The pages are hand-edited Hungarian HTML. Do not regenerate them. Blade interprets `{{ }}`, `{!! !!}` and `@` in prose, so escape them as HTML entities.
- The request-io page is a measured snapshot. Note route-level I/O changes in its "changes since measurement" list.
- Open business decisions and launch tasks live on `/admin/docs/todo`; remove an item there once it is closed.
