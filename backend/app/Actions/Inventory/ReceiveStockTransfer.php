<?php

namespace App\Actions\Inventory;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\InventoryTransactionType;
use App\Enums\StockTransferStatus;
use App\Events\ManagementActivity;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Step 2 (ADR-018): the destination confirms what arrived. Received quantities go into the destination
 * (transfer_in); any shortfall stays recorded on the items as lost in transit (not returned to the source).
 */
class ReceiveStockTransfer
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  array<int, int>|null  $received  variant id => quantity received (null = everything as sent)
     *
     * @throws ConflictHttpException|ValidationException
     */
    public function execute(StockTransfer $transfer, User $user, ?array $received, ?string $note): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $user, $received, $note) {
            $locked = StockTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== StockTransferStatus::InTransit) {
                throw new ConflictHttpException(__('This transfer is already :status.', ['status' => __($locked->status->value)]));
            }

            $items = $locked->items()->get();
            $this->assertReceivedQuantities($items->all(), $received);

            $lines = [];
            foreach ($items as $item) {
                $qty = $received[$item->product_variant_id] ?? $item->quantity_sent;
                $item->forceFill(['quantity_received' => $qty])->save();
                if ($qty > 0) {
                    $lines[] = new StockLine($item->product_variant_id, $qty);
                }
            }

            $this->inventory->move($locked->toStore, InventoryTransactionType::TransferIn, $lines, $locked, $user, $note);

            $locked->forceFill([
                'status' => StockTransferStatus::Received,
                'received_by' => $user->id,
                'received_at' => now(),
                'receive_note' => $note,
            ])->save();

            $short = $items->sum(fn ($item) => $item->quantity_sent - (int) $item->quantity_received);
            Audit::record(
                AuditEvent::TransferReceived,
                "Received transfer {$locked->code} at {$locked->toStore->name}".($short > 0 ? " ({$short} units short)" : ''),
                $locked,
                $user,
                $locked->to_store_id,
                context: ['from_store_id' => $locked->from_store_id, 'shortage_units' => $short],
            );

            ManagementActivity::dispatch(
                $locked->company_id,
                $locked->to_store_id,
                $short > 0 ? 'stock_transfer_shortage' : 'stock_transfer_received',
                $short > 0 ? 'Transfer :code received with a shortage' : 'Transfer :code received',
                ':store received :received units; :short units short in transit.',
                ['store_id' => $locked->to_store_id, 'transfer_id' => $locked->id, 'from_store_id' => $locked->from_store_id, 'shortage_units' => $short],
                ['code' => $locked->code, 'store' => $locked->toStore->name, 'received' => $items->sum('quantity_received'), 'short' => $short],
            );

            return $locked;
        });
    }

    /**
     * @param  list<StockTransferItem>  $items
     * @param  array<int, int>|null  $received
     *
     * @throws ValidationException
     */
    private function assertReceivedQuantities(array $items, ?array $received): void
    {
        if ($received === null) {
            return;
        }

        $sent = [];
        foreach ($items as $item) {
            $sent[$item->product_variant_id] = $item->quantity_sent;
        }

        $errors = [];
        foreach ($received as $variantId => $qty) {
            if (! array_key_exists($variantId, $sent)) {
                $errors['items'] = "Variant {$variantId} is not part of this transfer.";
            } elseif ($qty > $sent[$variantId]) {
                $errors['items'] = "Received quantity for variant {$variantId} exceeds the {$sent[$variantId]} sent.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
