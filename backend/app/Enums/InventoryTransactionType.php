<?php

namespace App\Enums;

/**
 * Why stock changed. The sign of quantity_change is enforced by direction().
 */
enum InventoryTransactionType: string
{
    case Purchase = 'purchase';           // TASK-020 receive purchase
    case Sale = 'sale';                   // TASK-017 checkout
    case SaleReturn = 'sale_return';      // refunds / cancellations
    case AdjustmentIn = 'adjustment_in';  // TASK-011 (incl. opening stock)
    case AdjustmentOut = 'adjustment_out';
    case TransferIn = 'transfer_in';      // TASK-012
    case TransferOut = 'transfer_out';
    case PurchaseReturn = 'purchase_return'; // goods sent back to the supplier

    /** +1 increases stock, -1 decreases it. */
    public function direction(): int
    {
        return match ($this) {
            self::Purchase, self::SaleReturn, self::AdjustmentIn, self::TransferIn => 1,
            self::Sale, self::AdjustmentOut, self::TransferOut, self::PurchaseReturn => -1,
        };
    }
}
