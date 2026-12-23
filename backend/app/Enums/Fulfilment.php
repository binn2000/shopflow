<?php

namespace App\Enums;

/** How a web order reaches the customer. */
enum Fulfilment: string
{
    case Pickup = 'pickup';
    case Delivery = 'delivery';

    public function label(): string
    {
        return match ($this) {
            self::Pickup => 'Pick up at the store',
            self::Delivery => 'Home delivery',
        };
    }
}
