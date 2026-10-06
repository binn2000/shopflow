<?php

namespace App\Policies;

use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Transfers are visible to users of either store. Sending = create (source access is checked by the
 * action caller); receive / cancel abilities are side-specific. No update/delete abilities.
 */
class StockTransferPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('inventory.view');
    }

    public function view(User $user, StockTransfer $transfer): Response
    {
        if ($transfer->company_id !== $user->company_id) {
            return Response::denyAsNotFound();
        }

        return $user->hasPermission('inventory.view')
            && ($user->canAccessStore($transfer->fromStore) || $user->canAccessStore($transfer->toStore))
            ? Response::allow()
            : Response::deny();
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('inventory.adjust');
    }

    public function receive(User $user, StockTransfer $transfer): bool
    {
        return $transfer->company_id === $user->company_id
            && $user->hasPermission('inventory.adjust')
            && $user->canAccessStore($transfer->toStore);
    }

    public function cancel(User $user, StockTransfer $transfer): bool
    {
        return $transfer->company_id === $user->company_id
            && $user->hasPermission('inventory.adjust')
            && $user->canAccessStore($transfer->fromStore);
    }
}
