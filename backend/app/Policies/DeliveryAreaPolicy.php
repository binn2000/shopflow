<?php

namespace App\Policies;

use App\Models\DeliveryArea;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Delivery areas and fees: delivery.manage, own company only. */
class DeliveryAreaPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('delivery.manage');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('delivery.manage');
    }

    public function update(User $user, DeliveryArea $area): Response
    {
        return $this->own($user, $area);
    }

    public function delete(User $user, DeliveryArea $area): Response
    {
        return $this->own($user, $area);
    }

    private function own(User $user, DeliveryArea $area): Response
    {
        if ($area->company_id !== $user->company_id) {
            return Response::denyAsNotFound();
        }

        return $user->hasPermission('delivery.manage') ? Response::allow() : Response::deny();
    }
}
