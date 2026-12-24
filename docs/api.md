# ShopFlow API v1

Base: `http://127.0.0.1:8010/api/v1` (local). JSON only; send `Accept: application/json`. Authenticated routes: `Authorization: Bearer <token>`.

Envelope — success: `{"success":true,"message":"...","data":{}}` · error: `{"success":false,"message":"...","errors":{}}`.

| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | /health | no | `{status:"ok",version:"v1"}` |
| GET | /health/ready | no | readiness: database and Redis up/down, 503 when one is down (no error details) |
| POST | /auth/login | no | body `email`, `password`, optional `device_name`. 200 → `data:{token,token_type:"Bearer",user:{id,name,email}}`. 401 bad credentials, 422 validation, 429 after 5 attempts/min per email+IP |
| GET | /auth/me | yes | `data:{user}` — user = `{id,name,email,company_id,roles[],permissions[],stores[]}` (also returned by login). roles/permissions are UI hints only |
| POST | /auth/logout | yes | revokes the current token |
| GET | /stores | `stores.view` | stores the user may work in (Super Admin: all; `stores.access_all`: all of own company; else assigned via store_user) |
| GET | /stores/{store} | `stores.view` + store scope | 403 same company not assigned · 404 other company/unknown |
| PATCH | /stores/{store} | `stores.update` + store scope | body any of `name`, `code` (unique per company, alpha_dash), `address`, `phone`, `is_active` |

