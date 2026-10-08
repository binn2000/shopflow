# Known Issues

_Recorded during the 2026-10-07 audit. Not fixed — address in the relevant task._

## Critical

- None.

## High

- **Discount approval token is reusable.** `DiscountApproval` binds company + cashier + 30-min expiry but not a specific sale and is not single-use; the same token could cover several sales. Checkout (TASK-017) must consume it (store a nonce/hash, bind to the order) to honour "one approval per sale" (ADR-019).
- **TASK-014 is uncommitted** (pricing engine, POS, vat_rate migration). Losing the working tree would lose the whole task; next checkout work builds on it.
- **Backend tests not re-verified in this audit.** MariaDB/Redis were stopped and running PHPUnit writes to `shopflow_testing`. Last recorded run (2026-10-06): 212 passed. phpstan/pint/flutter analyze/106 Flutter tests pass now.

## Medium

- No checkout yet: `orders.*` permissions, `InventoryTransactionType::Sale/SaleReturn` and the POS "Charge" button have no backend implementation.
- Super Admin (no company) must send `X-Company-Id` for company-scoped API calls; the Flutter app never sends it, so a Super Admin cannot use catalog/customer/POS screens in the app (admin panel works).
- POS cart is in memory only (lost on app restart); acceptable until TASK-029.
- `PricingResult::vatByRate` is an int-keyed PHP array; a cart with only VAT 0% would JSON-encode as a list. Cast to object when exposing it (noted in code).
- `freezed` / `json_serializable` / `build_runner` are declared in `pubspec.yaml` but unused.
- Services do not auto-start after reboot (`bin/services.sh start` required); found stopped during this audit.

## Low

- Laravel default `/` welcome route still present.
- `backend-laravel8-old/` (git-ignored) still on disk, contains an old `.env`.
- `APP_DEBUG=true` in local `.env` (API errors are still sanitized).
- No root README, no CI (`.github/` absent) — planned TASK-033/035.
- Concurrency tests (stock, transfers) are manual tinker runs, not automated.

## Architectural Inconsistencies

- Potential inconsistency: CLAUDE.md contains stale statements.
  Evidence: §0 table "Git: no commits yet"; §1 "Repo is not yet initialised"; §4 "Git: initialised, no commits"; ADR-001 note "installed Laravel is 8.83"; ADR-007 title "(currently Laravel 8.83 / PHP 7.4)"; §2 Testing "PHPUnit 9 present … phpunit.xml does not set DB env"; §2 Realtime "Server choice pending (ADR-008)" although ADR-008 chose Reverb; §7 "Files changed (TASK-006, uncommitted)" though committed as `ae940d6`; Known issues "no commits yet".
  Impact: a new session may follow wrong facts (e.g. think git is empty or Laravel 8 rules apply).
  Recommended future investigation: refresh those lines in CLAUDE.md (this audit was restricted to `/docs`).
- Potential inconsistency: CLAUDE.md §2 Flutter says `UI → Riverpod → UseCase → Repository → DataSource → Dio`.
  Evidence: UseCases exist only in `features/auth`; other features go controller → repository; some repositories merge the data source (`CatalogApiRepository`, `CustomerRepositoryImpl`).
  Impact: unclear which pattern new features must follow.
  Recommended future investigation: decide (ADR) whether UseCases are required for checkout/orders.
- Potential inconsistency: `docs/README.md` index is outdated (doesn't list the audit docs) — updated in this audit.

## Unclear Areas

- Dev DB migration status: Unknown / Needs Verification (DB was down). TASK-014 migration `add_vat_rate_to_products_table` was reported as run on 2026-10-06.
- Flutter Web: `mobile/web` exists but `flutter build web` / hosting has never been exercised (TASK-037).
- Checkout business rules not yet decided by the user: payment methods, split payments, cash rounding, receipt numbering, cancel/refund policy.
