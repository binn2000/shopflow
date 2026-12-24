#!/usr/bin/env bash
# Database backup (TASK-034): consistent dump of the production MariaDB, compressed, rotated.
#   deploy/backup.sh                    # writes deploy/backups/shopflow-YYYYmmdd-HHMMSS.sql.gz
# Cron example (daily 02:30, keep 14):  30 2 * * * /srv/shopflow/deploy/backup.sh >> /var/log/shopflow-backup.log 2>&1
# Restore:  gunzip -c backups/<file>.sql.gz | mysql -h HOST -u USER -p DATABASE   (see docs/deployment.md)
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"
KEEP="${BACKUP_KEEP:-14}"
set -a; source .env.production; set +a
mkdir -p backups
FILE="backups/shopflow-$(date +%Y%m%d-%H%M%S).sql.gz"

# In the running app container when there is one (a nightly backup must not depend on the image tag
# of the current checkout); before the first start, in a one-off container of the image deploy.sh built.
if [[ -n "$(docker compose --env-file .env.production ps --status running -q app)" ]]; then
  in_app=(exec -T)
else
  in_app=(run --rm --no-deps -T)
  export SHOPFLOW_TAG="${SHOPFLOW_TAG:-$(git rev-parse --short HEAD 2>/dev/null || echo latest)}"
  docker image inspect "shopflow-app:$SHOPFLOW_TAG" >/dev/null 2>&1 || { echo "backup FAILED (no app image: run deploy.sh first)" >&2; exit 1; }
fi

# The password goes through the environment of the container, never the process list or the log.
docker compose --env-file .env.production "${in_app[@]}" -e MYSQL_PWD="$DB_PASSWORD" app \
  mariadb-dump --single-transaction --quick --routines --triggers --no-tablespaces \
  -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" "$DB_DATABASE" | gzip -9 > "$FILE.tmp"

# A dump that is empty or truncated must never replace a good backup.
if [[ "$(gzip -dc "$FILE.tmp" | tail -c 200)" != *"Dump completed"* ]]; then
  rm -f "$FILE.tmp"; echo "backup FAILED (dump incomplete)" >&2; exit 1
fi
mv "$FILE.tmp" "$FILE"; chmod 600 "$FILE"
ls -1t backups/shopflow-*.sql.gz | tail -n +"$((KEEP + 1))" | xargs -r rm -f
echo "backup ok: $FILE ($(du -h "$FILE" | cut -f1))"
