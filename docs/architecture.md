# Architecture

_Actual architecture as of 2026-10-07 (derived from code). Planned items are marked "planned"._

## Overview

```
Flutter app (mobile / web build) ──┐  Bearer token (Sanctum)
                                   ▼
                      Laravel 13 API  /api/v1  ──► MariaDB 10.11 (:3307)
Browser ── session ──► Filament admin /admin ─┘    (same app, same Policies/Actions)
                                                   Redis :6380 installed, NOT used yet
```
One Laravel application serves both the JSON API and the admin panel. No microservices, no queue workers, no websockets yet.

## Repository Structure

```
backend/   Laravel 13 (API + Filament admin)
mobile/    Flutter app
docs/      this documentation + api.md, database.md, environment.md, pricing-test-vectors.json
bin/       project toolchain: php (8.5), shims (php/node/npm/npx), services.sh, env.sh
CLAUDE.md  task backlog, ADRs, session handoff (partly stale — see known-issues.md)
```

## Web

- Admin only: Filament 5.9, path `/admin`, tenant = `Company` (`/admin/{company}`). Access: Super Admin or `admin.access` (Owner, Manager).
- Resources: Products (+ variants relation manager), Categories, Brands, Units, Customers, Stores (view/edit), Users, Stock (read-only), Stock ledger (read-only), Stock adjustments (create/view), Stock transfers (send/view/receive/cancel).
- Forms call the same Actions as the API (`CreateProduct`, `ManageVariants`, `CreateStockAdjustment`, `SendStockTransfer`, …) and the same Policies.
- No public website (default welcome route only).

## Mobile

- Flutter 3.41 / Dart 3.11, Riverpod 2.6 (classic `Notifier`/`AsyncNotifier`, no codegen), Dio, GoRouter, flutter_secure_storage.
- Feature-first `lib/features/<feature>/{data,domain,presentation}`; `core/` (config, network, router, storage, utils), `shared/widgets/`.
- Layering in practice: Widget → Riverpod controller → Repository (→ RemoteDataSource) → Dio. A UseCase layer exists **only in auth**; other features call repositories from controllers (documented choice for thin CRUD).
- Implemented screens: login, home menu (placeholder dashboard), products/variants, categories/brands/units (generic catalog page), customers, stock + ledger + adjust, transfers, POS cart.
- Navigation: GoRouter with auth redirect (`/splash`, `/login`, feature routes). Wide-screen layout only on `/pos`.

## Backend

- `Request → (auth:sanctum, store.access) → FormRequest → thin Controller → Action / Service → Eloquent → DB`.
- `app/Actions/*` one use case each; `app/Services/InventoryService` is the only writer of stock; `app/Pricing/*` pricing engine; `app/Support/*` helpers (ApiResponse, CompanyContext, Money, Phone, Gtin, DiscountApproval, PermissionCatalog).
- Validation: FormRequests (+ shared rule traits); admin forms mirror them.
- Errors: rendered in `bootstrap/app.php` into the envelope for `/api/*` (401/403/404/405/409/422/429/500, no internals); `InsufficientStockException` renders itself (409 with shortages).
- Cache and queue run on Redis (ADR-023). Only the store dashboard is cached. Domain events are dispatched after commit and feed three things (ADR-024): the dashboard cache, in-app/email notifications (queued) and live WebSocket pushes through Laravel Reverb. CSV exports are built by a queued job on the `exports` queue.

## Database

- MariaDB 10.11 (Homebrew, :3307), Eloquent ORM, incremental migrations per task (never edited after running). Details/ERD: `database.md`.
- Core relations: `companies` 1–n `stores`/catalog/customers/users; `products` 1–n `product_variants` (exactly one active default); `inventories` = store × variant (UNSIGNED qty); `inventory_transactions` append-only ledger with polymorphic `reference` (morph-map aliases); adjustments/transfers are documents referencing the ledger.
- Soft deletes: products, variants, customers. Uniques include soft-deleted rows (SKU, barcode, phone, email stay reserved).

## Shared Packages

