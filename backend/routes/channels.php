<?php

use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
 * Private channels (ADR-024). Authorisation happens here, on the server, with the same rules as the API:
 * the app never decides who may listen.
 *
 *  user.{id}   a user's own notifications (BroadcastNotificationCreated → `notification.created`)
 *  stock.{id}  live stock movements of a store (`stock.changed`): users who may see stock (inventory.view)
 *              in that store
 *  web.{id}    web orders of a store (`online_order.changed`): orders.view and that store
 *  store.{id}  live sales of a store (`order.completed`, `order.cancelled`): only users who may see the
 *              store's dashboard (reports.view) and work in that store
 */
Broadcast::channel('user.{id}', fn (User $user, int $id) => $user->id === $id);

Broadcast::channel('stock.{id}', function (User $user, int $id) {
    $store = Store::query()->find($id);

    return $store !== null && $user->hasPermission('inventory.view') && $user->canAccessStore($store);
});

Broadcast::channel('store.{id}', function (User $user, int $id) {
    $store = Store::query()->find($id);

    return $store !== null && $user->hasPermission('reports.view') && $user->canAccessStore($store);
});

Broadcast::channel('web.{id}', function (User $user, int $id) {
    $store = Store::query()->find($id);

    return $store !== null && $user->hasPermission('orders.view') && $user->canAccessStore($store);
});
