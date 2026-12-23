# Known Issues

_Checked against the code on 2026-12-22. Only open items are listed; resolved ones are in git history._

## Not verified on real hardware or hosts
- Offline POS has not been tried on a physical phone (iOS Simulator and desktop browser only). Android release builds got the `INTERNET` permission on 2026-12-22 and have not been run.
- The production deployment (`deploy/`) has never been built or started (docs/deployment.md).
- Receipts: the PDF goes to the system print dialog; no thermal printer tried, no Bluetooth/ESC-POS.

## Offline POS and web
- A till clock changed between selling and syncing is not detected.
- Offline covers sales only (ADR-035): no discounts above the cashier limit, cancellations, returns or drawer closing.
- A customer typed in offline is saved only when their sale reaches the server (name and phone; matched by phone, a different name is flagged).
- Web offline reload (`mobile/web/sw.js`) needs one earlier visit with a connection, and HTTPS or localhost. Checked in desktop Chrome with a local static server, not behind the deployment nginx. The browser may evict the saved files and data when storage is low.
- Flutter web: `API_BASE_URL` is fixed at build time (`--dart-define`).

## Public shop
- A hold does not stop an offline till sale (it opens a stock conflict), a stock count, a transfer or a supplier return (these open nothing).
- While goods are short, several web orders can block each other until one is cancelled or stock arrives.
- Expired orders are journalled and cancelled only when the scheduler runs; their goods are free at once.
- Bank transfers are confirmed by hand. An unconfirmed one is cancelled after 24 hours even if the money arrived (staff can then record it and refund). Refunds are sent by hand and only recorded here.
- The VietQR code was not scanned with a real banking app.
- The delivery fee is not in sales reports or on the receipt; without an open drawer (or by transfer) it is recorded only on the web order.
- The app's web order list does not refresh by itself (pull to refresh).
- E-mail only (no SMS); one delivery fee for everywhere; one picture per product.
- A sold web order is booked at the moment staff complete it.
- Not tried behind the deployment nginx.

## Missing features
- FCM push (needs a Firebase project and a service-account key that must never be committed).
- The admin panel has no notification bell and no exports page.
- Exports are CSV only (orders, purchase orders, stock snapshot); the app does not retry or show progress; the notification list shows the latest 50.
- No notification for a cash drawer difference.
- Cash drawer (ADR-031): one drawer per store, no denomination count or safe/bank reconciliation; shifts are time windows, so a sale in the very second a shift closes can be counted in both neighbours.
- Supplier returns cannot be edited.
- Audit log entries are never pruned; the Flutter page has no date or user filter (the API has).

## Behaviour to know about
- `cost_price` is company-wide and set to the latest receipt price (ADR-021); no per-store or average costing. Supplier returns are credited at the latest delivery price of the item on that order.
- Payables are company-wide and ignore store scope (`payables.view`, Manager and Owner).
- A return is dated the day it is made, so the day of the sale keeps its takings.
- Profit of lines sold without a cost price is overstated and flagged (`cost_missing_lines`); stock without cost counts as 0.
- Only the dashboard is cached (60 s). Reports up to 366 days are computed in-process per request.
- Notifications are at-least-once: a retried send can duplicate.
- The POS cart being built is kept in memory only (completed offline sales are stored on the device).
- A Super Admin (no company) must send `X-Company-Id`; the app never does, so they use the admin panel.
- The language header of any API request changes the user's saved language (ADR-034). Stored audit text and permission names stay in English.

## Development environment
- Services do not start after a reboot (`bin/services.sh start`). Without Redis, login fails.
- The queue worker (`bin/worker.sh`) and Reverb (`bin/reverb.sh`) run in terminal tabs; no script starts the scheduler, so `exports:prune` does not run locally (production has a `scheduler` service).
- `laravel/reverb` 1.12 keeps Guzzle on 7.x; revisit when it allows `psr7` ^3.
- CI pins Flutter 3.41.4 / Dart 3.11.1; packages that need Dart 3.12 are ignored in `.github/dependabot.yml`.
- The dev database contains test orders from manual trials (some cancelled, one with negative stock).

## Debt
- Concurrency (stock, transfers, receipts, same-key checkout) was checked by hand with two processes, not by automated tests.
- `freezed`, `json_serializable`, `build_runner` are declared but unused.
- UseCase classes exist only in `features/auth`, although CLAUDE.md §2 draws them as a layer for every feature.
- Laravel's default `/` welcome route remains; `backend-laravel8-old/` (git-ignored, contains an old `.env`) is still on disk.