| GET | /stores/{store}/inventory | `inventory.view` + store scope | tracked variants of the company with stock in this store (0 when never stocked). Query `q` (product name / SKU contains, barcode exact), `category_id`, `low_stock` (1 = quantity ≤ threshold), `in_stock` (1/0), `page`, `per_page`. Item: `{product_variant_id,product_id,product_name,variant_name,sku,barcode,is_active,quantity,low_stock_threshold,is_low}` |
| GET | /stores/{store}/inventory/{variant} | `inventory.view` + store scope | one stock level; untracked / other company → 404 |
| PATCH | /stores/{store}/inventory/{variant} | `inventory.adjust` + store scope | body `low_stock_threshold` (required key, int ≥ 0 or null). **Never changes quantity** |
| GET | /stores/{store}/inventory-transactions | `inventory.view` + store scope | stock ledger, newest first. Query `product_variant_id`, `type`, `from`, `to` (dates), `page`, `per_page`. Item: `{id,type,quantity_change,quantity_before,quantity_after,product_variant:{id,sku,name,product_name},reference:{type,id}\|null,user:{id,name}\|null,note,created_at}` |
| GET | /stores/{store}/stock-adjustments | `inventory.view` + store scope | newest first, `items_count`; `per_page` |
| POST | /stores/{store}/stock-adjustments | `inventory.adjust` + store scope | **applies immediately**. Body `reason` (`opening`,`count`,`damage`,`loss`,`found`,`other`), `note` (≤500), `items` (1–200): `{product_variant_id, quantity_change}` (±, ≠0, \|x\|≤1e6) **or** `{product_variant_id, counted_quantity}` (0–1e6; difference computed after locking). Variants must be tracked, of this company, distinct. Lines with no change are dropped; nothing to change → 422. Decrease below zero → 409 (whole adjustment rolled back). 201 with items `{product_variant_id,sku,variant_name,product_name,counted_quantity,quantity_change,quantity_before,quantity_after}` |
| GET | /stores/{store}/stock-adjustments/{id} | `inventory.view` + store scope | adjustment of another store → 404. No PATCH/DELETE (405): corrections are new adjustments |
| GET | /stores/{store}/transfer-destinations | `inventory.adjust` + store scope | other active stores of the company `[{id,name,code}]` (user need not be assigned to them) |
| GET | /stores/{store}/stock-transfers | `inventory.view` + store scope | transfers from or to {store}; `direction` (`incoming`,`outgoing`,`all`), `status` (`in_transit`,`received`,`cancelled`), `per_page` |
| POST | /stores/{store}/stock-transfers | `inventory.adjust` + source store scope | **send**: body `to_store_id` (other active store, same company), `note`, `items` (1–200) `{product_variant_id, quantity≥1}` (tracked, distinct). Stock leaves {store} now (`transfer_out`); 409 on shortage (nothing created). Status `in_transit` |
| GET | /stores/{store}/stock-transfers/{id} | `inventory.view` + store scope | {store} must be source or destination, else 404 |
| POST | /stores/{store}/stock-transfers/{id}/receive | `inventory.adjust` + **destination** store | optional `items` `[{product_variant_id, quantity_received 0..sent}]` (unlisted = as sent), `note`. Adds to destination (`transfer_in`); shortfall recorded as `shortage`, not refunded. Not destination → 403; not in transit → 409 |
| POST | /stores/{store}/stock-transfers/{id}/cancel | `inventory.adjust` + **source** store | returns everything sent to the source (`transfer_in`). Not source → 403; not in transit → 409 |
| GET | /pos/config | auth | `{vat_rates:[0,5,8,10], prices_include_vat:true, cashier_max_discount_percent:10, can_override_discount, discount_approval_ttl_minutes:30}` |
| GET | /pos/catalog | `orders.create` | **Offline copy for the till** (ADR-035): every sellable variant of the company (active variant of an active product) in the lookup shape without `cost_price`, paged by id (`page`, `per_page` ≤ 500, default 200) as `{items, meta}` |
| POST | /pos/discount-approvals | `orders.create`, throttled like login | body `email`, `password` of a Manager/Owner (`orders.discount_override`) of the same company, typed on the cashier's device, **plus the sale being approved**: `store_id` (store the cashier may sell in, else 403), `sale_key` (the checkout Idempotency-Key, UUID), `lines` + `order_discount` (same shape as checkout). 200 → `{token, approver:{id,name}, expires_at}` — encrypted+MAC'd, bound to company + cashier + store + sale key + cart fingerprint (variants, quantities, discounts), 30 min, **single use**. Bad credentials → the same 422 `errors.email` |
| POST | /stores/{store}/orders/{order}/review | `orders.review` + store scope | A flagged offline sale was checked (ADR-035). Body `note?` (≤500). 409 when it is not waiting. → order with `reviewed_at`, `reviewed_by`, `review_note`. |
| POST | /stores/{store}/orders (field) | | `new_customer {name, phone}` instead of `customer_id`: the customer with that phone, else created with the sale (`customers.create`). Online: 422 `new_customer` when not possible; offline: the sale is kept and flagged. |
| POST | /stores/{store}/orders | `orders.create` + store scope | **Checkout** (ADR-020). Header `Idempotency-Key: <uuid>` (one per sale, reused on retries; missing/invalid → 422 `errors.idempotency_key`). Body `lines` (1–200, distinct) `{product_variant_id, quantity≥1, discount?:{type:percent\|amount, value}}`, `order_discount?`, `customer_id?` (active, same company), `note?`, `expected_total` (the total the app showed), `payments` `[{method:cash\|bank_transfer\|card, amount≥1, reference?}]` (empty only when total is 0), `discount_approval_token?`; **offline sale** (ADR-035) adds `offline: true`, `sold_at` (the till's clock, ISO 8601, not older than 7 days), `sent_at` (the till's clock at the moment of sending; `clock_skew_seconds` = server time − `sent_at`) and per line `unit_price` + `vat_rate` (the price the customer saw; ignored when `offline` is not true). An offline sale is never refused for stock, price or availability: the order carries `is_offline`, `needs_review`, `review_flags` (`negative_stock`, `price_changed`, `item_unavailable`, `clock_skew_minor`, `clock_skew_major`, `clock_ahead`), `device_sold_at`, `synced_at`, `clock_skew_seconds`. 201 → order. Same key + same body again → **200 + `Idempotent-Replayed: true`**, same order, nothing charged/taken twice; same key with another body/cashier/store → 409. 409 `errors.stock` on shortage, 409 `errors.pricing` when `expected_total` ≠ server total, 422 `errors.discount_approval_token` / `errors.payments` / `errors.lines.N.product_variant_id` |
| GET | /stores/{store}/orders | `orders.view` + store scope | newest first; `status` (`completed`,`cancelled`), `q` (code, customer name, customer phone digits), `needs_review` (bool), `date_from`/`date_to` (Y-m-d), `per_page` |
| GET | /stores/{store}/orders/{id} | `orders.view` + store scope | order of another store → 404 |
| POST | /stores/{store}/orders/{id}/cancel | `orders.cancel` (Manager, Owner) + store scope | body `reason` (req, ≤500). Whole order: stock back (`sale_return`), payments `refunded`. Not completed → 409; an order that already has returns → 409 (return the rest instead) |
| POST | /stores/{store}/orders/{id}/returns | `orders.refund` (Manager, Owner) + store scope | **Partial return** (ADR-027), see *Returns, receipts, history and payables* |
| GET | /suppliers | `suppliers.view` (Warehouse, Manager, Owner) | query `q` (name / code / contact / email / tax code contains; phone digits contained), `is_active`, `page`, `per_page`. Sorted by name |
| POST | /suppliers | `suppliers.manage` (Manager, Owner) | body `name` (req, ≤160, unique per company incl. deleted), `contact_name`, `phone` (normalised, not unique), `email` (lower-cased), `tax_code` (`[0-9A-Za-z-]`, ≤32), `address`, `note`, `is_active`. Code `SUP-000001`. 201 |
| GET/PATCH/DELETE | /suppliers/{id} | view / `suppliers.manage` | other company → 404; DELETE = soft delete (POs keep their supplier) |
| GET | /stores/{store}/purchase-orders | `purchases.view` + store scope | {store} = receiving store; `status`, `open=1` (ordered + partially received), `supplier_id`, `q` (code / supplier name), `per_page` |
| POST | /stores/{store}/purchase-orders | `purchases.create` (Manager, Owner) | **draft**: `supplier_id` (active, same company), `expected_at` (Y-m-d), `note`, `items` (1–200, distinct) `{product_variant_id (stock-tracked, company), quantity≥1, unit_cost (int VND)}`. Code `PO-000001`. No stock change. 201 |
| GET | /stores/{store}/purchase-orders/{id} | `purchases.view` | items `{…, quantity_ordered, quantity_received, remaining, unit_cost, line_total}` + `receipts[]` (GRN code, total, received_by, items). Other store → 404 |
| PATCH | /stores/{store}/purchase-orders/{id} | `purchases.create` | drafts only (else 409); `items` replaces all lines |
| POST | /stores/{store}/purchase-orders/{id}/place | `purchases.create` | draft → `ordered` (lines locked). Else 409 |
| POST | /stores/{store}/purchase-orders/{id}/receive | `purchases.receive` (Warehouse, Manager, Owner) | **goods receipt** `GRN-000001`: `items` `[{product_variant_id (on the order), quantity≥1 (≤ remaining, else 422 "Only N left to receive."), unit_cost? (default: order price)}]`, `note`. Adds stock (`purchase`, reference `goods_receipt`), sets variant `cost_price` = this unit cost, status `partially_received` / `received`. Not ordered → 409 |
| POST | /stores/{store}/purchase-orders/{id}/cancel | `purchases.cancel` (Manager, Owner) | body `reason`; draft / ordered with nothing received → `cancelled`, else 409 |
| POST | /stores/{store}/purchase-orders/{id}/close | `purchases.cancel` | body `reason`; partially received → `closed` (rest no longer expected), else 409 |
| GET | /customers | `customers.view` | query `q` (name / code / email contains; phone digits contained, "+84…" → "0…"), `phone` (exact after normalisation), `is_active`, `page`, `per_page` |
| POST | /customers | `customers.create` (Cashier too) | body `name` (req, ≤120), `phone` (normalised: digits, +84→0; must be 0 + 8–10 digits; unique per company incl. deleted), `email` (lower-cased, unique per company), `address`, `note`, `is_active`. Code `CUS-000001` assigned. 201 |
| GET | /customers/{id} | `customers.view` | other company → 404 |
| PATCH | /customers/{id} | `customers.update` (Manager, Owner) | any create field; null clears phone/email |
| DELETE | /customers/{id} | `customers.delete` (Manager, Owner) | soft delete; phone/email stay reserved |
| GET | /categories | `products.view` | query `q` (name contains, literal), `is_active` (0/1), `page`, `per_page` (1–100, default 20). Sorted by sort_order, name |
| POST | /categories | `products.create` | body `name` (required, ≤120, unique per company), `description` (≤500, nullable), `is_active`, `sort_order` (0–65535). 201 |
| GET | /categories/{id} | `products.view` | |
| PATCH | /categories/{id} | `products.update` | any of the create fields |
| DELETE | /categories/{id} | `products.delete` | hard delete (TASK-006 will block when products reference it) |

