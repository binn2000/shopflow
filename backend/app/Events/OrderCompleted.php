<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A sale was committed (stock taken, payments recorded). Dispatched only after the checkout
 * transaction commits. Listeners come with notifications / realtime (TASK-025/026).
 */
class OrderCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Order $order) {}
}
