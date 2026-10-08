<?php

namespace App\Pricing;

final class PricingResult
{
    /**
     * @param  list<PricedLine>  $lines
     * @param  array<int, int>  $vatByRate  rate => VAT amount, ascending. Cast to (object) when
     *                                      serialising to JSON (a lone rate 0 would become a list).
     */
    public function __construct(
        public readonly array $lines,
        public readonly int $grossTotal,
        public readonly int $lineDiscountTotal,
        public readonly int $subtotal,
        public readonly int $orderDiscount,
        public readonly int $total,
        public readonly int $vatTotal,
        public readonly array $vatByRate,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'lines' => array_map(fn (PricedLine $l) => $l->toArray(), $this->lines),
            'gross_total' => $this->grossTotal,
            'line_discount_total' => $this->lineDiscountTotal,
            'subtotal' => $this->subtotal,
            'order_discount' => $this->orderDiscount,
            'total' => $this->total,
            'vat_total' => $this->vatTotal,
            'vat_by_rate' => $this->vatByRate,
        ];
    }
}
