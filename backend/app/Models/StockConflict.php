<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Goods promised or sold that the shelf does not cover, waiting for a manager to reconcile.
 *
 * @property string $type offline_oversold, offline_took_held or late_payment_short
 * @property int $shortage units missing when it was found
 * @property Carbon|null $resolved_at
 * @property string|null $resolution_note
 */
class StockConflict extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['shortage' => 'integer', 'resolved_at' => 'datetime'];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<OnlineOrder, $this> */
    public function onlineOrder(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class);
    }
}
