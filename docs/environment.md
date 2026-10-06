# Environment (updated 2026-10-06)

ShopFlow uses its own toolchain; the user's other project keeps PHP 7.4 / Laravel 8 / XAMPP :3306. See CLAUDE.md §0 (source of truth) and ADR-010.

| Component | Value |
|---|---|
| Laravel / PHP | 13.34 / 8.5.2 (`bin/php`, Homebrew php@8.5) |
| Composer | 2.9.4 |
| Flutter / Dart | 3.41.4 / 3.11.1 |
| MariaDB | 10.11 (Homebrew) on 127.0.0.1:3307, data `~/.shopflow/mysql`, DBs `shopflow`, `shopflow_testing` |
| Redis | Homebrew, 127.0.0.1:6380, predis client |
| Node | 22.23.3 via nvm, ShopFlow only (`.nvmrc`, `bin/shims/node`); global default stays 18 |

## Setup
```bash
cd shopflow
bin/services.sh start                 # MariaDB :3307 + Redis :6380 (+ creates DBs)
export PATH="$PWD/bin/shims:$PATH"    # php -> 8.5 for this shell only
cd backend && cp .env.example .env && php artisan key:generate && php artisan migrate
npm install && npm run build         # Vite/Tailwind (Node 22 via shims)
php artisan serve --port=8010                     # http://127.0.0.1:8010/api/v1/health
php artisan test && vendor/bin/phpstan analyse --memory-limit=512M && vendor/bin/pint --test
cd ../mobile && flutter pub get && dart format lib test && flutter analyze && flutter test
```
Android emulator: `--dart-define=API_BASE_URL=http://10.0.2.2:8010/api/v1`.

## Admin panel
`http://127.0.0.1:8010/admin` — log in with `owner@shopflow.test` / `password` (or `manager@`, `admin@` = Super Admin). Cashier/Warehouse are refused (403).

## Notes
- Cache/queue still use the `database` driver until TASK-023/024.
- `backend-laravel8-old/` is the previous skeleton (git-ignored); delete when the user agrees.
