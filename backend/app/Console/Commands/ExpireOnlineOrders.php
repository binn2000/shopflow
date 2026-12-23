<?php

namespace App\Console\Commands;

use App\Actions\Storefront\CancelOnlineOrder;
use App\Enums\OnlineOrderStatus;
use App\Models\OnlineOrder;
use App\Notifications\OnlineOrderOverdueNotification;
use App\Notifications\Recipients;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Cancels unpaid web orders whose 24 hours are over (their goods are already free by then). Paid orders are
 * never cancelled: once overdue, the store's managers are told, once.
 */
class ExpireOnlineOrders extends Command
{
    protected $signature = 'online-orders:expire';

    protected $description = 'Cancel expired unpaid web orders and report overdue paid ones';

    public function handle(CancelOnlineOrder $cancel): int
    {
        $count = 0;
        OnlineOrder::query()
            ->where('status', OnlineOrderStatus::Pending)
            ->whereNull('paid_at')
            ->where('expires_at', '<=', now())
            ->eachById(function (OnlineOrder $order) use ($cancel, &$count) {
                try {
                    $cancel->execute($order, null, __('Not confirmed in time.', [], $order->locale));
                    $count++;
                } catch (ConflictHttpException) {
                    // Handled by staff a moment ago.
                }
            });
        $overdue = 0;
        OnlineOrder::query()->overdue()->whereNull('overdue_notified_at')->with('store')
            ->eachById(function (OnlineOrder $order) use (&$overdue) {
                // Claim first: two runs cannot both notify.
                if (OnlineOrder::query()->whereKey($order->id)->whereNull('overdue_notified_at')->update(['overdue_notified_at' => now()]) === 0) {
                    return;
                }
                rescue(fn () => Notification::send(
                    Recipients::forStore($order->store, 'orders.review'),
                    new OnlineOrderOverdueNotification($order->store_id, $order->id, (string) $order->code, $order->store->name, $order->amountDue()),
                ));
                $overdue++;
            });

        $this->info("Expired {$count} web order(s), {$overdue} paid order(s) overdue.");

        return self::SUCCESS;
    }
}
