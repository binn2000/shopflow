<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A home-delivery area of the web shop and its fee. While a company has no active area, the single fee of
 * config/storefront.php applies.
 *
 * @property int $fee
 * @property bool $is_active
 */
#[Fillable(['name', 'fee', 'is_active'])]
class DeliveryArea extends Model
{
    protected function casts(): array
    {
        return ['fee' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
