#!/usr/bin/env bash
# ShopFlow queue worker (Redis queue). Run in its own terminal tab after `bin/services.sh start`:
#   bin/worker.sh            # keeps running; stop with Ctrl-C
#   bin/worker.sh --once     # process one job and exit (handy for checks)
# Restart it after changing job code (workers keep the old code in memory).
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
export PATH="$ROOT/bin/shims:$PATH"
cd "$ROOT/backend"
# `default` = cache warm-ups, notifications, broadcasts; `exports` = CSV exports (long jobs).
exec php artisan queue:work redis --queue=default,exports --tries=3 --max-time=3600 "$@"
