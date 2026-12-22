<?php

namespace App\Models;

use App\Enums\OnlineOrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An order placed on the public shop (TASK-038, ADR-036). Written only by the Storefront actions.
 *
 * @property OnlineOrderStatus $status
 * @property int $total
 * @property CarbonImmutable|null $handled_at
 */
class OnlineOrder extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['status' => OnlineOrderStatus::class, 'total' => 'integer', 'handled_at' => 'immutable_datetime'];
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

    /** @return HasMany<OnlineOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OnlineOrderItem::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
