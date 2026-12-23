<?php

namespace App\Actions\Storefront;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Models\StockConflict;
use App\Models\User;
use App\Storefront\StockConflicts;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Closes a stock conflict. Only once the shelf covers what is promised again: after a count, a delivery, or
 * cancelling a web order.
 */
class ResolveStockConflict
{
    public function __construct(private readonly StockConflicts $conflicts) {}

    public function execute(StockConflict $conflict, User $user, string $note): StockConflict
    {
        return DB::transaction(function () use ($conflict, $user, $note) {
            $locked = StockConflict::query()->lockForUpdate()->findOrFail($conflict->id);
            if ($locked->resolved_at !== null) {
                throw new ConflictHttpException('This conflict was already resolved.');
            }
            if ($this->conflicts->shortage($locked->store_id, $locked->product_variant_id) > 0) {
                throw new ConflictHttpException('Stock is still short. Count or receive stock, or cancel a web order first.');
            }
            $locked->forceFill(['resolved_at' => now(), 'resolved_by' => $user->id, 'resolution_note' => $note])->save();
            Audit::record(AuditEvent::StockConflictResolved, "{$user->name} resolved stock conflict {$locked->id}", $locked, $user, $locked->store_id, context: ['note' => $note]);

            return $locked;
        });
    }
}
