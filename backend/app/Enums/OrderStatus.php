<?php

namespace App\Enums;

/**
 * ADR-020: an order is created Completed by checkout (paid, stock taken); Cancelled is terminal
 * (stock returned, payments refunded).
 */
enum OrderStatus: string
{
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
