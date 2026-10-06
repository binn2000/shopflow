<?php

namespace App\Enums;

enum StockAdjustmentReason: string
{
    case Opening = 'opening';  // initial stock when starting to use ShopFlow
    case Count = 'count';      // physical stock take
    case Damage = 'damage';
    case Loss = 'loss';        // theft, missing
    case Found = 'found';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Opening => 'Opening stock',
            self::Count => 'Stock count',
            self::Damage => 'Damaged',
            self::Loss => 'Lost / stolen',
            self::Found => 'Found',
            self::Other => 'Other',
        };
    }
}
