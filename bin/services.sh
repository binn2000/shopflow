#!/usr/bin/env bash
# ShopFlow local services: MariaDB 10.11 on :3307, Redis on :6380. Data in ~/.shopflow (outside XAMPP).
set -euo pipefail
BASE="$HOME/.shopflow"; MDB=/opt/homebrew/opt/mariadb@10.11/bin; RED=/opt/homebrew/opt/redis/bin
DB_PORT=3307; REDIS_PORT=6380
mkdir -p "$BASE/mysql" "$BASE/redis"
start() {
  if [ ! -d "$BASE/mysql/mysql" ]; then
    "$MDB/mariadb-install-db" --datadir="$BASE/mysql" --auth-root-authentication-method=normal >/dev/null
  fi
  if ! "$MDB/mariadb-admin" -h127.0.0.1 -P$DB_PORT -uroot ping >/dev/null 2>&1; then
    nohup "$MDB/mariadbd" --datadir="$BASE/mysql" --port=$DB_PORT --bind-address=127.0.0.1 \
      --socket="$BASE/mysql.sock" --pid-file="$BASE/mysql.pid" --character-set-server=utf8mb4 \
      --collation-server=utf8mb4_unicode_ci >"$BASE/mysql.log" 2>&1 &
    for _ in $(seq 1 30); do "$MDB/mariadb-admin" -h127.0.0.1 -P$DB_PORT -uroot ping >/dev/null 2>&1 && break; sleep 1; done
  fi
  "$MDB/mariadb" -h127.0.0.1 -P$DB_PORT -uroot -e "CREATE DATABASE IF NOT EXISTS shopflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE DATABASE IF NOT EXISTS shopflow_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
  "$RED/redis-cli" -p $REDIS_PORT ping >/dev/null 2>&1 || \
    "$RED/redis-server" --port $REDIS_PORT --bind 127.0.0.1 --dir "$BASE/redis" --daemonize yes --logfile "$BASE/redis.log" >/dev/null
  status
}
stop() {
  "$MDB/mariadb-admin" -h127.0.0.1 -P$DB_PORT -uroot shutdown 2>/dev/null || true
  "$RED/redis-cli" -p $REDIS_PORT shutdown nosave 2>/dev/null || true
  echo stopped
}
status() {
  "$MDB/mariadb-admin" -h127.0.0.1 -P$DB_PORT -uroot ping 2>&1 | sed 's/^/mariadb:3307 /' || true
  echo "redis:$REDIS_PORT $("$RED/redis-cli" -p $REDIS_PORT ping 2>&1)"
}
"${1:-status}"
