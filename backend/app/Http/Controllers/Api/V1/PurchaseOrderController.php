<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Purchasing\ChangePurchaseOrderStatus;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Actions\Purchasing\UpdatePurchaseOrder;
use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Purchasing\ReceivePurchaseOrderRequest;
use App\Http\Requests\Purchasing\StorePurchaseOrderRequest;
use App\Http\Requests\Purchasing\UpdatePurchaseOrderRequest;
use App\Http\Resources\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * /stores/{store}/purchase-orders (behind store.access); {store} is the receiving store (ADR-021).
 */
class PurchaseOrderController extends Controller
{
    public function index(Request $request, Store $store): JsonResponse
    {
        Gate::authorize('purchases.view');
        $request->validate([
            'status' => ['sometimes', Rule::enum(PurchaseOrderStatus::class)],
            'open' => ['sometimes', 'boolean'], // ordered or partially received = waiting for goods
            'supplier_id' => ['sometimes', 'integer'],
            'q' => ['sometimes', 'nullable', 'string', 'max:64'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $q = trim($request->string('q')->toString());
        $orders = PurchaseOrder::query()
            ->where('store_id', $store->id)
            ->when($request->has('status'), fn (Builder $b) => $b->where('status', $request->string('status')->toString()))
            ->when($request->boolean('open'), fn (Builder $b) => $b->whereIn('status', [PurchaseOrderStatus::Ordered, PurchaseOrderStatus::PartiallyReceived]))
            ->when($request->has('supplier_id'), fn (Builder $b) => $b->where('supplier_id', $request->integer('supplier_id')))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('code', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhereHas('supplier', fn (Builder $s) => $s->withTrashed()->where('name', 'like', '%'.addcslashes($q, '%_\\').'%'))))
            ->with(['store', 'supplier'])
            ->withCount('items')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($orders, PurchaseOrderResource::class);
    }

    public function store(StorePurchaseOrderRequest $request, Store $store, CreatePurchaseOrder $create): JsonResponse
    {
        $order = $create->execute($store, $this->supplier($store, $request->integer('supplier_id')), $this->user($request), $request->validated());

        return ApiResponse::created(new PurchaseOrderResource($this->detail($order)), 'Purchase order created');
    }

    public function show(Store $store, PurchaseOrder $purchaseOrder): JsonResponse
    {
        Gate::authorize('purchases.view');
        $this->assertInStore($store, $purchaseOrder);

        return ApiResponse::success(new PurchaseOrderResource($this->detail($purchaseOrder)));
    }

    public function update(UpdatePurchaseOrderRequest $request, Store $store, PurchaseOrder $purchaseOrder, UpdatePurchaseOrder $update): JsonResponse
    {
        $this->assertInStore($store, $purchaseOrder);
        $data = $request->validated();
        if ($request->has('supplier_id')) {
            $data['supplier'] = $this->supplier($store, $request->integer('supplier_id'));
        }

        return ApiResponse::success(new PurchaseOrderResource($this->detail($update->execute($purchaseOrder, $data))), 'Purchase order updated');
    }

    public function place(Request $request, Store $store, PurchaseOrder $purchaseOrder, ChangePurchaseOrderStatus $status): JsonResponse
    {
        Gate::authorize('purchases.create');
        $this->assertInStore($store, $purchaseOrder);

        return ApiResponse::success(new PurchaseOrderResource($this->detail($status->place($purchaseOrder, $this->user($request)))), 'Purchase order placed');
    }

    public function receive(ReceivePurchaseOrderRequest $request, Store $store, PurchaseOrder $purchaseOrder, ReceivePurchaseOrder $receive): JsonResponse
    {
        $this->assertInStore($store, $purchaseOrder);
        $receive->execute($purchaseOrder, $this->user($request), $request->validated('items'), $request->validated('note'));

        return ApiResponse::success(new PurchaseOrderResource($this->detail($purchaseOrder)), 'Goods received');
    }

    public function cancel(Request $request, Store $store, PurchaseOrder $purchaseOrder, ChangePurchaseOrderStatus $status): JsonResponse
    {
        Gate::authorize('purchases.cancel');
        $this->assertInStore($store, $purchaseOrder);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return ApiResponse::success(new PurchaseOrderResource($this->detail($status->cancel($purchaseOrder, $this->user($request), $data['reason']))), 'Purchase order cancelled');
    }

    public function close(Request $request, Store $store, PurchaseOrder $purchaseOrder, ChangePurchaseOrderStatus $status): JsonResponse
    {
        Gate::authorize('purchases.cancel');
        $this->assertInStore($store, $purchaseOrder);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return ApiResponse::success(new PurchaseOrderResource($this->detail($status->close($purchaseOrder, $this->user($request), $data['reason']))), 'Purchase order closed');
    }

    private function supplier(Store $store, int $id): Supplier
    {
        $supplier = Supplier::query()->where('company_id', $store->company_id)->find($id);
        if ($supplier === null) {
            throw ValidationException::withMessages(['supplier_id' => 'Choose an active supplier of this company.']);
        }

        return $supplier;
    }

    private function assertInStore(Store $store, PurchaseOrder $order): void
    {
        if ($order->store_id !== $store->id) {
            throw new NotFoundHttpException;
        }
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function detail(PurchaseOrder $order): PurchaseOrder
    {
        return $order->refresh()->load([
            'store', 'supplier', 'creator:id,name', 'orderer:id,name', 'canceller:id,name', 'closer:id,name',
            'items.variant.product' => fn ($q) => $q->withTrashed(),
            'receipts.receiver:id,name', 'receipts.items.variant',
            'supplierReturns.items.variant', 'supplierReturns.creator:id,name',
        ]);
    }
}
