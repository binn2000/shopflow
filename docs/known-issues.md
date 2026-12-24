# Known Issues

_Checked against the code on 2026-12-24. Only open items are listed; resolved ones are in git history._

## Not verified on real hardware or hosts
- Offline POS has not been tried on a physical phone (iOS Simulator and desktop browser only). Android release builds got the `INTERNET` permission on 2026-12-22 and have not been run.
- The production deployment (`deploy/`) was tried only on a Mac with Colima (arm64, plain HTTP): no real Linux server, TLS proxy, x86 or real SMTP yet (docs/deployment.md).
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
- Without SePay, bank transfers are confirmed by hand. An unconfirmed one is cancelled after 24 hours even if the money arrived (staff can then record it and refund). Refunds are sent by hand and only recorded here.
- The VietQR code was not scanned with a real banking app.
- E-mail only (no SMS, by choice); one picture per product.
- SePay (ADR-039) was tested with made-up requests only, never with a real SePay account. It matches the order code in the transfer note; a payment split into several transfers is never added up.
- Delivery areas are a flat list the manager types; nothing checks that the address is in the chosen area.
- The delivery fee is reported by sale date and stays there if goods are returned.
- The admin bell shows only notifications created from 2026-12-23 on; older ones stay in the app's list.
- A sold web order is booked at the moment staff complete it.
- Behind the deployment nginx only the shop front page was opened (Colima trial), not an order.

## Found in the manual trial (2026-12-23)
- The admin panel shows date-times in UTC (7 hours behind Vietnam time); reports and the public shop use local time.
- The app's Web orders screen opens on the first store of the user, which may not be the store that takes web orders.

## Deployment
- `REVERB_ALLOWED_ORIGINS` holds host names. Native Android/iOS apps send no Origin header, so with a restricted list their live updates are expected to be refused (not tried); set `*` if the apps need them.
- nginx and the app both send `X-Content-Type-Options`, so API responses carry it twice.

## Missing features
- FCM push (needs a Firebase project and a service-account key that must never be committed).
- Exports are CSV only (orders, purchase orders, stock snapshot); the app does not retry or show progress; the notification list shows the latest 50.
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
- Laravel's default `/` welcome route remains.
