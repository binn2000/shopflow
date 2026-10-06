<?php

namespace App\Policies;

use App\Models\User;

/**
 * The stock ledger is append-only and read-only for everyone (ADR-016).
 */
class InventoryTransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('inventory.view');
    }
}
