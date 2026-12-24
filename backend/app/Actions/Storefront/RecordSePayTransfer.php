<?php

namespace App\Actions\Storefront;

use App\Enums\OnlineOrderStatus;
use App\Enums\PaymentMethod;
use App\Events\ManagementActivity;
use App\Models\OnlineOrder;
use App\Models\PaymentEvent;
use App\Models\Store;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Money reported on the shop's bank account (SePay webhook). A transfer naming a waiting web order with at
 * least the amount due confirms it; anything else is recorded and the managers are told to look. Each bank
 * transaction is handled once, however often it is sent.
 */
class RecordSePayTransfer
{
    public function __construct(private readonly ConfirmOnlinePayment $confirm) {}

    /** @return string what was done: confirmed, duplicate, ignored, unmatched, underpaid or not_waiting */
    public function execute(string $transactionId, string $account, int $amount, string $content): string
    {
        // Money going elsewhere, or another account of the same SePay user, is none of the shop's business.
        if (preg_replace('/\D/', '', $account) !== preg_replace('/\D/', '', (string) config('storefront.bank.account'))) {
            return 'ignored';
        }

        $store = Store::query()->find(config('storefront.store_id'));
        if ($store === null) {
            return 'ignored';
        }

        try {
            return DB::transaction(function () use ($store, $transactionId, $amount, $content) {
                // The unique row is claimed first: a repeat waits here and then fails as a duplicate.
                $event = new PaymentEvent;
                $event->forceFill([
                    'provider' => 'sepay', 'external_id' => $transactionId, 'amount' => $amount,
                    'content' => mb_substr($content, 0, 500), 'result' => 'received',
                ])->save();

                $order = $this->match($store, $content);
                $result = match (true) {
                    $order === null => 'unmatched',
                    $order->payment_method !== PaymentMethod::BankTransfer || $order->paid_at !== null
                        || $order->status === OnlineOrderStatus::Completed => 'not_waiting',
                    $amount < $order->amountDue() => 'underpaid',
                    default => 'confirmed',
                };
                if ($result === 'confirmed') {
                    $this->confirm->execute($order, null);
                }
                $event->forceFill(['online_order_id' => $order?->id, 'result' => $result])->save();
                if ($result !== 'confirmed') {
                    $this->tellManagers($store, $order, $amount, $content);
                }

                return $result;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }
    }

    /** The transfer note carries the order code, with or without the dash, possibly among other words. */
    private function match(Store $store, string $content): ?OnlineOrder
    {
        if (! preg_match('/WEB[\s-]?(\d{6,})/i', $content, $found)) {
            return null;
        }

        return OnlineOrder::query()->where('store_id', $store->id)->where('code', "WEB-{$found[1]}")->first();
    }

    private function tellManagers(Store $store, ?OnlineOrder $order, int $amount, string $content): void
    {
        ManagementActivity::dispatch(
            $store->company_id,
            $store->id,
            'payment_unmatched',
            'Bank transfer needs checking',
            'A transfer of :amount (":content") did not confirm any web order.',
            ['store_id' => $store->id, 'online_order_id' => $order?->id],
            ['amount' => Money::format($amount), 'content' => mb_substr($content, 0, 80)],
        );
    }
}
