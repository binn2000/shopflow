<?php

namespace App\Actions\Orders;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\InventoryTransactionType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Events\ManagementActivity;
use App\Events\OrderReturned;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Partial return of a completed sale (ADR-027), one transaction:
 * lock the order → every line must be an item of the order and ≤ what was sold and not yet returned →
 * refund = the item's share of what was actually paid for it (VAT included, after discounts), the last
 * unit takes the exact remainder so the parts always add up to the line → return + items → goods back
 * on the shelf (`sale_return`) unless the caller writes them off.
 * Locking the order row serialises concurrent returns, so nothing can be returned twice.
 * An Idempotency-Key makes a retried request return the same document instead of refunding twice.
 */
class CreateOrderReturn
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  list<array{order_item_id: int, quantity: int}>  $lines
     *
     * @throws ValidationException|ConflictHttpException
     */
    public function execute(
        Order $order,
        User $user,
        array $lines,
        string $reason,
        PaymentMethod $method,
        bool $restock = true,
        ?string $note = null,
        ?string $idempotencyKey = null,
    ): ReturnResult {
        return DB::transaction(function () use ($order, $user, $lines, $reason, $method, $restock, $note, $idempotencyKey) {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($idempotencyKey !== null) {
                $existing = OrderReturn::query()
                    ->where('company_id', $locked->company_id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();
                if ($existing !== null) {
                    if ($existing->order_id !== $locked->id) {
                        throw new ConflictHttpException('This Idempotency-Key was used for another order.');
                    }

                    return new ReturnResult($existing, true);
                }
            }

            if ($locked->status !== OrderStatus::Completed) {
                throw new ConflictHttpException('Only completed orders can be returned.');
            }

            /** @var Collection<int, OrderItem> $items */
            $items = $locked->items()->get()->keyBy('id');
            $already = DB::table('order_return_items')
                ->join('order_returns', 'order_returns.id', '=', 'order_return_items.order_return_id')
                ->where('order_returns.order_id', $locked->id)
                ->groupBy('order_return_items.order_item_id')
                ->selectRaw('order_return_items.order_item_id AS item_id, SUM(order_return_items.quantity) AS qty, SUM(order_return_items.refund_amount) AS amount, SUM(order_return_items.refund_vat) AS vat')
                ->get()
                ->keyBy('item_id');

            $errors = [];
            $seen = [];
            $computed = [];
            foreach ($lines as $i => $line) {
                $itemId = (int) $line['order_item_id'];
                $quantity = (int) $line['quantity'];
                /** @var OrderItem|null $item */
                $item = $items->get($itemId);
                if ($item === null) {
                    $errors["lines.{$i}.order_item_id"] = 'This item is not on the order.';

                    continue;
                }
                if (isset($seen[$itemId])) {
                    $errors["lines.{$i}.order_item_id"] = 'This item is listed twice.';

                    continue;
                }
                $seen[$itemId] = true;

                $done = $already->get($itemId);
                $returnedQty = (int) ($done->qty ?? 0);
                $left = $item->quantity - $returnedQty;
                if ($quantity > $left) {
                    $errors["lines.{$i}.quantity"] = $left === 0 ? 'Everything of this item was already returned.' : "Only {$left} can still be returned.";

                    continue;
                }

                $refundedAmount = (int) ($done->amount ?? 0);
                $refundedVat = (int) ($done->vat ?? 0);
                $last = $quantity === $left;
                $amount = $last ? $item->total - $refundedAmount : Money::roundHalfUp($item->total * $quantity, $item->quantity);
                $vat = $last ? $item->vat - $refundedVat : Money::roundHalfUp($item->vat * $quantity, $item->quantity);
                $computed[] = [$item, $quantity, max(0, min($amount, $item->total - $refundedAmount)), max(0, min($vat, $item->vat - $refundedVat))];
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $this->assertRefundableBy($locked, $method, (int) array_sum(array_column($computed, 2)));

            $return = new OrderReturn;
            $return->forceFill([
                'company_id' => $locked->company_id,
                'store_id' => $locked->store_id,
                'order_id' => $locked->id,
                'reason' => $reason,
                'refund_method' => $method,
                'refund_amount' => array_sum(array_column($computed, 2)),
                'refund_vat' => array_sum(array_column($computed, 3)),
                'restock' => $restock,
                'note' => $note,
                'idempotency_key' => $idempotencyKey,
                'created_by' => $user->id,
            ])->save();
            $return->forceFill(['code' => 'RET-'.str_pad((string) $return->id, 6, '0', STR_PAD_LEFT)])->save();

            foreach ($computed as [$item, $quantity, $amount, $vat]) {
                $return->items()->forceCreate([
                    'order_item_id' => $item->id,
                    'product_variant_id' => $item->product_variant_id,
                    'quantity' => $quantity,
                    'refund_amount' => $amount,
                    'refund_vat' => $vat,
                    'cost_price' => $item->cost_price,
                ]);
            }

            if ($restock) {
                $this->inventory->move(
                    $locked->store,
                    InventoryTransactionType::SaleReturn,
                    array_map(fn (array $c) => new StockLine($c[0]->product_variant_id, $c[1]), $computed),
                    $return,
                    $user,
                    $reason,
                );
            }

            Audit::record(
                AuditEvent::OrderReturned,
                "Return {$return->code} on order {$locked->code}: {$return->refund_amount} VND refunded ({$method->value})",
                $return,
                $user,
                $locked->store_id,
                context: [
                    'order_id' => $locked->id,
                    'refund_amount' => $return->refund_amount,
                    'method' => $method->value,
                    'restock' => $restock,
                    'reason' => $reason,
                ],
            );

            ManagementActivity::dispatch(
                $locked->company_id,
                $locked->store_id,
                'order_returned',
                'Items returned for order :order',
                ':code: :amount VND refunded at :store.',
                ['store_id' => $locked->store_id, 'order_id' => $locked->id, 'order_return_id' => $return->id],
                ['order' => $locked->code, 'code' => $return->code, 'amount' => $return->refund_amount, 'store' => $locked->store->name],
            );

            OrderReturned::dispatch($return); // after commit: dashboards reload

            return new ReturnResult($return, false);
        });
    }

    /**
     * The money goes back the way it came (ADR-029): the method must be one the customer paid this order with,
     * and per method no more than was paid by it (minus what earlier returns already gave back that way).
     * An order that took no payment (total 0) has nothing to refund.
     *
     * @throws ValidationException
     */
    private function assertRefundableBy(Order $order, PaymentMethod $method, int $refund): void
    {
        if ($refund === 0) {
            return;
        }

        /** @var array<string, int> $paid method => amount applied to the order */
        $paid = $order->payments()->where('status', PaymentStatus::Paid)->get()
            ->groupBy(fn ($p) => $p->method->value)
            ->map(fn ($rows) => (int) $rows->sum('amount'))
            ->all();
        if ($paid === []) {
            return;
        }

        if (! isset($paid[$method->value])) {
            $allowed = implode(', ', array_keys($paid));
            throw ValidationException::withMessages([
                'refund_method' => "This order was not paid by {$method->value}; refund by: {$allowed}.",
            ]);
        }

        $refunded = (int) DB::table('order_returns')
            ->where('order_id', $order->id)
            ->where('refund_method', $method->value)
            ->sum('refund_amount');
        $left = $paid[$method->value] - $refunded;
        if ($refund > $left) {
            throw ValidationException::withMessages([
                'refund_method' => 'Only '.Money::format(max(0, $left))." can still be refunded by {$method->value} (paid ".Money::format($paid[$method->value]).'); choose another method or split the return.',
            ]);
        }
    }
}
