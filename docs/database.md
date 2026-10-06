# Database

Engine: MariaDB 10.11 via Homebrew on :3307 (ADR-010). DB `shopflow`; tests use `shopflow_testing`. No Docker MySQL.

## Rules
- Build incrementally per feature; one migration per change; never edit a migration that has run/been committed.
- No duplicate tables. Foreign keys + indexes on lookup columns; `store_id` on all store-scoped tables.
- Inventory changes always paired with an `inventory_transactions` row.

## Existing
users, password_reset_tokens, sessions, cache, cache_locks, jobs, job_batches, failed_jobs, personal_access_tokens (migrated)

## Planned (NOT created)
| Domain | Tables | Task |
|---|---|---|
| Organization | companies, stores, roles, permissions, role_user, permission_role, store_user (+ extend users) | 003 |
| Product | categories, brands, units, products, product_variants | 004–008 |
| Inventory | inventories, inventory_transactions, stock_adjustments, stock_transfers, stock_transfer_items | 009–012 |
| Sales | customers, orders, order_items, payments | 013–017 |
| Purchasing | suppliers, purchase_orders, purchase_order_items | 018–020 |
| Promotion | coupons, promotions, promotion_products | post-017 |
| System | notifications, audit_logs, attachments | 025, 027 |

## ERD
Generated/maintained here as tables are created (Mermaid). _Empty until TASK-003._
