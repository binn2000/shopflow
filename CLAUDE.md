# CLAUDE.md — ShopFlow (SOURCE OF TRUTH)

Multi-Store POS + Sales + Inventory Management. Portfolio project, production-like.
Read this file FIRST every session. Update it LAST every task. Detail docs live in [docs/](docs/).

```
shopflow/
├── backend/   Laravel REST API (Laravel 13, PHP 8.5 via bin/php)
├── mobile/    Flutter app (Flutter 3.41.4, Dart 3.11.1)
├── bin/       php wrapper (8.5), shims (php, node, npm, npx), env.sh, services.sh (MariaDB :3307, Redis :6380)
├── docs/      environment.md, architecture.md, database.md
└── CLAUDE.md
```

---

## 0. Environment (updated 2026-10-06, after TASK-001)

Project-isolated toolchain. The user's other project still uses PHP 7.4 / Laravel 8 / XAMPP MariaDB :3306 — **never touch those**.

| Item | Value |
|---|---|
| Laravel | **13.34** (`backend/`), Sanctum via `install:api` (installed), Pint, Larastan (phpstan level 5), predis |
| PHP for ShopFlow | **8.5.2** via `bin/php` (Homebrew `php@8.5`). The global `php` is 7.4 — do NOT use it here. Always run artisan/composer/phpunit with `export PATH="$PWD/bin/shims:$PATH"` (or `source bin/env.sh`) from the repo root first, and verify `php -v` shows 8.5 |
| Composer | 2.9.4 (shared, version-agnostic) |
| Flutter / Dart | 3.41.4 / 3.11.1 |
| Database | **Homebrew MariaDB 10.11 on 127.0.0.1:3307**, data in `~/.shopflow/mysql`, root without password (local only). DBs: `shopflow` (dev), `shopflow_testing` (PHPUnit). XAMPP MariaDB (:3306) is NOT used by ShopFlow |
| Redis | Homebrew Redis on 127.0.0.1:**6380**, data in `~/.shopflow/redis`, client `predis` |
| Node (for Vite/Tailwind) | **22.23.3 via nvm** for ShopFlow only (`.nvmrc` = 22, shims `bin/shims/{node,npm,npx}`); global nvm default stays 18 for the user's other projects. `cd backend && npm install && npm run build` |
| Start/stop services | `bin/services.sh start\|stop\|status` (must be started after each reboot) |
| Docker | not installed / not needed |
| Git | repo initialised at project root (branch `main`), **no commits yet** (commit only when user asks) |
| Old code | `backend-laravel8-old/` = untouched Laravel 8 skeleton (git-ignored, contains old .env). Safe to delete only with user's OK |

### Version rules
- Laravel 13 idioms: `bootstrap/app.php` (`withRouting/withMiddleware/withExceptions`), `routes/api.php` with `Route::prefix('v1')`, PHP 8.3+ syntax is allowed. Check docs/package constraints before adding packages (never `--ignore-platform-reqs`).
- Run tests: `cd backend && php artisan test` (uses MariaDB `shopflow_testing`, never the dev DB). Static analysis: `vendor/bin/phpstan analyse --memory-limit=512M`. Formatter: `vendor/bin/pint` (`--test` to check).
- Flutter: `cd mobile && dart format lib test && flutter analyze && flutter test`.
- Old XAMPP `mysql` DB host/port values must not be reintroduced. DB driver is `mariadb`.

---

## 1. Rules of Engagement

### Hard "never" list
Never: force push · `git reset --hard` / `clean -fd` · delete or overwrite uncommitted changes you did not make · edit a migration that has been run/committed (create a new one) · run `migrate:fresh`/`migrate:reset`/`db:wipe`/`DROP` without explicit user approval · touch production data · commit secrets (`.env`, keys, Firebase credentials, passwords) · log passwords/tokens/payment secrets · declare DONE with failing tests · implement features outside the current task · reverse an ADR silently · add microservices/Kafka/Kubernetes/CQRS/event sourcing/complex DDD/generic repositories without a real requirement · trust permissions sent by Flutter · put Dio calls in widgets · put business logic in controllers or WebSocket layer.

### Out-of-scope issues
Do not silently fix. Report as:
```
Issue:
Impact:
Recommendation:
```

### Workflow for every task
READ (this file, relevant code, tests, schema, API contract) → UNDERSTAND → PLAN → IMPLEMENT → TEST → VERIFY → REVIEW (git diff) → UPDATE DOCS → UPDATE CLAUDE.md (Current State, Backlog status, Session Handoff).
Do not code before understanding existing implementation.

### Definition of Done (all required)
- [ ] Requirement implemented
- [ ] Architecture respected
- [ ] Validation added (Form Requests)
- [ ] Authorization checked (permission + store scope, in backend)
- [ ] Error handling added (standard JSON envelope)
- [ ] Tests added/updated (critical logic mandatory)
- [ ] Existing tests pass
- [ ] Static analysis passes (`flutter analyze`; PHP: tool chosen in TASK-001)
- [ ] Formatter passes (`dart format`; PHP: tool chosen in TASK-001)
- [ ] Git diff reviewed
- [ ] Docs updated if needed
- [ ] Migration added if schema changed (never edit old ones)
- [ ] CLAUDE.md updated

### Git
Commit prefixes: `feat:` `fix:` `refactor:` `test:` `docs:` `chore:` `perf:` (e.g. `feat: add POS checkout`). Commit only when the user explicitly says so (user rule, 2026-10-06). Never push — local commits only. If uncommitted changes you didn't create exist: don't reset, delete, or overwrite.

---

## 2. Architecture (summary; details in [docs/architecture.md](docs/architecture.md))

### Backend
```
Request → Middleware → Form Request → Controller (thin) → Action/Service → Eloquent Model (Repository only if real value) → DB
```
Use: Form Requests, API Resources, Policies, Services, Actions, Jobs, Events, Notifications.
- API base: `/api/v1/...` (e.g. `/api/v1/auth/login`, `/products`, `/orders`, `/inventory`). Don't break the contract Flutter uses; breaking change ⇒ new version or documented migration.
- Response envelope (always):
  - success: `{"success": true, "message": "Success", "data": {}}`
  - error: `{"success": false, "message": "...", "errors": {}}`
  - Correct HTTP codes (401, 403, 404, 422, 429, 500). Never leak SQL, stack traces, secrets, internals (also when `APP_DEBUG=true` for `/api/*` JSON).
- AuthZ: `Role → Permission → Policy/Middleware → Controller`. Prefer permissions/policies over hard-coded role checks. Users act only on stores they belong to (`store_user`). Backend is the source of truth.
- Roles: Super Admin, Owner, Manager, Cashier, Warehouse. Permissions e.g. `products.{view,create,update,delete}`, `orders.{view,create,cancel,refund}`, `inventory.{view,adjust}`, `reports.view`.
- PHP 8.5 / Laravel 13 (see §0).

### Inventory (business-critical)
- Never just update quantity: every stock change writes an `inventory_transactions` row (purchase, sale, adjustment, transfer).
- Critical ops in `DB::transaction`; use `lockForUpdate()` on inventory rows; prevent negative stock per business rule.
- Dispatch non-critical jobs/events **after commit** (`DB::afterCommit` / `->afterCommit()`).

### Checkout (critical transaction)
```
BEGIN → validate → load products → lock inventory rows → check stock → subtotal → discount → tax → total
      → create order → order items → payment → decrease inventory → inventory transactions → COMMIT
      → (after commit) dispatch events/jobs.   Any error ⇒ ROLLBACK. Never half-done state.
```

### Redis / Queue / WebSocket / Notifications
- Redis: cache, queue, rate limiting, temp data. Every cache entry must document **key, TTL, invalidation** (register them in docs/architecture.md §Cache registry). No ad-hoc caching.
- Queue: email, push, exports, heavy reports. Jobs need `tries`/`backoff`, `failed()` handling, idempotency where applicable. Never queue what must be synchronous.
- Realtime: `Business Action → Domain Event → Broadcast → WebSocket → Flutter/Admin`. No business logic in the socket layer. Server choice pending (ADR-008).
- Notifications: in-app, FCM, email — via queue.

### Flutter
```
UI (Widget) → Riverpod → UseCase → Repository → DataSource → Dio → Laravel API
```
- Riverpod (`flutter_riverpod 2.6.x` — use classic `Notifier`/`AsyncNotifier`; check API of installed version before codegen choice), Dio, GoRouter, Flutter Secure Storage (tokens only there), Freezed/json_serializable where helpful.
- Widgets never call Dio. Feature-first: `lib/{core,features/{auth,dashboard,pos,products,inventory,orders,customers,purchases,reports,profile},shared}`; each feature may have `data/ domain/ presentation/` — skip layers for trivial features.
- Dart code must follow `analysis_options.yaml`; run `flutter analyze` and `dart format`.

### Offline POS (advanced, TASK-029/030 only)
Only after online POS is stable. Drift/SQLite local DB; `pending_sync → synced`; explicit conflict strategy required (ADR-006).

