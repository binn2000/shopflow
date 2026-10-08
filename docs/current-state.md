# Current State

_Audited 2026-10-07 from code + git. Source of truth for "where are we". Read this first, then only the docs/source files your task touches._

## Project Summary

ShopFlow — multi-store POS + sales + inventory for one or more companies (portfolio, production-like). Laravel 13 REST API + Filament admin + Flutter app (mobile, web build possible). Money is integer VND; prices are VAT-inclusive.

## Current Phase

Phase 4 (Sales) in progress. Catalog, inventory, customers and the POS cart are built; **orders / payments / checkout do not exist yet**, so the app cannot complete a sale.

Git: 12 commits on `main` (last `521a1fc`, TASK-013). **TASK-014 (POS cart + pricing) is implemented but uncommitted** (≈35 changed/new files). `mobile/ios/{Podfile.lock, project.pbxproj, contents.xcworkspacedata}` changes come from the user's `pod install` — not part of any task, leave them.

## Completed

(task ids = CLAUDE.md backlog)
- 001 Foundation: `/api/v1`, JSON envelope, sanitized errors, isolated toolchain (`bin/`), test DB isolation.
- 002 Auth: Sanctum bearer tokens (login/me/logout, 30-day expiry, login throttle); Flutter login + secure storage + auto-logout on 401.
- 003 Roles/permissions + store scope (5 roles, `PermissionCatalog`, `store.access`).
- 004–008 Catalog: categories, brands, units, products, variants (default-variant model), barcodes + `/variants/lookup`.
- 009–012 Inventory: stock per store×variant, append-only ledger, adjustments (delta/count), two-step transfers. No negative stock.
- 013 Customers (cashier can create at the till).
- 036 Filament admin (`/admin`, company tenancy) for all of the above.
- 014 POS cart + pricing engine (**uncommitted**, see above).

## In Progress

- POS: cart works client-side; "Charge" button intentionally disabled until checkout exists.
- TASK-037 Flutter Web layout: only the POS page has a wide (≥900 px) layout; the rest of the app is a phone layout with a list-style home menu.

## Remaining

- 015 Orders · 016 Payments · 017 Checkout (critical transaction) — next.
- 018–020 Purchasing (suppliers, purchase orders, receiving → stock `purchase`).
- 021 Dashboard, 022 Reports (Flutter `dashboard` is a placeholder menu; `orders/ profile/ purchases/ reports/` feature folders are empty).
- 023 Redis cache, 024 Queue, 025 Notifications/FCM, 026 WebSocket (Reverb) — **nothing wired**: no Events, Jobs, Listeners, Notifications or cache usage exist in `app/`.
- 027 Audit log, 028 Export, 029–030 Offline POS + sync.
- 031–035 Testing hardening, security audit, CI/CD (no `.github/`), deployment, portfolio docs (no root README).
- 038 Public storefront: ON HOLD (needs user confirmation).

## Current Focus

TASK-015/016/017 together: `orders`, `order_items` (variant snapshot), `payments`, and a single-transaction checkout that recalculates prices server-side with `App\Pricing\PriceCalculator`, verifies discount limits/approval (`App\Support\DiscountApproval`), and decrements stock via `InventoryService::move(Sale, reference: order)`. The user still has to answer open questions (CLAUDE.md §7 "Next task"): payment methods / split payments, cash rounding, receipt numbering, cancel/refund rules.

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

See `known-issues.md`. Highest: discount-approval token is not single-use / not bound to a sale (must be handled in checkout); CLAUDE.md contains stale statements; backend test suite not re-run during this audit (DB down).

## Recommended Next Steps

1. Ask the user to commit TASK-014, then get answers to the checkout questions.
2. Implement TASK-015/016/017 (orders + payments + checkout) as one transaction with idempotency and single-use discount approval.
3. Refresh stale CLAUDE.md statements (see known-issues → Architectural Inconsistencies) in the next session that is allowed to edit it.
