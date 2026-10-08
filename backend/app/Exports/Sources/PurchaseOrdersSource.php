<?php

namespace App\Exports\Sources;

use App\Exports\ExportSource;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Reports\ReportPeriod;
use Carbon\CarbonImmutable;

/** Purchase orders created in the period with how much of each has arrived. */
class PurchaseOrdersSource implements ExportSource
{
    public function headers(): array
    {
        return ['code', 'created_at', 'supplier', 'status', 'expected_at', 'items', 'quantity_ordered', 'quantity_received', 'total'];
    }

    public function rows(Store $store, ?ReportPeriod $period): iterable
    {
        $tz = ReportPeriod::timezone();

        $query = PurchaseOrder::query()
            ->where('store_id', $store->id)
            ->when($period !== null, fn ($q) => $q
                ->where('created_at', '>=', $period?->startUtc())
                ->where('created_at', '<', $period?->endExclusiveUtc()))
            ->with('supplier')
            ->withCount('items')
            ->withSum('items', 'quantity_ordered')
            ->withSum('items', 'quantity_received');

        foreach ($query->lazyById(500) as $order) {
            yield [
                $order->code,
                CarbonImmutable::instance($order->created_at)->setTimezone($tz)->format('Y-m-d H:i:s'),
                $order->supplier->name,
                $order->status->value,
                $order->expected_at?->toDateString(),
                (int) $order->items_count,
                (int) $order->getAttribute('items_sum_quantity_ordered'),
                (int) $order->getAttribute('items_sum_quantity_received'),
                $order->total,
            ];
        }
    }
}
