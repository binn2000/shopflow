# Database

`orders.reviewed_at`, `reviewed_by` (nullable FK users), `review_note` (2026-12-22): who cleared a flagged offline sale.

Engine: MariaDB 10.11 via Homebrew on :3307 (ADR-010). DB `shopflow`; tests use `shopflow_testing`. No Docker MySQL.

## Rules
- Build incrementally per feature; one migration per change; never edit a migration that has run/been committed.
- No duplicate tables. Foreign keys + indexes on lookup columns; `store_id` on all store-scoped tables.
- Index names: MariaDB max 64 chars — give composite unique/index names explicitly when table+columns are long.
- Money columns: unsigned BIGINT, integer VND (ADR-013). Never float/decimal.
- Inventory and order lines reference `product_variant_id` (ADR-014), never product_id alone.
- Inventory changes always paired with an `inventory_transactions` row.

## Existing
TASK-027: audit_logs (append-only; company_id/store_id/user_id nullable FKs `nullOnDelete`, `actor_label` snapshot, event, nullable morph `subject_type` alias + `subject_id`, summary, old_values/new_values/context JSON, ip_address, user_agent, created_at only; indexes company+created_at, company+event+created_at, subject, user+created_at, store+created_at). The model refuses update and delete.
ADR-035: orders.is_offline, device_sold_at, synced_at, clock_skew_seconds (signed: synced − device), review_flags JSON, needs_review (index store_id+needs_review); inventories.quantity, inventory_transactions.quantity_before/after and stock_adjustment_items.quantity_before/after are now signed (an offline sale may leave stock negative). Stock value ignores negative rows; out-of-stock counts `<= 0`.
ADR-034: users.locale (nullable, 5 chars; last language the user chose in an app). ADR-029 – 031: users.is_active (bool, default true) · supplier_payments.voided_at / voided_by / void_reason · cash_shifts (company_id, store_id, `open_store_id` **unique** (= store_id while open, NULL when closed → one open shift per store), code SHF-000001, opened_by/at, opening_float, open_note, closed_by/at, counted_cash, expected_cash (snapshot), difference (signed), close_note) · cash_movements (company_id, store_id, cash_shift_id, type pay_in/pay_out, amount, reason, created_by). Expected cash is derived from payments, cancellations and order_returns inside the shift's time window, not stored while open. Morph alias `cash_shift`.
ADR-027 (sales/purchasing follow-ups): order_returns (company_id, store_id, order_id, code RET-000001, reason, refund_method cash/bank_transfer/card, refund_amount, refund_vat, restock, note, idempotency_key **unique company_id+key**, created_by) + order_return_items (order_return_id, order_item_id, product_variant_id, quantity, refund_amount, refund_vat, cost_price snapshot; unique return+item) · supplier_returns (company_id, store_id, supplier_id, purchase_order_id, code SRT-000001, total, reason, created_by) + supplier_return_items (supplier_return_id, product_variant_id, quantity, unit_cost; unique return+variant) · supplier_payments (company_id, supplier_id, purchase_order_id nullable, code PAY-000001, amount, method cash/bank_transfer, reference, paid_at, note, created_by) · purchase_order_items.quantity_returned. Ledger type `purchase_return` (−); morph aliases `order_return`, `supplier_return`, `supplier_payment`. All immutable (models refuse delete).
Framework: users, password_reset_tokens, sessions, cache, cache_locks, jobs, job_batches, failed_jobs, personal_access_tokens.
TASK-025/028: notifications (Laravel database channel: uuid id, type, notifiable morph, `data` JSON `{kind,title,body,data}`, read_at; index `notifications_user_unread_index`) · exports (company_id, store_id, user_id = requester, type orders/purchase_orders/stock, status pending/processing/ready/failed, from_date/to_date, file_name, file_path on the private disk, rows, size, error (user-safe), completed_at, expires_at; index user_id+created_at, status+expires_at).
TASK-018/019/020: suppliers (company_id, code SUP-000001 unique, name **unique company_id+name incl. soft-deleted**, contact_name, phone normalised (not unique), email, tax_code, address, note, is_active, soft deletes) · purchase_orders (company_id, store_id = receiving store, supplier_id FK restrict, code PO-000001, status draft/ordered/partially_received/received/cancelled/closed, expected_at date, note, total BIGINT, created_by, ordered_by/at, cancelled_by/at, closed_by/at, status_reason; index store_id+status, supplier_id+status) + purchase_order_items (purchase_order_id, product_variant_id, quantity_ordered, quantity_received running total, unit_cost; unique `po_items_po_variant_unique`) · goods_receipts (company_id, store_id, purchase_order_id, code GRN-000001, total, note, received_by) + goods_receipt_items (goods_receipt_id, product_variant_id, quantity, unit_cost; unique `grn_items_grn_variant_unique`). Morph alias `goods_receipt` for `purchase` ledger rows.
TASK-015/016/017: orders (company_id, store_id, code ORD-000001 unique, status completed/cancelled, customer_id nullable FK restrict, cashier_id, totals snapshot BIGINT VND: gross_total, line_discount_total, subtotal, order_discount_type/value, order_discount, total, vat_total, vat_breakdown JSON, paid_total, change_due; discount_approved_by, discount_approval_nonce **unique** (single-use approval), idempotency_key + request_hash with **unique company_id+idempotency_key**, note, cancelled_by/at, cancel_reason; index store_id+created_at, store_id+status) + order_items (order_id, product_variant_id, snapshot product_name/variant_name/sku/unit_price/cost_price/vat_rate, quantity, gross, discount_type/value, line_discount, order_discount_share, total, vat; unique order_id+product_variant_id) + payments (order_id, method cash/bank_transfer/card, amount applied, tendered, change, reference, status paid/refunded, refunded_at). Morph alias `order` for ledger references.
TASK-014: products.vat_rate (unsigned tinyint, whole percent, default 10; prices VAT-inclusive).
TASK-013: customers (company_id, code CUS-000001 unique, name, phone normalised, email lower-cased, address, note, is_active, soft deletes; unique company_id+phone and company_id+email incl. soft-deleted; index company_id+name).
TASK-012: stock_transfers (company_id, code TRF-000001, from_store_id, to_store_id, status in_transit/received/cancelled, note, receive_note, sent_by/at, received_by/at, cancelled_by/at) + stock_transfer_items (stock_transfer_id, product_variant_id, quantity_sent, quantity_received nullable; unique `stock_trf_items_trf_variant_unique`).
TASK-011: stock_adjustments (company_id, store_id, code ADJ-000001 unique, reason, note, user_id, timestamps) + stock_adjustment_items (stock_adjustment_id, product_variant_id, counted_quantity nullable, quantity_change signed ≠0, quantity_before/after; unique `stock_adj_items_adj_variant_unique` — explicit name because the default exceeds MariaDB's 64-char limit).
TASK-009/010: inventories (company_id, store_id, product_variant_id, quantity **UNSIGNED INT**, low_stock_threshold, unique store_id+product_variant_id); inventory_transactions (append-only: company_id, store_id, product_variant_id, type, quantity_change signed, quantity_before/after unsigned, nullable morph `reference` (morph-map aliases), user_id, note, created_at only).
TASK-008: product_variants.barcode (nullable, unique company_id+barcode incl. soft-deleted; NULLs allowed many times).
TASK-007: product_variants (company_id denormalised, product_id FK restrict, name, sku **unique company_id+sku incl. soft-deleted**, price/cost_price BIGINT VND, is_default, is_active, sort_order, soft deletes). Migration `move_product_pricing_to_variants` copied products.sku/price/cost_price into a "Default" variant per product and dropped those columns (rollback restores them from the default variant; extra variants are lost on rollback).
TASK-006: units (company-scoped, unique name); products (company_id, nullable category_id/brand_id/unit_id FKs **restrictOnDelete**, name, description, track_inventory, is_active, soft deletes; index company_id+is_active+name; sku/price moved to variants in TASK-007).
TASK-005: brands (company_id FK, unique company_id+name, index company_id+is_active).
TASK-004: categories (company_id FK, unique company_id+name, index company_id+is_active+sort_order).
TASK-003: companies, stores (unique company_id+code), users.company_id (nullable FK, null = Super Admin), roles, permissions, permission_role, role_user, store_user.

## Planned (NOT created)
| Domain | Tables | Task |
|---|---|---|
| Promotion | coupons, promotions, promotion_products | post-017 |
| System | notifications, audit_logs, attachments | 025, 027 |

## ERD
```mermaid
erDiagram
    companies ||--o{ stores : has
    companies ||--o{ categories : catalog
    companies ||--o{ brands : catalog
    companies ||--o{ units : catalog
    companies ||--o{ products : catalog
    companies ||--o{ customers : serves
    categories |o--o{ products : classifies
    brands |o--o{ products : makes
    units |o--o{ products : measures
    products ||--|{ product_variants : "sells as (1 default)"
    stores ||--o{ inventories : holds
    product_variants ||--o{ inventories : "stocked as"
    stores ||--o{ inventory_transactions : ledger
    product_variants ||--o{ inventory_transactions : moves
    stores ||--o{ stock_adjustments : adjusts
    stock_adjustments ||--|{ stock_adjustment_items : lines
    stock_adjustments ||--o{ inventory_transactions : "reference"
    stores ||--o{ stock_transfers : "from / to"
    stock_transfers ||--|{ stock_transfer_items : lines
    stock_transfers ||--o{ inventory_transactions : "reference"
    stores ||--o{ orders : sells
    customers |o--o{ orders : buys
    users ||--o{ orders : "cashier"
    orders ||--|{ order_items : lines
    product_variants ||--o{ order_items : "sold as"
    orders ||--o{ payments : "paid by"
    orders ||--o{ inventory_transactions : "reference"
    companies ||--o{ suppliers : "buys from"
    suppliers ||--o{ purchase_orders : supplies
    stores ||--o{ purchase_orders : "receives"
    purchase_orders ||--|{ purchase_order_items : lines
    purchase_orders ||--o{ goods_receipts : "delivered as"
    goods_receipts ||--|{ goods_receipt_items : lines
    goods_receipts ||--o{ inventory_transactions : "reference"
    companies ||--o{ users : employs
    users }o--o{ roles : role_user
    roles }o--o{ permissions : permission_role
    users }o--o{ stores : store_user
    users ||--o{ personal_access_tokens : tokens
```

## Public shop (2026-12-22, ADR-036)
`products.image_path` (private disk). `online_orders`: company, store, `uuid` (public reference, also the sale's Idempotency-Key), `code` WEB-000001, `status` pending/completed/cancelled, customer name/phone/address/note, `total`, `order_id` (the sale), `handled_by/at`, `cancel_reason`. `online_order_items`: variant, name snapshots, promised `unit_price` and `vat_rate`, quantity, total.

`online_orders` also has (migration `2026_12_23_090000`): `fulfilment`, `delivery_fee`, `payment_method`, `paid_at`, `paid_by`, `email`, `locale`, `expires_at`. `total` is the goods alone; the customer pays `total + delivery_fee`.

Migration `2026_12_23_100000`: `online_orders` + `overdue_notified_at, refunded_at, refunded_by, refund_method, refund_note`; `stock_hold_events` (append-only; unique `online_order_id, product_variant_id, closing`); `stock_conflicts` (open while `resolved_at` is null).
