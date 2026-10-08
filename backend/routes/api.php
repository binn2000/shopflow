<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BrandController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PosController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProductVariantController;
use App\Http\Controllers\Api\V1\PurchaseOrderController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\StockAdjustmentController;
use App\Http\Controllers\Api\V1\StockTransferController;
use App\Http\Controllers\Api\V1\StoreController;
use App\Http\Controllers\Api\V1\StoreInventoryController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\UnitController;
use App\Http\Controllers\Api\V1\VariantLookupController;
use Illuminate\Support\Facades\Route;

// All routes here are served under /api (framework prefix); versioned as /api/v1.
Route::prefix('v1')->group(function () {
    Route::get('health', HealthController::class);

    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        // POS pricing rules + manager approval for discounts above the cashier limit (ADR-019).
        Route::get('pos/config', [PosController::class, 'config']);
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
        Route::apiResource('customers', CustomerController::class);

        // Company-scoped suppliers (TASK-018).
        Route::apiResource('suppliers', SupplierController::class);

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
        });
    });
});
