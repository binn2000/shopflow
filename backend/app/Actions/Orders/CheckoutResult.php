<?php

namespace App\Actions\Orders;

use App\Models\Order;

/** $replayed = the idempotency key had already produced this order; nothing new was written. */
final class CheckoutResult
{
    public function __construct(public readonly Order $order, public readonly bool $replayed) {}
}