### Security
Validate uploads (MIME, extension, size, storage path). Rate-limit auth. Don't log secrets. `.env` never committed.

### Testing (mandatory for critical logic)
- Backend: Feature + Unit (PHPUnit 9 present). Inventory: purchase increases, sale decreases, cannot oversell, adjustment creates transaction, transfer correct. Orders: checkout creates order/items/payment, inventory decreased, failure rolls back. AuthZ: cashier can't do owner ops, user can't access other store.
- Flutter: POS calculation, cart, quantity, discount, error handling, API state.
- Test DB: must NOT be the dev `shopflow` DB (use a separate `shopflow_testing` schema or sqlite — decide in TASK-001; `RefreshDatabase` would wipe data otherwise). Note `phpunit.xml` currently does not set DB env.

---

## 3. Database (incremental — details in [docs/database.md](docs/database.md))

MariaDB 10.11 (Homebrew, port 3307; see ADR-010). **No Docker MySQL.** Set `Schema::defaultStringLength` not needed (utf8mb4 + modern InnoDB). Tables are created per feature, never all at once; no duplicate tables; never edit used migrations.
Planned domains (NOT created yet): Organization (companies, stores, users, roles, permissions, role_user, permission_role, store_user) · Product (categories, brands, products, product_variants, units) · Inventory (inventories, inventory_transactions, stock_adjustments, stock_transfers, stock_transfer_items) · Sales (customers, orders, order_items, payments) · Purchasing (suppliers, purchase_orders, purchase_order_items) · Promotion (coupons, promotions, promotion_products) · System (notifications, audit_logs, attachments).
Existing tables (migrated on `shopflow`): suppliers, purchase_orders, purchase_order_items, goods_receipts, goods_receipt_items (TASK-018/019/020); orders, order_items, payments (TASK-015/016/017); customers (TASK-013); stock_transfers, stock_transfer_items (TASK-012); stock_adjustments, stock_adjustment_items (TASK-011); inventories, inventory_transactions (TASK-009/010); product_variants (+barcode TASK-008; TASK-007; products.sku/price/cost_price moved there), units, products (TASK-006), brands (TASK-005), categories (TASK-004); companies, stores, roles, permissions, permission_role, role_user, store_user (TASK-003); `users`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `personal_access_tokens`.

---

## 4. Current State (update on task completion)

Status values: TODO / IN_PROGRESS / BLOCKED / DONE.

Backend
- Foundation (TASK-001): DONE — Laravel 13, `/api/v1/health`, JSON envelope + exception rendering, Pint, Larastan, 3 tests green
- Authentication (TASK-002): DONE — login/logout/me with Sanctum Bearer tokens (30-day expiry), login throttle 5/min per email+IP, 12 tests green
- Authorization (TASK-003): DONE — companies/stores/roles/permissions, Gate per permission + Super Admin `Gate::before`, `store.access` middleware, StorePolicy, `/stores` index/show/update; 30 backend tests green
- Products: IN_PROGRESS — Categories (004), Brands (005), Units + Products (006), Variants (007), Barcode (008) DONE: default-variant model, nested `/products/{id}/variants`, barcode with GTIN check digit, POS lookup `/variants/lookup`; 120 backend tests green
- Inventory: DONE — Inventory + Inventory Transactions (TASK-009/010) DONE: `InventoryService` (only writer, row locks, no negative stock, append-only ledger), store stock/ledger API, threshold settings; Stock Adjustment (011) DONE; Stock Transfer (012) DONE: two-step send → receive/cancel with in-transit state and shortage tracking; 176 backend tests green
- Customers (TASK-013): DONE — company-scoped CRUD `/customers`, phone normalisation + uniqueness, soft delete; Cashier view+create; 191 backend tests green
- POS pricing (TASK-014 backend part): DONE — `App\Pricing` calculator (shared vectors), products.vat_rate, `/pos/config`, manager discount approval tokens, `orders.discount_override`; 212 backend tests green
- Orders + Payments + Checkout (TASK-015/016/017): DONE — `POST /stores/{store}/orders` = one transaction (server pricing, `expected_total` check, discount limit/approval, payments, `InventoryService` sale, `OrderCompleted` after commit); Idempotency-Key per sale (replay 200, conflict 409); approval tokens bound to store+sale key+cart, single use; split payments (cash/transfer/card, change on cash only); list/show/cancel (whole order → `sale_return`, refunded); Filament Orders; 239 backend tests green
- Purchasing (TASK-018/019/020): DONE — suppliers CRUD (`suppliers.view/manage`); purchase orders per receiving store: draft (editable) → place → goods receipts (multiple, ≤ remaining, PO row locked, stock `purchase`, variant cost = latest receipt price) → received; cancel (nothing received) / close (partial); permissions `purchases.view/create/receive/cancel` (Warehouse: view + receive); Filament Suppliers + Purchase orders (create/edit draft, place, receive, cancel, close); 257 backend tests green
- Dashboard + Reports (TASK-021/022): DONE — `GET /stores/{store}/dashboard` (today, last 7 days, best sellers, stock value, low stock, open POs); `GET /reports/sales|purchases?from&to` (inclusive local days, max 366), `GET /reports/stock`; revenue = completed orders (VAT incl.), gross profit = net of VAT − cost snapshot; reports.view (Manager, Owner); `config/reports.php` timezone Asia/Ho_Chi_Minh; 266 backend tests green

Flutter
- Foundation (TASK-001): DONE — core/{config,network,router}, ProviderScope + GoRouter shell, Dio provider with envelope error mapping, 4 tests, analyze clean
- Authorization data (TASK-003): User model parses roles/permissions/stores; `user.can()` for UI only
- Authentication (TASK-002): DONE — login page, secure-storage token, Dio auth interceptor (401 ⇒ session cleared), GoRouter auth redirect, session restore, logout; 13 tests green
- Dashboard + Reports: DONE — today's card on the home page (Manager, Owner), Reports page with Sales / Purchases / Stock tabs and a date range (default last 7 days); 132 Flutter tests green
- Products: IN_PROGRESS — Products list (search incl. variant SKU/barcode, category chips, infinite scroll, VND, variant count) + product form with barcode + Variants section (add/edit/set default/delete); `lookupByCode` data layer for POS; Categories/Brands/Units via generic catalog page; 51 Flutter tests green
- Customers: DONE — Customers page (search name/phone, create for cashier, edit/delete for managers); `CustomerFormDialog` returns the saved customer (reusable in POS); 78 Flutter tests green
- POS: DONE (online) — TASK-014 Cart (scan, quantities, discounts, approval, customer, VAT, wide layout) + checkout: sale key (UUID) per cart = Idempotency-Key, payment dialog (cash quick amounts, split card/transfer/cash, change), safe retry on errors, receipt, new sale; approval dropped when the cart changes; 122 Flutter tests green
- Orders: DONE — Orders page (store, search, status chips) + detail (items, payments) with Cancel for `orders.cancel`
- Purchasing: DONE — Suppliers page (managers add/edit), Purchase orders (Waiting/All, store picker), new PO by SKU/barcode with qty + unit cost (draft) → Place, detail with Receive dialog (default = remaining, invoice cost), Cancel/Close with reason; 127 Flutter tests green
- Inventory: DONE (online) — Stock page + ledger + quick Adjust dialog; Transfers (incoming/outgoing, detail with Receive/Cancel, Send screen adding lines by SKU/barcode); 71 Flutter tests green

Admin panel (Filament 5.9, `/admin`)
- TASK-036: DONE — tenant = company, access via `admin.access` (Owner, Manager; Super Admin switches companies); resources Products, Categories, Brands, Units, Stores (view/edit only), Users (roles + stores); 18 admin tests

Infrastructure
- MariaDB: DONE for local dev — 10.11 on :3307 (`bin/services.sh`)
- Redis: DONE — cache (DB 1), queue + locks (DB 0), rate limiting; `CACHE_STORE=redis` / `QUEUE_CONNECTION=redis` in `.env.example` (an old local `.env` must be edited, docs/environment.md); registries in docs/architecture.md
- Queue: DONE — Redis connection `after_commit`, `bin/worker.sh`, failed jobs in `failed_jobs`; first job `WarmDashboardCache` (unique, tries 3, backoff, `failed()` logged)
- WebSocket: TODO (Reverb, install in TASK-026)
- FCM: TODO
- CI/CD: TODO
- Git: `main` with task commits (latest 59d9fd8); purchasing (018–020) uncommitted on worktree branch `claude/project-progress-review-573d4c`

Initialization (first session): DONE — environment inspected, CLAUDE.md + docs created. No business code written.

---

## 5. Backlog

Format: `TASK-ID | Title | Priority | Status | Dependencies | Acceptance Criteria`. P0 critical · P1 high · P2 medium · P3 low.

