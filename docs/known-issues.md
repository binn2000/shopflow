# Known Issues

_Recorded during the 2026-10-07 audit. Not fixed — address in the relevant task._

## Critical

- None.

## High

- _Resolved 2026-10-08:_ TASK-014 committed (`30dbea0`) and TASK-015/016/017 committed (`fda0f57`, on `main`). Discount approval token is now single-use and bound to store + sale key + cart (ADR-020); full suites re-run (backend 239, Flutter 122).

## Medium

- Price changed after scanning → checkout 409 `errors.pricing`; the app tells the cashier to clear and rescan (it does not refresh line prices automatically).
- Orders and purchase order lists in Flutter show the first page (20) only — no infinite scroll yet.
- Flutter cannot edit draft purchase orders (create + place only); editing lines is done in the admin panel or via `PATCH`.
- `cost_price` is company-wide and set to the latest receipt price (ADR-021); no per-store cost or average costing.
- Dev DB `shopflow` has the demo purchase order PO-000001 (ordered, nothing received).
- Reports: profit of lines sold before cost prices existed is overstated (flagged as `cost_missing_lines`); stock value counts products without cost as 0 (flagged). Fix by setting cost prices, not by changing the report.
- Reports: only the dashboard is cached (60 s); date-range reports are computed on every request — fine for the demo volume.
- Redis is now required for login throttling (`throttle:login` uses the cache store). If Redis is stopped (e.g. after a reboot, `bin/services.sh start` is manual) login returns an error; orders and the dashboard keep working.
- An existing local `.env` still has `CACHE_STORE=database` / `QUEUE_CONNECTION=database` until it is edited (see docs/environment.md); the code works with either driver.
- No supervisor for the queue worker in development (`bin/worker.sh` in a terminal tab); production needs a process manager (TASK-034).
- Reports: a 366-day report runs in-process over all rows of the period (`by_day` groups in PHP); needs a DB-side grouping if volumes grow.
- Dev DB `shopflow` holds two cancelled test orders (ORD-000001/000002) from the 2026-10-08 curl verification.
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
- Partial returns/refunds and receipt printing: not specified yet (whole-order cancel only).
