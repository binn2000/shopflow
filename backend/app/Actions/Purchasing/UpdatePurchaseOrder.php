<?php

namespace App\Actions\Purchasing;

use App\Actions\Purchasing\Concerns\BuildsPurchaseLines;
use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Drafts only (ADR-021): supplier, expected date, note and — when given — the whole line list. */
class UpdatePurchaseOrder
{
    use BuildsPurchaseLines;

    /**
     * @param  array{supplier?: Supplier, expected_at?: string|null, note?: string|null, items?: list<array{product_variant_id: int, quantity: int, unit_cost: int}>}  $data
     *
     * @throws ValidationException|ConflictHttpException
     */
    public function execute(PurchaseOrder $order, array $data): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $data) {
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== PurchaseOrderStatus::Draft) {
                throw new ConflictHttpException('Only draft purchase orders can be edited.');
            }

            $changes = array_intersect_key($data, array_flip(['expected_at', 'note']));
            if (isset($data['supplier'])) {
                $this->assertSupplier($locked->store, $data['supplier']);
                $changes['supplier_id'] = $data['supplier']->id;
            }
            $locked->forceFill($changes)->save();

            if (isset($data['items'])) {
                $this->replaceLines($locked, $locked->store, $data['items']);
            }

            return $locked;
        });
    }
}
