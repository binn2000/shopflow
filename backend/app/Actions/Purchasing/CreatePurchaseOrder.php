<?php

namespace App\Actions\Purchasing;

use App\Actions\Purchasing\Concerns\BuildsPurchaseLines;
use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A new purchase order starts as a draft (ADR-021); nothing happens to stock. */
class CreatePurchaseOrder
{
    use BuildsPurchaseLines;

    /**
     * @param  array{expected_at?: string|null, note?: string|null, items: list<array{product_variant_id: int, quantity: int, unit_cost: int}>}  $data
     *
     * @throws ValidationException
     */
    public function execute(Store $store, Supplier $supplier, User $user, array $data): PurchaseOrder
    {
        $this->assertSupplier($store, $supplier);

        return DB::transaction(function () use ($store, $supplier, $user, $data) {
            $order = new PurchaseOrder;
            $order->forceFill([
                'company_id' => $store->company_id,
                'store_id' => $store->id,
                'supplier_id' => $supplier->id,
                'status' => PurchaseOrderStatus::Draft,
                'expected_at' => $data['expected_at'] ?? null,
                'note' => $data['note'] ?? null,
                'total' => 0,
                'created_by' => $user->id,
            ])->save();
            $order->forceFill(['code' => 'PO-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT)])->save();

            $this->replaceLines($order, $store, $data['items']);

            return $order;
        });
    }
}
