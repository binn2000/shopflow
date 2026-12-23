<?php

namespace App\Actions\Orders;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\InventoryTransactionType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Events\OrderCompleted;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\PriceChangedException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Pricing\Discount;
use App\Pricing\DiscountPolicy;
use App\Pricing\PriceCalculator;
use App\Pricing\PricingLine;
use App\Pricing\PricingResult;
use App\Services\InventoryService;
use App\Services\StockLine;
use App\Storefront\StockConflicts;
use App\Support\DiscountApproval;
use App\Support\OfflineClock;
use App\Support\Phone;
use App\Support\SaleFingerprint;
use App\Support\VerifiedDiscountApproval;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * POS checkout (TASK-015/016/017, ADR-020) — one all-or-nothing database transaction:
 *
 *   idempotency check → load sellable variants → server pricing (PriceCalculator, client totals are
 *   only compared) → discount limit / manager approval → payments → BEGIN → order + items + payments
 *   → InventoryService::move(sale) (row locks, 409 on shortage) → COMMIT → OrderCompleted.
 *
 * Idempotency: the app sends one key per sale and reuses it on retries. A key that already produced an
 * order returns that order (same cashier, store and body) instead of charging and taking stock again;
 * the unique index (company_id, idempotency_key) settles concurrent retries.
 *
 * Offline sales (ADR-035): the goods already left the shelf, so the sale is never refused for stock, price
 * changes or an item taken off sale since; the till's prices and clock are kept. What a manager should look
 * at is recorded as flags on the order (negative stock, price differs, item unavailable, clock skew).
 */
class Checkout
{
    public function __construct(
        private readonly PriceCalculator $calculator,
        private readonly InventoryService $inventory,
        private readonly StockConflicts $conflicts,
    ) {}

