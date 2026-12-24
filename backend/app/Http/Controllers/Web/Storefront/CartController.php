<?php

namespace App\Http\Controllers\Web\Storefront;

use App\Actions\Storefront\PlaceOnlineOrder;
use App\Enums\Fulfilment;
use App\Enums\OnlineOrderStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\PlaceOrderRequest;
use App\Models\DeliveryArea;
use App\Models\OnlineOrder;
use App\Models\Store;
use App\Storefront\Catalog;
use App\Storefront\VietQr;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** The cart lives in the session as variant id => quantity; names and prices are always read fresh. */
class CartController extends Controller
{
    public function __construct(private readonly Catalog $catalog) {}

    public function show(Request $request): View
    {
        $cart = $this->cart($request);
        $variants = $this->catalog->variants($this->store($request), array_keys($cart));
        // Whatever stopped being sold leaves the cart.
        $cart = array_intersect_key($cart, $variants->all());
        $request->session()->put('cart', $cart);
        $request->session()->put('order_uuid', $request->session()->get('order_uuid') ?? (string) Str::uuid());
        view()->share('cartCount', array_sum($cart));

        $total = (int) collect($cart)->map(fn (int $q, int $id) => $variants[$id]->price * $q)->sum();

        $store = $this->store($request);
        $areas = DeliveryArea::query()->where('company_id', $store->company_id)->where('is_active', true)->orderBy('name')->get();

        return view('web.shop.cart', [
            'areas' => $areas->map(fn (DeliveryArea $a) => [
                'id' => $a->id, 'name' => $a->name, 'fee' => PlaceOnlineOrder::deliveryFee(Fulfilment::Delivery, $total, $a->fee),
            ]),
            'cart' => $cart,
            'variants' => $variants,
            'left' => $this->catalog->available($this->store($request), $variants),
            'total' => $total,
            'deliveryFee' => PlaceOnlineOrder::deliveryFee(Fulfilment::Delivery, $total),
            'transfer' => VietQr::configured(),
            'uuid' => $request->session()->get('order_uuid'),
        ]);
    }

    public function add(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'variant' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.config('storefront.max_quantity')],
        ]);
        $cart = $this->cart($request);
        $id = (int) $data['variant'];

        return $this->save($request, $cart, $id, ($cart[$id] ?? 0) + (int) $data['quantity'], back()->with('status', __('Added to cart.')));
    }

    public function update(Request $request, int $variant): RedirectResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:'.config('storefront.max_quantity')]]);
        $cart = $this->cart($request);

        return $this->save($request, $cart, $variant, (int) $data['quantity'], redirect()->route('shop.cart'));
    }

    public function order(PlaceOrderRequest $request, PlaceOnlineOrder $place): RedirectResponse
    {
        // A second submit of the same form arrives with an empty cart: show the order it already made.
        $data = $request->validated();
        $order = OnlineOrder::query()->where('uuid', $data['uuid'])->first()
            ?? $place->execute($this->store($request), $data, $this->cart($request));

        $request->session()->forget(['cart', 'order_uuid']);

        return redirect()->route('shop.order', $order->uuid);
    }

    public function confirmation(Request $request, string $uuid): View
    {
        $order = OnlineOrder::query()->with('items')->where('store_id', $this->store($request)->id)->where('uuid', $uuid)->firstOrFail();

        $awaitingTransfer = $order->payment_method === PaymentMethod::BankTransfer && $order->paid_at === null
            && $order->status === OnlineOrderStatus::Pending && $order->holdsStock() && VietQr::configured();

        return view('web.shop.order', [
            'order' => $order,
            'qr' => $awaitingTransfer ? VietQr::image($order->amountDue(), str_replace('-', '', (string) $order->code)) : null,
        ]);
    }

    /** @param  array<int, int>  $cart */
    private function save(Request $request, array $cart, int $id, int $quantity, RedirectResponse $next): RedirectResponse
    {
        if ($quantity <= 0) {
            unset($cart[$id]);
            $request->session()->put('cart', $cart);

            return $next;
        }
        $store = $this->store($request);
        $variants = $this->catalog->variants($store, [$id]);
        abort_unless($variants->has($id), 404);
        $left = $this->catalog->available($store, $variants)[$id];
        $max = min(config('storefront.max_quantity'), $left ?? config('storefront.max_quantity'));
        if ($quantity > $max || (! isset($cart[$id]) && count($cart) >= config('storefront.max_lines'))) {
            return back()->withErrors(['cart' => __('Only :count available.', ['count' => $max])]);
        }
        $cart[$id] = $quantity;
        $request->session()->put('cart', $cart);

        return $next;
    }

    /** @return array<int, int> */
    private function cart(Request $request): array
    {
        return $request->session()->get('cart', []);
    }

    private function store(Request $request): Store
    {
        /** @var Store $store */
        $store = $request->attributes->get('shop');

        return $store;
    }
}
