# Current State

_Audited 2026-10-07 from code + git; updated 2026-10-08 after TASK-025/026/028._ _ Source of truth for "where are we". Read this first, then only the docs/source files your task touches._

## Project Summary

ShopFlow — multi-store POS + sales + inventory for one or more companies (portfolio, production-like). Laravel 13 REST API + Filament admin + Flutter app (mobile, web build possible). Money is integer VND; prices are VAT-inclusive.

## Current Phase

Phases 4–7 done: sell at the POS, cancel orders, order from suppliers, receive goods, dashboard and reports, Redis cache and queue, in-app/email notifications, live WebSocket updates and CSV exports. Next: audit log (027), Flutter Web layout (037), then production hardening (031–035).

Git: 14 commits on `main` (last `fda0f57`, TASK-015/016/017; TASK-014 is `30dbea0`). TASK-018/019/020 (purchasing) is implemented but **uncommitted** on branch `claude/project-progress-review-573d4c`. `mobile/ios/{Podfile.lock, project.pbxproj, contents.xcworkspacedata}` changes in the main checkout come from the user's `pod install` — not part of any task, leave them.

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
- 025/026/028 Notifications, WebSocket (Reverb) and CSV exports: queued notifications (low stock, order cancelled, goods received, export ready) stored in-app, pushed live and emailed where useful; private channels `user.{id}` / `store.{id}` with server-side authorisation; Flutter Pusher-protocol client, notifications page with bell badge and live dashboard refresh; exports (orders, purchase orders, stock) built on the `exports` queue, downloaded through signed links, pruned after 7 days (**uncommitted**). FCM push not wired.
- 023/024 Redis cache + Queue: Redis wired for cache, queue, locks and rate limiting; dashboard cached 60 s with event-driven invalidation; `WarmDashboardCache` job (unique, retried, `failed()` logged); `bin/worker.sh`; cache failures never break sales (**uncommitted**).
- 021/022 Dashboard + Reports: store dashboard (today, 7 days, best sellers, stock value, low stock, open POs); sales / purchases reports over a date range; stock report; Flutter home card + Reports page (**uncommitted**). Filament report pages not built.
- 018/019/020 Purchasing: suppliers, purchase orders (draft → ordered → partial/received, cancel/close), goods receipts adding stock + latest cost; Filament + Flutter (**uncommitted**).
- 015/016/017 Orders + payments + checkout (one transaction, idempotency key, single-use sale-bound discount approval, split payments, whole-order cancel); Flutter payment dialog + receipt + Orders pages; Filament Orders (list/view/cancel) (`fda0f57`).

## In Progress

- TASK-037 Flutter Web layout: only the POS page has a wide (≥900 px) layout; the rest of the app is a phone layout with a list-style home menu.

## Remaining

- Sales follow-ups: partial returns/refunds, receipt printing, customer purchase history.
- Reports follow-ups: Filament report pages, CSV/PDF export (TASK-028), caching of dashboard numbers (TASK-023).
- FCM push notifications (needs a Firebase project and credentials from the user).
- 027 Audit log, 028 Export, 029–030 Offline POS + sync.
- 031–035 Testing hardening, security audit, CI/CD (no `.github/`), deployment, portfolio docs (no root README).
- 038 Public storefront: ON HOLD (needs user confirmation).

## Current Focus

Nothing in progress. TASK-025/026/028 done (see CLAUDE.md §5/§7); waiting for the user to review/commit and pick the next task.

## Applications

- API: Laravel 13 (`backend/`), `/api/v1`, 53 routes.
- Admin (web): Filament 5.9 at `/admin` inside the same Laravel app.
- Mobile/staff app: Flutter 3.41 (`mobile/`), Riverpod + Dio + GoRouter. Web target exists (`mobile/web`) but no web-specific build/deploy yet.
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

1. User reviews and commits TASK-025/026/028 (branch `claude/project-progress-review-573d4c`), then sets up Reverb locally (`php artisan reverb:install`, docs/environment.md) and the `.env` Redis lines from the previous task.
2. Next task: 027 audit log, 037 Flutter Web layout, or the hardening block 031–035.
3. Refresh stale CLAUDE.md statements (see known-issues → Architectural Inconsistencies) in the next session that is allowed to edit it.
