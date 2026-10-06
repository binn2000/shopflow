<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Inventory\CreateStockAdjustment;
use App\Enums\StockAdjustmentReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreStockAdjustmentRequest;
use App\Http\Resources\StockAdjustmentResource;
use App\Models\StockAdjustment;
use App\Models\Store;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * /stores/{store}/stock-adjustments — routes are behind store.access.
 * Adjustments are applied on creation and cannot be edited or deleted.
 */
class StockAdjustmentController extends Controller
{
    public function index(Request $request, Store $store): JsonResponse
    {
        Gate::authorize('inventory.view');
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $adjustments = StockAdjustment::query()
            ->where('store_id', $store->id)
            ->with('user:id,name')
            ->withCount('items')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($adjustments, StockAdjustmentResource::class);
    }

    public function store(StoreStockAdjustmentRequest $request, Store $store, CreateStockAdjustment $create): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        $adjustment = $create->execute(
            $store,
            $user,
            StockAdjustmentReason::from($data['reason']),
            $data['note'] ?? null,
            $data['items'],
        );

        return ApiResponse::created(new StockAdjustmentResource($this->loadDetail($adjustment)), 'Stock adjusted');
    }

    public function show(Store $store, StockAdjustment $adjustment): JsonResponse
    {
        Gate::authorize('inventory.view');
        if ($adjustment->store_id !== $store->id) {
            throw new NotFoundHttpException;
        }

        return ApiResponse::success(new StockAdjustmentResource($this->loadDetail($adjustment)));
    }

    private function loadDetail(StockAdjustment $adjustment): StockAdjustment
    {
        return $adjustment->load([
            'user:id,name',
            'items.variant.product' => fn ($q) => $q->withTrashed(),
        ]);
    }
}
