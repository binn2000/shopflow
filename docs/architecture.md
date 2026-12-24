# Architecture

_Actual architecture as of 2026-12-24 (derived from code). Cache, job, event and channel registries are at the end._

## Overview

```
Flutter app (mobile / web) ── Bearer token (Sanctum) ──► /api/v1 ─┐
Browser ── session ──► Filament admin /admin ────────────────────┤  one Laravel 13 app,
Customer ── session ──► public shop /shop ───────────────────────┤  same Actions and rules
SePay ── API key ──► /api/v1/webhooks/sepay ─────────────────────┘
                                   │
        MariaDB 10.11 (:3307) ◄────┼────► Redis (:6380): cache, queue, locks
                                   ▼ after commit
                     events → queue worker → notifications, mail, broadcasts (Reverb) → apps and admin
```
No microservices. A queue worker, Reverb and the scheduler run beside the web process.

## Repository Structure

```
backend/   Laravel 13 (API + Filament admin + public shop)
mobile/    Flutter app
deploy/    production Docker Compose stack (deployment.md)
docs/      this documentation + pricing-test-vectors.json and screenshots
bin/       project toolchain: php (8.5), shims (php/node/npm/npx), services.sh, worker.sh, reverb.sh
CLAUDE.md  task backlog, ADRs, session handoff
```

## Web

- **Admin:** Filament 5 at `/admin`, tenant = `Company` (`/admin/{company}`). Access: Super Admin or `admin.access` (Owner, Manager).
  Catalog, customers, stores, users; stock, ledger, adjustments, transfers; orders, online orders, stock conflicts, delivery areas, cash shifts; suppliers, purchase orders, supplier payables; sales/purchase/stock report pages, exports, audit log.
- Forms call the same Actions and Policies as the API.
- **Public shop:** Blade + Tailwind at `/shop` (VI/EN), off (404) until `STOREFRONT_STORE_ID` is set. Web orders hold stock and become a sale through `Checkout` when staff complete them (ADR-036 – 039).
- Printable receipt at `/receipts/{order}` for signed-in staff.

## Mobile

- Flutter 3.41 / Dart 3.11, Riverpod 2.6 (classic `Notifier`/`AsyncNotifier`, no codegen), Dio, GoRouter, flutter_secure_storage, `gen_l10n` (EN/VI).
- Feature-first `lib/features/<feature>/{data,domain,presentation}`; `core/` (config, l10n, network, realtime, router, storage, utils), `shared/`.
- Layering in practice: Widget → Riverpod controller → Repository (→ RemoteDataSource) → Dio. A UseCase layer exists **only in auth**; other features call repositories from controllers.
- Screens cover POS, orders, cash drawer, catalog, customers, stock and transfers, purchasing and payables, web orders, stock conflicts, reports, staff, audit, exports and notifications.
- Navigation: GoRouter with auth redirect; from 900 px wide a navigation rail (`AppShell`, ADR-026).
- Offline selling (ADR-035): sembast store (file on mobile, IndexedDB on web) with a catalog copy and a queue of sales; `web/sw.js` lets the web build reload offline.

## Backend

- `Request → (auth:sanctum, active, store.access) → FormRequest → thin Controller → Action / Service → Eloquent → DB`.
- `app/Actions/*` one use case each; `app/Services/InventoryService` is the only writer of stock; `app/Pricing` pricing engine; `app/Storefront` shop catalog, holds, VietQR and customer mail; `app/{Audit,Cash,Exports,Purchasing,Reports,Support}` for their areas.
- Validation: FormRequests (+ shared rule traits); admin forms mirror them.
- Errors: rendered in `bootstrap/app.php` into the envelope for `/api/*` (401/403/404/405/409/422/429/500, no internals); `InsufficientStockException` renders itself (409 with shortages).
- Cache and queue run on Redis (ADR-023). Only the store dashboard is cached. Domain events are dispatched after commit (ADR-024). CSV exports are built by a queued job on the `exports` queue.

## Database

