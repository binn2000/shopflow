<?php

namespace App\Actions\Purchasing;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\InventoryTransactionType;
use App\Events\ManagementActivity;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\SupplierReturn;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sends received goods back to the supplier (ADR-027), one transaction:
 * lock the purchase order → every line must be on it and ≤ received − already returned → return + items
 * → stock leaves the receiving store (`purchase_return`; a shortage rolls everything back with 409) →
 * running returned quantities. The credit per unit is the price of the latest delivery of that item on
 * this order (the same price that became the variant's cost), so it matches what was booked as owed.
 */
class ReturnToSupplier
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  list<array{product_variant_id: int, quantity: int}>  $items
     *
     * @throws ValidationException
     */
    public function execute(PurchaseOrder $order, User $user, array $items, string $reason): SupplierReturn
    {
        return DB::transaction(function () use ($order, $user, $items, $reason) {
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

            $lines = $locked->items()->get()->keyBy('product_variant_id');
            $errors = [];
            $seen = [];
            foreach ($items as $i => $item) {
                $variantId = (int) $item['product_variant_id'];
                /** @var PurchaseOrderItem|null $line */
                $line = $lines->get($variantId);
                if ($line === null) {
                    $errors["items.{$i}.product_variant_id"] = 'This item is not on the purchase order.';
                } elseif (isset($seen[$variantId])) {
                    $errors["items.{$i}.product_variant_id"] = 'This item is listed twice.';
                } elseif ((int) $item['quantity'] > $line->returnable()) {
                    $errors["items.{$i}.quantity"] = $line->returnable() === 0
                        ? 'Nothing of this item can be returned.'
                        : "Only {$line->returnable()} can be returned.";
                }
                $seen[$variantId] = true;
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $prices = DB::table('goods_receipt_items')
                ->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.goods_receipt_id')
                ->where('goods_receipts.purchase_order_id', $locked->id)
                ->orderBy('goods_receipt_items.id')
                ->pluck('goods_receipt_items.unit_cost', 'goods_receipt_items.product_variant_id'); // the last delivery wins

            $return = new SupplierReturn;
            $return->forceFill([
                'company_id' => $locked->company_id,
                'store_id' => $locked->store_id,
                'supplier_id' => $locked->supplier_id,
                'purchase_order_id' => $locked->id,
                'total' => 0,
                'reason' => $reason,
                'created_by' => $user->id,
            ])->save();
            $return->forceFill(['code' => 'SRT-'.str_pad((string) $return->id, 6, '0', STR_PAD_LEFT)])->save();

            $total = 0;
            foreach ($items as $item) {
                $line = $lines[(int) $item['product_variant_id']];
                $quantity = (int) $item['quantity'];
                $cost = (int) ($prices[$line->product_variant_id] ?? $line->unit_cost);
                $return->items()->forceCreate([
                    'product_variant_id' => $line->product_variant_id,
                    'quantity' => $quantity,
                    'unit_cost' => $cost,
                ]);
                $line->increment('quantity_returned', $quantity);
                $total += $quantity * $cost;
            }
            $return->forceFill(['total' => $total])->save();

            $this->inventory->move(
                $locked->store,
                InventoryTransactionType::PurchaseReturn,
                array_map(fn (array $i) => new StockLine((int) $i['product_variant_id'], (int) $i['quantity']), $items),
                $return,
                $user,
                $reason,
            );

            Audit::record(
                AuditEvent::SupplierReturned,
                "Returned goods to {$locked->supplier->name} ({$return->code}, purchase order {$locked->code}, {$total} VND)",
                $return,
                $user,
                $locked->store_id,
                context: ['purchase_order_id' => $locked->id, 'supplier_id' => $locked->supplier_id, 'total' => $total, 'reason' => $reason],
            );

            ManagementActivity::dispatch(
                $locked->company_id,
                $locked->store_id,
                'supplier_returned',
                'Goods returned to :supplier',
                ':code: :amount VND credited at :store.',
                ['store_id' => $locked->store_id, 'supplier_return_id' => $return->id, 'purchase_order_id' => $locked->id],
                ['supplier' => $locked->supplier->name, 'code' => $return->code, 'amount' => $total, 'store' => $locked->store->name],
            );

            return $return;
        });
    }
}
