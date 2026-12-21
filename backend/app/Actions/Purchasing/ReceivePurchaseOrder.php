<?php

namespace App\Actions\Purchasing;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\InventoryTransactionType;
use App\Enums\PurchaseOrderStatus;
use App\Events\GoodsReceived;
use App\Events\ManagementActivity;
use App\Models\GoodsReceipt;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Goods receipt against an ordered purchase order (TASK-020, ADR-021), one transaction:
 * lock the order → check every line is on the order and ≤ what is still expected → GRN + items →
 * InventoryService::move(purchase, reference = receipt) → running received quantities → status
 * (partially_received / received) → variant cost_price = this receipt's unit cost (latest price).
 * Locking the order row serialises concurrent receipts, so the order can never be over-received.
 */
class ReceivePurchaseOrder
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  list<array{product_variant_id: int, quantity: int, unit_cost?: int|null}>  $items
     *
     * @throws ValidationException|ConflictHttpException
     */
    public function execute(PurchaseOrder $order, User $user, array $items, ?string $note = null): GoodsReceipt
    {
        return DB::transaction(function () use ($order, $user, $items, $note) {
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
            if (! $locked->status->canReceive()) {
                throw new ConflictHttpException('Only ordered purchase orders can be received.');
            }

            $lines = $locked->items()->get()->keyBy('product_variant_id');
            $errors = [];
            foreach ($items as $i => $item) {
                /** @var PurchaseOrderItem|null $line */
                $line = $lines->get((int) $item['product_variant_id']);
                if ($line === null) {
                    $errors["items.{$i}.product_variant_id"] = 'This item is not on the purchase order.';
                } elseif ((int) $item['quantity'] > $line->remaining()) {
                    $errors["items.{$i}.quantity"] = "Only {$line->remaining()} left to receive.";
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $receipt = new GoodsReceipt;
            $receipt->forceFill([
                'company_id' => $locked->company_id,
                'store_id' => $locked->store_id,
                'purchase_order_id' => $locked->id,
                'total' => 0,
                'note' => $note,
                'received_by' => $user->id,
            ])->save();
            $receipt->forceFill(['code' => 'GRN-'.str_pad((string) $receipt->id, 6, '0', STR_PAD_LEFT)])->save();

            $total = 0;
            $costs = [];
            foreach ($items as $item) {
                $line = $lines[(int) $item['product_variant_id']];
                $cost = isset($item['unit_cost']) ? (int) $item['unit_cost'] : $line->unit_cost;
                $receipt->items()->forceCreate([
                    'product_variant_id' => $line->product_variant_id,
                    'quantity' => (int) $item['quantity'],
                    'unit_cost' => $cost,
                ]);
                $line->increment('quantity_received', (int) $item['quantity']);
                $total += (int) $item['quantity'] * $cost;
                $costs[$line->product_variant_id] = $cost;
            }
            $receipt->forceFill(['total' => $total])->save();

            $this->inventory->move(
                $locked->store,
                InventoryTransactionType::Purchase,
                array_map(fn (array $i) => new StockLine((int) $i['product_variant_id'], (int) $i['quantity']), $items),
                $receipt,
                $user,
                $note,
            );

            // Latest purchase price becomes the variant's cost (ADR-021); id order avoids deadlocks.
            ksort($costs);
            foreach ($costs as $variantId => $cost) {
                ProductVariant::withTrashed()->whereKey($variantId)->update(['cost_price' => $cost]);
            }

            $complete = $locked->items()->get()->every(fn (PurchaseOrderItem $l) => $l->remaining() === 0);
            $locked->forceFill([
                'status' => $complete ? PurchaseOrderStatus::Received : PurchaseOrderStatus::PartiallyReceived,
            ])->save();

            Audit::record(
                AuditEvent::GoodsReceived,
                "Received {$receipt->code} for purchase order {$locked->code} (".count($items).' lines, '.$total.' VND)',
                $receipt,
                $user,
                $locked->store_id,
                new: ['status' => $locked->status->value],
                context: ['purchase_order_id' => $locked->id, 'total' => $total, 'cost_prices_updated' => array_keys($costs)],
            );

            GoodsReceived::dispatch($receipt);

            if ($complete) {
                ManagementActivity::dispatch(
                    $locked->company_id,
                    $locked->store_id,
                    'purchase_order_received',
                    'Purchase order :code fully received',
                    ':receipt completed receipt at :store.',
                    ['store_id' => $locked->store_id, 'purchase_order_id' => $locked->id, 'receipt_id' => $receipt->id],
                    ['code' => $locked->code, 'receipt' => $receipt->code, 'store' => $locked->store->name],
                );
            }

            return $receipt;
        });
    }
}
