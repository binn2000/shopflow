<?php

namespace App\Policies;

use App\Models\OnlineOrder;
use App\Models\User;

/** Web orders are created by the public shop only; staff act on those of their own stores. */
class OnlineOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('orders.view');
    }

    public function view(User $user, OnlineOrder $order): bool
    {
        return $this->allowed($user, $order, 'orders.view');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function complete(User $user, OnlineOrder $order): bool
    {
        return $this->allowed($user, $order, 'orders.create');
    }

    public function cancel(User $user, OnlineOrder $order): bool
    {
        return $this->allowed($user, $order, 'orders.cancel');
    }

    public function refund(User $user, OnlineOrder $order): bool
    {
        return $this->allowed($user, $order, 'orders.refund');
    }

    private function allowed(User $user, OnlineOrder $order, string $permission): bool
    {
        return $order->company_id === $user->company_id
            && $user->hasPermission($permission)
            && $user->canAccessStore($order->store);
    }
}
