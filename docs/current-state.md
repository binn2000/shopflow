# Current State

_Checked against the code and git on 2026-12-22. Source of truth for "where are we"; details per task are in ../CLAUDE.md._

## Project Summary

ShopFlow — multi-store POS + sales + inventory for one or more companies (portfolio, production-like). Laravel 13 REST API + Filament admin + Flutter app (mobile, web build possible). Money is integer VND; prices are VAT-inclusive.

## Current Phase

The backlog is built except the items under Remaining. CI (GitHub Actions) is green on `main` at `7670b75`.

## Completed

- 001–013, 036: foundation, auth, roles and store scope, catalog, inventory, customers, Filament admin.
- 014–022: POS, pricing, checkout, orders, payments, purchasing, dashboard and reports.
- 023–028, 037: Redis cache and queue, notifications, live updates (Reverb), CSV exports, audit log, web layout.
- 031–033, 035: end-to-end tests, security audit, CI, portfolio docs.
- 039–041: returns, receipts, payables, profile, staff, cash drawer, English/Vietnamese (the admin panel has its own EN | VI switch).
- 029 offline POS (ADR-035): offline sales with sync, saved catalog and customers, review queue and manager notification, new customers typed in offline (closes 030), web reload without internet. Not tried on a physical phone.
- 038 public shop (ADR-036, 037): catalog, cart, orders that hold stock for 24 h, delivery fee, cash or VietQR transfer, customer e-mail, product pictures, handling in the admin and the app.
- 034 deployment: files and runbook written, never run.

## Remaining

- 029: trial on a physical phone.
- 034: first real run on a staging host.
- FCM push (needs a Firebase project), thermal printers, cash-difference notification, audit retention.
- Smaller gaps: known-issues.md.

## Applications

- API: Laravel 13 (`backend/`), `/api/v1`.
- Admin (web): Filament 5.9 at `/admin` inside the same Laravel app.
- Mobile/staff app: Flutter 3.41 (`mobile/`), Riverpod + Dio + GoRouter. Web build works and reloads offline (docs/environment.md); hosting is prepared in `deploy/` but never run.
- Public shop: Blade + Tailwind at `/shop` (off until `STOREFRONT_STORE_ID` is set).

## Shared Packages

None. No monorepo tooling. The only cross-language shared artifact is `docs/pricing-test-vectors.json` (run by PHP and Dart pricing tests).

## Important Constraints

- Use the project toolchain: `export PATH="$PWD/bin/shims:$PATH"` (PHP 8.5, Node 22). Global PHP 7.4 / XAMPP MariaDB :3306 belong to the user's other projects — never touch.
- Start services first: `bin/services.sh start` (MariaDB :3307, Redis :6380).
- Dev server on port **8010** (8000 is used by another local project).
- Commit and push only when the user explicitly says so; work on `main`.
- Business rules fixed by the user: no negative stock (ADR-017), two-step transfers (ADR-018), pricing/discount/rounding rules (ADR-019), offline sales (ADR-035).

## Known Problems

See `known-issues.md`.
