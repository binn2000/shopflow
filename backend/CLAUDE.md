# Backend (Laravel 13)

The source of truth for this project is the root [../CLAUDE.md](../CLAUDE.md). Read it first.

- Use the project-local PHP 8.5: from the repo root run `export PATH="$PWD/bin/shims:$PATH"` (do NOT install PHP globally — another local project depends on PHP 7.4).
- Start services: `../bin/services.sh start` (MariaDB :3307, Redis :6380).
- Checks: `php artisan test`, `vendor/bin/phpstan analyse --memory-limit=512M`, `vendor/bin/pint --test`.
