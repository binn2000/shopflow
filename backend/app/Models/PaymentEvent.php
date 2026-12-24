<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One bank transaction reported by the payment provider and what was done with it. Written only by
 * RecordSePayTransfer.
 */
class PaymentEvent extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }
}