### Phase 1 — Foundation
- **TASK-001 | Project Foundation | P0 | DONE (2026-10-06) | — |** AC (all met except noted):
  1. User decisions on Open Decisions D1–D4 recorded as ADRs.
  2. `git init` at root (if user agrees) + root `.gitignore` (backend/mobile ones exist), first commit.
  3. `Schema::defaultStringLength(191)`; DB charset/collation verified; default 4 migrations run on `shopflow` (non-destructive `migrate`).
  4. `/api/v1` route group; JSON envelope helper + `Handler` rendering for API (401/403/404/422/500, no leaks); `GET /api/v1/health`.
  5. Base `ApiResponse` trait/helper, folders `app/{Actions,Services,Http/{Requests,Resources}}`, `app/Policies`.
  6. Test DB isolated from dev DB; PHPUnit runs green with an envelope test.
  7. PHP static analysis + formatter chosen (Larastan + Pint) and wired.
  8. Flutter: replace counter app; `lib/` skeleton (core/features/shared), Dio client with base URL config + interceptor + envelope parsing, GoRouter shell, ProviderScope, `flutter analyze` + `flutter test` green.
  9. `.env.example` updated; docs/environment.md setup steps verified.
- **TASK-002 | Authentication | P0 | DONE (2026-10-06) | 001 |** AC met: `POST /api/v1/auth/login` (token+user, 401 on bad creds with identical response for unknown email, 422 validation, 429 throttle), `GET /api/v1/auth/me`, `POST /api/v1/auth/logout` (revokes current token); token expiry 43200 min (`SANCTUM_TOKEN_EXPIRATION`); Flutter login/logout/restore, token only in Flutter Secure Storage. Out of scope (later): refresh tokens, password reset, registration (users are created by admins/seeders), roles (TASK-003). API contract in docs/api.md.
- **TASK-003 | Roles & Permissions | P0 | DONE (2026-10-06) | 002 |** AC met: tables companies, stores, roles, permissions, permission_role, role_user, store_user + users.company_id; `PermissionCatalog` + idempotent seeder for 5 roles; Gate ability per permission, Super Admin bypass; `store.access` middleware + StorePolicy; `GET /stores`, `GET/PATCH /stores/{store}`; `/auth/me` returns roles/permissions/stores; tests: cashier can't do owner ops, manager can't update store, user can't access unassigned/other-company store, super admin bypass. Out of scope (later): user/role management API, per-store roles, `is_active` users, Filament admin.

