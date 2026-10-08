<?php

namespace App\Pricing;

/** Input line: VAT-inclusive unit price in VND (ADR-013/019). */
final class PricingLine
{
    public function __construct(
        public readonly int $unitPrice,
        public readonly int $quantity,
        public readonly int $vatRate,
        public readonly ?Discount $discount = null,
    ) {}
}
