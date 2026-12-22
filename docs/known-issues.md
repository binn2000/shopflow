# Known Issues

- Offline POS (2026-12-22): a till clock changed between selling and syncing is not detected. The web build cannot be reloaded without internet (app files and CanvasKit are not cached).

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
- **Guzzle is on 7.x, not 8.x.** `laravel/reverb` 1.12 requires `guzzlehttp/psr7` ^2, so installing it downgraded `guzzlehttp/guzzle` 8.2 → 7.15, `psr7` 3.1 → 2.13 and `promises` 3.0 → 2.5 (Laravel 13 supports both). Revisit when Reverb allows psr7 ^3 (`composer outdated laravel/reverb`).
- FCM push is not implemented (needs a Firebase project + service-account key, which must never be committed). Notifications reach users in-app, live over WebSocket and by email; adding FCM means one more channel in `ShopflowNotification::via()` and `firebase_messaging` in the app.
- Notifications are at-least-once: a retried queued send can deliver a duplicate.
- The scheduler is not started by any script: until `schedule:work`/cron runs, `exports:prune` does not delete old exports.
- Realtime and exports in Flutter: the app does not retry exports or show progress beyond "Waiting/Preparing/Ready" (refresh arrives with the notification); the notification list shows the latest 50 only; push notifications while the app is closed need FCM.
- Filament admin does not show the notifications bell or exports (the API/app are the only UI for them).
- Exports are limited to orders, purchase orders and a stock snapshot as CSV; no Excel/PDF, no sales-by-product export.
- No supervisor for the queue worker in development (`bin/worker.sh` in a terminal tab); production needs a process manager (TASK-034).
- Reports: a 366-day report runs in-process over all rows of the period (`by_day` groups in PHP); needs a DB-side grouping if volumes grow.
- Dev DB `shopflow` holds two cancelled test orders (ORD-000001/000002) from the 2026-10-08 curl verification.
- Super Admin (no company) must send `X-Company-Id` for company-scoped API calls; the Flutter app never sends it, so a Super Admin cannot use catalog/customer/POS screens in the app (admin panel works).
- POS cart is in memory only (lost on app restart); acceptable until TASK-029.
- `PricingResult::vatByRate` is an int-keyed PHP array; a cart with only VAT 0% would JSON-encode as a list. Cast to object when exposing it (noted in code).
- `freezed` / `json_serializable` / `build_runner` are declared in `pubspec.yaml` but unused.
- Cash drawer (ADR-031): shifts are derived by time window, so a sale in the very second a shift closes counts in that shift, and two shifts opened in the same second could count a sale twice; there is one drawer per store (no separate tills), no denominations count and no safe/bank deposit reconciliation beyond pay outs.
- Returns: a return is dated the day it is made, so the day of the sale keeps its takings; the dashboard shows revenue after returns per day.
- Supplier returns are credited at the latest delivery price of the item on the order; if an order was delivered at different prices the credit can differ from the cost of the units actually sent back.
- Supplier payments can be corrected or voided, but supplier returns still cannot be edited. Payables are company-wide and ignore store scope (they need `payables.view`, Manager and Owner only).
- Receipts: the PDF is built in the app (Roboto from `mobile/assets/fonts`) and sent to the system print dialog; it was not tried on a real thermal printer, and Bluetooth/ESC-POS printing is not supported.
- Audit log: entries are never pruned (no retention policy yet) and the Flutter page has no date or user filter (the API supports them).
- Flutter web: no PWA/offline caching; `API_BASE_URL` is fixed at build time (`--dart-define`).
- Services do not auto-start after reboot (`bin/services.sh start` required); found stopped during this audit.

## Low

- Laravel default `/` welcome route still present.
- `backend-laravel8-old/` (git-ignored) still on disk, contains an old `.env`.
- `APP_DEBUG=true` in local `.env` (API errors are still sanitized).
- No root README, no CI (`.github/` absent) — planned TASK-033/035.
- Concurrency tests (stock, transfers) are manual tinker runs, not automated.

## Architectural Inconsistencies

- RESOLVED 2026-10-09 (stale statements in CLAUDE.md refreshed): CLAUDE.md contained stale statements.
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

## Languages (ADR-034, 2026-12-18)
- Every Flutter screen is translated (English / Vietnamese). Admin panel and the printable receipt page are translated. Still English: audit event names and stored audit text, and unknown export/movement types sent by the server — see docs/i18n.md.
- Enum labels of the unconverted screens (cash movement, export status…) and Filament resource labels are English.
- Audit descriptions and permission labels are stored in English when written.
- The language header is honoured on every API request, so a client that sends a browser-style `Accept-Language` will change the saved language of the user.
