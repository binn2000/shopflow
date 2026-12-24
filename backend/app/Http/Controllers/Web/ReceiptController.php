<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * Printable receipt of an order for the admin panel (signed-in web session). Same rule as viewing
 * the order: orders.view in the order's store, another company's order → 404.
 */
class ReceiptController extends Controller
{
    public function show(Order $order): View
    {
        Gate::authorize('view', $order);
        $order->load(['store', 'customer', 'cashier:id,name', 'items', 'payments', 'returns', 'onlineOrder']);

        return view('receipts.order', ['order' => $order]);
    }
}