| GET | /brands | `products.view` | query `q`, `is_active`, `page`, `per_page` (1–100). Sorted by name |
| POST | /brands | `products.create` | body `name` (required, ≤120, unique per company), `description` (≤500, nullable), `is_active`. 201 |
| GET | /brands/{id} | `products.view` | |
| PATCH | /brands/{id} | `products.update` | any of the create fields |
| DELETE | /brands/{id} | `products.delete` | hard delete (TASK-006 will block when products reference it) |

| GET/POST/GET/PATCH/DELETE | /units, /units/{id} | `products.*` | same shape and rules as brands |
| GET | /products | `products.view` | query `q` (name or SKU contains), `category_id`, `brand_id`, `is_active`, `sort` (`name`,`-name`,`price`,`-price`,`created_at`,`-created_at`; default `name`), `page`, `per_page` (1–100) |
| POST | /products | `products.create` | body: `name` (req, ≤200), `vat_rate` (0/5/8/10, default 10; prices include VAT), `sku` (req, ≤64, `[A-Za-z0-9._-]`, unique per company incl. deleted products), `price` (req, integer VND 0–1e12), `cost_price` (integer VND, nullable), `category_id`/`brand_id`/`unit_id` (nullable, must belong to the company), `description` (≤5000), `track_inventory` (default true), `is_active` (default true). 201 |
| GET | /products/{id} | `products.view` | |
| PATCH | /products/{id} | `products.update` | any create field; `null` clears a lookup. `sku`/`price`/`cost_price` update the **default variant** |
| DELETE | /products/{id} | `products.delete` | **soft delete**; variant SKUs stay reserved |
| GET | /variants/lookup?code= | `products.view` | POS scan/quick entry. Exact **barcode** match first, then exact SKU (case-insensitive), code trimmed. Only sellable: active variant of an active, non-deleted product of the company; otherwise 404. Returns variant + `product:{id,name,track_inventory,unit,category}` |
| GET | /products/{id}/variants | `products.view` | all non-deleted variants, default first |
| POST | /products/{id}/variants | `products.update` | body `name` (req, ≤120), `sku` (req, unique per company across all variants incl. deleted), `price` (req, int VND), `cost_price`, `is_default` (true → becomes the only default), `is_active`, `sort_order`. 201 |
| GET | /products/{id}/variants/{variantId} | `products.view` | variant must belong to the product (else 404) |
| PATCH | /products/{id}/variants/{variantId} | `products.update` | any create field. `is_default:false` on the default → 422; deactivating the default → 422 |
| DELETE | /products/{id}/variants/{variantId} | `products.update` | soft delete; default variant → **409** |

