#!/bin/sh
# Caches live in each container's own filesystem, so every container builds them when it starts (they depend on the
# environment it was started with). Output goes to stderr: backup.sh reads this image's stdout as the database dump.
set -e
for cache in config route view event; do
  php artisan "$cache:cache" >&2
done
exec "$@"
