<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * A POS sale (ADR-020). Created only by App\Actions\Orders\Checkout, cancelled only by CancelOrder;
 * totals are an immutable snapshot of the server-side pricing.
 *
 * @property OrderStatus $status
 * @property array<string, int> $vat_breakdown
 * @property Carbon $created_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $device_sold_at
 * @property Carbon|null $synced_at
 * @property list<string>|null $review_flags
 * @property bool $needs_review
 * @property Carbon|null $reviewed_at
 * @property User|null $reviewer
 * @property User|null $canceller null when the user was deleted
 */
class Order extends Model
{
    /** @var list<string> */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Orders cannot be deleted; cancel them instead.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'gross_total' => 'integer',
            'line_discount_total' => 'integer',
            'subtotal' => 'integer',
            'order_discount_value' => 'integer',
            'order_discount' => 'integer',
            'total' => 'integer',
            'vat_total' => 'integer',
            'vat_breakdown' => 'array',
            'paid_total' => 'integer',
            'change_due' => 'integer',
            'cancelled_at' => 'datetime',
            'is_offline' => 'boolean',
            'needs_review' => 'boolean',
            'reviewed_at' => 'datetime',
            'device_sold_at' => 'datetime',
            'synced_at' => 'datetime',
            'clock_skew_seconds' => 'integer',
            'review_flags' => 'array',
        ];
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

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    /** @return BelongsTo<User, $this> */
    public function discountApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discount_approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Quantity already brought back per order line (order_items.id => units).
     *
     * @return array<int, int>
     */
    public function returnedQuantities(): array
    {
        return DB::table('order_return_items')
            ->join('order_returns', 'order_returns.id', '=', 'order_return_items.order_return_id')
            ->where('order_returns.order_id', $this->id)
            ->groupBy('order_return_items.order_item_id')
            ->selectRaw('order_return_items.order_item_id AS item_id, SUM(order_return_items.quantity) AS qty')
            ->pluck('qty', 'item_id')
            ->map(fn ($q) => (int) $q)
            ->all();
    }

    /** @return HasMany<OrderReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(OrderReturn::class)->orderBy('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * The web order this sale came from, if any (its delivery fee is not part of the sale).
     *
     * @return HasOne<OnlineOrder, $this>
     */
    public function onlineOrder(): HasOne
    {
        return $this->hasOne(OnlineOrder::class);
    }
}
