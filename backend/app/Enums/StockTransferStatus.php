<?php

namespace App\Enums;

/**
 * ADR-018: InTransit → Received | Cancelled (terminal states).
 */
enum StockTransferStatus: string
{
    case InTransit = 'in_transit';
    case Received = 'received';
    case Cancelled = 'cancelled';
}
