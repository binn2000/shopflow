<?php

namespace App\Storefront;

use App\Mail\OnlineOrderMail;
use App\Models\OnlineOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** E-mails the customer, if they gave an address. A mail or queue failure never undoes the order. */
class CustomerMail
{
    public static function send(OnlineOrder $order, string $kind): void
    {
        if ($order->email === null) {
            return;
        }

        DB::afterCommit(fn () => rescue(fn () => Mail::to($order->email)->locale($order->locale)->queue(new OnlineOrderMail($order, $kind))));
    }
}
