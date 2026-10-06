<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Inventory\CancelStockTransfer;
use App\Actions\Inventory\ReceiveStockTransfer;
use App\Actions\Inventory\SendStockTransfer;
use App\Enums\StockTransferStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\ReceiveStockTransferRequest;
use App\Http\Requests\Inventory\SendStockTransferRequest;
use App\Http\Resources\StockTransferResource;
use App\Models\StockTransfer;
use App\Models\Store;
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
 * /stores/{store}/stock-transfers (behind store.access). {store} is the store the user acts for:
 * send/cancel as the source, receive as the destination (ADR-018).
 */
class StockTransferController extends Controller
{
    public function index(Request $request, Store $store): JsonResponse
    {
        Gate::authorize('inventory.view');
        $request->validate([
            'direction' => ['sometimes', 'in:incoming,outgoing,all'],
            'status' => ['sometimes', Rule::enum(StockTransferStatus::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $direction = $request->string('direction', 'all')->toString();
        $transfers = StockTransfer::query()
            ->where(fn (Builder $q) => match ($direction) {
                'incoming' => $q->where('to_store_id', $store->id),
                'outgoing' => $q->where('from_store_id', $store->id),
                default => $q->where('to_store_id', $store->id)->orWhere('from_store_id', $store->id),
            })
            ->when($request->has('status'), fn (Builder $q) => $q->where('status', $request->string('status')->toString()))
            ->with(['fromStore', 'toStore', 'sender:id,name', 'receiver:id,name', 'canceller:id,name'])
            ->withCount('items')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($transfers, StockTransferResource::class);
    }

    /** Other active stores of the company the user may send to (they need not be assigned to them). */
    public function destinations(Store $store): JsonResponse
    {
        Gate::authorize('inventory.adjust');

        $stores = Store::query()
            ->where('company_id', $store->company_id)
            ->whereKeyNot($store->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return ApiResponse::success($stores);
    }

    public function store(SendStockTransferRequest $request, Store $store, SendStockTransfer $send): JsonResponse
    {
        $to = Store::query()->where('company_id', $store->company_id)->find($request->integer('to_store_id'));
        if ($to === null) {
            throw ValidationException::withMessages(['to_store_id' => 'Choose another store of the same company.']);
        }

        $transfer = $send->execute($store, $to, $this->user($request), $request->validated('note'), $request->validated('items'));

        return ApiResponse::created(new StockTransferResource($this->detail($transfer)), 'Transfer sent');
    }

    public function show(Store $store, StockTransfer $transfer): JsonResponse
    {
        Gate::authorize('inventory.view');
        $this->assertInvolves($store, $transfer);

        return ApiResponse::success(new StockTransferResource($this->detail($transfer)));
    }

    public function receive(ReceiveStockTransferRequest $request, Store $store, StockTransfer $transfer, ReceiveStockTransfer $receive): JsonResponse
    {
        if ($transfer->to_store_id !== $store->id) {
            $this->assertInvolves($store, $transfer);
            abort(403, 'Only the destination store can receive this transfer.');
        }

        $transfer = $receive->execute($transfer, $this->user($request), $request->receivedQuantities(), $request->validated('note'));

        return ApiResponse::success(new StockTransferResource($this->detail($transfer)), 'Transfer received');
    }

    public function cancel(Request $request, Store $store, StockTransfer $transfer, CancelStockTransfer $cancel): JsonResponse
    {
        Gate::authorize('inventory.adjust');
        if ($transfer->from_store_id !== $store->id) {
            $this->assertInvolves($store, $transfer);
            abort(403, 'Only the source store can cancel this transfer.');
        }
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $transfer = $cancel->execute($transfer, $this->user($request), $data['note'] ?? null);

        return ApiResponse::success(new StockTransferResource($this->detail($transfer)), 'Transfer cancelled');
    }

    private function assertInvolves(Store $store, StockTransfer $transfer): void
    {
        if (! $transfer->involves($store)) {
            throw new NotFoundHttpException;
        }
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function detail(StockTransfer $transfer): StockTransfer
    {
        return $transfer->refresh()->load([
            'fromStore', 'toStore', 'sender:id,name', 'receiver:id,name', 'canceller:id,name',
            'items.variant.product' => fn ($q) => $q->withTrashed(),
        ]);
    }
}
