<?php

namespace App\Enums;

/** What an export contains (ADR-024). `stock` is a snapshot of now; the others cover a date range. */
enum ExportType: string
{
    case Orders = 'orders';
    case PurchaseOrders = 'purchase_orders';
    case Stock = 'stock';

    public function label(): string
    {
        return match ($this) {
            self::Orders => 'Orders',
            self::PurchaseOrders => 'Purchase orders',
            self::Stock => 'Stock',
        };
    }

    public function hasPeriod(): bool
    {
        return $this !== self::Stock;
    }
}