Deleting a category/brand/unit that is referenced by any product (including soft-deleted) → **409** `"This {category|brand|unit} is used by products and cannot be deleted."`.

Store resource: `{id,company_id,name,code,address,phone,is_active}`.
Customer resource: `{id,code,name,phone,email,address,note,is_active,created_at,updated_at}`.
Order resource: `{id,code (ORD-000001),status,store:{id,name,code},customer:{id,code,name,phone}|null,cashier:{id,name},gross_total,line_discount_total,subtotal,order_discount_input:{type,value}|null,order_discount,total,vat_total,vat_by_rate:{"10":…},paid_total,change_due,discount_approved_by (detail),note,cancelled_by (detail),cancelled_at,cancel_reason,items_count (list),items[] (detail): {product_variant_id,product_name,variant_name,sku,unit_price,vat_rate,quantity,gross,discount_input,line_discount,order_discount_share,total,vat},payments[] (detail): {id,method,amount (applied),tendered,change,reference,status,refunded_at},created_at}` — names/prices are a snapshot taken at checkout; cost price is never exposed.
Transfer resource: `{id,code,status,from_store:{id,name,code},to_store,note,receive_note,sent_by,sent_at,received_by,received_at,cancelled_by,cancelled_at,items_count (list),items[] (detail): {product_variant_id,sku,variant_name,product_name,quantity_sent,quantity_received,shortage},created_at}`.
Product resource: `{id,name,sku,description,price,cost_price,track_inventory,is_active,category|null,brand|null,unit|null,default_variant_id,variants_count (list),variants[] (detail/create/update),created_at,updated_at}` — `sku`/`price`/`cost_price` = default variant (backward-compatible shortcut, ADR-014). `q` searches product name and **any variant SKU**; `sort=price` uses the default variant price.
Variant resource: `{id,product_id,name,sku,barcode,price,cost_price,is_default,is_active,sort_order}`.

## Barcodes (TASK-008)
`barcode` (nullable) on variants and as product shortcut (default variant). Allowed: `[A-Za-z0-9.-]{1,64}`. All-digit codes of length 8/12/13/14 must have a valid GTIN check digit (EAN-8, UPC-A, EAN-13, GTIN-14) → otherwise 422 `"The barcode has an invalid EAN/UPC check digit."`. Unique per company across variants (incl. soft-deleted). `null`/empty clears. Product search `q` also matches an exact barcode.

