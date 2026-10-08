<?php

namespace App\Enums;

/**
 * ADR-021: Draft (lines editable) → Ordered (sent to the supplier, lines locked)
 * → PartiallyReceived → Received. Cancelled = nothing received; Closed = partially received and
 * the rest is no longer expected. Received / Cancelled / Closed are terminal.
 */
enum PurchaseOrderStatus: string
{
    case Draft = 'draft';
    case Ordered = 'ordered';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Cancelled = 'cancelled';
    case Closed = 'closed';

    public function canReceive(): bool
    {
        return $this === self::Ordered || $this === self::PartiallyReceived;
    }
}
