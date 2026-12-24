# ERD (from the live schema, 2026-12-24)

53 tables on MariaDB 10.11. Every business row carries `company_id` (tenant); stock and documents also carry `store_id`. Money is integer VND (ADR-013). Framework tables (`cache`, `jobs`, `sessions`, `personal_access_tokens`, …) are omitted.

## Organization and access
```mermaid
erDiagram
    companies ||--o{ stores : has
    companies ||--o{ users : employs
    users }o--o{ roles : role_user
    roles }o--o{ permissions : permission_role
    users }o--o{ stores : store_user
    users ||--o{ audit_logs : acts
    stores ||--o{ audit_logs : scope
```

## Catalog and stock
```mermaid
erDiagram
    companies ||--o{ categories : owns
    companies ||--o{ brands : owns
    companies ||--o{ units : owns
    categories ||--o{ products : groups
    brands ||--o{ products : makes
    units ||--o{ products : measures
    products ||--|{ product_variants : "has (one default)"
    stores ||--o{ inventories : holds
    product_variants ||--o{ inventories : "stock of"
    inventories ||--o{ inventory_transactions : "explained by (append-only ledger)"
    stores ||--o{ stock_adjustments : records
    stock_adjustments ||--|{ stock_adjustment_items : lines
    stores ||--o{ stock_transfers : "from / to"
    stock_transfers ||--|{ stock_transfer_items : lines
```
`inventory_transactions.reference` is a polymorphic link to the document that moved the stock (order, goods receipt, adjustment, transfer, return).

## Sales and cash drawer
```mermaid
erDiagram
    customers ||--o{ orders : places
    stores ||--o{ orders : sells
    users ||--o{ orders : "cashier"
    orders ||--|{ order_items : lines
    orders ||--|{ payments : "paid by (split)"
    product_variants ||--o{ order_items : sold
    orders ||--o{ order_returns : "partial returns"
    order_returns ||--|{ order_return_items : lines
    order_items ||--o{ order_return_items : returned
    stores ||--o{ cash_shifts : drawer
    cash_shifts ||--o{ cash_movements : "pay in / out"
```

## Purchasing and payables
```mermaid
erDiagram
    suppliers ||--o{ purchase_orders : receives
    stores ||--o{ purchase_orders : "receiving store"
    purchase_orders ||--|{ purchase_order_items : lines
    purchase_orders ||--o{ goods_receipts : "delivered by"
    goods_receipts ||--|{ goods_receipt_items : lines
    purchase_orders ||--o{ supplier_returns : "goods sent back"
    supplier_returns ||--|{ supplier_return_items : lines
    suppliers ||--o{ supplier_payments : "paid (can be voided)"
```
What is owed to a supplier is computed (received − returned − paid), never stored (ADR-027).

## Public shop
```mermaid
erDiagram
    stores ||--o{ online_orders : receives
    online_orders ||--|{ online_order_items : lines
    product_variants ||--o{ online_order_items : ordered
    orders |o--o| online_orders : "sale of"
    online_orders ||--o{ stock_hold_events : "hold journal"
    online_orders |o--o{ stock_conflicts : "short for"
    orders |o--o{ stock_conflicts : "caused by"
    online_orders |o--o{ payment_events : "bank transfer"
    companies ||--o{ delivery_areas : defines
```
`online_orders.delivery_area` keeps the area name, not a key. Held stock is computed from open orders, never stored.

## System
`notifications` (Laravel database channel, per user), `exports` (queued CSV exports per user and store), `audit_logs` (append-only).
