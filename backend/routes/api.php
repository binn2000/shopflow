<?php

use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BrandController;
use App\Http\Controllers\Api\V1\CashShiftController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\ExportController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OnlineOrderController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PayableController;
use App\Http\Controllers\Api\V1\PosCatalogController;
use App\Http\Controllers\Api\V1\PosController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProductVariantController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\PurchaseOrderController;
use App\Http\Controllers\Api\V1\RealtimeController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SePayWebhookController;
use App\Http\Controllers\Api\V1\StaffController;
use App\Http\Controllers\Api\V1\StockAdjustmentController;
use App\Http\Controllers\Api\V1\StockConflictController;
use App\Http\Controllers\Api\V1\StockTransferController;
use App\Http\Controllers\Api\V1\StoreController;
use App\Http\Controllers\Api\V1\StoreInventoryController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\SupplierReturnController;
use App\Http\Controllers\Api\V1\UnitController;
use App\Http\Controllers\Api\V1\VariantLookupController;
use Illuminate\Support\Facades\Route;

// All routes here are served under /api (framework prefix); versioned as /api/v1.
Route::prefix('v1')->group(function () {
    Route::get('health', HealthController::class);
    Route::get('health/ready', [HealthController::class, 'ready']);

    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    // Bank transfers reported by SePay; authorised by the API key it sends (404 while none is configured).
    Route::post('webhooks/sepay', SePayWebhookController::class)->middleware('throttle:120,1');

    // Download of a finished export: authorised by the signature of the short-lived link (ADR-024).
    Route::get('exports/{export}/download', [ExportController::class, 'download'])
        ->middleware(['signed', 'throttle:30,1'])->name('exports.download');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        // The signed-in user's own account (ADR-030); the password check is throttled like login.
        Route::patch('profile', [ProfileController::class, 'update'])->middleware('throttle:login');
        Route::post('profile/password', [ProfileController::class, 'changePassword'])->middleware('throttle:login');

        // The company's staff (ADR-030): users.view / users.manage.
        Route::get('staff/roles', [StaffController::class, 'roles']);
        Route::apiResource('staff', StaffController::class)->parameters(['staff' => 'user']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        // The requester's own exports (created under /stores/{store}/exports).
        Route::get('exports', [ExportController::class, 'index']);
        Route::get('exports/{export}', [ExportController::class, 'show']);
        Route::get('exports/{export}/link', [ExportController::class, 'link']);

        // WebSocket connection details for the apps (TASK-026). Channel auth is POST /api/v1/broadcasting/auth.
        Route::get('realtime/config', [RealtimeController::class, 'config']);

        // Read-only audit trail (TASK-027): audit.view, company-scoped.
        Route::get('audit-logs/events', [AuditLogController::class, 'events']);
        Route::get('audit-logs', [AuditLogController::class, 'index']);
        Route::get('audit-logs/{auditLog}', [AuditLogController::class, 'show'])->whereNumber('auditLog');

        // The signed-in user's own in-app notifications (TASK-025).
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead']);

        // POS pricing rules + manager approval for discounts above the cashier limit (ADR-019).
        Route::get('pos/config', [PosController::class, 'config']);
        Route::get('pos/catalog', PosCatalogController::class); // the till's offline copy (ADR-035)
        Route::post('pos/discount-approvals', [PosController::class, 'approveDiscount'])->middleware('throttle:login');

        // Company-scoped catalog (CompanyContext).
        Route::apiResource('categories', CategoryController::class);
        Route::apiResource('brands', BrandController::class);
        Route::apiResource('units', UnitController::class);
        // POS scan / quick entry: barcode first, then SKU.
        Route::get('variants/lookup', VariantLookupController::class);
        Route::apiResource('products', ProductController::class);
        Route::apiResource('products.variants', ProductVariantController::class)->scoped();

        // Company-scoped customers (Cashier may view + create at the till).
        Route::get('customers/{customer}/orders', [CustomerController::class, 'orders']);
        Route::get('customers/{customer}/summary', [CustomerController::class, 'summary']);
        Route::apiResource('customers', CustomerController::class);

        // Company-scoped suppliers (TASK-018).
        Route::apiResource('suppliers', SupplierController::class);
        // What the company owes suppliers (ADR-027): payables.view / payables.pay, computed from documents.
        Route::get('payables', [PayableController::class, 'index']);
        Route::get('suppliers/{supplier}/payables', [PayableController::class, 'show']);
        Route::post('suppliers/{supplier}/payments', [PayableController::class, 'pay']);
        Route::patch('suppliers/{supplier}/payments/{payment}', [PayableController::class, 'updatePayment'])->whereNumber('payment');
        Route::post('suppliers/{supplier}/payments/{payment}/void', [PayableController::class, 'voidPayment'])->whereNumber('payment');

        Route::get('stores', [StoreController::class, 'index']);

        // Every route with {store} must go through store.access (store scoping).
        Route::middleware('store.access')->prefix('stores/{store}')->group(function () {
            Route::get('/', [StoreController::class, 'show']);
            Route::patch('/', [StoreController::class, 'update']);

            // Stock (read + settings). Quantities change only via InventoryService.
            Route::get('inventory', [StoreInventoryController::class, 'index']);
            Route::get('inventory/{variant}', [StoreInventoryController::class, 'show']);
            Route::patch('inventory/{variant}', [StoreInventoryController::class, 'update']);
            Route::get('inventory-transactions', [StoreInventoryController::class, 'transactions']);

            // Stock adjustments: applied on creation, immutable.
            Route::get('stock-adjustments', [StockAdjustmentController::class, 'index']);
            Route::post('stock-adjustments', [StockAdjustmentController::class, 'store']);
            Route::get('stock-adjustments/{adjustment}', [StockAdjustmentController::class, 'show']);

            // Two-step stock transfers (ADR-018): {store} = the store the user acts for.
            Route::get('transfer-destinations', [StockTransferController::class, 'destinations']);
            Route::get('stock-transfers', [StockTransferController::class, 'index']);
            Route::post('stock-transfers', [StockTransferController::class, 'store']);
            Route::get('stock-transfers/{transfer}', [StockTransferController::class, 'show']);
            Route::post('stock-transfers/{transfer}/receive', [StockTransferController::class, 'receive']);
            Route::post('stock-transfers/{transfer}/cancel', [StockTransferController::class, 'cancel']);

            // Sales (ADR-020): checkout creates a completed order in one transaction (Idempotency-Key
            // header required); cancel returns stock and refunds payments. No update/delete.
            Route::get('orders', [OrderController::class, 'index']);
            Route::post('orders', [OrderController::class, 'store']);
            Route::get('orders/{order}', [OrderController::class, 'show']);
            Route::post('orders/{order}/cancel', [OrderController::class, 'cancel']);
            Route::post('orders/{order}/review', [OrderController::class, 'review']);
            // Partial return of a completed order (ADR-027): orders.refund; Idempotency-Key optional.
            Route::post('orders/{order}/returns', [OrderController::class, 'refund']);

            // Orders from the public shop: orders.view / orders.create (transfer, sell) / orders.cancel.
            Route::get('online-orders', [OnlineOrderController::class, 'index']);
            Route::get('online-orders/{onlineOrder}', [OnlineOrderController::class, 'show'])->whereNumber('onlineOrder');
            Route::post('online-orders/{onlineOrder}/confirm-payment', [OnlineOrderController::class, 'confirmPayment'])->whereNumber('onlineOrder');
            Route::post('online-orders/{onlineOrder}/complete', [OnlineOrderController::class, 'complete'])->whereNumber('onlineOrder');
            Route::post('online-orders/{onlineOrder}/cancel', [OnlineOrderController::class, 'cancel'])->whereNumber('onlineOrder');
            Route::post('online-orders/{onlineOrder}/refund', [OnlineOrderController::class, 'refund'])->whereNumber('onlineOrder');
            Route::get('stock-conflicts', [StockConflictController::class, 'index']);
            Route::post('stock-conflicts/{stockConflict}/resolve', [StockConflictController::class, 'resolve'])->whereNumber('stockConflict');

            // Cash drawer and shifts (ADR-031): cash.manage to open/close/pay in and out, cash.view for the history.
            Route::get('cash-shifts', [CashShiftController::class, 'index']);
            Route::get('cash-shifts/current', [CashShiftController::class, 'current']);
            Route::post('cash-shifts', [CashShiftController::class, 'store']);
            Route::get('cash-shifts/{shift}', [CashShiftController::class, 'show'])->whereNumber('shift');
            Route::post('cash-shifts/{shift}/movements', [CashShiftController::class, 'movement'])->whereNumber('shift');
            Route::post('cash-shifts/{shift}/close', [CashShiftController::class, 'close'])->whereNumber('shift');

            // Queue a CSV export of this store (ADR-024): reports.view; generated by the `exports` queue.
            Route::post('exports', [ExportController::class, 'store']);

            // Dashboard and reports (ADR-022): read-only, reports.view (Manager, Owner).
            Route::get('dashboard', [ReportController::class, 'dashboard']);
            Route::get('reports/sales', [ReportController::class, 'sales']);
            Route::get('reports/purchases', [ReportController::class, 'purchases']);
            Route::get('reports/stock', [ReportController::class, 'stock']);

            // Purchasing (ADR-021): {store} = receiving store. Draft → place → receive (goods receipts,
            // stock `purchase`) → received; cancel (nothing received) / close (rest not expected).
            Route::get('purchase-orders', [PurchaseOrderController::class, 'index']);
            Route::post('purchase-orders', [PurchaseOrderController::class, 'store']);
            Route::get('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show']);
            Route::patch('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update']);
            Route::post('purchase-orders/{purchaseOrder}/place', [PurchaseOrderController::class, 'place']);
            Route::post('purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive']);
            Route::post('purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel']);
            Route::post('purchase-orders/{purchaseOrder}/close', [PurchaseOrderController::class, 'close']);
            // Goods sent back to the supplier (ADR-027): stock leaves {store}, the payable shrinks.
            Route::get('supplier-returns', [SupplierReturnController::class, 'index']);
            Route::post('purchase-orders/{purchaseOrder}/returns', [SupplierReturnController::class, 'store']);
        });
    });
});
