<?php

namespace App\Actions\Cash;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Models\CashShift;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Opens the cash drawer of a store with a counted float. One open shift per store (unique index, ADR-031). */
class OpenCashShift
{
    /** @throws ConflictHttpException */
    public function execute(Store $store, User $user, int $openingFloat, ?string $note = null): CashShift
    {
        try {
            return DB::transaction(function () use ($store, $user, $openingFloat, $note) {
                $shift = new CashShift;
                $shift->forceFill([
                    'company_id' => $store->company_id,
                    'store_id' => $store->id,
                    'open_store_id' => $store->id,
                    'opened_by' => $user->id,
                    'opened_at' => now(),
                    'opening_float' => $openingFloat,
                    'open_note' => $note,
                ])->save();
                $shift->forceFill(['code' => 'SHF-'.str_pad((string) $shift->id, 6, '0', STR_PAD_LEFT)])->save();

                Audit::record(
                    AuditEvent::CashShiftOpened,
                    "Opened cash drawer {$shift->code} at {$store->name} with {$openingFloat} VND",
                    $shift,
                    $user,
                    $store->id,
                    context: ['opening_float' => $openingFloat],
                );

                return $shift;
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'open_store_id')) {
                throw new ConflictHttpException('A shift is already open at this store. Close it first.');
            }

            throw $e;
        }
    }
}
