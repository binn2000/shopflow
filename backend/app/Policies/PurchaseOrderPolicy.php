<?php

namespace App\Policies;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Used by the admin panel (the API checks the same permissions + store.access). Another company's
 * order → 404; the receiving store must be accessible to the user. No delete ability.
 */
class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('purchases.view');
    }

    public function view(User $user, PurchaseOrder $order): Response
    {
        if ($order->company_id !== $user->company_id) {
            return Response::denyAsNotFound();
        }

        return $user->hasPermission('purchases.view') && $user->canAccessStore($order->store)
            ? Response::allow()
            : Response::deny();
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('purchases.create');
    }

    public function update(User $user, PurchaseOrder $order): bool
    {
        return $order->status === PurchaseOrderStatus::Draft && $this->allowed($user, $order, 'purchases.create');
    }

    public function place(User $user, PurchaseOrder $order): bool
    {
        return $this->allowed($user, $order, 'purchases.create');
    }

    public function receive(User $user, PurchaseOrder $order): bool
    {
        return $this->allowed($user, $order, 'purchases.receive');
    }

    public function returnGoods(User $user, PurchaseOrder $order): bool
    {
        return $this->allowed($user, $order, 'purchases.return');
    }

    public function cancel(User $user, PurchaseOrder $order): bool
    {
        return $this->allowed($user, $order, 'purchases.cancel');
    }

    private function allowed(User $user, PurchaseOrder $order, string $permission): bool
    {
        return $order->company_id === $user->company_id
            && $user->hasPermission($permission)
            && $user->canAccessStore($order->store);
    }
}