## Money
All amounts are **integer VND** in JSON (no decimals, no strings). Decimal values are rejected with 422 (ADR-013).
Brand / Unit resource: `{id,name,description,is_active,created_at,updated_at}`.
Category resource: `{id,name,description,is_active,sort_order,created_at,updated_at}`.

## Lists (pagination)
`data = {"items": [...], "meta": {"current_page", "per_page", "total", "last_page"}}`.

## Company-scoped resources
Catalog resources (categories, later brands/products/...) belong to the user's company; `company_id` in the body is ignored. Super Admin (no company) must send header `X-Company-Id: <id>`, otherwise 403. Another company's record → 404.

## Authorization rules
- Every route with `{store}` uses the `store.access` middleware (scope) + a Policy/Gate (permission).
- Permission catalog & role matrix: `backend/app/Support/Authorization/PermissionCatalog.php`.

Tokens expire after `SANCTUM_TOKEN_EXPIRATION` minutes (default 43200 = 30 days); expired/revoked ⇒ 401.

## Stock rules (ADR-016, ADR-017)
- Quantities are whole units (integer ≥ 0). Stock changes **only** through server-side business actions (adjustments TASK-011, sales TASK-017, purchases TASK-020, transfers TASK-012) — there is no endpoint that sets a quantity.
- A decrease that would go below zero is refused with **409**:
  `{"success":false,"message":"Insufficient stock.","errors":{"stock":[{"product_variant_id":2,"sku":"MILK-180","available":1,"requested":3}]}}` — every short line is listed and nothing is written.
- Products with `track_inventory=false` are never stocked and never block a sale.
- Transaction types: `purchase`, `sale`, `sale_return`, `adjustment_in`, `adjustment_out`, `transfer_in`, `transfer_out`.

## Pricing (ADR-019)
Prices are **VAT-inclusive**. Discounts: whole percent (1–100) or fixed VND, on a line and/or the order. Line discounts first (base = line gross), order discount on the subtotal after line discounts; each capped at its base, total never < 0. VAT per line = roundHalfUp(line total × rate / (100 + rate)) after allocating the order discount to lines (largest remainder). One rounding rule everywhere: half up to whole VND, integer maths. Reference vectors: `docs/pricing-test-vectors.json` (PHP + Dart tests run them).
Cashiers (no `orders.discount_override`) may give at most 10% of the discount's base — fixed amounts are compared as the equivalent percentage; above that a Manager/Owner approval token is required at checkout.

## Dashboard and reports (ADR-022)
All read-only, `reports.view` (Manager, Owner), behind store.access. Money in integer VND. Days are local (`REPORT_TIMEZONE`, default Asia/Ho_Chi_Minh).
| Method | Path | Notes |
|---|---|---|
| GET | /stores/{store}/dashboard | `date`, `today` (sales summary), `last_7_days` (zero-filled by day), `top_products_today` (5), `stock` (value at cost, low / out of stock counts), `open_purchase_orders` |
| GET | /stores/{store}/reports/sales?from&to | `from`/`to` = Y-m-d, inclusive, default today; ≤ 366 days (422 otherwise). `summary` {orders_count, units_sold, revenue, vat, net_revenue, discounts, average_order_value, cost, gross_profit, cost_missing_lines, cancelled_count, cancelled_amount}, `by_day`, `top_products` (10, by revenue), `by_cashier`, `payments` |
| GET | /stores/{store}/reports/purchases?from&to | `summary` {receipts_count, received_total (receipts dated in the period), open_orders_count, outstanding_amount (current)}, `by_supplier` |
| GET | /stores/{store}/reports/stock | `summary` {variants_count, units, value_at_cost, out_of_stock_count, low_stock_count, cost_missing_count}, `low_stock` (20, emptiest first) |

