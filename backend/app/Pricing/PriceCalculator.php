<?php

namespace App\Pricing;

use App\Support\Money;

/**
 * ShopFlow pricing (ADR-019). Mirrored 1:1 by the Flutter PricingCalculator; both are tested
 * against docs/pricing-test-vectors.json.
 *
 * 1. line gross = unit price × quantity
 * 2. line discount (percent → roundHalfUp, amount → value), capped at the gross
 * 3. subtotal = Σ (gross − line discount)
 * 4. order discount on the subtotal, capped at the subtotal → total ≥ 0
 * 5. order discount allocated to lines by net (largest remainder) — needed for per-rate VAT
 * 6. VAT is included in prices: line VAT = roundHalfUp(line total × rate, 100 + rate)
 */
final class PriceCalculator
{
    /**
     * @param  list<PricingLine>  $lines
     */
    public function calculate(array $lines, ?Discount $orderDiscount = null): PricingResult
    {
        $gross = $lineDiscounts = $nets = [];
        foreach ($lines as $i => $line) {
            $gross[$i] = $line->unitPrice * $line->quantity;
            $lineDiscounts[$i] = $line->discount?->amountOf($gross[$i]) ?? 0;
            $nets[$i] = $gross[$i] - $lineDiscounts[$i];
        }

        $subtotal = array_sum($nets);
        $orderAmount = $orderDiscount?->amountOf($subtotal) ?? 0;
        $shares = $this->allocate($orderAmount, $nets, $subtotal);

        $priced = [];
        $vatByRate = [];
        foreach ($lines as $i => $line) {
            $total = $nets[$i] - $shares[$i];
            $vat = Money::roundHalfUp($total * $line->vatRate, 100 + $line->vatRate);
            $vatByRate[$line->vatRate] = ($vatByRate[$line->vatRate] ?? 0) + $vat;
            $priced[] = new PricedLine($gross[$i], $lineDiscounts[$i], $nets[$i], $shares[$i], $total, $vat);
        }
        ksort($vatByRate);

        return new PricingResult(
            lines: $priced,
            grossTotal: array_sum($gross),
            lineDiscountTotal: array_sum($lineDiscounts),
            subtotal: $subtotal,
            orderDiscount: $orderAmount,
            total: $subtotal - $orderAmount,
            vatTotal: array_sum(array_map(fn (PricedLine $l) => $l->vat, $priced)),
            vatByRate: $vatByRate,
        );
    }

    /**
     * Split $amount over lines proportionally to $weights; remainders go to the largest fractional
     * parts (ties → lower index) so the shares add up exactly to $amount.
     *
     * @param  array<int, int>  $weights
     * @return array<int, int>
     */
    private function allocate(int $amount, array $weights, int $sum): array
    {
        $shares = array_fill_keys(array_keys($weights), 0);
        if ($amount === 0 || $sum === 0) {
            return $shares;
        }

        $remainders = [];
        foreach ($weights as $i => $w) {
            $shares[$i] = intdiv($amount * $w, $sum);
            $remainders[$i] = ($amount * $w) % $sum;
        }

        $left = $amount - array_sum($shares);
        $order = array_keys($remainders);
        usort($order, fn ($a, $b) => [$remainders[$b], $a] <=> [$remainders[$a], $b]);
        foreach (array_slice($order, 0, $left) as $i) {
            $shares[$i]++;
        }

        return $shares;
    }
}
