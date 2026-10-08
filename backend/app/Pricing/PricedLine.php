<?php

namespace App\Pricing;

final class PricedLine
{
    public function __construct(
        public readonly int $gross,
        public readonly int $lineDiscount,
        public readonly int $net,
        public readonly int $orderDiscountShare,
        public readonly int $total,
        public readonly int $vat,
    ) {}

    /** @return array<string, int> */
    public function toArray(): array
    {
        return [
            'gross' => $this->gross,
            'line_discount' => $this->lineDiscount,
            'net' => $this->net,
            'order_discount_share' => $this->orderDiscountShare,
            'total' => $this->total,
            'vat' => $this->vat,
        ];
    }
}