None. PHP and Dart pricing implementations are kept in sync by shared vectors (`docs/pricing-test-vectors.json`).

## Authentication

- API: Laravel Sanctum personal access tokens (`Authorization: Bearer`), 30-day expiry, login throttled 5/min per email+IP. No refresh tokens.
- Flutter: token only in flutter_secure_storage; Dio interceptor adds it; any 401 on an authenticated call clears the session.
- Admin: Laravel session login (Filament).
- Authorization: roles → permissions (`PermissionCatalog`, seeded) → Gate ability per permission (+ Super Admin `Gate::before`) → Policies / `can:` / FormRequest `authorize()`. Store scope via `store_user` or `stores.access_all`; company scope via `CompanyContext` (Super Admin uses `X-Company-Id`).

## API Communication

- REST JSON, `/api/v1`, envelope `{success, message, data | errors}`, lists `data: {items, meta}`.
- Company-scoped resources at top level (`/products`, `/customers`, …); store-scoped resources nested under `/stores/{store}/…`.
- Full contract: `api.md`. Flutter maps errors to `ApiException(message, statusCode, errors)`.

## Data Flow

- Stock change: Action → `InventoryService::move(store, type, lines, reference, user)` → insertOrIgnore rows → `lockForUpdate` (variant-id order) → check (no negatives, 409 lists all shortages) → update qty + ledger row, inside the caller's transaction.
- POS (current): scan → `GET /variants/lookup` → client cart → client `PricingCalculator` for display; manager approval via `POST /pos/discount-approvals`. **Checkout (planned):** server recalculates with `PriceCalculator`, verifies approval, writes order/items/payment and `move(Sale)` in one transaction.

## Important Architectural Constraints

- Never update `inventories.quantity` outside `InventoryService`; every change writes a ledger row.
- Money is integer VND end-to-end; all percentage maths go through `Money::roundHalfUp` (PHP) / `roundHalfUp` (Dart).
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
| Queued listeners `SendLowStockNotifications`, `SendOrderCancelledNotifications`, `SendGoodsReceivedNotifications`, `SendManagementActivityNotification` — pick the recipients and send the notifications | `default` | tries 3, backoff 10 / 60 / 300 s; `failed()` logs a warning | At-least-once: a retry after a partial failure may deliver a duplicate message (informational only) | 025 / 2026-10-13 |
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
| `stock.changed` (`StockChanged`) | `private-stock.{storeId}` — `inventory.view` + store access | `{store_id, type, variant_ids}`; clients reload stock/ledger via API | 2026-10-13 |

Channel authorisation lives in `routes/channels.php`, answered by `POST /api/v1/broadcasting/auth` (Sanctum bearer) for the apps and by `POST /broadcasting/auth` (web session) for the admin panel, which connects with Laravel Echo + Reverb (`config/filament.php`, `RefreshesLive` trait: list and report pages reload on `stock.changed` / `order.*` of the user's stores; polling stays as a 60 s fallback). Apps reload data through the API after an event; nothing is trusted from the socket. `InventoryService` emits one `StockChanged` per actor-driven movement after the outer transaction commits, covering sales, purchases, returns, adjustments and transfers. Server: `bin/reverb.sh` (Reverb, 127.0.0.1:8080) — broadcasts and notifications are queued, so `bin/worker.sh` must run too.

Domain events (dispatched after commit, `ShouldDispatchAfterCommit`, payload = ids/models): `OrderCompleted` / `OrderCancelled` (listener `RefreshDashboardCache`; `SendOrderCancelledNotifications` for cancellations; both also broadcast), `LowStockReached` (fired by `InventoryService` only when a decrease crosses the variant's threshold, once per crossing → `SendLowStockNotifications`), `GoodsReceived` (partial receipt → PO creator; full receipt also emits management activity), `ManagementActivity` (queued management notification), and `StockChanged` (inventory refresh broadcast).

Scheduler: `exports:prune` runs daily (`routes/console.php`); needs `php artisan schedule:work` (dev) or a `schedule:run` cron entry every minute.
