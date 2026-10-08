<?php

namespace App\Events;

use App\Models\GoodsReceipt;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A delivery was received against a purchase order (stock already added). Dispatched after commit. */
class GoodsReceived implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly GoodsReceipt $receipt) {}
}
