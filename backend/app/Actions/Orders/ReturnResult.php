<?php

namespace App\Actions\Orders;

use App\Models\OrderReturn;

/** A return and whether it already existed (a retried request with the same Idempotency-Key). */
final class ReturnResult
{
    public function __construct(public readonly OrderReturn $return, public readonly bool $replayed) {}
}
