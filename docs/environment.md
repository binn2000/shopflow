# Environment (updated 2026-10-06)

ShopFlow uses its own toolchain; the user's other project keeps PHP 7.4 / Laravel 8 / XAMPP :3306. See CLAUDE.md §0 (source of truth) and ADR-010.

| Component | Value |
|---|---|
| Laravel / PHP | 13.34 / 8.5.2 (`bin/php`, Homebrew php@8.5) |
| Composer | 2.9.4 |
| Flutter / Dart | 3.41.4 / 3.11.1 |
| MariaDB | 10.11 (Homebrew) on 127.0.0.1:3307, data `~/.shopflow/mysql`, DBs `shopflow`, `shopflow_testing` |
| Redis | Homebrew, 127.0.0.1:6380, predis client. Cache = DB 1, queue + locks = DB 0, key prefix `shopflow-database-` (cache keys add `shopflow-cache-`) |
| Node | 22.23.3 via nvm, ShopFlow only (`.nvmrc`, `bin/shims/node`); global default stays 18 |

## Setup
```bash
cd shopflow
bin/services.sh start                 # MariaDB :3307 + Redis :6380 (+ creates DBs)
export PATH="$PWD/bin/shims:$PATH"    # php -> 8.5 for this shell only
cd backend && cp .env.example .env && php artisan key:generate && php artisan migrate
npm install && npm run build         # Vite/Tailwind (Node 22 via shims)
php artisan serve --port=8010                     # http://127.0.0.1:8010/api/v1/health
bin/worker.sh                                     # queue worker (own terminal tab); `bin/worker.sh --once` runs one job
php artisan test && vendor/bin/phpstan analyse --memory-limit=512M && vendor/bin/pint --test
cd ../mobile && flutter pub get && dart format lib test && flutter analyze && flutter test
```
Android emulator: `--dart-define=API_BASE_URL=http://10.0.2.2:8010/api/v1`.

## Flutter web (staff app)
```bash
cd mobile && flutter build web --release --dart-define=API_BASE_URL=http://127.0.0.1:8010/api/v1
cd build/web && python3 -m http.server 8090      # open http://127.0.0.1:8090
```
The build keeps its own files (`web/sw.js`), so after one visit it reloads without a connection; this needs HTTPS or localhost. The in-app Claude browser cannot register service workers, so try it in a normal browser.

The API must allow that origin: `CORS_ALLOWED_ORIGINS=http://127.0.0.1:8090` and `REVERB_ALLOWED_ORIGINS=http://127.0.0.1:8090` in `backend/.env` (restart the API and `bin/reverb.sh`). Windows ≥ 900 px wide get the navigation rail (extended ≥ 1200 px); narrower windows keep the phone layout.

## Live updates in the admin panel
With `BROADCAST_CONNECTION=reverb` and the Reverb keys in `backend/.env`, the admin pages (stock, ledger, purchase orders, orders, sales and stock reports) reload themselves when something changes, through Laravel Echo + Reverb. The browser reaches Reverb at `REVERB_HOST:REVERB_PORT` (override with `REVERB_BROWSER_HOST` / `REVERB_BROWSER_PORT` when the browser must use another address), and authorises its channels with the admin session at `/broadcasting/auth`. Keep `bin/reverb.sh` and `bin/worker.sh` running (broadcasts are queued). Without Reverb the pages poll every 15 s.

## Cash drawer
`POS_REQUIRE_OPEN_SHIFT=true` (default false) makes the till refuse cash sales while no cash shift is open at the store. Cashiers open and close the drawer in the app (Cash drawer); managers read every shift in the admin (Sales → Cash shifts).

## Receipts
The Flutter app builds the receipt as a PDF (`pdf` + `printing` packages, Roboto from `mobile/assets/fonts`, copied from the Flutter SDK because the built-in PDF fonts cannot draw Vietnamese or ₫) and opens the system print dialog (on the web, the browser's). The admin panel opens `GET /receipts/{order}` in a new tab (needs the admin session) with a print stylesheet for an 80 mm roll.

## Admin panel
`http://127.0.0.1:8010/admin` — log in with `owner@shopflow.test` / `password` (or `manager@`, `admin@` = Super Admin). Cashier/Warehouse are refused (403).

## Notes
- Cache and queue use **Redis** (`CACHE_STORE=redis`, `QUEUE_CONNECTION=redis` in `.env.example`). An existing `.env` copied before TASK-023/024 still says `database`: change those two lines and add `CACHE_PREFIX=shopflow-cache-` / `REDIS_PREFIX=shopflow-database-`.
- Redis must be running (`bin/services.sh start`, not automatic after a reboot): login throttling and the dashboard cache use it. The dashboard and orders keep working if Redis is down (errors are reported and swallowed), but login throttling does not.
- Queued jobs only run while `bin/worker.sh` is running; restart it after changing job code. Without a worker nothing breaks — warm-ups just wait in the queue and the dashboard computes itself on demand.
- Tests do not touch Redis (`phpunit.xml`: cache `array`, queue `sync`).
- `bin/services.sh stop` shuts Redis down without saving: queued jobs and cache are lost, which is fine in development.
- **Realtime (Reverb)**: in `backend/.env` keep `BROADCAST_CONNECTION=log` until you run `php artisan reverb:install` — it generates `REVERB_APP_ID/KEY/SECRET` and switches the connection to `reverb` (with `reverb` and empty keys every artisan command fails at boot). Then start `bin/reverb.sh` (127.0.0.1:8080) and keep `bin/worker.sh` running: broadcasts and notifications are queued. The keys are secrets (never commit `.env`). Physical phones need the machine's LAN address in `REVERB_SERVER_HOST`/`REVERB_HOST`; Android emulator uses `10.0.2.2` like the API.
- **Exports** are written to `storage/app/private/exports` and removed after 7 days by `exports:prune`, which needs the scheduler: `php artisan schedule:work` in a tab (or a cron `* * * * * php artisan schedule:run`). Without it old files simply stay.
- Mail uses the `log` mailer in development: emails appear in `storage/logs/laravel.log`. Set `MAIL_*` to a real SMTP service for production.
- Running the API with `php artisan serve` ignores exported shell variables (it reads `.env` only); for a one-off run against another database use `php -S 127.0.0.1:8010 -t public ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php` from `backend/public`.

## Public shop
Set `STOREFRONT_STORE_ID=<store id>` in `backend/.env`, run `npm run build` in `backend/` (styles) and open `/shop`. Staff handle orders in the admin under Sales → Online orders; product pictures are uploaded on the product form.

## Public shop settings (`backend/.env`)
`STOREFRONT_STORE_ID` turns the shop on. `STOREFRONT_DELIVERY_FEE` (20000), `STOREFRONT_FREE_DELIVERY_FROM` (300000). Bank transfer appears only with `STOREFRONT_BANK_BIN` (6-digit NAPAS code), `STOREFRONT_BANK_ACCOUNT` and `STOREFRONT_BANK_ACCOUNT_NAME`. Customer e-mail uses `MAIL_*` (`log` locally) and is queued (`bin/worker.sh`); links in it use `APP_URL`. Unpaid orders are cancelled by the scheduler (`php artisan schedule:work` locally, or `php artisan online-orders:expire`). `SEPAY_API_KEY` turns on automatic confirmation: in SePay, add a webhook to `https://<host>/api/v1/webhooks/sepay` with API Key authentication (it needs a public HTTPS address).
