# ShopFlow

Multi-store **POS + Sales + Inventory** system: a Laravel REST API, a Filament admin panel and a Flutter app (Android, iOS, web) for cashiers, warehouse staff and managers. Portfolio project built to production-like standards: transactional checkout, an auditable stock ledger, role/store authorisation, realtime updates and a full test suite.

## What it does
- **POS** — barcode/SKU scan, VAT-inclusive pricing, line and order discounts, manager approval above the cashier limit, split payments (cash / transfer / card), idempotent checkout, receipts (PDF print).
- **Inventory** — stock per store × variant with an append-only ledger, no negative stock, stock adjustments, two-step transfers between stores, live stock updates.
- **Purchasing** — suppliers, purchase orders, partial goods receipts, returns to supplier, supplier payables with payment edit/void.
- **After-sales** — cancel, partial customer returns with proportional refunds, customer purchase history.
- **Cash drawer** — open/close shifts, pay-in/out, expected vs counted cash.
- **Management** — dashboard, sales/purchase/stock reports, CSV exports (queued), notifications, audit log, staff management.
- **Security** — Sanctum tokens, 5 roles × permissions × store scope enforced by the backend, throttled login, audited sensitive actions.

## Screenshots
Flutter app (web build) and Filament admin, from the seeded demo data.

| POS | Dashboard |
|---|---|
| ![POS](docs/screenshots/app-pos.png) | ![Dashboard](docs/screenshots/app-dashboard.png) |
| Cash drawer | Reports |
| ![Cash drawer](docs/screenshots/app-cash-drawer.png) | ![Reports](docs/screenshots/app-reports.png) |
| Orders (app) | Stock (app) |
| ![Orders](docs/screenshots/app-orders.png) | ![Stock](docs/screenshots/app-stock.png) |
| Admin: orders | Admin: stock |
| ![Admin orders](docs/screenshots/admin-orders.png) | ![Admin stock](docs/screenshots/admin-stock.png) |
| Purchase orders (app) | Audit log (app) |
| ![App purchase orders](docs/screenshots/app-purchase-orders.png) | ![App audit log](docs/screenshots/app-audit-log.png) |
| Admin: purchase orders | Admin: audit log |
| ![Admin POs](docs/screenshots/admin-purchase-orders.png) | ![Admin audit](docs/screenshots/admin-audit-log.png) |
| Admin: sales report | |
| ![Admin sales report](docs/screenshots/admin-sales-report.png) | |
| Online shop | Shop cart |
| ![Shop](docs/screenshots/shop-home.png) | ![Shop cart](docs/screenshots/shop-cart.png) |
| Shop order with VietQR | |
| ![Shop order with VietQR](docs/screenshots/shop-order.png) | |

## Stack
| Layer | Technology |
|---|---|
| API | Laravel 13, PHP 8.5, Sanctum, MariaDB 10.11, Redis (cache, queue, locks), Reverb (WebSocket) |
| Admin | Filament 5 (`/admin`), company = tenant |
| App | Flutter 3.41 — Riverpod, Dio, GoRouter, secure storage; responsive layout, Flutter Web build |
| Quality | PHPUnit (497 tests), Larastan level 5, Pint, `flutter analyze` + 278 Flutter tests, GitHub Actions CI |

```
Flutter UI → Riverpod → Repository → Dio ─▶ Laravel: Middleware → Form Request → Controller → Action/Service → Eloquent → MariaDB
                                                  └─ after commit: Events → Queue (Redis) → Notifications / Broadcast (Reverb) ─▶ apps
```
Key rules: money is integer VND; every stock change goes through one `InventoryService` inside a DB transaction with row locks; the server recalculates prices (client totals are display only); the backend, never the app, decides permissions.

## Quick start
```bash
bin/services.sh start                      # MariaDB :3307 + Redis :6380 (project-isolated)
export PATH="$PWD/bin/shims:$PATH"         # PHP 8.5 for this shell
cd backend && cp .env.example .env && php artisan key:generate && php artisan migrate --seed
php artisan serve --port=8010              # http://127.0.0.1:8010/admin  and  /api/v1/health
cd ../mobile && flutter pub get && flutter run -d chrome --dart-define=API_BASE_URL=http://127.0.0.1:8010/api/v1
```
Demo accounts and a guided walk-through: [docs/demo.md](docs/demo.md). Full setup (Node, Reverb, worker, web build): [docs/environment.md](docs/environment.md).

## Quality gates
```bash
cd backend && php artisan test && vendor/bin/phpstan analyse --memory-limit=512M && vendor/bin/pint --test && composer audit
cd mobile  && dart format lib test && flutter analyze && flutter test
```
CI ([.github/workflows/ci.yml](.github/workflows/ci.yml)) runs the same checks on every push and pull request, against a MariaDB service. Test strategy: [docs/testing.md](docs/testing.md); security review: [docs/security-audit.md](docs/security-audit.md).

## Documentation
[Architecture](docs/architecture.md) · [ERD](docs/erd.md) · [Database](docs/database.md) · [API contract](docs/api.md) · [Decisions (ADRs)](docs/decisions.md) · [Environment](docs/environment.md) · [Demo](docs/demo.md) · [Deployment](docs/deployment.md) · [Known issues](docs/known-issues.md) · [CLAUDE.md](CLAUDE.md) (backlog and project log)

## Status
Online and offline POS, a small public shop (cash on receipt or VietQR transfer), inventory, purchasing, reporting, realtime, audit, CI and security review are done. Not built: offline sync beyond sales, FCM push (needs a Firebase project), a run on a real server (the deployment stack was tried on a Mac with Colima; see the runbook).
