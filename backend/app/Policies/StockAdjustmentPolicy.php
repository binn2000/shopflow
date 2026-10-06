<?php

namespace App\Policies;

use App\Models\StockAdjustment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Adjustments are created (and applied) once; there is no update or delete ability.
 * Super Admin is allowed by Gate::before.
 */
class StockAdjustmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('inventory.view');
    }

    public function view(User $user, StockAdjustment $adjustment): Response
    {
        if ($adjustment->company_id !== $user->company_id) {
            return Response::denyAsNotFound();
        }

        return $user->hasPermission('inventory.view') && $user->canAccessStore($adjustment->store)
            ? Response::allow()
            : Response::deny();
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('inventory.adjust');
    }
}
