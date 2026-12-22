<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $product_variant_id
 * @property int $unit_price
 * @property int $vat_rate
 * @property int $quantity
 * @property int $total
 */
class OnlineOrderItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['unit_price' => 'integer', 'vat_rate' => 'integer', 'quantity' => 'integer', 'total' => 'integer'];
    }
}
