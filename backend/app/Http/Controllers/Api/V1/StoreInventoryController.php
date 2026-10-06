<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StockIndexRequest;
use App\Http\Requests\Inventory\TransactionIndexRequest;
use App\Http\Requests\Inventory\UpdateStockSettingsRequest;
use App\Http\Resources\InventoryTransactionResource;
use App\Http\Resources\StockLevelResource;
use App\Models\Inventory;
use App\Models\InventoryTransaction;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Read-only stock views of one store (routes are behind store.access).
 * Quantities never change here — only InventoryService does that.
 */
class StoreInventoryController extends Controller
{
    /** Tracked variants of the store's company with their stock in this store (0 when no row yet). */
    public function index(StockIndexRequest $request, Store $store): JsonResponse
    {
        Gate::authorize('inventory.view');

        $levels = $this->stockQuery($store)
            ->when($request->filled('q'), function (Builder $q) use ($request) {
                $term = trim($request->string('q')->toString());
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn (Builder $w) => $w
                    ->where('products.name', 'like', $like)
                    ->orWhere('product_variants.sku', 'like', $like)
                    ->orWhere('product_variants.barcode', $term));
            })
            ->when($request->has('category_id'), fn (Builder $q) => $q->where('products.category_id', $request->integer('category_id')))
            ->when($request->boolean('low_stock'), fn (Builder $q) => $q
                ->whereNotNull('inventories.low_stock_threshold')
                ->whereRaw('COALESCE(inventories.quantity, 0) <= inventories.low_stock_threshold'))
            ->when($request->has('in_stock'), fn (Builder $q) => $request->boolean('in_stock')
                ? $q->where('inventories.quantity', '>', 0)
                : $q->whereRaw('COALESCE(inventories.quantity, 0) = 0'))
            ->orderBy('products.name')
            ->orderBy('product_variants.sort_order')
            ->orderBy('product_variants.id')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($levels, StockLevelResource::class);
    }

    public function show(Store $store, ProductVariant $variant): JsonResponse
    {
        Gate::authorize('inventory.view');

        return ApiResponse::success(new StockLevelResource($this->findLevel($store, $variant)));
    }

    public function update(UpdateStockSettingsRequest $request, Store $store, ProductVariant $variant): JsonResponse
    {
        $this->findLevel($store, $variant); // 404 unless tracked variant of this company

        // Ensure the row exists (quantity 0, no ledger row: not a quantity change), race-safe like InventoryService.
        DB::table('inventories')->insertOrIgnore([
            'company_id' => $store->company_id,
            'store_id' => $store->id,
            'product_variant_id' => $variant->id,
            'quantity' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Inventory::query()
            ->where('store_id', $store->id)
            ->where('product_variant_id', $variant->id)
            ->update(['low_stock_threshold' => $request->validated('low_stock_threshold'), 'updated_at' => now()]);

        return ApiResponse::success(new StockLevelResource($this->findLevel($store, $variant)), 'Stock settings updated');
    }

    public function transactions(TransactionIndexRequest $request, Store $store): JsonResponse
    {
        Gate::authorize('inventory.view');

        $transactions = InventoryTransaction::query()
            ->where('store_id', $store->id)
            ->when($request->has('product_variant_id'), fn (Builder $q) => $q->where('product_variant_id', $request->integer('product_variant_id')))
            ->when($request->has('type'), fn (Builder $q) => $q->where('type', $request->string('type')->toString()))
            ->when($request->has('from'), fn (Builder $q) => $q->where('created_at', '>=', $request->date('from')?->startOfDay()))
            ->when($request->has('to'), fn (Builder $q) => $q->where('created_at', '<=', $request->date('to')?->endOfDay()))
            ->with(['variant.product' => fn ($q) => $q->withTrashed(), 'user:id,name'])
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($transactions, InventoryTransactionResource::class);
    }

    /**
     * @return Builder<ProductVariant>
     */
    private function stockQuery(Store $store): Builder
    {
        return ProductVariant::query()
            ->select('product_variants.*')
            ->addSelect([
                'products.name as product_name',
                'products.is_active as product_is_active',
                'inventories.quantity as stock_quantity',
                'inventories.low_stock_threshold as stock_low_threshold',
            ])
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('inventories', fn ($join) => $join
                ->on('inventories.product_variant_id', '=', 'product_variants.id')
                ->where('inventories.store_id', '=', $store->id))
            ->where('product_variants.company_id', $store->company_id)
            ->whereNull('products.deleted_at')
            ->where('products.track_inventory', true);
    }

    private function findLevel(Store $store, ProductVariant $variant): ProductVariant
    {
        return $this->stockQuery($store)->where('product_variants.id', $variant->id)->first()
            ?? throw new NotFoundHttpException;
    }
}
