<?php

namespace App\Actions\Orders;

use Carbon\CarbonImmutable;

/**
 * What a till sends in addition to a normal checkout when the sale was rung up offline (ADR-035):
 * the till's clock (when it sold and when it syncs) and the price and VAT rate the customer was shown for each variant.
 */
final class OfflineSale
{
    /**
     * @param  array<int, array{unit_price: int, vat_rate: int}>  $items  by variant id
     */
    public function __construct(
        public readonly CarbonImmutable $soldAt,
        public readonly CarbonImmutable $sentAt,
        public readonly array $items,
    ) {}
}
