<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Storefront\CancelOnlineOrder;
use App\Actions\Storefront\CompleteOnlineOrder;
use App\Actions\Storefront\ConfirmOnlinePayment;
use App\Actions\Storefront\RecordOnlineRefund;
use App\Enums\OnlineOrderStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Resources\OnlineOrderResource;
use App\Models\OnlineOrder;
use App\Models\Store;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Web orders of a store (behind store.access): orders.view to read, orders.create to confirm a transfer and
 * sell, orders.cancel to cancel. They are created by the public shop only.
 */
class OnlineOrderController extends Controller
{
    public function index(Request $request, Store $store): JsonResponse
    {
        Gate::authorize('viewAny', OnlineOrder::class);
        $request->validate([
            'status' => ['sometimes', Rule::enum(OnlineOrderStatus::class)],
            'queue' => ['sometimes', Rule::in(['overdue', 'refund_due'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $orders = OnlineOrder::query()
            ->where('store_id', $store->id)
            ->when($request->has('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->input('queue') === 'overdue', fn ($q) => $q->overdue())
            ->when($request->input('queue') === 'refund_due', fn ($q) => $q->refundDue())
            ->with('items')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($orders, OnlineOrderResource::class);
    }

    public function show(Store $store, int $onlineOrder): JsonResponse
    {
        return $this->respond($this->find($store, $onlineOrder, 'view')->load('holdEvents'));
    }

    public function confirmPayment(Request $request, Store $store, int $onlineOrder, ConfirmOnlinePayment $confirm): JsonResponse
    {
        return $this->respond($confirm->execute($this->find($store, $onlineOrder, 'complete'), $this->user($request)), 'Transfer confirmed');
    }

    public function complete(Request $request, Store $store, int $onlineOrder, CompleteOnlineOrder $complete): JsonResponse
    {
        return $this->respond($complete->execute($this->find($store, $onlineOrder, 'complete'), $this->user($request)), 'Sale recorded');
    }

    public function cancel(Request $request, Store $store, int $onlineOrder, CancelOnlineOrder $cancel): JsonResponse
    {
        $order = $this->find($store, $onlineOrder, 'cancel');
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];

        return $this->respond($cancel->execute($order, $this->user($request), $reason), 'Order cancelled');
    }

    public function refund(Request $request, Store $store, int $onlineOrder, RecordOnlineRefund $refund): JsonResponse
    {
        $order = $this->find($store, $onlineOrder, 'refund');
        $data = $request->validate([
            'method' => ['required', Rule::in([PaymentMethod::Cash->value, PaymentMethod::BankTransfer->value])],
            'note' => ['required', 'string', 'max:500'],
        ]);

        return $this->respond($refund->execute($order, $this->user($request), PaymentMethod::from($data['method']), $data['note']), 'Refund recorded');
    }

    private function find(Store $store, int $id, string $ability): OnlineOrder
    {
        $order = OnlineOrder::query()->where('store_id', $store->id)->find($id) ?? throw new NotFoundHttpException;
        Gate::authorize($ability, $order);

        return $order;
    }

    private function respond(OnlineOrder $order, string $message = 'Success'): JsonResponse
    {
        return ApiResponse::success(new OnlineOrderResource($order->load('items')), $message);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
