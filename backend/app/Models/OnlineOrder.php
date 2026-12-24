<?php

namespace App\Models;

use App\Enums\Fulfilment;
use App\Enums\OnlineOrderStatus;
use App\Enums\PaymentMethod;
use App\Events\OnlineOrderChanged;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * An order placed on the public shop (TASK-038, ADR-036). Written only by the Storefront actions.
 *
 * @property OnlineOrderStatus $status
 * @property int $total
 * @property CarbonImmutable|null $handled_at
 * @property Fulfilment $fulfilment
 * @property PaymentMethod $payment_method
 * @property int $delivery_fee
 * @property string|null $email
 * @property string $locale
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $overdue_notified_at
 * @property CarbonImmutable|null $refunded_at
 * @property string|null $refund_method
 * @property string|null $refund_note
 */
class OnlineOrder extends Model
{
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        // Live screens only: a realtime server that is down must never fail the order.
        static::saved(fn (OnlineOrder $order) => DB::afterCommit(
            fn () => rescue(fn () => OnlineOrderChanged::dispatch($order->store_id, $order->id)),
        ));
    }

    protected function casts(): array
    {
        return [
            'status' => OnlineOrderStatus::class,
            'fulfilment' => Fulfilment::class,
            'payment_method' => PaymentMethod::class,
            'total' => 'integer',
            'delivery_fee' => 'integer',
            'handled_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'overdue_notified_at' => 'immutable_datetime',
            'refunded_at' => 'immutable_datetime',
        ];
    }

    /** Goods plus delivery: what the customer pays. `total` is the goods alone, the part that becomes a sale. */
    public function amountDue(): int
    {
        return $this->total + $this->delivery_fee;
    }

    public function holdsStock(): bool
    {
        return $this->status === OnlineOrderStatus::Pending
            && ($this->paid_at !== null || ($this->expires_at?->isFuture() ?? false));
    }

    /** Paid, still waiting, and longer than the hold time ago: staff must act; nothing cancels it by itself. */
    public function isOverdue(): bool
    {
        return $this->status === OnlineOrderStatus::Pending && $this->paid_at !== null
            && $this->paid_at->lte(now()->subHours((int) config('storefront.reservation_hours')));
    }

    public function refundDue(): bool
    {
        return $this->status === OnlineOrderStatus::Cancelled && $this->paid_at !== null && $this->refunded_at === null;
    }

    /** @param  Builder<OnlineOrder>  $query */
    public function scopeOverdue(Builder $query): void
    {
        $query->where('online_orders.status', OnlineOrderStatus::Pending->value)
            ->where('online_orders.paid_at', '<=', now()->subHours((int) config('storefront.reservation_hours')));
    }

    /** @param  Builder<OnlineOrder>  $query */
    public function scopeRefundDue(Builder $query): void
    {
        $query->where('online_orders.status', OnlineOrderStatus::Cancelled->value)
            ->whereNotNull('online_orders.paid_at')->whereNull('online_orders.refunded_at');
    }

    /** @return HasMany<StockHoldEvent, $this> */
    public function holdEvents(): HasMany
    {
        return $this->hasMany(StockHoldEvent::class)->orderBy('id');
    }

    /**
     * Waiting orders that keep their goods: paid ones, and unpaid ones not yet expired.
     *
     * @param  Builder<OnlineOrder>  $query
     */
    public function scopeHoldingStock(Builder $query): void
    {
        $query->where('online_orders.status', OnlineOrderStatus::Pending->value)
            ->where(fn (Builder $w) => $w->whereNotNull('online_orders.paid_at')->orWhere('online_orders.expires_at', '>', now()));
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
