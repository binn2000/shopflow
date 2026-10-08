<?php

namespace App\Enums;

/**
 * ADR-020: a sale may be split over several methods; only cash may be over-tendered (change).
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case Card = 'card';
}
