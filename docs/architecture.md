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
backend-laravel8-old/  untouched old skeleton, git-ignored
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
- Cache and queue run on Redis (ADR-023). Only the store dashboard is cached; the only queued job warms that cache. Domain events (`OrderCompleted`, `OrderCancelled`) are dispatched after commit; their listener refreshes the dashboard cache. Notifications and broadcasting are not used yet (broadcast driver `log`).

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

## Registries (required before adding cache / jobs / broadcasts — currently all empty)

| Cache key | TTL | Invalidation | Task |
|---|---|---|---|
| `dashboard:v1:store:{storeId}:{Y-m-d}` (local day in `REPORT_TIMEZONE`; stored in Redis as `shopflow-database-shopflow-cache-` + key) | 60 s | `RefreshDashboardCache` listener on `OrderCompleted` / `OrderCancelled` forgets it and queues a warm-up; stock changes from adjustments, transfers and goods receipts do not invalidate (the TTL bounds the staleness); a new local day uses a new key | 023 |
| Laravel rate limiter keys (`login` limiter, 5/min per email + IP) | 60 s, set by the framework | expire on their own | 023 |

| Job | Queue | tries/backoff | Idempotency | Task |
|---|---|---|---|---|
| `App\Jobs\WarmDashboardCache(storeId)` — rebuilds the dashboard cache after a sale or cancellation | `default` (Redis), `after_commit` | tries 3, backoff 5 / 30 / 120 s, timeout 30 s (< `retry_after` 90 s); `failed()` logs a warning and the dashboard computes itself on demand | Overwrites one cache entry with fresh data, so a retry or duplicate is harmless; `ShouldBeUnique` per store for 30 s coalesces bursts of sales into one warm-up | 024 |

Failed jobs are stored in the `failed_jobs` table (`queue.failed` = `database-uuids`); inspect with `php artisan queue:failed`, retry with `queue:retry`. Worker: `bin/worker.sh`.

| Broadcast event | Channel | Payload | Task |
|---|---|---|---|
| _(none)_ | | | |

Domain events (dispatched after commit, `ShouldDispatchAfterCommit`, **no listeners yet** — notifications/realtime attach in TASK-025/026): `App\Events\OrderCompleted`, `App\Events\OrderCancelled` (payload: the order).
