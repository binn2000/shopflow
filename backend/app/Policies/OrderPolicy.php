<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Orders are created only by POS checkout (no create/update/delete abilities here) and cancelled
 * as a whole by users with orders.cancel in the order's store (ADR-020).
 */
class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('orders.view');
    }

    public function view(User $user, Order $order): Response
    {
        if ($order->company_id !== $user->company_id) {
            return Response::denyAsNotFound();
        }

        return $user->hasPermission('orders.view') && $user->canAccessStore($order->store)
            ? Response::allow()
            : Response::deny();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function refund(User $user, Order $order): bool
    {
        return $order->company_id === $user->company_id
            && $user->hasPermission('orders.refund')
            && $user->canAccessStore($order->store);
    }

    public function review(User $user, Order $order): bool
    {
        return $order->company_id === $user->company_id
            && $user->hasPermission('orders.review')
            && $user->canAccessStore($order->store);
    }

    public function cancel(User $user, Order $order): bool
    {
        return $order->company_id === $user->company_id
            && $user->hasPermission('orders.cancel')
            && $user->canAccessStore($order->store);
    }
}