### Phase 2 — Product
- **TASK-004 | Categories | P1 | DONE (2026-10-06) | 003 |** AC met: `categories` table (company-scoped, unique name per company); `GET/POST /categories`, `GET/PATCH/DELETE /categories/{id}` with `products.*` permissions; search `q`, `is_active` filter, pagination envelope; other company → 404; Super Admin via `X-Company-Id`; company_id never from body; Flutter categories page + tests. Out of scope: nested categories, images, soft delete; deletion guard when products exist → TASK-006.
- **TASK-005 | Brands | P1 | DONE (2026-10-06) | 003 |** AC met: `brands` table (company-scoped, unique name per company); `GET/POST /brands`, `GET/PATCH/DELETE /brands/{id}` with `products.*`; search/filter/pagination; other company → 404; Super Admin via `X-Company-Id`; refactored shared catalog code (backend trait/base policy/index request; Flutter generic catalog repository/controller/page/dialog) with categories behaviour unchanged; tests. Out of scope: logos/images; deletion guard → TASK-006.
- **TASK-006 | Products | P0 | DONE (2026-10-06) | 004, 005 |** AC met: `units` + `products` tables; CRUD `/units`, `/products` (`products.*`); SKU unique per company (incl. soft-deleted), lookups must belong to company, integer VND validation (ADR-013); list search (name/SKU), filters, whitelisted sort, pagination; soft delete; 409 when deleting category/brand/unit in use (row lock + FK restrict); Flutter products list/form + units page; tests. Out of scope: images, barcode (008), variants (007), tax rate (decide at checkout TASK-017), stock (009).
- **TASK-007 | Product Variants | P1 | DONE (2026-10-06) | 006 |** AC met: `product_variants` table + data migration (products' sku/price/cost → "Default" variant, columns dropped, reversible); every product has exactly one active default variant (Actions with transaction + product row lock); nested API `/products/{product}/variants` (scoped binding, read=`products.view`, write=`products.update`); product API keeps `sku`/`price`/`cost_price` as default-variant shortcut (no breaking change) + `default_variant_id`, `variants_count`, `variants[]`; search by any variant SKU; price sort by default variant; 422 unset/deactivate default, 409 delete default; SKU unique per company across variants incl. deleted; Filament VariantsRelationManager; Flutter variants section; tests. Out of scope: option/attribute matrix (size×color), barcode (008), per-store prices.
- **TASK-008 | Barcode | P2 | DONE (2026-10-06) | 007 |** AC met: `product_variants.barcode` (nullable, unique per company incl. deleted); `App\Rules\Barcode` (charset, max 64, GTIN check digit for 8/12/13/14-digit codes); product shortcut `barcode`; search by exact barcode; `GET /variants/lookup?code=` (barcode first then SKU, only sellable items, company-scoped, 404 otherwise); Filament fields + search; Flutter barcode fields + `lookupByCode`; demo EAN-13 codes in seeder; unit + feature tests. Out of scope: camera scanning UI (TASK-014), barcode label printing/generation, multiple barcodes per variant.

### Phase 3 — Inventory
- **TASK-009 + TASK-010 | Inventory + Inventory Transactions (merged) | P0 | DONE (2026-10-06) | 007 |** AC met: `inventories` (store×variant, UNSIGNED quantity, low_stock_threshold) + append-only `inventory_transactions`; `InventoryService::move()` as the only writer (transaction, ordered `lockForUpdate`, all-or-nothing 409 `InsufficientStockException` with shortages, untracked skipped, cross-company refused, joins caller transaction); immutable ledger model; morph map aliases; API `GET /stores/{store}/inventory[/{variant}]`, `PATCH …/inventory/{variant}` (threshold only), `GET /stores/{store}/inventory-transactions`; Filament read-only Stock + Stock ledger (store-scoped); Flutter Stock + ledger pages; seeder opening stock via service; tests incl. real two-process race check. Out of scope: changing quantities via API (→ TASK-011 adjustments), valuation/costing (FIFO/average), batches/expiry, fractional quantities.
- **TASK-011 | Stock Adjustment | P1 | DONE (2026-10-06) | 009/010 |** AC met: `stock_adjustments` + items; applied on creation, immutable (no PATCH/DELETE, model blocks delete); items as delta or counted quantity (delta computed after row lock via `InventoryService::lockedQuantities`); reasons enum; untracked/foreign/duplicate variants → 422; nothing to change → 422; shortage → 409 with full rollback; ledger rows reference `stock_adjustment` (morph alias); API list/create/show under `/stores/{store}/stock-adjustments` (`inventory.view` / `inventory.adjust`, store scope); Filament create (repeater) + view + list (store-scoped); Flutter quick adjust dialog on the ledger page; tests. Out of scope: draft/approval workflow, multi-line count sheet in the app (use admin), cost/valuation.
- **TASK-012 | Stock Transfer | P1 | DONE (2026-10-06) | 010 |** AC met (two-step, user choice b): `stock_transfers` + items; send (`transfer_out` at source, 409 on shortage, destination = other active store of the company, user needs source access only), receive by destination (optional per-line received qty ≤ sent, shortage recorded, not refunded), cancel by source (stock returned); transfer row locked + status check → no double receive / receive-after-cancel (409, verified with two concurrent processes); API under `/stores/{store}/stock-transfers` + `transfer-destinations`; Filament send/view/receive/cancel; Flutter transfers list/detail/send; morph alias `stock_transfer`; tests. Out of scope: partial multiple receipts, transfer approval, transport cost.

### Phase 4 — Sales
- **TASK-013 | Customers | P2 | DONE (2026-10-06) | 003 |** AC met: `customers` table (company-scoped, CUS code, soft delete); permissions `customers.view/create/update/delete` (Cashier view+create per user decision, Manager/Owner all, Warehouse none); phone normalised (+84→0) and unique per company incl. deleted, email lower-cased unique; search by name/code/email/phone digits incl. partial "+84…", exact `phone` lookup; API CRUD; Filament resource with soft delete/restore (no force delete); Flutter customers page + reusable form dialog; tests. Out of scope: loyalty points, customer groups/price lists, purchase history (comes with orders).
- **TASK-014 | POS Cart | P0 | DONE (2026-10-06) | 006, 013 |** AC met (rules from the user, ADR-019): VAT-inclusive prices with per-product `vat_rate` (0/5/8/10); discounts % or VND on lines and order, line first then order on the reduced subtotal, capped so total ≥ 0; single rounding helper (half up, integers) in PHP and Dart, verified against `docs/pricing-test-vectors.json` from an independent Python reference + 200 random-cart invariants each; cashier limit 10% (fixed amounts compared as %), `orders.discount_override` for Manager/Owner, manager approval via `POST /pos/discount-approvals` (encrypted token bound to company+cashier, 30 min, re-verifies approver, throttled, uniform 422); `GET /pos/config`; Flutter POS page (scan, qty, discounts, approval banner/dialog, customer picker + create, VAT split, responsive wide layout = start of TASK-037); product forms get VAT. Out of scope: payment, order creation, stock check (all in 016/017), cart persistence (029), promotions/coupons.
- **TASK-015 + TASK-016 + TASK-017 | Orders + Payments + Checkout (merged) | P0 | DONE (2026-10-08) | 009/010, 013, 014 |** AC met (user decisions 2026-10-08, ADR-020): `orders` (totals snapshot, ORD-000001, status completed/cancelled, idempotency key unique per company + request hash, approval nonce unique), `order_items` (name/SKU/price/cost/VAT snapshot), `payments` (method, applied amount, tendered, change, reference, status); `Checkout` action = ONE transaction: replay check → sellable company variants → `PriceCalculator` (client prices ignored, `expected_total` ≠ server → 409 `errors.pricing`) → discount limit (own `orders.discount_override` or `DiscountApproval::verify` for store+sale key+cart fingerprint, nonce unused) → payments (cash/bank_transfer/card, split ≤5, card/transfer ≤ total, one cash payment may be over-tendered → change, no cash rounding, total 0 → no payment) → order/items/payments → `InventoryService::move(sale, reference=order)` (409 rollback) → `OrderCompleted` after commit; concurrent same-key requests resolved by the unique index (verified with two processes: second waits, then replays; last unit → 409); `POST /pos/discount-approvals` now requires `store_id`, `sale_key`, `lines`, `order_discount`; API list/show/cancel (`orders.view` / `orders.cancel`, store scope; cancel locks the order, returns stock as `sale_return`, payments refunded, `OrderCancelled`); `OrderPolicy`; Filament Orders (list/view/cancel, store-scoped); Flutter payment dialog + receipt + Orders pages; tests `Api/V1/Orders/{CheckoutTest,OrderTest}`, `Admin/OrderAdminTest`, PosTest updated, Flutter `pos_test`, `payment_plan_test`, `orders/orders_test`. Out of scope: partial returns/refunds, receipt printing, cash drawer/shift reconciliation, customer purchase history, promotions.

### Phase 5 — Purchasing
- **TASK-018 + TASK-019 + TASK-020 | Suppliers + Purchase Orders + Receive Purchase (merged) | P1 | DONE (2026-10-08) | 003, 006, 010 |** AC met (user decisions 2026-10-08, ADR-021): `suppliers` (company-scoped, SUP code, name unique per company incl. deleted, phone normalised, soft delete; API CRUD; `suppliers.view` Warehouse/Manager/Owner, `suppliers.manage` Manager/Owner); `purchase_orders` + items (receiving store, supplier active + same company, stock-tracked company variants, integer VND unit cost, total; PO code) with Actions `CreatePurchaseOrder`, `UpdatePurchaseOrder` (draft only, row lock, lines replaced), `ChangePurchaseOrderStatus` (place draft→ordered; cancel draft/ordered; close partially_received) — each on the locked row, wrong state → 409; `goods_receipts` + items via `ReceivePurchaseOrder` (one transaction: lock PO, lines must be on the order and ≤ remaining (422), GRN code, `InventoryService::move(purchase, reference=goods_receipt)`, running received qty, status partially_received/received, variant `cost_price` = receipt unit cost, ordered by id); verified with two processes (second receipt waits then 409, no over-receipt); API under `/stores/{store}/purchase-orders` (+ place/receive/cancel/close) behind store.access; permissions `purchases.view/create/receive/cancel` (Warehouse: view + receive); `PurchaseOrderPolicy`, `SupplierPolicy`; Filament Suppliers + Purchase orders (nav group Purchasing); Flutter suppliers/PO list/new/detail/receive; seeder: 2 demo suppliers + 1 placed PO; tests `Api/V1/Purchasing/{SupplierTest,PurchaseOrderTest}`, `Admin/PurchasingAdminTest`, Flutter `purchases/purchasing_test`. Out of scope: supplier invoices/payables, returns to supplier, per-store or average costing, reorder suggestions from low stock, editing drafts in Flutter.

### Phase 6 — Dashboard
- **TASK-021 + TASK-022 | Dashboard + Reports | P2 | DONE (2026-10-08) | 017, 018–020 |** AC met (ADR-022): dashboard per store (today's summary, last 7 days zero-filled, top 5 today, stock value at cost, low stock, open POs); sales report over an inclusive local date range (summary, by day, top products, by cashier, payments; cancelled orders reported separately by cancellation date, never as revenue); purchases report (receipts in the period, by supplier, outstanding on open POs now); stock report (value at cost, out of stock, low stock list); lines without a cost price are flagged (`cost_missing_lines` / `cost_missing_count`) instead of silently inflating profit; all aggregates computed on the server with integer VND; permission `reports.view`; Flutter dashboard card + Reports page. Out of scope: Filament report pages, CSV/PDF export (TASK-028), caching (TASK-023), per-cashier shift reports, supplier payables.

### Phase 7 — Infrastructure
- **TASK-023 + TASK-024 | Redis Cache + Queue (merged) | P2 | DONE (2026-10-08) | 001, 021 |** AC met (ADR-023): Redis wired (predis, cache DB 1, queue/locks DB 0, `shopflow-` prefixes) in `.env.example`; `DashboardCache` (key `dashboard:v1:store:{id}:{local day}`, TTL 60 s, registered in docs/architecture.md); `RefreshDashboardCache` listener on `OrderCompleted` / `OrderCancelled` forgets the entry synchronously and queues `WarmDashboardCache` (`ShouldBeUnique` per store 30 s, tries 3, backoff 5/30/120, timeout 30 < retry_after 90, idempotent overwrite, `failed()` logs); queue connection `after_commit`; cache read/write/forget/dispatch failures are reported and swallowed so sales and the dashboard never break; `bin/worker.sh`; tests `Reports/DashboardCacheTest` (10) and a fixed `ReportTest`; verified on real Redis with a worker (hit, invalidate, one unique job, warm-up, Redis unreachable). Out of scope: Horizon, caching of date-range reports, supervisor/process manager (TASK-034), notifications/broadcast (025/026).
- TASK-025 Notifications | P2 | TODO | 024
- TASK-026 WebSocket | P2 | TODO | 024, ADR-008

### Phase 8 — Advanced
- TASK-027 Audit Log | P3 | TODO | 003
- TASK-028 Export | P3 | TODO | 022, 024
- TASK-029 Offline POS | P3 | TODO | 017 stable
- TASK-030 Sync | P3 | TODO | 029

### Phase 8b — Web interfaces (approved 2026-10-06, plan in ADR-015)
- **TASK-036 | Filament Admin Panel | P1 | DONE (2026-10-06) | 003, 006 |** AC met: Filament 5.9 at `/admin`, company multi-tenancy (`/admin/{company}`), `admin.access` / `users.view` / `users.manage` permissions, Cashier/Warehouse 403, other company 404, Super Admin can open any company; Products (soft delete + restore, no force delete, integer VND, SKU unique incl. trashed, lookups tenant-checked), Categories/Brands/Units (shared `Filament/Support/CatalogLookup`, in-use delete → notification, no bulk delete), Stores (edit only, store scope like API), Users (password hashed, blank keeps, Super Admin role not grantable, only tenant stores assignable — server-side rule, cannot delete self); tests `tests/Feature/Admin/*`.
- TASK-037 | Flutter Web layout for staff (wide-screen navigation rail, `flutter build web`) | P2 | TODO | 014 (build together with POS)
- TASK-038 | Public storefront (Blade + Tailwind + Alpine, `Web/` controllers, `resources/views/web`) | P3 | ON HOLD | **needs explicit user confirmation of scope** (online selling is not in the original spec)

### Phase 9 — Production
- TASK-031 Testing | P1 | TODO | all features
- TASK-032 Security Audit | P1 | TODO | 031
- TASK-033 CI/CD (GitHub Actions) | P2 | TODO | 031
- TASK-034 Production Deployment | P3 | TODO | 033
- TASK-035 Portfolio Documentation | P2 | TODO | all

Notes on TASK-001 deviations: PHP static analysis = Larastan level 5; formatter = Pint; test DB = MariaDB `shopflow_testing`; Flutter skeleton has no auth/token handling yet (TASK-002); first commit not made (user must ask).

(Acceptance criteria for tasks other than 001 are written when the task starts, using the DoD in §1.)

---

## 6. Decisions resolved / open

Resolved 2026-10-06 (user approved "go"): D1 upgrade → Laravel 13 / PHP 8.5 isolated to ShopFlow (ADR-010) · D2 own MariaDB 10.11 on :3307 (ADR-010) · D3 Reverb (ADR-008) · D5 git init done · D6 Redis via Homebrew :6380.
Resolved 2026-10-06: **D7 default variant** — every product has ≥1 variant (simple product = 1 default variant); inventory and order items always reference `product_variant_id` (write ADR-014 in TASK-007) · **D4 Admin panel** — user approved installing Filament (v5.9 verified installable on Laravel 13 via composer dry-run).
Resolved 2026-10-06: **D8 Web UI** — user approved ADR-015 plan (Filament admin now; Flutter Web with POS; storefront on hold until scope confirmed).

---

## 7. Session Handoff

- **Last completed:** TASK-023/024 Redis cache + Queue (2026-10-08) on branch `claude/project-progress-review-573d4c` (worktree). **Not committed** (user commits only on request). Commits so far: …, 30dbea0 (014), fda0f57 (015/016/017), 59d9fd8 (docs), cd2a088 (018/019/020), 4b4e40a (021/022); `main` = 4b4e40a.
- **Currently working on:** nothing.
- **Next task:** user's choice — TASK-025 + 026 + 028 (notifications, Reverb WebSocket, export; all queue consumers), TASK-027 audit log, or TASK-037 Flutter Web layout. Reverb install needs the user's confirmation (ADR-008). Follow-ups to schedule: partial returns, receipt printing, supplier payables/returns, draft PO editing in Flutter, Filament report pages.
- **Files changed (TASK-023/024, uncommitted):** `config/queue.php` (redis `after_commit`), `.env.example` (redis cache/queue + `shopflow-` prefixes), `app/Reports/DashboardCache.php` (new; `ReportController::dashboard` uses it), `app/Jobs/WarmDashboardCache.php`, `app/Listeners/RefreshDashboardCache.php` (auto-discovered for `OrderCompleted` / `OrderCancelled`), `bin/worker.sh`; tests `Api/V1/Reports/DashboardCacheTest` (10), `ReportTest` (cache flush after direct DB edit); docs environment/architecture (registries)/decisions/current-state/known-issues. No migration. The local `backend/.env` of the main checkout is untouched (still `database` drivers — see docs/environment.md).
- **Files changed (TASK-021/022, committed 4b4e40a):** `config/reports.php`; `app/Reports/{ReportPeriod,SalesReport,PurchaseReport,StockReport,Dashboard}`; `ReportController`; routes `dashboard`, `reports/{sales,purchases,stock}`; tests `Api/V1/Reports/ReportTest`; mobile `features/reports/**`, home dashboard card, router `/reports`, `test/features/reports/reports_test.dart`.
- **Files changed (TASK-018/019/020, committed cd2a088):** migrations `2026_10_08_100000_create_suppliers_table`, `2026_10_08_100001_create_purchase_orders_table` (both run on `shopflow`); `App\Enums\PurchaseOrderStatus`; models `Supplier` (+ factory), `PurchaseOrder`, `PurchaseOrderItem`, `GoodsReceipt`, `GoodsReceiptItem` (+ Company relations); `Actions/Purchasing/{CreatePurchaseOrder,UpdatePurchaseOrder,ChangePurchaseOrderStatus,ReceivePurchaseOrder,Concerns/BuildsPurchaseLines}`; requests `Suppliers/*`, `Purchasing/*`; resources `SupplierResource`, `PurchaseOrderResource`; controllers `SupplierController`, `PurchaseOrderController`; routes; morph alias `goods_receipt`; `PermissionCatalog` (suppliers.*, purchases.*); policies `SupplierPolicy`, `PurchaseOrderPolicy`; Filament `Suppliers/**`, `PurchaseOrders/**` (nav group Purchasing); seeder (demo suppliers + placed PO); tests `Api/V1/Purchasing/*`, `Admin/PurchasingAdminTest`; mobile `features/purchases/**`, router `/suppliers`, `/purchase-orders…`, home links, `test/features/purchases/purchasing_test.dart`; docs api/database/decisions/current-state/known-issues.
- **Files changed (TASK-015/016/017, committed fda0f57):** migration `2026_10_08_090000_create_orders_table` (run on `shopflow`); enums `OrderStatus`, `PaymentMethod`, `PaymentStatus`; models `Order`, `OrderItem`, `Payment` (+ `Company::orders`); `Actions/Orders/{Checkout,CheckoutResult,CancelOrder}`; `Events/{OrderCompleted,OrderCancelled}`; `Exceptions/PriceChangedException`; `Support/{SaleFingerprint,VerifiedDiscountApproval}`, `Support/DiscountApproval` (sale-bound, nonce); `Http/Requests/Orders/{SaleRules,StoreOrderRequest}`, `Pos/DiscountApprovalRequest` (sale fields); `OrderResource`; `OrderController`; `PosController` (store check, fingerprint); routes; morph alias `order`; `OrderPolicy`; Filament `Orders/**` (nav group Sales); tests `Api/V1/Orders/{CheckoutTest,OrderTest}`, `Admin/OrderAdminTest`, `Api/V1/Pos/PosTest`; mobile `core/utils/uuid.dart`, `features/orders/**` (domain/data/presentation), `features/pos/{domain/{cart,payment_plan}.dart, data/pos_repository.dart, presentation/{cart_controller,approval_dialog,payment_dialog,pos_page}.dart}`, router `/orders…`, home link; tests `test/features/pos/{pos_test,payment_plan_test}.dart`, `test/features/orders/orders_test.dart`; docs api/database/decisions/architecture/current-state/known-issues.
- **Files changed (TASK-014, committed 30dbea0):** migration `2026_10_06_091752_add_vat_rate_to_products_table`; `config/pos.php`; `App\Pricing\*`; `App\Support\{Money::roundHalfUp, DiscountApproval}`; `PosController`, `Pos/DiscountApprovalRequest`, routes; `PermissionCatalog` (orders.discount_override); Product vat_rate (model, rules, resource, lookup resource, factory, Filament form); `docs/pricing-test-vectors.json`; tests `Unit/PriceCalculatorTest`, `Api/V1/Pos/PosTest`; mobile `core/utils/money.dart` (roundHalfUp), `features/pos/**`, `products/domain/{product,product_variant}.dart` (vatRate), product form VAT dropdown, router `/pos`, home link; tests `test/features/pos/{pricing_test,pos_test}.dart`.
- **Files changed (TASK-013, committed 521a1fc):** migration `2026_10_06_085712_create_customers_table`; `App\Support\Phone`; `Customer` model (+ factory, Company relation, `assignCode()` in created event); `PermissionCatalog` (customers.*); `CompanyCatalogPolicy` (`$permission` prefix), `CustomerPolicy`; requests `Customers/{CustomerRules,Store,Update}`; `CustomerResource`; `CustomerController`; routes; seeder (3 demo customers, model events on, code backfill); Filament `Customers/**` (nav group Sales); tests `Unit/PhoneTest`, `Api/V1/Customers/CustomerTest`, `Admin/CustomerAdminTest`, StoreAccessTest permission list; mobile `features/customers/**`, router `/customers`, home link, `test/features/customers/customers_test.dart`.
- **Files changed (TASK-012, committed 89c41cf):** migration `2026_10_06_084442_create_stock_transfers_table`; `App\Enums\StockTransferStatus`; models `StockTransfer`, `StockTransferItem` (+ Company relation); `Actions/Inventory/{SendStockTransfer,ReceiveStockTransfer,CancelStockTransfer,Concerns/ValidatesStockVariants}` (CreateStockAdjustment now uses the trait); requests `Send/ReceiveStockTransferRequest`; `StockTransferResource`; `StockTransferController`; routes; morph alias; `StockTransferPolicy`; Filament `StockTransfers/**`, `Filament/Support/VariantPicker` (StockAdjustmentForm uses it); tests `Api/V1/Inventory/StockTransferTest`, `Admin/StockTransferAdminTest`; mobile `features/inventory/{domain/stock_transfer.dart, domain/inventory_repository.dart, data/*, presentation/{transfers_controller,transfers_page,transfer_detail_page,send_transfer_page}.dart}`, router `/transfers…`, home link; tests `test/features/inventory/{fake_inventory_repository,transfers_test}.dart` (fake moved out of stock_test).
- **Files changed (TASK-011, committed de7a4a5):** migration `2026_10_06_082539_create_stock_adjustments_table` (note: first attempt failed on a >64-char index name; the two empty tables were dropped and the migration re-run after naming the index); `App\Enums\StockAdjustmentReason`; models `StockAdjustment`, `StockAdjustmentItem` (+ Company relation); `InventoryService` (`lockedQuantities`, `lockRows` refactor); `Actions/Inventory/CreateStockAdjustment`; `StoreStockAdjustmentRequest`; `StockAdjustmentResource`; `StockAdjustmentController`; routes; morph alias; `StockAdjustmentPolicy`; Filament `StockAdjustments/**`; tests `Api/V1/Inventory/StockAdjustmentTest`, `Admin/StockAdjustmentAdminTest`; mobile `features/inventory/{domain/stock_adjustment.dart, domain/inventory_repository.dart, data/*, presentation/{inventory_controller,adjust_stock_dialog,stock_ledger_page}.dart}`, tests.
- **Files changed (TASK-009/010, committed 358c01f):** migrations `2026_10_06_081427_create_inventories_table`, `2026_10_06_081429_create_inventory_transactions_table`; `App\Enums\InventoryTransactionType`; `App\Exceptions\InsufficientStockException`; `App\Services\{InventoryService,StockLine}`; models `Inventory`, `InventoryTransaction` (+ relations on Store, Company, ProductVariant); `AppServiceProvider` (morph map); `Http/Requests/Inventory/*`; resources `StockLevelResource`, `InventoryTransactionResource`; `StoreInventoryController`; routes; policies `InventoryPolicy`, `InventoryTransactionPolicy`; Filament `Inventories/*`, `InventoryTransactions/*`, `Filament/Support/StoreScope` (StoreResource refactored to use it), panel nav group Inventory; seeder (opening stock, thresholds, BAG untracked); tests `Feature/Inventory/InventoryServiceTest`, `Api/V1/Inventory/StoreInventoryTest`, `Admin/InventoryAdminTest`; mobile `features/inventory/**`, router `/inventory`, `/inventory/:storeId/ledger/:variantId`, home link, `test/features/inventory/stock_test.dart`.
- **Files changed (TASK-008, committed 672e10c):** migration `2026_10_06_080718_add_barcode_to_product_variants_table`; `App\Support\Gtin`, `App\Rules\Barcode`; `ProductRules` (barcode), `Product` (DEFAULT_VARIANT_FIELDS + search by barcode, OR wrapped), `ProductVariant` fillable, `ProductFactory`; `VariantLookupController`, `VariantLookupResource`, `ProductResource`/`ProductVariantResource` (barcode); routes; seeder (demo barcodes); Filament ProductForm/VariantsRelationManager/ProductsTable; tests `Unit/GtinTest`, `Api/V1/Products/BarcodeTest`, `Admin/VariantAdminTest`; mobile `domain/{product,product_variant,product_repository}.dart` (VariantLookup), `data/product_{remote_data_source,repository_impl}.dart`, `presentation/{product_form_page,variant_form_dialog,product_variants_section}.dart`, tests.
- **Files changed (TASK-007, committed 534c6ce):** migrations `2026_10_06_075102_create_product_variants_table`, `2026_10_06_075103_move_product_pricing_to_variants`; `ProductVariant` model + factory; `Product` (no sku/price; variants/defaultVariant, search by variant SKU, `orderByDefaultPrice`); `ProductFactory` (moves sku/price to default variant); `Actions/Products/{CreateProduct,UpdateProduct,ManageVariants}`; `ProductRules` (sellableRules, SKU unique on product_variants); `UpdateProductRequest`; `Variants/{Store,Update}VariantRequest`; `ProductVariantResource`; `ProductResource`; `ProductController` (uses actions); `ProductVariantController`; routes (scoped nested resource); seeder (uses CreateProduct, Coke has 2 variants); Filament `Products/{Schemas/ProductForm,Tables/ProductsTable,Pages/{Create,Edit}Product,RelationManagers/VariantsRelationManager,ProductResource}`; tests `Api/V1/Products/VariantTest`, `Admin/VariantAdminTest` + adjusted ProductTest/CatalogAdminTest; mobile `domain/{product_variant,product,product_repository}.dart`, `data/product_{remote_data_source,repository_impl}.dart`, `presentation/{products_controller,product_variants_section,variant_form_dialog,product_form_page,products_page}.dart`, `test/features/products/products_test.dart`. Untracked/modified iOS files (`mobile/ios/Podfile.lock`, `project.pbxproj`, `contents.xcworkspacedata`) come from the user's `pod install` — not ours, leave them.
- **Files changed (TASK-036, committed 272c8c1):** `composer.json/lock` (filament/filament ^5.9, post-autoload-dump `filament:upgrade`), `bootstrap/providers.php`, `app/Providers/Filament/AdminPanelProvider.php`, `app/Filament/Resources/{Products,Categories,Brands,Units,Stores,Users}/**`, `app/Filament/Support/CatalogLookup.php`, `app/Support/Money.php` (MAX + format; ProductRules uses Money::MAX), `User` (FilamentUser, HasTenants), `Company` (tenant relationships), `UserPolicy`, `PermissionCatalog` (admin.access, users.view, users.manage; manager gets admin.access + users.view), `.gitignore` (published Filament assets), `.nvmrc`, `bin/shims/{node,npm,npx}`, `tests/Feature/Admin/*`.
- **Files changed (TASK-006, committed ae940d6):** migrations `2026_10_06_070306_create_units_table`, `2026_10_06_070307_create_products_table`; models `Unit`, `Product`, trait `HasCatalogProducts` (Category/Brand use it); `Actions/Catalog/DeleteCatalogLookup` (Category/Brand/UnitController destroy use it); `UnitPolicy`, `ProductPolicy`; requests `Units/*`, `Products/{ProductRules,Store,Update,ProductIndexRequest}`; resources `UnitResource`, `ProductResource`; controllers `UnitController`, `ProductController`; routes; factories; seeder (5 units, 5 demo products); tests `Units/UnitTest`, `Products/ProductTest`, `Products/LookupDeletionGuardTest`; mobile `core/utils/money.dart`, `features/products/{domain/{unit,product,product_repository}.dart, data/product_{remote_data_source,repository_impl}.dart, presentation/{units_controller,products_controller,products_page,product_form_page}.dart}`, `catalog_pages.dart` (UnitsPage), router `/units`, `/products`, `/products/new`, `/products/:id`, home links; tests `core/utils/money_test.dart`, `features/products/products_test.dart`.
- **Files changed (TASK-005, committed 4ab3905):** migration `2026_10_06_065500_create_brands_table`, `Brand` model + factory, `Models/Concerns/BelongsToCompanyCatalog`, `Policies/CompanyCatalogPolicy` (Category/BrandPolicy extend it), `CatalogIndexRequest`, `Brands/{Store,Update}BrandRequest`, `BrandResource`, `BrandController`, `CategoryController`/`Category` refactored, routes, seeder (4 demo brands), `tests/Feature/Api/V1/Brands/BrandTest.php`; mobile `features/products/{domain/catalog.dart,domain/brand.dart,data/catalog_api_repository.dart,presentation/{catalog_controller,catalog_list_page,catalog_form_dialog,catalog_pages,brands_controller,categories_controller}.dart}`, `shared/widgets/state_message.dart`, router `/brands`, home link, `test/features/products/catalog_test.dart` (replaces categories_test.dart); removed category-specific repository/dialog/page files.
- **Files changed (TASK-004, committed 3ddc28b):** migration `2026_10_06_064617_create_categories_table`, `Category` model + factory, `CategoryPolicy`, `Store/UpdateCategoryRequest`, `CategoryResource`, `CategoryController`, `CompanyContext`, `ApiResponse::paginated`, routes, seeder (5 demo categories), `tests/Feature/Api/V1/Categories/CategoryTest.php`; mobile `core/network/{api_request,paginated}.dart`, auth data source refactored to `apiRequest`, `features/products/**`, router `/categories`, home link, `test/features/products/categories_test.dart`.
- **Files changed (TASK-003):** 5 migrations (2026_10_06_0508xx), models Company/Store/Role/Permission/User, `PermissionCatalog`, `RolesAndPermissionsSeeder`, `DatabaseSeeder` (demo company, 2 stores, 5 demo accounts `{admin,owner,manager,cashier,warehouse}@shopflow.test` / `password`, local only), `EnsureStoreAccess`, `StorePolicy`, `StoreController`, `UpdateStoreRequest`, `StoreResource`, `UserResource`, routes, tests (`tests/Concerns/CreatesUsersWithRoles.php`, `Feature/Authorization`, `Feature/Api/V1/Stores`); mobile `auth/domain/user.dart` + test.
- **Files changed (TASK-002):** backend `AuthController`, `LoginUser` action, `LoginRequest`, `UserResource`, `routes/api.php`, `AppServiceProvider` (login limiter), `config/sanctum.php`, `User` (HasApiTokens), seeder (dev account `admin@shopflow.test` / `password`, local only), `tests/Feature/Api/V1/Auth/AuthTest.php`; mobile `core/storage`, `core/network/dio_client.dart`, `features/auth/**`, `features/dashboard/presentation/home_page.dart`, router, tests. Earlier (TASK-001): whole `backend/` regenerated as Laravel 13 (+ `app/Support/ApiResponse.php`, `HealthController`, `routes/api.php`, `bootstrap/app.php`, `phpunit.xml`, `phpstan.neon`, `tests/Feature/Api/V1/HealthTest.php`); `mobile/lib/**` skeleton + tests; `bin/*`; root `.gitignore`; docs.
- **Known issues:** port 8000 is used by the user's other project (baophapluat) — ShopFlow uses 8010 (AppConfig default updated); services don't auto-start after reboot (`bin/services.sh start`); `backend-laravel8-old/` still present (git-ignored) — ask user before deleting; Laravel default `web` welcome route still exists; `APP_DEBUG=true` locally (API errors still sanitized); no commits yet; docs/environment.md & architecture.md partly updated — re-check them if inconsistent with §0 (§0 wins).
- **Tests (after TASK-023/024):** backend 276 passed, phpstan 0, pint pass; flutter unchanged (132 passed, analyze clean); real Redis (:6380) with `bin/worker.sh --once` on shopflow_testing: dashboard read fills `…dashboard:v1:store:{id}:{day}` (ttl 60 s), second read hits, a sale deletes it and queues one `WarmDashboardCache`, a second sale while queued keeps queue length 1 (unique lock), the worker runs the job (queue 0, key back with ttl 60 s, next read shows both sales), with `REDIS_PORT=6399` (unreachable) a sale still commits and the dashboard still computes; `failed_jobs` stays empty.
- **Tests (after TASK-021/022):** backend 266 passed, phpstan 0, pint pass; flutter analyze clean, 132 passed; curl :8010 (read-only): dashboard 200, 7 daily points, range > 366 days 422, cashier 403.
- **Tests (after TASK-018/019/020):** backend 257 passed, phpstan 0, pint pass; flutter analyze clean, 127 passed; two-process receive race on shopflow_testing (PO of 5, both receive 5): second waited for the PO lock then 409, one GRN, stock 5; dev DB migrated + seeded (permissions synced); curl :8010 (non-mutating): warehouse lists open PO, create 403, over-receive 422 "Only 48 left to receive.", cancel 403; cashier POs/suppliers 403.
- **Tests (after TASK-015/016/017):** backend 239 passed, phpstan 0, pint pass; flutter analyze clean, 122 passed; two-process races on shopflow_testing: same Idempotency-Key → second waited then replayed the same order (1 order, 1 payment, 1 sale row); two sales for the last unit → second 409, stock 0; curl :8010 on dev DB: checkout 201 → retry 200 replayed → other body 409 → 20% without approval 422 → approved 201 → token reuse 422 → cashier cancel 403 → manager cancel 200 ×2 (stock back to 48; two cancelled test orders remain in `shopflow`).
- **Tests (after TASK-014):** backend 212 passed, phpstan 0, pint pass; flutter analyze clean, 106 passed (incl. the 12 shared pricing vectors in both languages); curl :8010: /pos/config for cashier, manager approval issues a token, cashier credentials refused 422, lookup returns vat_rate.
- **Tests (after TASK-013):** backend 191 passed, phpstan 0, pint pass; flutter analyze clean, 78 passed; fresh migrate+seed on shopflow_testing OK (all customers coded); curl :8010: search "+84 987" finds Bình, duplicate phone in 84… format 422, warehouse 403.
- **Tests (after TASK-012):** backend 176 passed, phpstan 0, pint pass; flutter analyze clean, 71 passed; concurrent double-receive check on shopflow_testing: second → 409, branch stock 3+10=13, one transfer_in row; curl :8010 (non-mutating): destinations, shortage 409, same-store 422.
- **Tests (after TASK-011):** backend 159 passed, phpstan 0, pint pass; flutter analyze clean, 64 passed; curl :8010 (non-mutating): over-removal 409 with shortage, count equal to stock 422, cashier 403.
- **Tests (after TASK-009/010):** backend 146 passed, phpstan 0, pint pass; flutter analyze clean, 59 passed; real race test (2 tinker processes on shopflow_testing): second sale waited for the lock then got 409, final stock 0; curl :8010: stock list/low filter/ledger ok, cashier on unassigned store 403.
- **Tests (after TASK-008):** backend 120 passed, phpstan 0, pint pass; flutter analyze clean, 51 passed; curl :8010: lookup by barcode/SKU ok, unknown 404, product search by barcode ok.
- **Tests (after TASK-007):** backend 100 passed, phpstan 0, pint pass; flutter analyze clean, 47 passed; migration rollback/re-run verified on shopflow_testing; curl :8010: product detail with 2 variants, search by variant SKU, delete default 409, cashier create 403.
- **Tests (after TASK-036):** backend 83 passed, phpstan 0, pint pass; mobile unchanged (41 passed). Manual: `/admin/login` 200, guest `/admin` → login, Filament CSS 200, API health 200. Admin test caught a real hole (CheckboxList accepted foreign store ids) — fixed with a server-side rule.
- **Tests (after TASK-006):** backend 65 passed, phpstan 0, pint pass; flutter analyze clean, 41 passed; curl :8010 verified list sort/pagination, cashier create 403, decimal price + duplicate SKU 422, delete used category 409.
- **Tests (after TASK-005):** backend 48 passed, phpstan 0, pint pass; flutter analyze clean, 27 passed; curl :8010 verified warehouse list ok / delete 403 / manager duplicate 422.
- **Tests (after TASK-004):** backend 41 passed, phpstan 0, pint pass; flutter analyze clean, 24 passed; curl on :8010 verified cashier list ok / create 403 / owner duplicate 422.
- **Tests (after TASK-003):** backend 30 passed, phpstan 0, pint pass; flutter analyze clean, 15 passed. Dev DB migrated + seeded.
- **Tests (TASK-002):** backend 12 passed; phpstan 0 errors; pint pass; flutter analyze clean; flutter test 13 passed. Manual curl against `artisan serve` on :8010: login ok / bad password 401.
- **Important decisions:** ADR-010 (isolated toolchain), ADR-003/007 superseded.

---

## 8. Architecture Decisions

Format: ID — Decision — Reason — Alternatives — Date. Never reverse without adding a new ADR.

- **ADR-001 — Laravel REST API, layered (Form Request → thin Controller → Action/Service → Eloquent), `/api/v1`, Sanctum tokens.** Reason: simple, testable, matches spec. Alternatives: fat controllers; Repository everywhere (rejected: needless abstraction). Date 2026-10-06. *Note:* actual installed Laravel is 8.83 (see D1).
- **ADR-002 — Flutter: Riverpod + Dio + GoRouter + Secure Storage, feature-first, UI→Riverpod→UseCase→Repository→DataSource→Dio.** Reason: testability, spec. Alternatives: Bloc, Provider, GetX. Date 2026-10-06.
- **ADR-003 — (SUPERSEDED by ADR-010 for engine/location) MariaDB/MySQL for local dev; no Docker MySQL.** Still true: no Docker MySQL. Date 2026-10-06.
- **ADR-004 — Redis for cache, queue, rate limiting.** Reason: standard Laravel stack. Alternatives: DB queue/file cache (interim only). Installed 2026-10-06, wired in TASK-023/024 (ADR-023). Date 2026-10-06.
- **ADR-005 — Realtime via Domain Event → Broadcast → WebSocket; no business logic in socket layer.** Reason: separation. Alternatives: polling. Date 2026-10-06. Server product: ADR-008/D3.
- **ADR-006 — Offline POS is deferred until online POS is stable; Drift/SQLite, pending_sync→synced, explicit conflict strategy.** Reason: complexity. Alternatives: build offline-first from start. Date 2026-10-06.
- **ADR-007 — (updated) Version-compat rule: all Laravel/PHP-specific code must match the *installed* versions (currently Laravel 8.83 / PHP 7.4).** Reason: spec CRITICAL RULE; `install:api`, Reverb, Filament 3 unavailable. Alternatives: assume latest Laravel. Date 2026-10-06. Status: ACTIVE — installed versions are now Laravel 13 / PHP 8.5 (ADR-010).
- **ADR-008 — Realtime server: Laravel Reverb** (now compatible with Laravel 13). Installed in TASK-026. Date 2026-10-06.
- **ADR-009 — Test DB must be isolated from dev DB `shopflow`.** Reason: `RefreshDatabase` would wipe dev data. Alternatives: share DB (rejected). Date 2026-10-06.

---

- **ADR-010 — Project-isolated toolchain: Laravel 13 + PHP 8.5 (`bin/php`), MariaDB 10.11 on :3307 and Redis on :6380 managed by `bin/services.sh`, data in `~/.shopflow`.** Reason: XAMPP MariaDB 10.1 / PHP 7.4 too old for modern Laravel, and user's other project must keep using them. Alternatives: upgrade XAMPP globally (rejected: breaks other project); Docker MySQL (forbidden). Date 2026-10-06.
- **ADR-011 — Authorization model: global roles (role_user) + permissions (permission_role) defined in code (`PermissionCatalog`) and synced by seeder; store scope via store_user + `stores.access_all`; one role set per user across their company (no per-store roles).** Reason: simple, testable, matches spec. Alternatives: spatie/laravel-permission (extra dependency, teams feature for per-store roles — reconsider if per-store roles become a requirement); roles per store (more complex). Date 2026-10-06.
- **ADR-012 — Catalog entities (categories, brands, products, variants, units) reuse `products.*` permissions and are company-scoped via `CompanyContext`; lists use the `{items, meta}` pagination envelope.** Reason: fewer permissions to manage, catalog shared by all stores of a company. Alternatives: per-entity permissions (`categories.*`) — add later only if a role needs finer control; store-scoped catalog (rejected: duplicates data per store; store-specific data like stock/price overrides belong to inventory). Date 2026-10-06.
- **ADR-013 — Money is integer VND end-to-end** (DB unsigned BIGINT, PHP int, JSON number without decimals, Dart int; formatting only in UI). Reason: VND has no minor unit in practice; integers avoid float/decimal rounding bugs and conversion code. Alternatives: `decimal(14,2)` (needless fractional part, string/float handling in PHP/Dart); minor units ×100 (no benefit for VND). Consequence: percentage discounts/taxes (TASK-017) must round to whole VND in one documented place. Single currency only. Date 2026-10-06.
- **ADR-014 — Product variants: every product has ≥1 `product_variants` row and exactly one active default; simple products have only the default. SKU, price, cost (and later barcode) live on the variant; inventory, order items, purchase items reference `product_variant_id`.** Reason: one code path for stock and checkout (no "has variants?" branches). Alternatives: optional variants with nullable variant_id everywhere (two branches in every stock/checkout query); option/attribute matrix (size×color) — overkill for now, can be layered on top later. Compatibility: product API keeps `sku`/`price`/`cost_price` as default-variant shortcut. Date 2026-10-06.
- **ADR-016 — Inventory model: `inventories` = current stock per store × variant (integer units), `inventory_transactions` = append-only ledger with before/after balances and a polymorphic source document; `InventoryService` is the single writer (row locks in variant-id order, joins the caller's transaction).** Reason: auditability (every change explained), safe concurrency for checkout, one code path for all stock movements. Alternatives: computing stock as SUM(ledger) (slow, harder to lock); letting each feature update quantities itself (duplication, easy to forget the ledger). Integer quantities only for now (no weighed goods). Date 2026-10-06.
- **ADR-017 — No negative stock.** A decrease below zero is refused (409 with all shortages, nothing written); DB column UNSIGNED as backstop; products with `track_inventory=false` are exempt. Reason: user decision 2026-10-06; keeps stock trustworthy. Alternative: allow negative and reconcile later (rejected). Date 2026-10-06.
- **ADR-018 — Stock transfers are two-step: send (stock leaves the source, status `in_transit`) → receive by the destination (per-line received quantity, shortfall recorded and not refunded) or cancel by the source (everything returned). Transfer row is locked for receive/cancel.** Reason: user choice (b) 2026-10-06; models real in-transit stock and losses. Alternative: one-step move (simpler, no transit visibility). Date 2026-10-06.
- **ADR-019 — Pricing, discounts and rounding (user rules 2026-10-06).** Prices VAT-inclusive, VAT rate per product (0/5/8/10, default 10), VAT extracted per line after allocating the order discount (largest remainder). Discounts: % (whole 1–100) or VND, line and/or order, line first, order on the reduced subtotal, each capped at its base → total ≥ 0. One rounding rule: half up to whole VND, integers only, in one helper per language. Cashier ≤ 10% of the discount's base (VND amounts compared as %); Manager/Owner (`orders.discount_override`) unlimited; above the limit a Manager/Owner approves on the device → token checked again at checkout; one approval per sale. Server recalculates at checkout; client totals are display only. Parity enforced by shared vectors. Alternatives: VAT added on top (rejected by user), store-level VAT (less accurate), float maths (rounding bugs), PIN-based approval (needs PIN management; may replace credentials later). Date 2026-10-06.
- **ADR-020 — Checkout, payments and idempotency (user decisions 2026-10-08).** Checkout is one DB transaction creating a *completed* order (no draft/pending state): server pricing only (client sends `expected_total`, mismatch → 409), items snapshot names/SKU/price/cost/VAT, `InventoryService` sale with the order as reference, events after commit. The app generates one UUID per sale = `Idempotency-Key` (unique per company with a request hash: identical retry → same order 200, different request → 409); it keeps the key until a 2xx, so retries never charge twice. Manager approvals are bound to company + cashier + store + sale key + cart fingerprint and single-use via a unique nonce on the order; any cart change after approval needs a new approval. Payments: cash, bank transfer, card; split allowed; only one cash payment, which may be over-tendered (change); no cash rounding. Receipt numbers `ORD-000001` from the id (company-wide, like other documents). Cancel = whole order by `orders.cancel` (stock returned as `sale_return`, payments marked refunded); partial returns later. Alternatives: pending order + separate payment step (more states, half-done sales possible), client-side totals (tamperable), Redis idempotency cache (extra moving part; DB unique index is atomic with the order), approval bound only to cashier (reusable — rejected). Date 2026-10-08.
- **ADR-021 — Purchasing (user decisions 2026-10-08).** Suppliers are company-scoped. A purchase order belongs to one receiving store and goes draft (lines editable) → ordered (locked) → partially_received → received; cancel only while nothing is received, close to stop a partially received order. Each delivery is an immutable goods receipt (GRN) adding stock through `InventoryService` (`purchase`, reference = receipt); total received per line never exceeds ordered (PO row locked per receipt). The receipt's unit cost (default = order price) becomes the variant's `cost_price` (latest purchase price, company-wide). Roles: Manager/Owner create/place/cancel/close, Warehouse receives. Alternatives: one-shot receipt like transfers (no partial deliveries), allowing over-receipt, weighted-average cost (more accurate, needs a rule for zero stock), leaving cost untouched. Date 2026-10-08.
- **ADR-022 — Dashboard and reporting rules.** Days are local calendar days in `REPORT_TIMEZONE` (default Asia/Ho_Chi_Minh, fixed offset, no DST) and queried as half-open UTC ranges. Revenue = total of COMPLETED orders created in the period (VAT included, after discounts); cancelled orders are reported separately by their cancellation date and never counted as revenue. Net revenue = revenue − VAT. Cost = Σ quantity × the cost snapshot stored on each order line at sale time, so later price changes do not rewrite history. Gross profit = net revenue − cost. Lines with no cost snapshot are counted as cost 0 and reported as `cost_missing_lines` so the profit is flagged, never silently inflated; stock value uses current variant cost prices and flags `cost_missing_count` the same way. Purchases: received = goods receipts dated in the period; outstanding = still expected on open orders (a current snapshot). Periods are inclusive, default to today, and are capped at 366 days. Reports are read-only, permission `reports.view` (Manager, Owner), store-scoped. No caching yet (TASK-023 will document any cache keys). Alternatives: UTC days (wrong for store closing hours), revenue net of VAT as the headline (the POS shows VAT-inclusive totals, so the headline matches the till), counting cancelled orders as negative revenue (hides cancellation volume). Date 2026-10-08.
- **ADR-023 — Redis cache and queue, cache never a dependency (TASK-023/024).** Cache and queue use Redis (cache DB 1, queue and locks DB 0; prefixes `shopflow-cache-` / `shopflow-database-`). Only the store dashboard is cached: key `dashboard:v1:store:{id}:{local day}`, TTL 60 s, forgotten when an order is completed or cancelled (stock changes from other documents are bounded by the TTL), and a unique queued job `WarmDashboardCache` rebuilds it after the forget. The queue connection pushes after commit; jobs declare tries, backoff, timeout below `retry_after`, `failed()` logging and idempotency. Because the cache holds only recomputable data, every cache or queue operation on a business path is fail-safe: the error is reported and swallowed (sale listener, dashboard read/write) — a Redis outage must not fail or double a sale. Date-range reports are not cached (too many key variants). Alternatives: tag-based flush (keys already per store/day), caching reports per range, Horizon (extra dependency, not needed yet), `database` driver (kept only in tests via `array`/`sync`). Date 2026-10-08.
- **ADR-015 — Web interfaces: (1) Filament 5 admin at `/admin` for Super Admin/Owner/Manager, Blade+Livewire server-rendered, company = Filament tenant, same Policies/Actions as the API (no duplicated business rules); (2) staff web app = Flutter Web build of `mobile/` (no second frontend); (3) optional public storefront in Blade + Tailwind + Alpine (`Web/` controllers) only if the user confirms the scope.** Reason: matches the user's previous Blade admin/frontend split, zero duplication of POS UI, Filament gives CRUD quickly with policies. Alternatives: custom Blade admin like baophapluat (much more code), Inertia/Vue SPA (second frontend stack), separate React web POS (duplicates Flutter). Rules: admin forms must mirror API validation (use `scopedUnique`/`scopedExists`, never plain `unique`/`exists`), relationship pickers need a server-side tenant check, no bulk delete for guarded entities. Date 2026-10-06.

---

## 9. Portfolio Quality Gate (before release)

Architecture: [ ] documented [ ] ERD [ ] API docs
Backend: [ ] Auth [ ] AuthZ [ ] Validation [ ] Transactions [ ] Cache [ ] Queue [ ] WebSocket
Flutter: [ ] Riverpod [ ] API layer [ ] Error handling [ ] Loading state [ ] Empty state [ ] Offline (if implemented)
Testing: [ ] Backend [ ] Flutter [ ] Critical flows
DevOps: [ ] Env config [ ] Docker where appropriate (Redis/others, never MySQL) [ ] CI/CD [ ] Logging [ ] Backup strategy
Docs: [ ] README [ ] Setup guide [ ] Architecture [ ] ERD [ ] API docs [ ] Demo instructions