## Notifications, realtime and exports (ADR-024)
| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | /notifications | auth (own only) | `unread=1`, `per_page` (≤100). Item `{id, kind, title, body, data:{store_id, order_id, purchase_order_id, product_variant_id, export_id…}, read_at, created_at}`; kinds include `low_stock`, `order_cancelled`, `goods_received`, `purchase_order_placed`, `purchase_order_received`, `stock_adjusted`, `stock_transfer_sent`, `stock_transfer_received`, `stock_transfer_shortage`, `supplier_returned`, `supplier_paid`, `order_returned`, `export_ready`. Management activity goes to `reports.view` users with access to the affected store; ordinary completed sales do not create notification rows. |
| GET | /notifications/unread-count | auth | `{count}` |
| POST | /notifications/{id}/read | auth | another user's id → 404 |
| POST | /notifications/read-all | auth | `{updated}` |
| GET | /realtime/config | auth | `{enabled, key, scheme, port}`; the app connects to its API host on that port. `enabled=false` when `BROADCAST_CONNECTION` is not `reverb`. The key is the public app key, never the secret |
| POST | /broadcasting/auth | Sanctum bearer | Pusher channel auth: body `socket_id`, `channel_name` → `{auth}`; 403 unless allowed: `private-user.{own id}`, `private-store.{id}` only with `reports.view` + access to that store, `private-stock.{id}` only with `inventory.view` + access to that store, or `private-web.{id}` (`online_order.changed`) only with `orders.view` + access to that store. `stock.changed` carries ids/type only; clients reload quantities via the API. WebSocket: `ws://host:8080/app/{key}?protocol=7` (Pusher protocol) |
| POST | /stores/{store}/exports | `reports.view` + store scope | body `type` (`orders`, `purchase_orders`, `stock`), `from`/`to` (Y-m-d, same rules as reports; ignored for `stock`). **202**, status `pending`; at most 3 in progress per user (422) |
| GET | /exports | auth (own only) | newest first; item `{id, type, type_label, status (pending, processing, ready, failed), store, from, to, file_name, rows, size, error, downloadable, created_at, completed_at, expires_at}` |
| GET | /exports/{id} | auth (own only) | another user's export → 404 |
| GET | /exports/{id}/link | `reports.view` + store scope, own only | `{url, file_name, expires_at}`: a signed link valid 10 minutes; 409 when not ready or expired |
| GET | /exports/{id}/download | **signature** (no token) | streams `text/csv; charset=UTF-8` (UTF-8 BOM, `Content-Disposition: attachment`); bad/expired signature → 403, expired or missing file → 404 |

CSV rules: one header row, money as whole VND, local times in `REPORT_TIMEZONE`, text cells starting with `= + - @` are prefixed with `'` (spreadsheet formula injection), at most `EXPORT_MAX_ROWS` (200,000) data rows, kept 7 days then deleted by `exports:prune`.

## Purchasing (ADR-021)
`draft → ordered → partially_received → received`; `cancelled` only while nothing is received; `closed` stops a partially received order. Stock enters only through goods receipts, inside one transaction that locks the purchase order row (concurrent receipts cannot over-receive). The latest receipt price becomes the variant's `cost_price`.

## Checkout (ADR-020)
One database transaction: idempotency check → sellable variants (active variant + product of the company) → **server pricing** with `PriceCalculator` (client prices are never read; `expected_total` is only compared) → discount limit (own `orders.discount_override`, or a valid unused approval token for this exact sale) → payments → order + items + payments → `InventoryService::move(sale)` (row locks; 409 rolls everything back) → commit → `OrderCompleted` event (after commit).
Payments: cash, bank transfer, card; split allowed (≤5); card/transfer ≤ total; at most one cash payment, which may exceed what is left — the excess is `change`. No cash rounding (user decision 2026-10-08).
Retry rule for clients: keep the cart's sale key until a 2xx arrives; a timeout/network error is retried with the **same** key.

## Audit log (TASK-027, ADR-025)
Read-only; permission `audit.view` (Owner; Super Admin through the gate). Company-scoped; users without access to every store only see entries of their stores plus company-wide ones.

| Method | Path | Notes |
|---|---|---|
| GET | /audit-logs | newest first, paginated (`per_page` ≤ 100, default 30). Filters: `event`, `subject_type`, `subject_id`, `user_id`, `store_id`, `q` (description), `from`/`to` (`Y-m-d`, local days in `REPORT_TIMEZONE`) |
| GET | /audit-logs/{id} | one entry; another company's entry → 404 |
| GET | /audit-logs/events | `[{value,label}]` for the filter (deliberate events + `{model}.{created,updated,deleted}`) |

Entry: `{id, event, summary, actor{id,label}|null, store{id,name}|null, subject{type,id}|null, old_values, new_values, context, ip_address, created_at}`. There is no write endpoint: entries cannot be edited or deleted. Passwords, tokens and other secrets are never stored (failed sign-ins keep only the email).

## Web client (TASK-037)
The Flutter web build (`flutter build web`) calls the same API from another origin: set `CORS_ALLOWED_ORIGINS` (comma-separated, e.g. `http://127.0.0.1:8090`) and `REVERB_ALLOWED_ORIGINS` in `backend/.env`. `*` is only for local development; with `*` credentials are never allowed (bearer token in the `Authorization` header).

