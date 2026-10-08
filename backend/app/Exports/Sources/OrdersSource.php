<?php

namespace App\Exports\Sources;

use App\Exports\ExportSource;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Store;
use App\Reports\ReportPeriod;
use Carbon\CarbonImmutable;

/** Every order (completed and cancelled) created in the period; money in whole VND, VAT included. */
class OrdersSource implements ExportSource
{
    public function headers(): array
    {
        return [
            'code', 'created_at', 'status', 'customer', 'cashier', 'items', 'gross_total', 'line_discount_total',
            'order_discount', 'total', 'vat_total', 'paid_total', 'change_due', 'payment_methods', 'cancelled_at', 'cancel_reason',
        ];
    }

    public function rows(Store $store, ?ReportPeriod $period): iterable
    {
        $tz = ReportPeriod::timezone();
        $local = fn (?\DateTimeInterface $at) => $at === null ? null : CarbonImmutable::instance($at)->setTimezone($tz)->format('Y-m-d H:i:s');

        $query = Order::query()
            ->where('store_id', $store->id)
            ->when($period !== null, fn ($q) => $q
                ->where('created_at', '>=', $period?->startUtc())
                ->where('created_at', '<', $period?->endExclusiveUtc()))
            ->with(['customer', 'cashier:id,name', 'payments'])
            ->withCount('items');

        foreach ($query->lazyById(500) as $order) {
            yield [
                $order->code,
                $local($order->created_at),
                $order->status->value,
                $order->customer->name ?? null,
                $order->cashier->name,
                (int) $order->items_count,
                $order->gross_total,
                $order->line_discount_total,
                $order->order_discount,
                $order->total,
                $order->vat_total,
                $order->paid_total,
                $order->change_due,
                $order->payments->map(fn (Payment $p) => $p->method->value)->unique()->implode('+'),
                $local($order->cancelled_at),
                $order->cancel_reason,
            ];
        }
    }
}
