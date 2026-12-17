# Current State

_Audited 2026-10-07 from code + git; updated 2026-10-14 after the profile, staff, cash drawer, returns-vs-payments, supplier-payment and live-update work (ADR-028 – ADR-032)._ _ Source of truth for "where are we". Read this first, then only the docs/source files your task touches._

## Project Summary

ShopFlow — multi-store POS + sales + inventory for one or more companies (portfolio, production-like). Laravel 13 REST API + Filament admin + Flutter app (mobile, web build possible). Money is integer VND; prices are VAT-inclusive.

## Current Phase

Phases 4–7 done: sell at the POS, cancel orders, order from suppliers, receive goods, dashboard and reports, Redis cache and queue, in-app/email notifications, live WebSocket updates and CSV exports. Audit log (027) and the Flutter web layout (037) are done too. Next: production hardening (031–035) or offline POS (029–030).

Git: `main` has one commit per task up to `3854c37` (401 fix) after `25ed1fb` (TASK-027/037). The sales/purchasing follow-ups (ADR-027) are **uncommitted** on branch `claude/project-progress-review-573d4c`. `mobile/ios/{Podfile.lock, project.pbxproj, contents.xcworkspacedata}` changes in the main checkout come from the user's `pod install` — not part of any task, leave them.

## Completed

(task ids = CLAUDE.md backlog)
- 001 Foundation: `/api/v1`, JSON envelope, sanitized errors, isolated toolchain (`bin/`), test DB isolation.
- 002 Auth: Sanctum bearer tokens (login/me/logout, 30-day expiry, login throttle); Flutter login + secure storage + auto-logout on 401.
- 003 Roles/permissions + store scope (5 roles, `PermissionCatalog`, `store.access`).
- 004–008 Catalog: categories, brands, units, products, variants (default-variant model), barcodes + `/variants/lookup`.
- 009–012 Inventory: stock per store×variant, append-only ledger, adjustments (delta/count), two-step transfers. No negative stock.
- 013 Customers (cashier can create at the till).
- 036 Filament admin (`/admin`, company tenancy) for all of the above.
- 014 POS cart + pricing engine.
- Follow-ups (ADR-027): partial customer returns with proportional refunds, receipt printing (PDF in the apps, printable page in the admin), customer purchase history, goods returned to suppliers and supplier payables with payments, report pages in the Filament admin (**uncommitted**).
- Profile, staff, cash and live updates (ADR-028 – 032, 2026-10-14): own profile and password in the app; staff management (create, edit, roles, stores, deactivate, delete) in the app with `users.view/manage`; cash drawer shifts with counted close, pay in/out and difference (app + admin); refund method must match how the order was paid; dashboard net of returns; supplier payments can be corrected or voided; stock changes broadcast and the admin pages reload through Echo (**uncommitted**).
- 027 Audit log: append-only `audit_logs` (explicit events in the action transaction + automatic master-data trail), Owner-only API + Filament + Flutter page (`25ed1fb`).
- 037 Flutter web layout: responsive shell with navigation rail, wide dashboard with store switcher, env-driven CORS; plus paged lists, draft PO editing and POS "Update prices" (`25ed1fb`).
- 025/026/028 Notifications, WebSocket (Reverb) and CSV exports: queued notifications stored in-app and pushed live; management activity covers PO placement/full receipt, adjustments, transfers, supplier returns/payments, and customer returns for `reports.view` users scoped to the store; ordinary sales do not create notification rows. Private channels `user.{id}`, `store.{id}`, and `stock.{id}` have server-side authorization; `StockChanged` refreshes stock/ledger through the API for users with `inventory.view`. Flutter shows the existing live toast/badge and refreshes affected screens. Exports run on the `exports` queue. FCM push not wired.
- 023/024 Redis cache + Queue: Redis wired for cache, queue, locks and rate limiting; dashboard cached 60 s with event-driven invalidation; `WarmDashboardCache` job (unique, retried, `failed()` logged); `bin/worker.sh`; cache failures never break sales (**uncommitted**).
- 021/022 Dashboard + Reports: store dashboard (today, 7 days, best sellers, stock value, low stock, open POs); sales / purchases reports over a date range; stock report; Flutter home card + Reports page (**uncommitted**). Filament report pages not built.
- 018/019/020 Purchasing: suppliers, purchase orders (draft → ordered → partial/received, cancel/close), goods receipts adding stock + latest cost; Filament + Flutter (**uncommitted**).
- 015/016/017 Orders + payments + checkout (one transaction, idempotency key, single-use sale-bound discount approval, split payments, whole-order cancel); Flutter payment dialog + receipt + Orders pages; Filament Orders (list/view/cancel) (`fda0f57`).

## In Progress

- Nothing.

## Remaining

- Follow-ups still open: ESC/POS receipt printers, chuyển ngữ (i18n), notifications for managers (purchase, adjustment, transfer, cash difference), FCM push, editing supplier returns, per-till drawers, CSV/PDF export of reports beyond TASK-028.
- FCM push notifications (needs a Firebase project and credentials from the user).
- 029–030 Offline POS + sync.
- 031–035 Testing hardening, security audit, CI/CD (no `.github/`), deployment, portfolio docs (no root README).
- 038 Public storefront: ON HOLD (needs user confirmation).

## Current Focus

Management notifications and realtime stock refresh were implemented on 2026-10-13; see the root CLAUDE.md handoff. The ADR-027 follow-ups remain uncommitted as before.

## Applications

- API: Laravel 13 (`backend/`), `/api/v1`, 53 routes.
- Admin (web): Filament 5.9 at `/admin` inside the same Laravel app.
- Mobile/staff app: Flutter 3.41 (`mobile/`), Riverpod + Dio + GoRouter. Web build works (`flutter build web`, docs/environment.md); no hosting/deploy yet.
- Public web/storefront: none (only Laravel's default `/` welcome view).

## Shared Packages

None. No monorepo tooling. The only cross-language shared artifact is `docs/pricing-test-vectors.json` (run by PHP and Dart pricing tests).

## Important Constraints

- Use the project toolchain: `export PATH="$PWD/bin/shims:$PATH"` (PHP 8.5, Node 22). Global PHP 7.4 / XAMPP MariaDB :3306 belong to the user's other projects — never touch.
- Start services first: `bin/services.sh start` (MariaDB :3307, Redis :6380). They were **stopped** at audit time.
- Dev server on port **8010** (8000 is used by another local project).
- Commit only when the user explicitly says so; never push.
- Business rules fixed by the user: no negative stock (ADR-017), two-step transfers (ADR-018), pricing/discount/rounding rules (ADR-019).

## Known Problems

See `known-issues.md`. CLAUDE.md still contains some stale statements (Architectural Inconsistencies).

## Recommended Next Steps

1. User reviews and commits the follow-ups (branch `claude/project-progress-review-573d4c`) and fast-forwards `main`.
2. Next: hardening block 031–035 (CI needs a git remote), or offline POS 029–030.
