# Demo guide

About 10 minutes. Local only; the seeded accounts are development data (password `password`).

## Start everything
```bash
cd shopflow
bin/services.sh start                       # MariaDB :3307, Redis :6380
export PATH="$PWD/bin/shims:$PATH"          # PHP 8.5 for this shell
cd backend && php artisan migrate --seed    # demo company, 2 stores, products, stock, suppliers
php artisan serve --port=8010               # API + admin
../bin/worker.sh &                           # queue (notifications, broadcasts, exports)
../bin/reverb.sh &                           # realtime server (needs `php artisan reverb:install` once, docs/environment.md)
cd ../mobile && flutter run -d chrome --dart-define=API_BASE_URL=http://127.0.0.1:8010/api/v1
```
Admin panel: http://127.0.0.1:8010/admin (owner or manager account).

| Account | Role | Good for |
|---|---|---|
| `owner@shopflow.test` | Owner | everything, audit log, reports |
| `manager@shopflow.test` | Manager | purchasing, payables, reports, discount approval (2 stores) |
| `cashier@shopflow.test` | Cashier | POS, cash drawer, customers |
| `warehouse@shopflow.test` | Warehouse | receiving goods, stock |

## Walk-through
1. **Cashier** → *Cash drawer* → open with a float → *POS*: scan/type a SKU (`COKE-330`), add a 15% discount → the app asks for a manager approval (cashier limit is 10%) → approve with `manager@shopflow.test` → pay with split cash + card → receipt → *Print*.
2. Tap *Pay* twice quickly / retry after a network error: the sale key (Idempotency-Key) guarantees a single order.
3. **Manager** (second browser/profile): the dashboard and stock update live (WebSocket), no refresh.
4. **Manager** → *Orders* → open the order → *Return items* (one unit, restock) → stock goes back, refund capped to what was paid.
5. **Warehouse** → *Purchase orders* → *Receive* part of a delivery → stock rises, the ledger shows a `purchase` row.
6. **Manager** → *Supplier payables* → pay the supplier → edit/void the payment (history stays).
7. **Cashier** → close the drawer with a counted amount: the difference vs expected cash is recorded.
8. **Owner** → *Audit log*: every step above is listed with who/when; admin → *Reports* for sales, purchases, stock; *Export CSV*.
9. Show authorisation: log in as cashier and open Reports/Payables → 403; try another store's id → 404.

## Public shop (optional)
1. Set `STOREFRONT_STORE_ID` in `backend/.env`, run `npm run build` in `backend/`, open http://127.0.0.1:8010/shop (settings: environment.md).
2. Add goods to the cart and order. The goods are now held: the till cannot sell them.
3. **Manager** → admin *Online orders* (or app *Web orders*): confirm a bank transfer if that was chosen, then record the sale (*Sell and take cash* / *Hand over and record sale*).

## Offline sale (optional)
With the POS open in the app, stop `php artisan serve`, sell, then start it again: the sale is sent by itself within about 30 seconds.

## Run the checks
```bash
cd backend && php artisan test && vendor/bin/phpstan analyse --memory-limit=512M && vendor/bin/pint --test
cd ../mobile && flutter analyze && flutter test
```
