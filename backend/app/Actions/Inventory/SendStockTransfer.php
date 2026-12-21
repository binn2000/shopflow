<?php

namespace App\Actions\Inventory;

use App\Actions\Inventory\Concerns\ValidatesStockVariants;
use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\InventoryTransactionType;
use App\Enums\StockTransferStatus;
use App\Events\ManagementActivity;
use App\Exceptions\InsufficientStockException;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Step 1 of a transfer (ADR-018): stock leaves the source store now (transfer_out) and is in transit.
 */
class SendStockTransfer
{
    use ValidatesStockVariants;

    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  list<array{product_variant_id: int, quantity: int}>  $items
     *
     * @throws ValidationException|InsufficientStockException
     */
    public function execute(Store $from, Store $to, User $user, ?string $note, array $items): StockTransfer
    {
        if ($to->company_id !== $from->company_id || $to->is($from)) {
            throw ValidationException::withMessages(['to_store_id' => 'Choose another store of the same company.']);
        }
        if (! $to->is_active) {
            throw ValidationException::withMessages(['to_store_id' => 'The destination store is inactive.']);
        }
        $this->assertTrackedCompanyVariants($from, array_map(fn (array $i) => (int) $i['product_variant_id'], $items));

        return DB::transaction(function () use ($from, $to, $user, $note, $items) {
            $transfer = new StockTransfer;
            $transfer->forceFill([
                'company_id' => $from->company_id,
                'from_store_id' => $from->id,
                'to_store_id' => $to->id,
                'status' => StockTransferStatus::InTransit,
                'note' => $note,
                'sent_by' => $user->id,
                'sent_at' => now(),
            ])->save();
            $transfer->forceFill(['code' => 'TRF-'.str_pad((string) $transfer->id, 6, '0', STR_PAD_LEFT)])->save();

            $lines = array_map(fn (array $i) => new StockLine((int) $i['product_variant_id'], (int) $i['quantity']), $items);
            $this->inventory->move($from, InventoryTransactionType::TransferOut, $lines, $transfer, $user, $note);

            Audit::record(
                AuditEvent::TransferSent,
                "Sent transfer {$transfer->code} from {$from->name} to {$to->name} (".count($lines).' lines)',
                $transfer,
                $user,
                $from->id,
                context: ['to_store_id' => $to->id, 'units' => array_sum(array_map(fn (StockLine $l) => $l->quantity, $lines))],
            );

            foreach ($lines as $line) {
                $transfer->items()->forceCreate([
                    'product_variant_id' => $line->variantId,
                    'quantity_sent' => $line->quantity,
                ]);
            }

            $units = array_sum(array_map(fn (StockLine $line) => $line->quantity, $lines));
            ManagementActivity::dispatch(
                $from->company_id,
                $from->id,
                'stock_transfer_sent',
                'Transfer :code sent',
                ':units units sent from :from to :to.',
                ['store_id' => $from->id, 'transfer_id' => $transfer->id, 'to_store_id' => $to->id],
                ['code' => $transfer->code, 'units' => $units, 'from' => $from->name, 'to' => $to->name],
            );

            return $transfer;
        });
    }
}
