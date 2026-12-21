<?php

namespace App\Actions\Inventory;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\InventoryTransactionType;
use App\Enums\StockTransferStatus;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Cancels an in-transit transfer: everything sent goes back into the source store (transfer_in).
 */
class CancelStockTransfer
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @throws ConflictHttpException
     */
    public function execute(StockTransfer $transfer, User $user, ?string $note): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $user, $note) {
            $locked = StockTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== StockTransferStatus::InTransit) {
                throw new ConflictHttpException(__('This transfer is already :status.', ['status' => __($locked->status->value)]));
            }

            $lines = $locked->items()->get()
                ->map(fn ($item) => new StockLine($item->product_variant_id, $item->quantity_sent))
                ->all();
            $this->inventory->move($locked->fromStore, InventoryTransactionType::TransferIn, $lines, $locked, $user, $note ?? 'Transfer cancelled');

            $locked->forceFill([
                'status' => StockTransferStatus::Cancelled,
                'cancelled_by' => $user->id,
                'cancelled_at' => now(),
            ])->save();

            Audit::record(
                AuditEvent::TransferCancelled,
                "Cancelled transfer {$locked->code} (stock returned to {$locked->fromStore->name})",
                $locked,
                $user,
                $locked->from_store_id,
                context: ['note' => $note],
            );

            return $locked;
        });
    }
}
