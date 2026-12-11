#!/usr/bin/env bash
#
# Elindítja a monitoring docker-compose stack-et a helyes sorrendben, figyelembe
# véve a MySQL primary -> replica (Aurora writer/reader endpoint local
# megfelelője, lásd /admin/docs/aurora) függőségeket:
#
#   1. monitoring-mysql (primary) + monitoring-mysql-replica felhúzása, megvárva,
#      amíg mindkettő healthy
#   2. monitoring-mysql-replica-init lefuttatása és bevárása (ez állítja be/
#      indítja a tényleges replikációt - amíg ez le nem fut, a replica
#      olvasásra használhatatlan, PHP-nek nem szabad előtte elindulnia)
#   3. monitoring-redis / monitoring-dynamodb (nincs bennük semmi MySQL-függés,
#      a primary/replica indulásával párhuzamosan mennek)
#   4. monitoring-php + monitoring-queue-worker + monitoring-scheduler (csak ezután, hogy a DB_READ_HOST
#      már valódi replikált adatot szolgáljon ki)
#   5. monitoring-nginx + monitoring-dynamodb-admin
#   6. monitoring-stripe-cli (Stripe webhook-fogadás helyben, lásd
#      /admin/docs/payment 2.4 pont) - csak akkor, ha a .env-ben már ki van
#      töltve a STRIPE_SECRET, különben nincs értelme elindítani (a konténer
#      hitelesítő adat nélkül úgyis csak hibázna és restart-loopolna).
#
# A monitoring-selenium (Dusk böngésző-tesztekhez) szándékosan NINCS ebben - azt
# csak teszteléskor érdemes külön felhúzni: `docker compose up -d monitoring-selenium`.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

COMPOSE=(docker compose)

# A projekt azonosítója: környezeti változó, különben az .env APP_SLUG sora,
# különben monitoring (lásd README "Új termék indítása"). Konténer- és network-nevek
# ebből képződnek; a compose service-nevek ("monitoring-mysql" stb.) fixek.
if [ -z "${APP_SLUG:-}" ] && [ -f .env ]; then
    APP_SLUG="$(grep -E '^APP_SLUG=' .env | tail -n 1 | cut -d= -f2- | tr -d "\"' \r" || true)"
fi
APP_SLUG="${APP_SLUG:-monitoring}"

GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m'

log()  { echo -e "${GREEN}[start-docker]${NC} $*"; }
warn() { echo -e "${YELLOW}[start-docker]${NC} $*"; }
err()  { echo -e "${RED}[start-docker]${NC} $*" >&2; }

wait_healthy() {
    local name="$1" timeout="${2:-180}" waited=0 status

    log "Várakozás, amíg a(z) ${name} healthy lesz (max ${timeout}s)..."
    while true; do
        status="$(docker inspect --format '{{.State.Health.Status}}' "$name" 2>/dev/null || echo "missing")"

        if [ "$status" = "healthy" ]; then
            log "${name} healthy."
            return 0
        fi

        if [ "$status" = "missing" ]; then
            err "${name} konténer nem található (nem indult el?)."
            return 1
        fi

        if [ "$waited" -ge "$timeout" ]; then
            # A Docker health-státusz cache-elt, elképzelhető, hogy csak lassan
            # frissül (pl. egy korábbi restart-sorozat után) - egy közvetlen
            # ping-gel még megpróbáljuk, mielőtt tényleg hibaként kezelnénk.
            if docker exec "$name" mysqladmin ping -h localhost -uroot -proot >/dev/null 2>&1; then
                warn "${name} Docker health-státusza még '${status}', de a közvetlen mysqladmin ping válaszol - folytatom."
                return 0
            fi

            err "${name} nem lett healthy ${timeout}s alatt (jelenlegi állapot: ${status})."
            docker logs --tail 50 "$name" || true
            return 1
        fi

        sleep 2
        waited=$((waited + 2))
    done
}

require_running() {
    local name="$1"

    if [ "$(docker inspect --format '{{.State.Running}}' "$name" 2>/dev/null)" != "true" ]; then
        err "${name} nem fut."
        docker logs --tail 50 "$name" || true
        exit 1
    fi
}

log "[1/6] MySQL primary + replica, valamint Redis/DynamoDB indítása..."
"${COMPOSE[@]}" up -d monitoring-mysql monitoring-mysql-replica monitoring-redis monitoring-dynamodb

wait_healthy "${APP_SLUG}-mysql-container" 180
wait_healthy "${APP_SLUG}-mysql-replica-container" 180

log "[2/6] Replikáció beállítása/ellenőrzése (monitoring-mysql-replica-init)..."
"${COMPOSE[@]}" up -d monitoring-mysql-replica-init

exit_code="$(docker wait "${APP_SLUG}-mysql-replica-init-container")"
if [ "$exit_code" != "0" ]; then
    err "A monitoring-mysql-replica-init sikertelenül futott le (exit code: ${exit_code}). Log:"
    docker logs "${APP_SLUG}-mysql-replica-init-container"
    exit 1
fi
log "Replikáció rendben (lásd /admin/docs/aurora)."

log "[3/6] Redis/DynamoDB állapotának ellenőrzése..."
require_running "${APP_SLUG}-redis-container"
require_running "${APP_SLUG}-dynamodb-container"

log "[4/6] PHP-FPM + queue worker + scheduler indítása..."
"${COMPOSE[@]}" up -d monitoring-php monitoring-queue-worker monitoring-scheduler

log "[5/6] nginx + dynamodb-admin indítása..."
"${COMPOSE[@]}" up -d monitoring-nginx monitoring-dynamodb-admin

log "[6/6] Stripe CLI indítása (webhook-fogadás helyben)..."
if [ -f .env ] && grep -q '^STRIPE_SECRET=sk_' .env; then
    "${COMPOSE[@]}" up -d monitoring-stripe-cli
else
    warn "STRIPE_SECRET nincs kitöltve a .env-ben - monitoring-stripe-cli kihagyva."
    warn "Állítsd be (Stripe Dashboard > Developers > API keys, teszt mód), majd: docker compose up -d monitoring-stripe-cli"
fi

log "Kész. Elérhetőségek:"
HTTPS_PORT="$(grep -E '^HOST_PORT_HTTPS=' .env 2>/dev/null | cut -d= -f2)"; HTTPS_PORT="${HTTPS_PORT:-443}"
HTTP_PORT="$(grep -E '^HOST_PORT_HTTP=' .env 2>/dev/null | cut -d= -f2)"; HTTP_PORT="${HTTP_PORT:-70}"
ADMIN_PORT="$(grep -E '^HOST_PORT_DYNAMODB_ADMIN=' .env 2>/dev/null | cut -d= -f2)"; ADMIN_PORT="${ADMIN_PORT:-8001}"
log "  https://${APP_SLUG}.test:${HTTPS_PORT}   (mkcert tanúsítvány)"
log "  http://${APP_SLUG}.test:${HTTP_PORT}       (dev http)"
log "  http://localhost:${ADMIN_PORT}        (dynamodb-admin)"

"${COMPOSE[@]}" ps
