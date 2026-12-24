#!/usr/bin/env bash
# ShopFlow deploy / update (TASK-034). Run on the server from the repository checkout:
#   deploy/deploy.sh            # build, back up the database, migrate, restart
#   deploy/deploy.sh --no-backup
# Idempotent: safe to run again. Never runs migrate:fresh / wipe / seed of demo data.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

[[ -f .env.production ]] || { echo "deploy/.env.production is missing (copy .env.production.example and fill it)"; exit 1; }
if grep -q "CHANGE_ME" .env.production; then echo "deploy/.env.production still contains CHANGE_ME values"; exit 1; fi
[[ -d web ]] || { echo "deploy/web is missing: put the Flutter web build there (docs/deployment.md step 5)"; exit 1; }

export SHOPFLOW_TAG="${SHOPFLOW_TAG:-$(git rev-parse --short HEAD 2>/dev/null || echo latest)}"
dc() { docker compose --env-file .env.production "$@"; }

echo "==> Building images ($SHOPFLOW_TAG)"
dc build

echo "==> Starting redis"
dc up -d redis

# After the build: a backup that had to build the image would get the build log inside the dump.
if [[ "${1:-}" != "--no-backup" ]]; then
  ./backup.sh
fi

echo "==> Applying migrations (maintenance mode on during the change)"
dc run --rm --no-deps app php artisan down --retry=10 || true
trap 'dc run --rm --no-deps app php artisan up || true' EXIT
dc run --rm app php artisan migrate --force
dc run --rm app php artisan db:seed --class=RolesAndPermissionsSeeder --force   # syncs permissions only

echo "==> Restarting services"
dc up -d --remove-orphans
dc restart web   # nginx looks up app and reverb once, at start: they may have new addresses now
dc exec -T worker php artisan queue:restart || true

# Out of maintenance mode before the readiness check: every route, health included, answers 503 while it is on.
dc exec -T app php artisan up
trap - EXIT

echo "==> Waiting for readiness"
for i in $(seq 1 30); do
  if dc exec -T web wget -qO- --header="Host: $(grep -E '^API_HOST=' .env.production | cut -d= -f2)" http://127.0.0.1/api/v1/health/ready >/dev/null 2>&1; then
    echo "Ready."; dc ps; exit 0
  fi
  sleep 2
done
echo "Not ready after 60 s. Inspect: docker compose --env-file .env.production logs --tail=100"; exit 1