## Returns, receipts, history and payables (ADR-027)
Order resources now also carry `returned_total`, `returns[]` (detail only) and, per item, `id` and `returned_quantity`; `store` has `address` and `phone` (for receipts).

| Method | Path | Who | Notes |
|---|---|---|---|
| POST | /stores/{store}/orders/{order}/returns | `orders.refund` + store scope | body `lines` (1–200) `[{order_item_id, quantity≥1}]` (distinct lines of this order, each ≤ sold − already returned, else 422 `errors.lines.N.…`), `reason` (req, ≤500), `refund_method` (`cash\|bank_transfer\|card`: how the money goes back), `restock?` (default true: goods go back on the shelf as `sale_return`; false: written off), `note?`. Optional header `Idempotency-Key: <uuid>`: a retry returns the same return (200 + `Idempotent-Replayed: true`); the key used for another order → 409. Refund per line = its share of what was paid for it (VAT incl., after discounts), rounded half up; the **last unit takes the exact remainder**, so all returns of a line add up to the line total. Order not completed → 409. 201 → `{id, code RET-…, order_id, reason, refund_method, refund_amount, refund_vat, restock, items[], created_by}` |
| GET | /customers/{id}/orders | `customers.view` + `orders.view` | the customer's orders, newest first, **only stores the user can access**; `status`, `per_page`; orders carry `returned_total` |
| GET | /customers/{id}/summary | same | `{orders_count, cancelled_count, total_spent (completed − refunds), returned_total, average_order_value, first_order_at, last_order_at}` over the same visible orders |
| GET | /stores/{store}/supplier-returns | `purchases.view` + store scope | goods sent back from this store; `supplier_id`, `purchase_order_id` |
| POST | /stores/{store}/purchase-orders/{po}/returns | `purchases.return` (Manager, Owner) + store scope | body `items` `[{product_variant_id, quantity≥1}]` (on the order, each ≤ received − already returned → 422), `reason` (req). Stock leaves the store (`purchase_return`; shortage → 409 and nothing is written). Credit per unit = the price of the latest delivery of that item on the order. 201 → `{code SRT-…, total, items[]}`. The order resource gets `items[].quantity_returned/returnable` and `supplier_returns[]` |
| GET | /payables | `payables.view` (Manager, Owner) | `{suppliers: [{supplier, received, returned, paid, balance}], total_owed}`; `owing=1` keeps balances > 0. Company-wide |
| GET | /suppliers/{id}/payables | `payables.view` | the figures + `ledger[]` (newest first: `goods_receipt` +, `supplier_return` −, `supplier_payment` −) |
| POST | /suppliers/{id}/payments | `payables.pay` (Manager, Owner) | body `amount` (int VND ≥1), `method` (`cash\|bank_transfer`), `paid_at?` (Y-m-d, not in the future), `purchase_order_id?` (same supplier), `reference?`, `note?`. More than is owed (in total, or on the named order) → 422 `errors.amount`. 201 → `{code PAY-…, …}` |

Owed = Σ goods receipts − Σ supplier returns − Σ payments (computed from the documents, never stored). The sales report summary gains `returns_count`, `returns_amount`, `returns_vat`, `returned_cost`, `revenue_after_returns` and `gross_profit_after_returns`; `revenue` and `gross_profit` stay what the till took (returns are reported on the day of the return).

Printable receipt for the admin: `GET /receipts/{order}` (web session of the admin panel, same rule as viewing the order; guests are redirected to `/admin/login`). The apps build the receipt themselves as a PDF from the order resource.

## Profile, staff, cash drawer, payment corrections (ADR-029 – ADR-031)

