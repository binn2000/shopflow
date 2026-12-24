<?php

namespace App\Actions\Storefront;

use App\Enums\Fulfilment;
use App\Enums\OnlineOrderStatus;
use App\Enums\PaymentMethod;
use App\Events\OnlineOrderPlaced;
use App\Models\DeliveryArea;
use App\Models\OnlineOrder;
use App\Models\Store;
use App\Services\InventoryService;
use App\Storefront\Catalog;
use App\Storefront\CustomerMail;
use App\Storefront\HoldJournal;
use App\Storefront\Reservations;
use App\Storefront\VietQr;
use App\Support\Phone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Takes a web order. Prices and the delivery fee come from the server. The goods are held for 24 hours (they
 * leave stock when staff complete the order), and a form sent twice (same uuid) creates one order.
 */
class PlaceOnlineOrder
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly InventoryService $inventory,
        private readonly Reservations $reservations,
        private readonly HoldJournal $journal,
    ) {}

    /**
     * @param  array{uuid: string, name: string, phone: string, address?: string|null, note?: string|null, email?: string|null, area_id?: int|string|null, fulfilment?: string|null, payment_method?: string|null}  $data
     * @param  array<int, int>  $cart  variant id => quantity
     *
     * @throws ValidationException
     */
    public function execute(Store $store, array $data, array $cart): OnlineOrder
    {
        if ($existing = OnlineOrder::query()->where('uuid', $data['uuid'])->first()) {
            return $existing;
        }
        if ($cart === [] || count($cart) > config('storefront.max_lines')) {
            throw ValidationException::withMessages(['cart' => __('Your cart is empty.')]);
        }

        $phone = Phone::normalize($data['phone']);
        if ($phone === null || ! Phone::isValid($phone)) {
            throw ValidationException::withMessages(['phone' => __('The phone number is not valid.')]);
        }
        $pending = OnlineOrder::query()->where('company_id', $store->company_id)->where('phone', $phone)->where('status', OnlineOrderStatus::Pending)->count();
        if ($pending >= config('storefront.max_pending_per_phone')) {
            throw ValidationException::withMessages(['phone' => __('This phone number already has orders waiting. We will call you.')]);
        }

        $fulfilment = Fulfilment::from($data['fulfilment'] ?? Fulfilment::Pickup->value);
        $method = PaymentMethod::from($data['payment_method'] ?? PaymentMethod::Cash->value);
        if ($method !== PaymentMethod::Cash && ($method !== PaymentMethod::BankTransfer || ! VietQr::configured())) {
            throw ValidationException::withMessages(['payment_method' => __('This payment method is not available.')]);
        }
        $area = $fulfilment === Fulfilment::Delivery ? $this->area($store, $data['area_id'] ?? null) : null;
        $variants = $this->catalog->variants($store, array_keys($cart));
        if (array_diff(array_keys($cart), $variants->keys()->all()) !== []) {
            $this->unavailable();
        }

        try {
            $order = DB::transaction(function () use ($store, $data, $cart, $variants, $phone, $fulfilment, $method, $area) {
                // The stock rows stay locked until the order is saved, so two buyers cannot hold the same goods.
                $ids = array_keys($cart);
                $stock = $this->inventory->lockedQuantities($store, $ids);
                $held = $this->reservations->held($store->id, $ids);
                foreach ($cart as $id => $quantity) {
                    if ($stock->has($id) && $quantity > $stock[$id] - ($held[$id] ?? 0)) {
                        $this->unavailable();
                    }
                }

                $total = (int) collect($cart)->map(fn (int $q, int $id) => $variants[$id]->price * $q)->sum();
                $order = new OnlineOrder;
                $order->forceFill([
                    'company_id' => $store->company_id,
                    'store_id' => $store->id,
                    'uuid' => $data['uuid'],
                    'status' => OnlineOrderStatus::Pending,
                    'customer_name' => trim($data['name']),
                    'phone' => $phone,
                    'address' => $data['address'] ?? null,
                    'note' => $data['note'] ?? null,
                    'total' => $total,
                    'fulfilment' => $fulfilment,
                    'delivery_fee' => self::deliveryFee($fulfilment, $total, $area?->fee),
                    'delivery_area' => $area?->name,
                    'payment_method' => $method,
                    'email' => isset($data['email']) ? mb_strtolower(trim($data['email'])) : null,
                    'locale' => app()->getLocale(),
                    'expires_at' => now()->addHours((int) config('storefront.reservation_hours')),
                ])->save();
                $order->forceFill(['code' => 'WEB-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT)])->save();

                foreach ($cart as $id => $quantity) {
                    $variant = $variants[$id];
                    $order->items()->forceCreate([
                        'product_variant_id' => $id,
                        'product_name' => $variant->product->name,
                        'variant_name' => $variant->name,
                        'unit_price' => $variant->price,
                        'vat_rate' => $variant->product->vat_rate,
                        'quantity' => $quantity,
                        'total' => $variant->price * $quantity,
                    ]);
                }

                $this->journal->held($order);
                CustomerMail::send($order, 'placed');

                return $order;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $e) {
            return OnlineOrder::query()->where('uuid', $data['uuid'])->first() ?? throw $e;
        }

        // The order is saved: failing to tell the managers must not show the buyer an error.
        rescue(fn () => OnlineOrderPlaced::dispatch($order));

        return $order;
    }

    /** The area's fee, or the single configured fee when the company has no areas; free from the threshold. */
    public static function deliveryFee(Fulfilment $fulfilment, int $total, ?int $areaFee = null): int
    {
        return $fulfilment === Fulfilment::Delivery && $total < config('storefront.free_delivery_from')
            ? $areaFee ?? (int) config('storefront.delivery_fee')
            : 0;
    }

    /** @throws ValidationException when the company delivers by area and none (or a wrong one) was chosen. */
    private function area(Store $store, mixed $id): ?DeliveryArea
    {
        $areas = DeliveryArea::query()->where('company_id', $store->company_id)->where('is_active', true)->get();
        if ($areas->isEmpty()) {
            return null;
        }

        return $areas->firstWhere('id', (int) $id)
            ?? throw ValidationException::withMessages(['area_id' => __('Choose a delivery area.')]);
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages(['cart' => __('Some items are no longer available in that quantity. Please check your cart.')]);
    }
}
