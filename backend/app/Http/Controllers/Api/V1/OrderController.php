<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Orders\CancelOrder;
use App\Actions\Orders\Checkout;
use App\Actions\Orders\CreateOrderReturn;
use App\Actions\Orders\ReviewOrder;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\StoreOrderRequest;
use App\Http\Requests\Orders\StoreOrderReturnRequest;
use App\Http\Resources\OrderResource;
use App\Http\Resources\OrderReturnResource;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * /stores/{store}/orders (behind store.access). Orders are created only by checkout and changed only
 * by cancel (ADR-020); there is no update or delete.
 */
class OrderController extends Controller
{
    public function index(Request $request, Store $store): JsonResponse
    {
        Gate::authorize('orders.view');
        $request->validate([
            'status' => ['sometimes', Rule::enum(OrderStatus::class)],
            'q' => ['sometimes', 'nullable', 'string', 'max:64'],
            'needs_review' => ['sometimes', 'boolean'],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $q = trim($request->string('q')->toString());
        $digits = (string) preg_replace('/\D/', '', $q);
        $orders = Order::query()
            ->where('store_id', $store->id)
            ->when($request->has('status'), fn (Builder $b) => $b->where('status', $request->string('status')->toString()))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('code', 'like', "%{$q}%")
                ->orWhereHas('customer', fn (Builder $c) => $c->withTrashed()->where(fn (Builder $n) => $n
                    ->where('name', 'like', "%{$q}%")
                    ->when($digits !== '', fn (Builder $p) => $p->orWhere('phone', 'like', "%{$digits}%"))))))
            ->when($request->has('needs_review'), fn (Builder $b) => $b->where('needs_review', $request->boolean('needs_review')))
            ->when($request->has('date_from'), fn (Builder $b) => $b->where('created_at', '>=', $request->date('date_from')?->startOfDay()))
            ->when($request->has('date_to'), fn (Builder $b) => $b->where('created_at', '<=', $request->date('date_to')?->endOfDay()))
            ->with(['store', 'customer', 'cashier:id,name'])
            ->withCount('items')
            ->withSum('returns', 'refund_amount')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($orders, OrderResource::class);
    }

    /**
     * Checkout. 201 for a new sale; 200 with Idempotent-Replayed: true when the key already produced
     * this order (a retry) — nothing is charged or taken from stock twice.
     */
    public function store(StoreOrderRequest $request, Store $store, Checkout $checkout): JsonResponse
    {
        $result = $checkout->execute($store, $this->user($request), $request->idempotencyKey(), $request->validated(), $request->offlineSale());
        $resource = new OrderResource($this->detail($result->order));

        return $result->replayed
            ? ApiResponse::success($resource, 'Order already completed')->header('Idempotent-Replayed', 'true')
            : ApiResponse::created($resource, 'Order completed');
    }

    public function show(Store $store, Order $order): JsonResponse
    {
        Gate::authorize('orders.view');
        $this->assertInStore($store, $order);

        return ApiResponse::success(new OrderResource($this->detail($order)));
    }

    public function cancel(Request $request, Store $store, Order $order, CancelOrder $cancel): JsonResponse
    {
        Gate::authorize('orders.cancel');
        $this->assertInStore($store, $order);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $order = $cancel->execute($order, $this->user($request), $data['reason']);

        return ApiResponse::success(new OrderResource($this->detail($order)), 'Order cancelled');
    }

    /** A manager marks a flagged offline sale as checked (ADR-035). 409 when nothing is waiting. */
    public function review(Request $request, Store $store, Order $order, ReviewOrder $review): JsonResponse
    {
        Gate::authorize('orders.review');
        $this->assertInStore($store, $order);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $order = $review->execute($order, $this->user($request), $data['note'] ?? null);

        return ApiResponse::success(new OrderResource($this->detail($order)), 'Order reviewed');
    }

    /**
     * Partial return (ADR-027). 201 for a new return; 200 with Idempotent-Replayed: true when the
     * Idempotency-Key was already used for it (a retry).
     */
    public function refund(StoreOrderReturnRequest $request, Store $store, Order $order, CreateOrderReturn $create): JsonResponse
    {
        Gate::authorize('orders.refund');
        $this->assertInStore($store, $order);

        $result = $create->execute(
            $order,
            $this->user($request),
            $request->validated('lines'),
            $request->validated('reason'),
            PaymentMethod::from($request->validated('refund_method')),
            $request->boolean('restock', true),
            $request->validated('note'),
            $request->idempotencyKey(),
        );
        $result->return->load(['creator:id,name', 'items']);
        $resource = new OrderReturnResource($result->return);

        return $result->replayed
            ? ApiResponse::success($resource, 'Return already recorded')->header('Idempotent-Replayed', 'true')
            : ApiResponse::created($resource, 'Return recorded');
    }

    private function assertInStore(Store $store, Order $order): void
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

    private function detail(Order $order): Order
    {
        return $order->refresh()->load(['store', 'customer', 'cashier:id,name', 'discountApprover:id,name', 'canceller:id,name', 'reviewer:id,name', 'items', 'payments', 'returns.items', 'returns.creator:id,name', 'onlineOrder']);
    }
}