| Method | Path | Who | Notes |
|---|---|---|---|
| PATCH | /profile | signed in | body `name?`, `email?`, `current_password` (required with `email`, must be the user's own password). Roles and stores are not editable here. 200 → `{user}` |
| POST | /profile/password | signed in, throttled like login | body `current_password`, `password` (≥ 8, different from current), `password_confirmation`. Every other token is revoked; audit `user.password_changed` |
| GET | /staff, /staff/{id} | `users.view` | the company's users with `roles[{name,label}]`, `stores[]`, `is_active`, `access_all`; `q` (name/email), `role`, `is_active`, `per_page` |
| GET | /staff/roles | `users.view` | assignable roles (never Super Admin) |
| POST | /staff | `users.manage` | body `name`, `email` (unique, lower-cased), `password` (≥ 8), `roles` (names, 1–5, never `super_admin`), `store_ids?` (only the company's stores), `is_active?`. Access is audited (`user.access_changed`) |
| PATCH | /staff/{id} | `users.manage` | any of the above; nobody can deactivate or change the roles of their own account (422). A new password or deactivation revokes all the user's tokens (`user.sessions_revoked`) |
| DELETE | /staff/{id} | `users.manage` | refused for yourself (403) and for a user with history (sales, receipts…) → 409 "deactivate instead" |
| GET | /stores/{store}/cash-shifts/current | `cash.manage` or `cash.view` | the open shift with its live `summary`, or `data: {}` when the drawer is closed |
| POST | /stores/{store}/cash-shifts | `cash.manage` | open: `opening_float` (int ≥ 0), `note?`. One open shift per store → 409 |
| POST | /stores/{store}/cash-shifts/{id}/movements | `cash.manage` | `type` (`pay_in\|pay_out`), `amount`, `reason`; a pay out above the expected cash → 422; closed shift → 409 |
| POST | /stores/{store}/cash-shifts/{id}/close | `cash.manage` | `counted_cash`, `note` (**required when counted ≠ expected**, 422). Stores `expected_cash` and `difference` (counted − expected). Closed twice → 409 |
| GET | /stores/{store}/cash-shifts, /{id} | `cash.view` (Manager, Owner) | history (`status=open\|closed`) and detail with `summary` + `movements` |
| PATCH | /suppliers/{id}/payments/{payment} | `payables.pay` | correct `amount`, `method`, `paid_at`, `reference`, `note` of a payment of this supplier; the amount is checked as if the payment did not exist (never beyond what is owed, in total or on its order); a voided payment → 409; audit keeps old and new values |
| POST | /suppliers/{id}/payments/{payment}/void | `payables.pay` | body `reason`; the payment stays in the ledger (`voided`, `void_reason`) and no longer counts as paid; twice → 409 |

Cash drawer: `summary` = `{opening_float, cash_sales, cash_cancellations, cash_returns, pay_in, pay_out, expected_cash, orders_count, card_sales, bank_transfer_sales}` for the shift's window `[opened_at, closed_at or now]`; expected = float + cash sales − cash given back for cancelled sales − cash refunded for returns + pay in − pay out. With `POS_REQUIRE_OPEN_SHIFT=true` a sale with a cash payment is refused (409 "Open the cash drawer before taking cash.") while no shift is open; `GET /pos/config` returns `shift_required`.

Returns (ADR-029): `refund_method` must be a method the order was paid with, and per method no more than was paid by it minus earlier refunds by it (422 `errors.refund_method`). The dashboard `today` and `last_7_days` carry `returns_*` and `revenue_after_returns` (by the day of the return); users have `is_active` and an inactive user cannot sign in (the same 401 as a wrong password).

## Language (ADR-034)
Send `Accept-Language: en` or `vi` on every request. Messages in the envelope (`message`, `errors`) and notification texts are returned in that language; an unsupported or missing value means English. A supported value is remembered on the user (`users.locale`) for notifications, mail and the admin panel. Machine values (`kind`, status codes, enum values) are never translated.

## Web orders (store-scoped)
`GET /stores/{store}/online-orders?status=pending|completed|cancelled` and `GET …/{id}` (`orders.view`) → `code, status, fulfilment, customer_name, phone, email, address, note, total, delivery_fee, amount_due, payment_method, paid_at, holds_stock, expires_at, order_id, cancel_reason, items[]`.
`POST …/{id}/confirm-payment` and `…/complete` (`orders.create`), `…/cancel` with `reason` (`orders.cancel`). Wrong state → 409; not enough stock → 409 with shortages.

`GET …/online-orders?queue=overdue|refund_due`; the resource adds `overdue, refund_due, refunded_at, refund_method, refund_note` and, on show, `hold_events[]`. `POST …/online-orders/{id}/refund` `{method: cash|bank_transfer, note}` (`orders.refund`). `POST …/confirm-payment` also accepts a cancelled, unpaid transfer order.

Online orders also carry `delivery_area`; sale orders carry `delivery_fee` (web delivery, not part of `total`); the sales report summary has `delivery_fees`.

### SePay webhook
`POST /webhooks/sepay` with `Authorization: Apikey <SEPAY_API_KEY>` and SePay's JSON (`id, accountNumber, transferType, transferAmount, content`). 200 `{"success": true}` (no envelope) when handled or ignored; 401 wrong key; 404 when no key is configured; 422 malformed.
`GET /stores/{store}/stock-conflicts?resolved=0|1` and `POST …/{id}/resolve` `{note}` (`orders.review`); 409 while still short. A 409 stock shortage now includes `held`.
