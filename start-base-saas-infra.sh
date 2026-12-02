#!/usr/bin/env bash
#
# Elindítja a teljes helyi base-saas-környezetet:
#
#   1. a base-saas docker-compose stack-et (lásd start-docker.sh)
#   2. a booker-node real-time réteget (../booker-node, `npm run dev`) a
#      hoszton, a :4010 porton - az élő értesítések, a chat push-a és az
#      online-státusz nélküle nem működnek (CHAT_REALTIME_WS_URL, lásd .env).
#      Háttérben fut, a logja storage/logs/booker-node.log, a PID-je
#      storage/logs/booker-node.pid.
#
# Leállítás: ./start-base-saas-infra.sh stop (csak a booker-node-ot állítja le,
# a docker stack-et nem - ahhoz: docker compose down).

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

NODE_DIR="$(cd "$SCRIPT_DIR/../booker-node" 2>/dev/null && pwd || true)"
NODE_PORT=4010
NODE_HEALTH_URL="http://localhost:${NODE_PORT}/health"
NODE_LOG="$SCRIPT_DIR/storage/logs/booker-node.log"
NODE_PID_FILE="$SCRIPT_DIR/storage/logs/booker-node.pid"

GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m'

log()  { echo -e "${GREEN}[start-base-saas-infra]${NC} $*"; }
warn() { echo -e "${YELLOW}[start-base-saas-infra]${NC} $*"; }
err()  { echo -e "${RED}[start-base-saas-infra]${NC} $*" >&2; }

node_is_healthy() {
    curl -fsS -m 2 "$NODE_HEALTH_URL" >/dev/null 2>&1
}

stop_node() {
    if [ -f "$NODE_PID_FILE" ] && kill -0 "$(cat "$NODE_PID_FILE")" 2>/dev/null; then
        # A setsid miatt a PID egyben a process-csoport vezetője is: a
        # `node --watch` gyerekfolyamatát is leállítjuk vele.
        kill -- "-$(cat "$NODE_PID_FILE")" 2>/dev/null || kill "$(cat "$NODE_PID_FILE")"
        rm -f "$NODE_PID_FILE"
        log "booker-node leállítva."
    else
        rm -f "$NODE_PID_FILE"
        warn "Ezzel a szkripttel indított booker-node nem fut."
    fi
}

if [ "${1:-}" = "stop" ]; then
    stop_node
    exit 0
fi

if [ -z "$NODE_DIR" ] || [ ! -f "$NODE_DIR/package.json" ]; then
    err "A booker-node repó nem található a ${SCRIPT_DIR}/../booker-node helyen."
    exit 1
fi

log "[1/2] Docker stack indítása (start-docker.sh)..."
"$SCRIPT_DIR/start-docker.sh"

log "[2/2] booker-node indítása (${NODE_DIR})..."
if node_is_healthy; then
    log "A booker-node már fut (${NODE_HEALTH_URL}) - kihagyva."
else
    if [ ! -d "$NODE_DIR/node_modules" ]; then
        log "node_modules hiányzik, npm ci..."
        (cd "$NODE_DIR" && npm ci)
    fi

    mkdir -p "$(dirname "$NODE_LOG")"
    cd "$NODE_DIR"
    setsid nohup npm run dev >>"$NODE_LOG" 2>&1 < /dev/null &
    echo $! >"$NODE_PID_FILE"
    cd "$SCRIPT_DIR"

    log "Várakozás, amíg a booker-node válaszol (max 30s)..."
    for _ in $(seq 1 15); do
        if node_is_healthy; then
            break
        fi
        sleep 2
    done

    if ! node_is_healthy; then
        err "A booker-node nem indult el 30s alatt. Utolsó logsorok (${NODE_LOG}):"
        tail -n 30 "$NODE_LOG" || true
        exit 1
    fi

    log "booker-node fut (PID: $(cat "$NODE_PID_FILE"), log: ${NODE_LOG})."
fi

log "Kész. Leállítás (csak a booker-node): ./start-base-saas-infra.sh stop"