- MariaDB 10.11, Eloquent ORM, incremental migrations per task (never edited after running). Tables: [database.md](database.md); diagrams: [erd.md](erd.md).
- Core relations: `companies` 1–n stores/catalog/customers/users; `products` 1–n `product_variants` (exactly one active default); `inventories` = store × variant; `inventory_transactions` append-only ledger with a polymorphic `reference`; documents (orders, returns, receipts, adjustments, transfers) reference the ledger.
- Soft deletes: products, variants, customers, suppliers. Uniques include soft-deleted rows (SKU, barcode, phone, email stay reserved).

## Shared Packages

None. PHP and Dart pricing implementations are kept in sync by shared vectors (`docs/pricing-test-vectors.json`).

## Authentication

- API: Laravel Sanctum personal access tokens (`Authorization: Bearer`), 30-day expiry, login throttled 5/min per email+IP. No refresh tokens. Inactive users are refused.
- Flutter: token only in flutter_secure_storage; Dio interceptor adds it; a 401 on an authenticated call clears the session.
- Admin: Laravel session login (Filament).
- Authorization: roles → permissions (`PermissionCatalog`, seeded) → Gate ability per permission (+ Super Admin `Gate::before`) → Policies / `can:` / FormRequest `authorize()`. Store scope via `store_user` or `stores.access_all`; company scope via `CompanyContext` (Super Admin uses `X-Company-Id`).

## API Communication

- REST JSON, `/api/v1`, envelope `{success, message, data | errors}`, lists `data: {items, meta}`. The SePay webhook answers SePay's own contract instead.
- Company-scoped resources at top level; store-scoped resources nested under `/stores/{store}/…`.
- Full contract: [api.md](api.md). Flutter maps errors to `ApiException(message, statusCode, errors)`.

## Data Flow

- Stock change: Action → `InventoryService::move(store, type, lines, reference, user)` → lock rows (variant-id order) → check (no negatives, held goods count for sales) → update quantity + ledger row, inside the caller's transaction. Only an offline sale may go negative (ADR-035).
- Checkout: the till shows `PricingCalculator` totals → `POST /stores/{store}/orders` → one transaction: server recalculates, checks `expected_total`, discount approval and payments, writes order/items/payments, moves stock. Events fire after commit.
- Web order: shop → `online_orders` (holds goods, 24 h if unpaid) → staff confirm payment / SePay → completed through `Checkout`.

## Important Architectural Constraints

- Never update `inventories.quantity` outside `InventoryService`; every change writes a ledger row.
- Money is integer VND end-to-end; percentage maths go through `Money::roundHalfUp` (PHP) / `roundHalfUp` (Dart).
- Prices VAT-inclusive; change the pricing algorithm only together with the shared vectors and both tests.
- Never take `company_id` from request bodies; other companies' records answer 404.
- Admin forms: `scopedUnique`/`scopedExists` or explicit company filters; relationship pickers need server-side tenant checks.
- Server is the source of truth for permissions and totals; Flutter checks are UI hints only.

## Registries (every cache key, job and broadcast event must be listed here before it is added)

| Cache key | TTL | Invalidation | Task |
|---|---|---|---|
| `dashboard:v1:store:{storeId}:{Y-m-d}` (local day in `REPORT_TIMEZONE`; stored in Redis as `shopflow-database-shopflow-cache-` + key) | 60 s | `RefreshDashboardCache` listener on `OrderCompleted` / `OrderCancelled` / `OrderReturned` forgets it and queues a warm-up; stock changes from adjustments, transfers and goods receipts do not invalidate (the TTL bounds the staleness); a new local day uses a new key | 023 |
| Laravel rate limiter keys (`login` limiter, 5/min per email + IP) | 60 s, set by the framework | expire on their own | 023 |

