<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Journal of goods held for web orders: held, then released or sold exactly once. Immutable.
 *
 * @property string $type
 * @property string $reason
 * @property int $quantity
 * @property Carbon $effective_at
 */
class StockHoldEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Hold journal entries are immutable.'));
        static::deleting(fn () => throw new LogicException('Hold journal entries cannot be deleted.'));
    }

    protected function casts(): array
    {
        return ['closing' => 'boolean', 'quantity' => 'integer', 'effective_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
