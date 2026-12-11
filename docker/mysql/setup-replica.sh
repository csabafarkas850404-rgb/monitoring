#!/usr/bin/env bash
#
# Beállítja a MySQL primary -> replica replikációt lokális docker-compose
# fejlesztői környezethez (lásd /admin/docs/aurora - ez a helyi megfelelője
# annak, amit élesben az Aurora writer/reader endpoint automatikusan tud).
#
# Idempotens: ha a replica már replikál, nem csinál semmit - tehát
# `docker compose up` bármikor újrafuttatható anélkül, hogy elrontaná a
# már működő replikációt vagy elveszne bármi adat.
#
# GTID auto-position-t használ (SOURCE_AUTO_POSITION=1), ezért a primary
# MEGLÉVŐ adatával is működik - nem kell a primary adatát törölni ehhez
# (a bootstrap egy friss mysqldump-ot vesz a primary aktuális állapotáról,
# GTID pozícióval együtt, és azt tölti be a replicába indulásként).

set -euo pipefail

PRIMARY_HOST="monitoring-mysql"
REPLICA_HOST="monitoring-mysql-replica"
ROOT_USER="root"
ROOT_PASSWORD="root"
REPL_USER="repl"
REPL_PASSWORD="repl_password"

mysql_primary() {
    mysql -h "$PRIMARY_HOST" -u"$ROOT_USER" -p"$ROOT_PASSWORD" --protocol=TCP "$@"
}

mysql_replica() {
    mysql -h "$REPLICA_HOST" -u"$ROOT_USER" -p"$ROOT_PASSWORD" --protocol=TCP "$@"
}

echo "[replica-init] Várakozás a primary ($PRIMARY_HOST) elérhetőségére..."
until mysql_primary -e "SELECT 1" >/dev/null 2>&1; do
    sleep 2
done

echo "[replica-init] Várakozás a replica ($REPLICA_HOST) elérhetőségére..."
until mysql_replica -e "SELECT 1" >/dev/null 2>&1; do
    sleep 2
done

echo "[replica-init] Replikációs user létrehozása a primary-n (idempotens)..."
mysql_primary <<SQL
CREATE USER IF NOT EXISTS '${REPL_USER}'@'%' IDENTIFIED BY '${REPL_PASSWORD}';
GRANT REPLICATION SLAVE ON *.* TO '${REPL_USER}'@'%';
FLUSH PRIVILEGES;
SQL

REPLICA_STATE="$(mysql_replica -N -e "SHOW REPLICA STATUS\G" 2>/dev/null | grep -c 'Replica_IO_Running: Yes' || true)"

if [ "$REPLICA_STATE" -ge 1 ]; then
    echo "[replica-init] A replikáció már fut, nincs teendő (csak a super_read_only-t biztosítjuk, mert az nem marad meg konténer-restart között)."
    mysql_replica -e "SET GLOBAL super_read_only = ON;"
    mysql_replica -e "SHOW REPLICA STATUS\G" | grep -E "Source_Host|Replica_IO_Running|Replica_SQL_Running|Seconds_Behind_Source"
    exit 0
fi

echo "[replica-init] Replika GTID/replikációs állapotának törlése (tiszta lappal induljon a friss dump betöltése előtt - ez egy korábbi, félbeszakadt próbálkozás után is biztonságossá teszi az újrafuttatást)..."
# super_read_only=OFF: ha egy korábbi (akár csak részben sikeres) futás már
# bekapcsolta, a lenti dump-betöltés íráshoz ezt vissza kell venni - a script
# végén, sikeres START REPLICA után újra bekapcsoljuk.
mysql_replica -e "SET GLOBAL super_read_only = OFF; SET GLOBAL read_only = OFF; STOP REPLICA; RESET REPLICA ALL; RESET MASTER;" || true

echo "[replica-init] Dump vétele a primary-ról (GTID pozícióval együtt)..."
DUMP_FILE="/tmp/monitoring-primary-dump.sql"
mysqldump -h "$PRIMARY_HOST" -u"$ROOT_USER" -p"$ROOT_PASSWORD" --protocol=TCP \
    --all-databases \
    --single-transaction \
    --set-gtid-purged=ON \
    --triggers \
    --routines \
    --events \
    > "$DUMP_FILE"

echo "[replica-init] Dump betöltése a replicába..."
mysql_replica < "$DUMP_FILE"
rm -f "$DUMP_FILE"

echo "[replica-init] Replikáció beállítása és indítása..."
# GET_SOURCE_PUBLIC_KEY=1: a MySQL 8 alapértelmezett caching_sha2_password
# auth pluginje titkosítatlan kapcsolaton csak úgy tud hitelesíteni, ha a
# kliens (itt: a replika I/O thread-je) lekérheti a szerver RSA publikus
# kulcsát - enélkül "Authentication requires secure connection" hibával
# elutasítaná a kapcsolatot.
mysql_replica <<SQL
STOP REPLICA;
CHANGE REPLICATION SOURCE TO
    SOURCE_HOST = '${PRIMARY_HOST}',
    SOURCE_PORT = 3306,
    SOURCE_USER = '${REPL_USER}',
    SOURCE_PASSWORD = '${REPL_PASSWORD}',
    SOURCE_AUTO_POSITION = 1,
    GET_SOURCE_PUBLIC_KEY = 1;
START REPLICA;
SQL

sleep 2

echo "[replica-init] super_read_only bekapcsolása (csak a kliens-írásokat tiltja, a replikációs SQL thread-et nem érinti)..."
mysql_replica -e "SET GLOBAL super_read_only = ON;"

echo "[replica-init] Replika állapota:"
mysql_replica -e "SHOW REPLICA STATUS\G" | grep -E "Source_Host|Replica_IO_Running|Replica_SQL_Running|Last_IO_Error|Last_SQL_Error|Seconds_Behind_Source"

echo "[replica-init] Kész."
