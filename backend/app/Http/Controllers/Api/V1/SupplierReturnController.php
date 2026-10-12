<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Purchasing\ReturnToSupplier;
use App\Http\Controllers\Controller;
use App\Http\Requests\Purchasing\StoreSupplierReturnRequest;
use App\Http\Resources\SupplierReturnResource;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\SupplierReturn;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Goods sent back to a supplier (ADR-027), under /stores/{store} (behind store.access): the store the
 * goods leave. Create needs purchases.return; reading needs purchases.view.
 */
class SupplierReturnController extends Controller
{
    public function index(Request $request, Store $store): JsonResponse
    {
        Gate::authorize('purchases.view');
        $request->validate([
            'supplier_id' => ['sometimes', 'integer'],
            'purchase_order_id' => ['sometimes', 'integer'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $returns = SupplierReturn::query()
            ->where('store_id', $store->id)
            ->when($request->has('supplier_id'), fn ($b) => $b->where('supplier_id', $request->integer('supplier_id')))
            ->when($request->has('purchase_order_id'), fn ($b) => $b->where('purchase_order_id', $request->integer('purchase_order_id')))
            ->with(['supplier', 'purchaseOrder:id,code', 'creator:id,name'])
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($returns, SupplierReturnResource::class);
    }

    public function store(StoreSupplierReturnRequest $request, Store $store, PurchaseOrder $purchaseOrder, ReturnToSupplier $return): JsonResponse
    {
        Gate::authorize('purchases.return');
        if ($purchaseOrder->store_id !== $store->id) {
            throw new NotFoundHttpException;
        }
        /** @var User $user */
        $user = $request->user();

        $created = $return->execute($purchaseOrder, $user, $request->validated('items'), $request->validated('reason'));
        $created->load(['store', 'supplier', 'purchaseOrder:id,code', 'creator:id,name', 'items']);

        return ApiResponse::created(new SupplierReturnResource($created), 'Return recorded');
    }
}
