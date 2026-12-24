# Architecture Decisions

_Decisions visible in the current code. Reasons are quoted from the ADRs in CLAUDE.md §8 (the repository's decision log); "Unknown" where none is recorded. Full ADR text lives there._

## Decision 001 — Laravel REST API with thin controllers and Actions/Services
Status: Active
Decision: `/api/v1`, FormRequest → thin controller → Action/Service → Eloquent; no repository layer.
Reason: simple and testable; repositories rejected as needless abstraction (ADR-001).
Evidence: `app/Actions/**`, `app/Services/InventoryService.php`, controllers in `app/Http/Controllers/Api/V1` only delegate.

## Decision 002 — Uniform JSON envelope and sanitized errors
Status: Active
Decision: `{success, message, data}` / `{success, message, errors}`, lists `{items, meta}`; all API exceptions rendered centrally.
Reason: consistent client handling (project spec).
Evidence: `app/Support/ApiResponse.php`, `bootstrap/app.php` `withExceptions`.

## Decision 003 — Sanctum bearer tokens, no refresh tokens
Status: Active
Decision: personal access tokens, 30-day expiry, stored only in Flutter secure storage; 401 clears the session.
Reason: Unknown from repository history beyond "token auth for mobile" (TASK-002).
Evidence: `config/sanctum.php`, `AuthController`, `mobile/lib/core/storage/token_storage.dart`, `core/network/dio_client.dart`.

## Decision 004 — Roles/permissions in code, permission-based checks, store + company scoping
Status: Active
Decision: `PermissionCatalog` + idempotent seeder; Gate per permission; no role-name checks; store scope via `store_user`/`stores.access_all`; company scope via `CompanyContext`; foreign records → 404.
Reason: simple and testable; one role set per user (ADR-011).
Evidence: `app/Support/Authorization/PermissionCatalog.php`, `AppServiceProvider`, `EnsureStoreAccess`, `CompanyCatalogPolicy`.

## Decision 005 — Company-scoped catalog sharing `products.*` permissions
Status: Active
Decision: categories/brands/units/products/variants belong to a company and share `products.*`.
Reason: fewer permissions; catalog shared by all stores (ADR-012).
Evidence: `BelongsToCompanyCatalog`, `CompanyCatalogPolicy`.

## Decision 006 — Money as integer VND
Status: Active
Decision: unsigned BIGINT / int / JSON int / Dart int; formatting only in UI.
Reason: VND has no minor unit; avoids rounding bugs (ADR-013).
Evidence: migrations, `App\Support\Money`, `mobile/lib/core/utils/money.dart`.

## Decision 007 — Every product has exactly one active default variant
Status: Active
Decision: SKU/price/cost/barcode live on variants; stock and (future) order lines reference `product_variant_id`; product API keeps `sku/price/cost_price/barcode` as default-variant shortcut.
Reason: one code path for stock/checkout (ADR-014; user-approved).
Evidence: `Actions/Products/ManageVariants`, migration `move_product_pricing_to_variants`.

## Decision 008 — Single stock writer with append-only ledger, no negative stock
Status: Active
Decision: `InventoryService::move` locks rows in variant-id order, refuses negatives (409, all-or-nothing), writes immutable `inventory_transactions`; UNSIGNED column as backstop; untracked products skipped.
Reason: auditability, safe concurrency; no-negative is a user rule (ADR-016, ADR-017).
Evidence: `app/Services/InventoryService.php`, `InventoryTransaction::booted()`.

## Decision 009 — Immutable stock documents
Status: Active
Decision: stock adjustments are applied on creation and never edited; transfers are two-step (send → receive/cancel) with shortage recorded on receive.
Reason: corrections as new documents (TASK-011); two-step is the user's choice (ADR-018).
Evidence: `CreateStockAdjustment`, `Send/Receive/CancelStockTransfer`, no PATCH/DELETE routes.

## Decision 010 — Pricing engine duplicated in PHP and Dart, guarded by shared vectors
Status: Active (TASK-014, commit 30dbea0)
Decision: VAT-inclusive prices, per-product VAT 0/5/8/10; % or VND discounts on lines then order; half-up integer rounding; cashier ≤10% unless `orders.discount_override`; manager approval token; server recalculates at checkout.
Reason: user rules (ADR-019).
Evidence: `app/Pricing/*`, `mobile/lib/features/pos/domain/pricing.dart`, `docs/pricing-test-vectors.json`, `config/pos.php`.

## Decision 011 — Filament admin in the same app, company as tenant
Status: Active
Decision: `/admin` for Owner/Manager/Super Admin, reusing API Actions/Policies; staff UI = Flutter (web build planned); storefront on hold.
Reason: user-approved plan (ADR-015).
Evidence: `app/Providers/Filament/AdminPanelProvider.php`, `app/Filament/**`.

## Decision 012 — Project-isolated local toolchain
Status: Active
Decision: PHP 8.5 / Node 22 via `bin/shims`, own MariaDB :3307 and Redis :6380 (`bin/services.sh`), test DB `shopflow_testing`.
Reason: the user's other projects need PHP 7.4 / XAMPP (ADR-010, ADR-009).
Evidence: `bin/`, `backend/phpunit.xml`, `.nvmrc`.

## Decision 013 — Flutter: Riverpod without codegen, thin features skip UseCases
Status: Active
Decision: classic Notifier/AsyncNotifier; repositories called from controllers except in auth; freezed/json_serializable declared but unused (hand-written `fromJson`).
Reason: Unknown from repository history (only "don't over-engineer thin features" in docs).
Evidence: `features/*/presentation/*_controller.dart`, only `auth/domain/auth_use_cases.dart`, no `@freezed` usages.

## Decision 014 — Checkout as one transaction with idempotency and sale-bound approvals
Status: Active (TASK-015/016/017, ADR-020)
Decision: `POST /stores/{store}/orders` creates a completed order, items (snapshot), payments and the `sale` ledger rows in one DB transaction; the server prices the sale and refuses a different `expected_total` (409). The app sends one `Idempotency-Key` per sale (unique per company; same body → same order, other body → 409). Manager approval tokens are bound to store + sale key + cart fingerprint and their nonce is stored under a unique index on the order (single use). Payments: cash / bank transfer / card, split allowed, only cash over-tendered (change), no cash rounding. Cancel = whole order (stock returned, payments refunded); partial returns later.
Reason: user decisions 2026-10-08; never half-done sales or double charges on retry.
Evidence: `app/Actions/Orders/{Checkout,CancelOrder}.php`, `app/Support/{DiscountApproval,SaleFingerprint}.php`, migration `2026_10_08_090000_create_orders_table`, `tests/Feature/Api/V1/Orders/*`; two-process race checks (same key → replay; last unit → 409).

## Decision 015 — Purchasing: draft POs, multiple goods receipts, latest cost
Status: Active (TASK-018/019/020, ADR-021)
Decision: suppliers are company-scoped (`suppliers.view/manage`). Purchase orders belong to a receiving store: draft (editable) → ordered → partially received → received; cancel only with nothing received, close to stop a partial order. Each delivery is an immutable goods receipt (GRN) that adds stock through `InventoryService` (`purchase`), never more than still expected (order row locked), and sets the variant cost price to the receipt's unit cost. Warehouse receives; Manager/Owner create, cancel, close.
Reason: user decisions 2026-10-08.
Evidence: `app/Actions/Purchasing/*`, migrations `2026_10_08_10000{0,1}_*`, `tests/Feature/Api/V1/Purchasing/*`, `tests/Feature/Admin/PurchasingAdminTest.php`; two-process receive race (second waits, then 409).

## Decision 016 — Reporting: local days, completed orders only, cost snapshots
Status: Active (TASK-021/022, ADR-022)
Decision: reports cut days in the store timezone (`REPORT_TIMEZONE`), count only completed orders as revenue (VAT included), report cancellations separately, and compute gross profit as net-of-VAT revenue minus the cost snapshot stored on each sale line. Lines or products without a cost are flagged, not hidden. Read-only, `reports.view`.
Reason: user-facing numbers must match the till and must not drift when prices change later.
Evidence: `app/Reports/*`, `config/reports.php`, `tests/Feature/Api/V1/Reports/ReportTest.php`, `mobile/lib/features/reports/*`.

## Decision 017 — Redis for cache and queue; cache is an optimisation, never a dependency
Status: Active (TASK-023/024, ADR-023)
Decision: cache and queue run on Redis (cache DB 1, queue and locks DB 0, namespaced prefixes). Every cache entry and every job is registered in `docs/architecture.md`. Only the store dashboard is cached (60 s, local-day key, invalidated by order events) and the only job warms it. Queue connection uses `after_commit`. Cache or queue failures are reported and swallowed wherever they could break a business action (sale listener, dashboard read), because the data is always recomputable.
Reason: user decisions and the CLAUDE.md rules ("no ad-hoc caching", "never queue what must be synchronous", dispatch after commit).
Evidence: `app/Reports/DashboardCache.php`, `app/Jobs/WarmDashboardCache.php`, `app/Listeners/RefreshDashboardCache.php`, `config/queue.php`, `tests/Feature/Api/V1/Reports/DashboardCacheTest.php`; real-Redis run: cache hit, invalidation, one unique queued job, worker run, Redis unreachable.

## Decision 018 — Notifications, WebSocket and exports run on the queue and the domain events
Status: Active (TASK-025/026/028, ADR-024)
Decision: notifications (in-app + live push on the user's private channel; email only for low stock and export ready) are triggered by domain events through queued listeners; recipients are chosen by the backend from permission + store access. Realtime uses Laravel Reverb with private channels authorised by the API (`/api/v1/broadcasting/auth`, Sanctum): `user.{id}` and `store.{id}` (needs `reports.view`). The Flutter client speaks the Pusher protocol itself (pure Dart, works on web) and reloads data through the API after an event. CSV exports are queued on a dedicated `exports` queue, stored on the private disk and handed out through a short-lived signed link; text cells are neutralised against formula injection. FCM push is deliberately not wired (needs a Firebase project).
Reason: user request 2026-10-08; CLAUDE.md rules (events after commit, no business logic in the socket layer, jobs with tries/backoff/idempotency).
Evidence: `app/Notifications/*`, `app/Listeners/*`, `routes/channels.php`, `app/Exports/*`, `app/Jobs/GenerateExport.php`, `mobile/lib/core/realtime/realtime_client.dart`, tests `Api/V1/{Notifications,Realtime,Exports}`, Flutter `realtime_client_test`, `realtime_controller_test`; live run with Reverb + Redis + worker (events, authorisation, signed download, queue drained).

## Decision 019 — Audit trail: append-only, written in the action's transaction, secret-free, Owner-only
Status: Active (TASK-027, ADR-025)
Decision: `audit_logs` records who did what. Sensitive actions (login/failed login/logout, discount override/approval, order cancel, stock adjustment, transfers, purchase-order status changes and receipts, exports, user access changes) are written explicitly by the action, **in the same database transaction** — if the audit row cannot be written the action fails, so nothing sensitive happens unrecorded and nothing is recorded that did not happen. Master data (products, variants, customers, suppliers, categories, brands, units, stores, users) is audited automatically by the `Audited` model trait, only for signed-in users (seeders, jobs and guests are skipped). Values are scrubbed (passwords, tokens, secrets never stored), failed sign-ins store the email only, the model refuses update/delete and no API or admin screen can write. Read access: `audit.view` (Owner), company-scoped, store-scoped for users without access to every store.
Reason: user request 2026-10-09; accountability for discounts, cancellations and stock changes.
Evidence: `app/Audit/*`, `app/Models/Concerns/Audited.php`, `app/Models/AuditLog.php`, `AuditLogController`, tests `Feature/Audit/AuditTrailTest`, `Api/V1/Audit/AuditLogApiTest`, `Admin/AuditLogAdminTest`; Flutter `audit_test`.

## Decision 020 — Staff web app is the Flutter web build with a responsive shell
Status: Active (TASK-037, ADR-015)
Decision: one navigation shell (`AppShell`) wraps the signed-in routes: windows ≥ 900 px get a `NavigationRail` (extended ≥ 1200 px) whose entries come from the user's permissions (`nav_destinations.dart`), content is capped at 1100 px except the POS, and the home page becomes the full dashboard. Phones keep the list-style home menu. Lists load more pages as they scroll (`PagedList`). The API allows the web origin through env-driven CORS (and Reverb origins).
Reason: no second frontend (ADR-015); the backend stays the source of truth for permissions.
Evidence: `mobile/lib/shared/layout/*`, `mobile/test/shared/app_shell_test.dart`, `Api/V1/CorsTest`; a real `flutter build web` run against the API, Reverb and the queue worker.

## Decision 021 — Partial returns, supplier returns and payables are documents; money owed is computed
Status: Active (ADR-027, user request 2026-10-09)
Decision: a customer return (`order_returns`) is its own immutable document on a *completed* order; the order stays completed and keeps the total the till took. The refund of a line is its share of what was actually paid for it (VAT included, after discounts), rounded half up, and the last unit takes the exact remainder so returns always add up to the line. Goods go back on the shelf (`sale_return`) unless the caller writes them off; an order with returns can no longer be cancelled as a whole. The sales report shows returns on the day of the return and offers `*_after_returns` figures instead of rewriting past days. Goods sent back to a supplier (`supplier_returns`) leave the receiving store (`purchase_return`) and are credited at the price of the latest delivery of that item on the order. What is owed to a supplier is never stored: owed = goods received − goods returned − payments (`App\Purchasing\Payables`); a payment row-locks the supplier and is refused above the amount owed (no advances). Payments, returns and supplier returns are immutable; a mistake stays visible in the ledger. Receipts are built in the apps as PDF (Roboto bundled for Vietnamese) and on the server as a printable page for the admin.
Reason: user request; CLAUDE.md rules (every stock change in the ledger, critical operations in one locked transaction, money as integers, no derived totals that can drift).
Evidence: `app/Actions/Orders/CreateOrderReturn.php`, `app/Actions/Purchasing/{ReturnToSupplier,RecordSupplierPayment}.php`, `app/Purchasing/Payables.php`, tests `Api/V1/Orders/OrderReturnTest`, `Api/V1/Purchasing/PayablesTest`, `Api/V1/Customers/CustomerHistoryTest`, `Admin/{OrderAdmin,ReportPages,SupplierPayablesPage}Test`, Flutter `orders_test`, `customers_test`, `purchasing_test`.

## Decision 022 — Stock changes are broadcast; admin pages use Echo
Status: Active (ADR-028 and ADR-032)
Decision: every stock movement dispatches `StockChanged` after commit (from the single stock writer, `InventoryService`), broadcast on `private-stock.{store}` (inventory.view + store access) with ids only. Apps reload stock, ledger and purchase orders through the API. The Filament admin connects with Laravel Echo + Reverb, authorised by the web session at `POST /broadcasting/auth` (same channel rules as the apps), and list/report pages reload through Livewire listeners (`RefreshesLive`); polling stays as a 60 s fallback and is the only mechanism without Reverb.
Reason: sales, receipts and transfers made on one screen must show on every other screen without a manual reload. Verified with a real browser: no requests while quiet, one reload per event.
Evidence: `app/Events/StockChanged.php`, `routes/channels.php`, `app/Filament/Concerns/RefreshesLive.php`, `config/filament.php`, tests `RealtimeTest`, `Admin/LiveUpdatesTest`, Flutter `realtime_controller_test`.

## Decision 023 — Refunds go back the way they came; supplier payments are voided, not deleted
Status: Active (ADR-029)
Decision: a customer refund must use a payment method the order was paid with, capped per method by what that method paid minus earlier refunds by it. The dashboard shows revenue and profit after returns (returns are dated the day they are made; an `OrderReturned` event drops the cached dashboard and reloads live screens). A supplier payment can be corrected (audited old/new values, checked as if it did not exist) or voided with a reason; voided payments stay in the ledger, struck out, and do not count as paid.
Reason: user request 2026-10-14; money must reconcile (refunds against receipts, payments against payables) without erasing history.
Evidence: `CreateOrderReturn::assertRefundableBy`, `UpdateSupplierPayment`, `VoidSupplierPayment`, `Payables`, tests `OrderReturnTest`, `PayablesTest`, `DashboardCacheTest`.

## Decision 024 — Staff are managed in the app; users are deactivated, not deleted
Status: Active (ADR-030)
Decision: the app (and API) can list, create, edit, deactivate and delete the company's users with the same rules as the admin panel (never Super Admin, only the company's stores, nobody locks themselves out). Users have `is_active`: an inactive user cannot sign in (same 401), loses every token, and a stray token is refused by the `active` middleware. A user with history cannot be deleted (409). Everyone can edit their name, change email (with the current password) and password (other devices are signed out) from their own profile.
Reason: user request 2026-10-14; staff leave but their sales and documents must keep pointing at them.
Evidence: `StaffController`, `CreateStaffUser`, `UpdateStaffUser`, `ProfileController`, `EnsureUserIsActive`, tests `Api/V1/Users/*`, `Admin/UserAdminTest`, Flutter `staff_test`, `profile_test`.

## Decision 025 — Cash drawer: shifts with a counted close; expected cash is derived
Status: Active (ADR-031)
Decision: a shift is opened with a counted float and closed with the counted cash. One open shift per store (unique `open_store_id`). Expected cash is computed from the store's documents in the shift's window: cash sales, minus cash given back for cancelled sales, minus cash refunded for returns, plus pay ins, minus pay outs. Closing stores the expected amount and the difference; a difference needs a note. Optionally (`POS_REQUIRE_OPEN_SHIFT`) cash sales need an open shift. Managers see every shift and difference (app and admin).
Reason: user request 2026-10-14; cash must reconcile per person and per day.
Evidence: `App\Cash\ShiftSummary`, `Actions/Cash/*`, `CashShiftController`, Filament `CashShifts`, tests `Api/V1/Cash/CashShiftTest`, `Admin/CashShiftAdminTest`, Flutter `cash_test`.

## Decision 026 — Production deployment: Docker Compose app stack, MariaDB outside Docker
Status: Active (ADR-033)
Decision: one PHP image runs php-fpm, queue worker, scheduler and Reverb; nginx image serves public files, proxies `/app` to Reverb and hosts the Flutter web build; Redis in the stack; MariaDB external. TLS terminated by a proxy in front. Demo seeder disabled in production; first owner via `shopflow:create-owner`; every deploy backs up before migrating.
Reason: reproducible, small, honours the "no Docker MySQL" rule.
Evidence: `deploy/*`, `docs/deployment.md`, `CreateOwner`, `HealthController::ready`. Not yet exercised on a real host.

## Decision 027 — Offline POS: sales are always accepted on sync (ADR-035)
Status: Active (backend and the Flutter till DONE 2026-12-21; not yet tried on a real device/browser with the network cut)
Decision (user, 2026-12-21): a sale rung up offline already left the shelf, so syncing it is never refused. (1) Stock: an offline sale may take stock below zero — only through `InventoryService::move(..., allowNegative: true)`; the ledger records the negative balance, the order is flagged `negative_stock` and `needs_review`. Online sales still cannot oversell (ADR-017 stands for them); the DB columns became signed. (2) Price: the till sends the unit price and VAT rate the customer was shown; they are kept even if the server price changed (flag `price_changed`, no review). A variant taken off sale meanwhile is accepted (flag `item_unavailable`, review). (3) Time: the order is booked at the till's clock, never in the future; the server also stores `device_sold_at`, `synced_at` and `clock_skew_seconds`. The till also sends `sent_at` (its clock at the moment of syncing) and skew = server time − `sent_at`, so it measures the clock only, not how long the sale waited (a clock changed between selling and syncing cannot be detected, except a sale dated more than 5 min in the future). Skew < 5 min nothing; 5 min – 1 h the skew only; 1 – 24 h flag `clock_skew_minor`; > 24 h flag `clock_skew_major` and review; till clock ahead by > 5 min flag `clock_ahead` (booked at the receive time). (4) Discounts above the cashier limit are not possible offline (no approval without a network; the till blocks them; a user with `orders.discount_override` is unchanged). (5) Offline is for selling only: cancel, return, drawer open/close and stock look-ups need a network. (6) The till limits itself to 72 h or 200 unsynced orders (`GET /pos/config`); the server refuses a sale older than 7 days. (7) Mobile and web; the browser build keeps its queue in IndexedDB and warns while orders are unsynced. Sync reuses `POST /stores/{store}/orders` with the sale's own Idempotency-Key, so a retry never duplicates; the idempotency hash ignores the offline extras, so an online attempt that timed out and is later queued replays instead of conflicting. Local storage is **sembast** (file on mobile, IndexedDB on web) instead of Drift (ADR-006): the data is a catalog copy, a queue and settings, not relational, and Drift's web build needs a wasm/worker setup this project does not need. The till keeps a copy of the sellable catalog (`GET /pos/catalog`, no cost price), the last `/pos/config`, and the queue; it sells offline only when the server cannot be reached (any answer from the server is final), refuses a discount above the cashier limit or any manager approval, and stops at 72 h / 200 waiting sales. A sale the server refuses for good stays in the list as *refused* (retry / discard); network errors, 5xx, 401, 408 and 429 only keep it queued. Only the signed-in user's sales are sent (the server records them as the cashier). The till also keeps the last confirmed user in secure storage (`SessionCache`), so a restart without the server stays signed in; a 401 or logout removes it.

Tried in a browser 2026-12-22 (API stopped, web files still served): sale → sync, and reload → sale → sync, both worked. The clock measurement was corrected the same day (`sent_at`).

New customers offline (2026-12-22): name and phone travel inside the sale (`new_customer`), so there is no second queue and no ordering problem. The server matches by phone (deleted ones included) or creates; a different name is flagged `customer_matched`; a bad number or missing permission never refuses an offline sale. With this TASK-030 is closed: offline writes are sales only, so nothing else can conflict.

Web reload without a connection (2026-12-22): Flutter's own service worker is deprecated and unregisters itself, so `web/sw.js` keeps the app's files (same origin plus CanvasKit and fonts from gstatic), network first, never API answers.

Follow-ups (2026-12-22): the till also keeps the active customers (id, code, name, phone; removed at logout) so one can be picked offline; an offline sale whose customer was deactivated or removed still stands, flagged `customer_unavailable`. A sale that needs review notifies users with `orders.review` (new permission: Owner, Manager) of that store, and they clear it with `POST /stores/{store}/orders/{id}/review` (`reviewed_at/by`, note, audited; flags stay) from the app page *To review* or the admin order page. Tried on the iOS Simulator with the API stopped: offline scan, customer pick, sale, sync, notification, review. Open: the web app's own files are not cached for offline use, so reloading the page with no internet is not supported; not tried on a phone.
Reason: a refused offline sale would lose revenue that was already collected; flags give the manager the follow-up instead.
Alternatives: refusing or clamping at sync (loses or falsifies the sale), a separate sync endpoint (a second path for the same rules), server time as the sale time (puts the sale in the wrong shift or day).
Evidence: `Checkout` (+ `OfflineSale`, `OfflineClock`), `StoreOrderRequest`, migration `2026_12_21_100000_add_offline_sales_support`, tests `Orders/OfflineSaleTest`.

## Decision 024 — English / Vietnamese (ADR-034)
Status: Active
Decision: two languages, English (default) and Vietnamese. The app owns the choice (device / English / Tiếng Việt, kept on the device) and sends it as `Accept-Language`; the API answers in that language (`SetLocale` middleware, runs before authentication so even a 401 is translated) and remembers it in `users.locale` so work that has no request — queued notifications, mail, the admin panel — speaks the user's language. Fixed server sentences are translated at the edge (`ApiResponse` → `lang/vi.json`), validator messages by `lang/vi/validation.php`; texts with values are templates with `:placeholders` filled when sent. Flutter uses `gen_l10n` (ARB, English as template, a test keeps both files in step). Data written once and stored (audit descriptions, permission names) stays English.
Reason: user request; staff in Vietnam, portfolio audience in English.
Alternatives: translating on the client by message text (breaks when wording changes), storing translated notifications per language (duplicates rows), per-store language (users share devices), a translation package (extra dependency for ~150 sentences).
Evidence: `app/Http/Middleware/SetLocale.php`, `lang/`, `app/Support/ApiResponse.php`, `mobile/lib/l10n/`, `mobile/lib/core/l10n/`, tests `Api/V1/LocaleTest`, `core/l10n_test`. Details and status: docs/i18n.md.

## Decision 036 — Public shop (ADR-036, 2026-12-22)
Status: Active
Decision: user chose "order, pay on receipt", one online store (`STOREFRONT_STORE_ID`, off when empty) and one picture per product. A web order is its own table (`online_orders`), not a sale: no stock or money moves until staff press "Sell and take cash" in the admin, which runs `Checkout` (cash, at the prices the customer was shown, idempotency key = the order's uuid, customer matched by phone). Stock is checked when ordering but not reserved. Blade + Tailwind, no JavaScript needed (Alpine from ADR-015 was not necessary). Pictures are on the private disk and served only for products on sale. Spam brakes: CSRF, rate limit, honeypot, 3 waiting orders per phone.
Alternatives: a pending state on `orders` (every report and stock rule would need to learn it), stock reservation (needs expiry), online payment (needs a merchant account), public disk with `storage:link` (not served by the nginx image).

## Decision 037 — Web orders: holding stock, delivery fee, bank transfer, e-mail (user choice 2026-12-23)
- A waiting web order holds its goods for 24 hours against both the till and other web buyers; unpaid ones are then cancelled (`online-orders:expire`). A confirmed transfer holds them until staff act. The hold is computed from the orders (`App\Storefront\Reservations`), checked in `InventoryService` for sales under the stock row lock. Offline till sales, counts, transfers and returns ignore it.
- One delivery fee, free from a goods total (env). It is not goods revenue: it is kept on the web order, not on the sale; cash for it becomes a pay-in of the open drawer.
- Bank transfer by VietQR built on the server; staff confirm it by hand. No payment gateway.
- E-mail only, when an address was given: placed, paid, completed, cancelled. The mail holds no text typed into the form.
- Alternatives: a reserved-quantity column (needs a job to release it), holding stock against web buyers only, a payment gateway (needs a merchant account), SMS (paid provider).

## Decision 038 — Rules for held goods (user rules 2026-12-23)
- The online till cannot sell held goods (`InventoryService`, 409 with `held`).
- A confirmed (paid) order is never cancelled by time. After `reservation_hours` from payment it is *overdue*: managers (`orders.review`) are notified once; staff hand it over, or cancel it (`orders.cancel`), which leaves a *refund due* recorded with `orders.refund` (cash comes out of the open drawer). A transfer that arrives after cancellation can still be recorded and becomes a refund due.
- Available = on hand − held, never a stored counter, so cancelling frees goods by the status change alone. `stock_hold_events` journals held → released or sold; a unique index allows one closing entry per order line.
- Offline sales are still accepted. One that takes held goods or drives stock below zero opens a row in `stock_conflicts` (also: a late transfer on an expired order whose goods are gone). It can be closed only when on hand covers what is held: count, receive, or cancel a web order.
- Choices made by the developer, open to change: the overdue threshold equals the hold time; refunds are recorded by hand; counts, transfers and supplier returns do not open conflicts.

## ADR-039 — Shop extras (2026-12-23)
User choices: SePay for automatic payment confirmation, e-mail instead of SMS, delivery areas typed by the manager.
- **SePay webhook** `POST /api/v1/webhooks/sepay`: `Authorization: Apikey <SEPAY_API_KEY>`; 404 while no key. Answers exactly `{"success": true}` (SePay's success contract, so not the API envelope). One `payment_events` row per SePay transaction id; a transfer to the configured account that names a waiting web order with at least the amount due confirms it, everything else notifies managers. HMAC signing, which SePay recommends over the API key, is not used.
- **Delivery areas** (`delivery_areas`, `delivery.manage`): while a company has active areas, home delivery requires one and costs its fee; otherwise the single configured fee. The free-delivery threshold applies to both. The order keeps the area name.
- **Delivery fees** appear as their own figure in the sales report and on receipts, never as revenue.
- **Admin bell and exports:** the bell reads the same notification rows (marked `format: filament`); exports share `RequestExport` with the API.
- **Live web orders:** `online_order.changed` on `private-web.{store}` (`orders.view`); the app also reloads the list every minute.

