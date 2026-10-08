#!/usr/bin/env bash
# ShopFlow WebSocket server (Laravel Reverb) on 127.0.0.1:8080. Run in its own terminal tab:
#   bin/reverb.sh            # keeps running; stop with Ctrl-C
#   bin/reverb.sh --debug    # log every message (development only)
# Needs the keys from `php artisan reverb:install` in backend/.env and BROADCAST_CONNECTION=reverb.
# Broadcasts are queued: keep bin/worker.sh running too, otherwise nothing is pushed to the apps.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
export PATH="$ROOT/bin/shims:$PATH"
cd "$ROOT/backend"
exec php artisan reverb:start --host="${REVERB_SERVER_HOST:-127.0.0.1}" --port="${REVERB_SERVER_PORT:-8080}" "$@"
