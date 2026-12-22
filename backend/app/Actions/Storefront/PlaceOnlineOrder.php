<?php

namespace App\Actions\Storefront;

use App\Enums\OnlineOrderStatus;
use App\Events\OnlineOrderPlaced;
use App\Models\OnlineOrder;
use App\Models\Store;
use App\Storefront\Catalog;
use App\Support\Phone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Takes a web order. Prices come from the server, stock is checked but not reserved (it moves when staff
 * complete the order), and a form sent twice (same uuid) creates one order.
 */
class PlaceOnlineOrder
{
    public function __construct(private readonly Catalog $catalog) {}

    /**
     * @param  array{uuid: string, name: string, phone: string, address?: string|null, note?: string|null}  $data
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

        $variants = $this->catalog->variants($store, array_keys($cart));
        $available = $this->catalog->available($store, $variants);
        foreach ($cart as $id => $quantity) {
            if (! $variants->has($id) || ($available[$id] !== null && $quantity > $available[$id])) {
                throw ValidationException::withMessages(['cart' => __('Some items are no longer available in that quantity. Please check your cart.')]);
            }
        }

        try {
            return DB::transaction(function () use ($store, $data, $cart, $variants, $phone) {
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
                    'total' => collect($cart)->map(fn (int $q, int $id) => $variants[$id]->price * $q)->sum(),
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

                OnlineOrderPlaced::dispatch($order);

                return $order;
            });
        } catch (UniqueConstraintViolationException $e) {
            return OnlineOrder::query()->where('uuid', $data['uuid'])->first() ?? throw $e;
        }
    }
}
