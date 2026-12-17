<?php

namespace App\Policies;

use App\Models\CashShift;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Shift history is for users with cash.view (Manager, Owner) in the shift's store; another company's shift → 404.
 * Shifts are opened and closed through the API/app only: nothing is created, edited or deleted here (ADR-031).
 */
class CashShiftPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('cash.view');
    }

    public function view(User $user, CashShift $shift): Response
    {
        if ($shift->company_id !== $user->company_id) {
            return Response::denyAsNotFound();
        }

        return $user->hasPermission('cash.view') && $user->canAccessStore($shift->store) ? Response::allow() : Response::deny();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, CashShift $shift): bool
    {
        return false;
    }

    public function delete(User $user, CashShift $shift): bool
    {
        return false;
    }
}
