<?php

namespace App\Enums;

enum OnlineOrderStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting',
            self::Completed => 'Sold',
            self::Cancelled => 'Cancelled',
        };
    }
}
