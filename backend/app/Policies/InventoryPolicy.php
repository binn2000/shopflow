<?php

namespace App\Policies;

use App\Models\User;

/**
 * Admin stock list is read-only: quantities change only through InventoryService
 * (adjustments TASK-011, sales, purchases, transfers). No create/update/delete abilities.
 */
class InventoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('inventory.view');
    }
}