| Job | Queue | tries/backoff | Idempotency | Task |
|---|---|---|---|---|
| `App\Jobs\WarmDashboardCache(storeId)` — rebuilds the dashboard cache after a sale or cancellation | `default` (Redis), `after_commit` | tries 3, backoff 5 / 30 / 120 s, timeout 30 s (< `retry_after` 180 s); `failed()` logs a warning and the dashboard computes itself on demand | Overwrites one cache entry with fresh data, so a retry or duplicate is harmless; `ShouldBeUnique` per store for 30 s coalesces bursts of sales into one warm-up | 024 |
| `App\Jobs\GenerateExport(exportId)` — builds a CSV export and notifies the requester | `exports` | tries 3, backoff 30 / 120 / 300 s, timeout 120 s (< `retry_after` 180 s); a too-large export fails at once (no retry); `failed()` marks the export failed with a generic message and logs the real error | The file path is derived from the export id and overwritten; an export that is already `ready` is skipped, so a retry or duplicate neither rewrites the file nor sends a second notification; `ShouldBeUnique` per export | 028 |
| Queued listeners `SendLowStockNotifications`, `SendOrderCancelledNotifications`, `SendGoodsReceivedNotifications`, `SendManagementActivityNotification`, `SendOnlineOrderNotifications`, `SendOrderReviewNotifications` — pick the recipients and send the notifications | `default` | tries 3, backoff 10 / 60 / 300 s; `failed()` logs a warning | At-least-once: a retry after a partial failure may deliver a duplicate message (informational only) | 025 / 2026-10-13 |
| Queued notifications (`LowStock`, `OrderCancelled`, `GoodsReceived`, `ManagementActivityNotification`, `ExportReady`) — one queued send per channel (database, broadcast, and mail for low stock / export ready) | `default` | tries 3, backoff 10 / 60 / 300 s | As above | 025 / 2026-10-13 |

Management activity notifications go to users with `reports.view` and access to the affected store (or company-scoped report access for company-level supplier payments). They cover purchase-order placement and full receipt, stock adjustments, sent/received transfers and shortages, supplier returns/payments, and customer returns. The existing per-order sale notification remains intentionally absent; cancellations and low-stock crossings retain their existing alerts.

Failed jobs are stored in the `failed_jobs` table (`queue.failed` = `database-uuids`); inspect with `php artisan queue:failed`, retry with `queue:retry`. Worker: `bin/worker.sh`.

| Broadcast event | Channel | Payload | Task |
|---|---|---|---|
| `order.completed` (`OrderCompleted`) | `private-store.{storeId}` — joinable with `reports.view` + access to the store | `{store_id, order_id, code, total}` (no customer, items or payments) | 026 |
| `order.cancelled` (`OrderCancelled`) | `private-store.{storeId}` | same | 026 |
| `order.returned` (`OrderReturned`) | `private-store.{storeId}` | `{store_id, order_id, return_id, refund_amount}` | 029 |
| `stock.changed` (`StockChanged`, from `InventoryService::move`, after commit) | `private-stock.{storeId}` — joinable with `inventory.view` + access to the store | `{store_id, type, variant_ids}` (ids only) | 028 |
| `notification.created` (`BroadcastNotificationCreated`) | `private-user.{userId}` — only that user | `{kind, title, body, data:{ids}, id, type}` | 026 |
| `online_order.changed` (`OnlineOrderChanged`) | `private-web.{storeId}` — `orders.view` + store access | `{store_id, online_order_id}`; clients reload via API | 2026-12-23 |

Channel authorisation lives in `routes/channels.php`, answered by `POST /api/v1/broadcasting/auth` (Sanctum bearer) for the apps and by `POST /broadcasting/auth` (web session) for the admin panel, which connects with Laravel Echo + Reverb (`config/filament.php`, `RefreshesLive` trait: list and report pages reload on `stock.changed` / `order.*` of the user's stores; polling stays as a 60 s fallback). Apps reload data through the API after an event; nothing is trusted from the socket. `InventoryService` emits one `StockChanged` per actor-driven movement after the outer transaction commits, covering sales, purchases, returns, adjustments and transfers. Server: `bin/reverb.sh` (Reverb, 127.0.0.1:8080) — broadcasts and notifications are queued, so `bin/worker.sh` must run too.

Domain events (dispatched after commit, `ShouldDispatchAfterCommit`, payload = ids/models): `OrderCompleted` / `OrderCancelled` (listener `RefreshDashboardCache`; `SendOrderCancelledNotifications` for cancellations; both also broadcast), `LowStockReached` (fired by `InventoryService` only when a decrease crosses the variant's threshold, once per crossing → `SendLowStockNotifications`), `GoodsReceived` (partial receipt → PO creator; full receipt also emits management activity), `ManagementActivity` (queued management notification), and `StockChanged` (inventory refresh broadcast).

Scheduler: `exports:prune` runs daily and `online-orders:expire` every ten minutes (`routes/console.php`); needs `php artisan schedule:work` (dev) or a `schedule:run` cron entry every minute.
