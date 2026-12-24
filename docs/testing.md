# Testing overview (TASK-031)

- Backend: `cd backend && php artisan test` (MariaDB `shopflow_testing`, never the dev DB). 497 tests (2026-12-24).
- Static analysis `vendor/bin/phpstan analyse --memory-limit=512M`; formatter `vendor/bin/pint --test`.
- Flutter: `cd mobile && dart format lib test && flutter analyze && flutter test` (278 tests).

## End-to-end flows (`tests/Feature/E2E/BusinessDayFlowTest.php`)
One business day through the public API only, each step as the right role: purchase order → receive → partial supplier payment → open drawer → sales (idempotent retry, oversell refused) → cancel + partial return → drawer expected cash and close with a difference → void the supplier payment. After the day: the inventory ledger explains the stock row by row, and sensitive steps are in the audit trail. A second test checks each role can only do its own part.

## Other critical-flow suites
Checkout/idempotency/approvals (`Orders/*`), returns, inventory race and ledger, transfers, purchasing and payables, cash shifts, reports and cache, notifications and realtime, exports, audit trail, offline sales, public shop (holds, delivery fee, SePay), Filament admin, security (`Security/SecurityAuditTest`).
