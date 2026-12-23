<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Storefront\ResolveStockConflict;
use App\Http\Controllers\Controller;
use App\Http\Resources\StockConflictResource;
use App\Models\StockConflict;
use App\Models\Store;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Stock reconciliation of a store (behind store.access, orders.review). */
class StockConflictController extends Controller
{
    public function index(Request $request, Store $store): JsonResponse
    {
        Gate::authorize('viewAny', StockConflict::class);
        $request->validate(['resolved' => ['sometimes', 'boolean'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $conflicts = StockConflict::query()
            ->where('store_id', $store->id)
            ->when($request->has('resolved'), fn ($q) => $request->boolean('resolved') ? $q->whereNotNull('resolved_at') : $q->whereNull('resolved_at'))
            ->with(['variant.product', 'order', 'onlineOrder'])
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($conflicts, StockConflictResource::class);
    }

    public function resolve(Request $request, Store $store, int $stockConflict, ResolveStockConflict $resolve): JsonResponse
    {
        $conflict = StockConflict::query()->where('store_id', $store->id)->find($stockConflict) ?? throw new NotFoundHttpException;
        Gate::authorize('resolve', $conflict);
        $note = $request->validate(['note' => ['required', 'string', 'max:500']])['note'];
        /** @var User $user */
        $user = $request->user();

        $conflict = $resolve->execute($conflict, $user, $note);

        return ApiResponse::success(new StockConflictResource($conflict->load(['variant.product', 'order', 'onlineOrder'])), 'Conflict resolved');
    }
}