    /**
     * @param  array{
     *     lines: list<array{product_variant_id: int, quantity: int, discount?: array{type: string, value: int}|null}>,
     *     order_discount?: array{type: string, value: int}|null,
     *     customer_id?: int|null,
     *     new_customer?: array{name: string, phone: string}|null,
     *     payments?: list<array{method: string, amount: int, reference?: string|null}>,
     *     expected_total: int,
     *     note?: string|null,
     *     discount_approval_token?: string|null,
     * }  $data
     * @param  array<int, array{unit_price: int, vat_rate: int}>|null  $agreedPrices  what a web order promised (never from a request)
     *
     * @throws ValidationException|InsufficientStockException|PriceChangedException|ConflictHttpException
     */
    public function execute(Store $store, User $cashier, string $idempotencyKey, array $data, ?OfflineSale $offline = null, bool $retried = false, ?array $agreedPrices = null): CheckoutResult
    {
        // The offline extras (till clock, till prices) are not part of what makes two requests "the same sale": an
        // online attempt that timed out and is later queued offline under the same key must replay, not conflict.
        $requestHash = SaleFingerprint::request(self::withoutOfflineExtras($data));

        if ($existing = $this->replay($store, $cashier, $idempotencyKey, $requestHash)) {
            return new CheckoutResult($existing, replayed: true);
        }

        if (! $store->is_active) {
            throw ValidationException::withMessages(['store' => 'This store is inactive.']);
        }

        $lines = $data['lines'];
        $orderDiscountInput = $data['order_discount'] ?? null;
        $flags = [];
        $variants = $offline === null
            ? $this->sellableVariants($store, $lines)
            : $this->offlineVariants($store, $lines, $offline, $flags);
        $newCustomer = $data['new_customer'] ?? null;
        $customer = match (true) {
            $newCustomer !== null => null, // found or created inside the transaction
            $offline === null => $this->customer($store, $data['customer_id'] ?? null),
            default => $this->offlineCustomer($store, $data['customer_id'] ?? null, $flags),
        };

        $orderDiscount = Discount::fromArray($orderDiscountInput);
        // Prices the customer was already told: by the till while offline, or by the web shop.
        $promised = $offline->items ?? $agreedPrices;
        $pricing = $this->calculator->calculate(
            array_map(fn (array $l) => new PricingLine(
                $promised[$l['product_variant_id']]['unit_price'] ?? $variants[$l['product_variant_id']]->price,
                (int) $l['quantity'],
                $promised[$l['product_variant_id']]['vat_rate'] ?? $variants[$l['product_variant_id']]->product->vat_rate,
                Discount::fromArray($l['discount'] ?? null),
            ), $lines),
            $orderDiscount,
        );

        if ($pricing->total !== (int) $data['expected_total']) {
            throw new PriceChangedException((int) $data['expected_total'], $pricing);
        }

        [$approvedBy, $nonce] = $this->authoriseDiscounts(
            $store, $cashier, $idempotencyKey, $pricing,
            SaleFingerprint::cart($lines, $orderDiscountInput),
            $data['discount_approval_token'] ?? null,
        );

        $payments = $this->payments($data['payments'] ?? [], $pricing->total);
        if ($offline === null) {
            $this->assertDrawerOpen($store, $payments);
        }

        $received = CarbonImmutable::now();
        // For an online sale the till's time is "now": no skew, no flags, and none of it is stored.
        $clock = OfflineClock::assess($offline->soldAt ?? $received, $offline->sentAt ?? $received, $received);
        $flags = [...$flags, ...$clock['flags']];

        try {
            $order = DB::transaction(function () use ($promised, $newCustomer, $store, $cashier, $customer, $idempotencyKey, $requestHash, $data, $lines, $variants, $pricing, $orderDiscount, $approvedBy, $nonce, $payments, $offline, $clock, $received, $flags) {
                if ($newCustomer !== null) {
                    $customer = $this->newCustomer($store, $cashier, $newCustomer, $offline !== null, $flags);
                }
                $order = new Order;
                $order->forceFill([
                    'company_id' => $store->company_id,
                    'store_id' => $store->id,
                    'status' => OrderStatus::Completed,
                    'customer_id' => $customer?->id,
                    'cashier_id' => $cashier->id,
                    'gross_total' => $pricing->grossTotal,
                    'line_discount_total' => $pricing->lineDiscountTotal,
                    'subtotal' => $pricing->subtotal,
                    'order_discount_type' => $orderDiscount?->type,
                    'order_discount_value' => $orderDiscount?->value,
                    'order_discount' => $pricing->orderDiscount,
                    'total' => $pricing->total,
                    'vat_total' => $pricing->vatTotal,
                    'vat_breakdown' => (object) $pricing->vatByRate,
                    'paid_total' => $pricing->total,
                    'change_due' => array_sum(array_column($payments, 'change')),
                    'discount_approved_by' => $approvedBy,
                    'discount_approval_nonce' => $nonce,
                    'idempotency_key' => $idempotencyKey,
                    'request_hash' => $requestHash,
                    'note' => $data['note'] ?? null,
                    'is_offline' => $offline !== null,
                    'device_sold_at' => $offline?->soldAt,
                    'synced_at' => $offline === null ? null : $received,
                    'clock_skew_seconds' => $offline === null ? null : $clock['skew'],
                ]);
                if ($offline !== null) {
                    // Booked at the till's time (never in the future), so day totals and cash shifts follow when the customer paid.
                    $order->setCreatedAt($clock['at'])->setUpdatedAt($received);
                }
                $order->save();
                $order->forceFill(['code' => 'ORD-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT)])->save();

                foreach ($lines as $i => $line) {
                    $variant = $variants[$line['product_variant_id']];
                    $priced = $pricing->lines[$i];
                    $order->items()->forceCreate([
                        'product_variant_id' => $variant->id,
                        'product_name' => $variant->product->name,
                        'variant_name' => $variant->name,
                        'sku' => $variant->sku,
                        'unit_price' => $promised[$variant->id]['unit_price'] ?? $variant->price,
                        'cost_price' => $variant->cost_price,
                        'vat_rate' => $promised[$variant->id]['vat_rate'] ?? $variant->product->vat_rate,
                        'quantity' => (int) $line['quantity'],
                        'gross' => $priced->gross,
                        'discount_type' => $line['discount']['type'] ?? null,
                        'discount_value' => $line['discount']['value'] ?? null,
                        'line_discount' => $priced->lineDiscount,
                        'order_discount_share' => $priced->orderDiscountShare,
                        'total' => $priced->total,
                        'vat' => $priced->vat,
                    ]);
                }

                foreach ($payments as $payment) {
                    $order->payments()->forceCreate($payment + ['status' => PaymentStatus::Paid]);
                }

                if ($approvedBy !== null) {
                    $discounts = ['line_discount_total' => $pricing->lineDiscountTotal, 'order_discount' => $pricing->orderDiscount, 'subtotal' => $pricing->subtotal];
                    if ($nonce === null) {
                        Audit::record(AuditEvent::DiscountOverride, "{$cashier->name} gave a discount above the limit on {$order->code}", $order, $cashier, $store->id, context: $discounts);
                    } else {
                        $approver = User::query()->find($approvedBy);
                        Audit::record(
                            AuditEvent::DiscountApproved,
                            "Discount on {$order->code} approved by ".($approver->name ?? "user {$approvedBy}"),
                            $order,
                            $cashier,
                            $store->id,
                            context: $discounts + ['approver_id' => $approvedBy],
                        );
                    }
                }

                $transactions = $this->inventory->move(
                    $store,
                    InventoryTransactionType::Sale,
                    array_map(fn (array $l) => new StockLine((int) $l['product_variant_id'], (int) $l['quantity']), $lines),
                    $order,
                    $cashier,
                    allowNegative: $offline !== null,
                );

                if ($offline !== null) {
                    $negative = collect($transactions)->contains(fn ($t) => $t->quantity_after < 0);
                    $allFlags = array_values(array_unique([...$flags, ...($negative ? ['negative_stock'] : [])]));
                    $short = $this->conflicts->detect($store, array_map(fn ($t) => (int) $t->product_variant_id, $transactions), 'offline_oversold', $order->id);
                    $tookHeld = false;
                    foreach ($short as $conflict) {
                        // Above zero on the shelf means the sale ate into goods held for web buyers.
                        if (collect($transactions)->contains(fn ($t) => $t->product_variant_id === $conflict->product_variant_id && $t->quantity_after >= 0)) {
                            $conflict->forceFill(['type' => 'offline_took_held'])->save();
                            $tookHeld = true;
                        }
                    }
                    if ($tookHeld) {
                        $allFlags[] = 'held_stock_taken';
                    }
                    $review = $clock['review'] || $negative || $tookHeld || in_array('item_unavailable', $allFlags, true);
                    $order->forceFill(['review_flags' => $allFlags === [] ? null : $allFlags, 'needs_review' => $review])->save();
                    if ($review) {
                        Audit::record(AuditEvent::OfflineSaleReview, "Offline sale {$order->code} needs review: ".implode(', ', $allFlags), $order, $cashier, $store->id, context: ['flags' => $allFlags, 'clock_skew_seconds' => $clock['skew']]);
                    }
                }

                OrderCompleted::dispatch($order);

                return $order;
            });
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent request with the same key committed first: return its order.
            if ($existing = $this->replay($store, $cashier, $idempotencyKey, $requestHash)) {
                return new CheckoutResult($existing, replayed: true);
            }
            // Another till saved the same new phone number at the same moment: run again, it will be found.
            if ($newCustomer !== null && ! $retried && str_contains($e->getMessage(), 'customers_company_id_phone_unique')) {
                return $this->execute($store, $cashier, $idempotencyKey, $data, $offline, retried: true, agreedPrices: $agreedPrices);
            }
            if ($nonce !== null && Order::where('discount_approval_nonce', $nonce)->exists()) {
                throw ValidationException::withMessages(['discount_approval_token' => 'This approval was already used for another sale.']);
            }

            throw $e;
        }

        return new CheckoutResult($order, replayed: false);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function withoutOfflineExtras(array $data): array
    {
        unset($data['offline'], $data['sold_at'], $data['sent_at']);
        $data['lines'] = array_map(function (array $line) {
            unset($line['unit_price'], $line['vat_rate']);

            return $line;
        }, $data['lines']);

        return $data;
    }

    /**
     * The order an earlier request with this key created, if it is the same request.
     *
     * @throws ConflictHttpException when the key was used by another cashier/store or another body
     */
    private function replay(Store $store, User $cashier, string $key, string $requestHash): ?Order
    {
        $order = Order::query()
            ->where('company_id', $store->company_id)
            ->where('idempotency_key', $key)
            ->first();

        if ($order === null) {
            return null;
        }
        if ($order->store_id !== $store->id || $order->cashier_id !== $cashier->id || ! hash_equals($order->request_hash, $requestHash)) {
            throw new ConflictHttpException('This Idempotency-Key was already used for a different sale.');
        }

        return $order;
    }

    /**
     * Active variants of active, non-deleted products of the store's company (same rule as the POS
     * lookup). Errors are keyed like the request: lines.{i}.product_variant_id.
     *
     * @param  list<array{product_variant_id: int}>  $lines
     * @return Collection<int, ProductVariant> keyed by id
     *
     * @throws ValidationException
     */
    private function sellableVariants(Store $store, array $lines): Collection
    {
        $ids = array_map(fn (array $l) => (int) $l['product_variant_id'], $lines);
        $variants = ProductVariant::query()
            ->whereIn('id', $ids)
            ->where('company_id', $store->company_id)
            ->where('is_active', true)
            ->whereHas('product', fn (Builder $p) => $p->where('is_active', true))
            ->with('product')
            ->get()
            ->keyBy('id');

        $errors = [];
        foreach ($ids as $i => $id) {
            if (! $variants->has($id)) {
                $errors["lines.{$i}.product_variant_id"] = 'This item is not available for sale.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $variants;
    }

    /**
     * Offline: the variants must belong to the company, but a variant or product taken off sale (or deleted)
     * since the till last synced is still accepted — the customer already has the goods. Flagged.
     *
     * @param  list<array{product_variant_id: int}>  $lines
     * @param  list<string>  $flags
     * @return Collection<int, ProductVariant> keyed by id
     *
     * @throws ValidationException
     */
    private function offlineVariants(Store $store, array $lines, OfflineSale $offline, array &$flags): Collection
    {
        $ids = array_map(fn (array $l) => (int) $l['product_variant_id'], $lines);
        $variants = ProductVariant::query()
            ->withTrashed()
            ->whereIn('id', $ids)
            ->where('company_id', $store->company_id)
            ->with(['product' => fn ($q) => $q->withTrashed()])
            ->get()
            ->keyBy('id');

        $errors = [];
        foreach ($ids as $i => $id) {
            $variant = $variants->get($id);
            if ($variant === null) {
                $errors["lines.{$i}.product_variant_id"] = 'This item is not available for sale.';

                continue;
            }
            if (! $variant->is_active || $variant->trashed() || ! $variant->product->is_active || $variant->product->trashed()) {
                $flags[] = 'item_unavailable';
            }
            if ($variant->price !== $offline->items[$id]['unit_price'] || $variant->product->vat_rate !== $offline->items[$id]['vat_rate']) {
                $flags[] = 'price_changed';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $flags = array_values(array_unique($flags));

        return $variants;
    }

    /** @throws ValidationException */
    private function customer(Store $store, ?int $customerId): ?Customer
    {
        if ($customerId === null) {
            return null;
        }

        $customer = Customer::query()
            ->where('company_id', $store->company_id)
            ->where('is_active', true)
            ->find($customerId);

        if ($customer === null) {
            throw ValidationException::withMessages(['customer_id' => 'This customer does not exist or is inactive.']);
        }

        return $customer;
    }

    /**
     * Offline: the sale stands even if the customer was deactivated or removed meanwhile (ADR-035).
     *
     * @param  list<string>  $flags
     */
    private function offlineCustomer(Store $store, ?int $customerId, array &$flags): ?Customer
    {
        if ($customerId === null) {
            return null;
        }
        $customer = Customer::query()->withTrashed()->where('company_id', $store->company_id)->find($customerId);
        if ($customer === null || $customer->trashed() || ! $customer->is_active) {
            $flags[] = 'customer_unavailable';
        }

        return $customer;
    }

    /**
     * A customer typed in at the till without a connection (ADR-035). The phone number says who it is: a known
     * number reuses that customer, otherwise one is created together with the sale. An offline sale is never
     * refused over its customer; it is stored without one and flagged.
     *
     * @param  array{name: string, phone: string}  $input
     * @param  list<string>  $flags
     *
     * @throws ValidationException
     */
    private function newCustomer(Store $store, User $cashier, array $input, bool $offline, array &$flags): ?Customer
    {
        $refuse = function (string $message) use ($offline, &$flags): null {
            if (! $offline) {
                throw ValidationException::withMessages(['new_customer' => $message]);
            }
            $flags[] = 'customer_unavailable';

            return null;
        };

        $phone = Phone::normalize($input['phone']);
        if ($phone === null || ! Phone::isValid($phone)) {
            return $refuse('The phone number is not valid.');
        }
        $name = trim($input['name']);

        $customer = Customer::query()->withTrashed()->where('company_id', $store->company_id)->where('phone', $phone)->first();
        if ($customer !== null) {
            if ($customer->trashed() || ! $customer->is_active) {
                if (! $offline) {
                    return $refuse('This customer does not exist or is inactive.');
                }
                $flags[] = 'customer_unavailable';
            }
            if (mb_strtolower($customer->name) !== mb_strtolower($name)) {
                $flags[] = 'customer_matched';
            }

            return $customer;
        }

        if (! $cashier->can('customers.create')) {
            return $refuse('You may not add customers.');
        }
        $customer = new Customer(['name' => $name, 'phone' => $phone]);
        $customer->forceFill(['company_id' => $store->company_id])->save();

        return $customer;
    }

    /**
     * ADR-019: a discount above the cashier limit needs orders.discount_override — the seller's own,
     * or a manager approval token for exactly this sale that has not been used yet.
     *
     * @return array{0: int|null, 1: string|null} [approved by user id, approval nonce]
     *
     * @throws ValidationException
     */
    private function authoriseDiscounts(Store $store, User $cashier, string $saleKey, PricingResult $pricing, string $cartHash, ?string $token): array
    {
        $exceeds = DiscountPolicy::exceedsLimit($pricing->orderDiscount, $pricing->subtotal);
        foreach ($pricing->lines as $line) {
            $exceeds = $exceeds || DiscountPolicy::exceedsLimit($line->lineDiscount, $line->gross);
        }

        if (! $exceeds) {
            return [null, null];
        }
        if (DiscountPolicy::canOverride($cashier)) {
            return [$cashier->id, null];
        }

        $approval = DiscountApproval::verify($token, $store->company_id, $cashier->id, $store->id, $saleKey, $cartHash);
        if (! $approval instanceof VerifiedDiscountApproval) {
            throw ValidationException::withMessages([
                'discount_approval_token' => 'Discounts above '.DiscountPolicy::maxPercent().'% need a manager approval for this exact sale.',
            ]);
        }
        if (Order::where('discount_approval_nonce', $approval->nonce)->exists()) {
            throw ValidationException::withMessages(['discount_approval_token' => 'This approval was already used for another sale.']);
        }

        return [$approval->approver->id, $approval->nonce];
    }

    /**
     * Cash sales need an open cash shift when the store requires one (ADR-031), so no cash goes unrecorded.
     *
     * @param  list<array<string, mixed>>  $payments
     *
     * @throws ConflictHttpException
     */
    private function assertDrawerOpen(Store $store, array $payments): void
    {
        if (! config('pos.require_open_shift')) {
            return;
        }
        $takesCash = collect($payments)->contains(fn (array $p) => $p['method'] === PaymentMethod::Cash);
        if ($takesCash && ! DB::table('cash_shifts')->where('store_id', $store->id)->whereNull('closed_at')->exists()) {
            throw new ConflictHttpException('Open the cash drawer before taking cash.');
        }
    }

    /**
     * ADR-020: split payments allowed; card / bank transfer must not exceed what is left to pay;
     * at most one cash payment, which may be over-tendered — the excess is the change.
     *
     * @param  list<array{method: string, amount: int, reference?: string|null}>  $input
     * @return list<array{method: PaymentMethod, amount: int, tendered: int, change: int, reference: string|null}>
     *
     * @throws ValidationException
     */
    private function payments(array $input, int $total): array
    {
        if ($total === 0) {
            if ($input !== []) {
                throw ValidationException::withMessages(['payments' => 'Nothing to pay: the total is 0.']);
            }

            return [];
        }
        if ($input === []) {
            throw ValidationException::withMessages(['payments' => 'Add a payment.']);
        }

        $cash = array_values(array_filter($input, fn (array $p) => $p['method'] === PaymentMethod::Cash->value));
        if (count($cash) > 1) {
            throw ValidationException::withMessages(['payments' => 'Use a single cash payment.']);
        }

        $nonCash = 0;
        foreach ($input as $p) {
            $nonCash += $p['method'] === PaymentMethod::Cash->value ? 0 : (int) $p['amount'];
        }
        if ($nonCash > $total) {
            throw ValidationException::withMessages(['payments' => 'Card and bank transfer payments cannot exceed the total.']);
        }

        $cashTendered = (int) ($cash[0]['amount'] ?? 0);
        $due = $total - $nonCash;
        if ($cashTendered < $due) {
            throw ValidationException::withMessages(['payments' => 'Payments do not cover the total.']);
        }
        if ($cash !== [] && $due === 0) {
            throw ValidationException::withMessages(['payments' => 'No cash is due: remove the cash payment.']);
        }

        return array_map(function (array $p) use ($due, $cashTendered) {
            $isCash = $p['method'] === PaymentMethod::Cash->value;

            return [
                'method' => PaymentMethod::from($p['method']),
                'amount' => $isCash ? $due : (int) $p['amount'],
                'tendered' => (int) $p['amount'],
                'change' => $isCash ? $cashTendered - $due : 0,
                'reference' => $p['reference'] ?? null,
            ];
        }, $input);
    }
}
