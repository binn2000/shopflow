<?php

namespace Tests\Unit;

use App\Pricing\Discount;
use App\Pricing\PriceCalculator;
use App\Pricing\PricingLine;
use App\Support\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the shared vectors in docs/pricing-test-vectors.json (also used by the Flutter tests).
 */
class PriceCalculatorTest extends TestCase
{
    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function vectors(): array
    {
        $file = dirname(__DIR__, 3).'/docs/pricing-test-vectors.json';
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

        $cases = [];
        foreach ($data['cases'] as $case) {
            $cases[$case['name']] = [$case];
        }

        return $cases;
    }

    /**
     * @param  array<string, mixed>  $case
     */
    #[DataProvider('vectors')]
    public function test_matches_shared_vector(array $case): void
    {
        $lines = array_map(fn (array $l) => new PricingLine(
            $l['unit_price'], $l['quantity'], $l['vat_rate'], Discount::fromArray($l['discount'] ?? null),
        ), $case['lines']);

        $result = (new PriceCalculator)->calculate($lines, Discount::fromArray($case['order_discount'] ?? null));

        $this->assertSame($case['expected'], $result->toArray());
    }

    public function test_round_half_up(): void
    {
        $this->assertSame(13, Money::roundHalfUp(125, 10));  // 12.5
        $this->assertSame(12, Money::roundHalfUp(124, 10));  // 12.4
        $this->assertSame(2, Money::roundHalfUp(3, 2));      // 1.5
        $this->assertSame(0, Money::roundHalfUp(0, 7));
    }

    public function test_totals_are_never_negative_and_shares_add_up(): void
    {
        for ($seed = 1; $seed <= 200; $seed++) {
            mt_srand($seed);
            $lines = [];
            for ($i = 0; $i < mt_rand(1, 6); $i++) {
                $d = mt_rand(0, 2);
                $lines[] = new PricingLine(mt_rand(0, 500) * 100, mt_rand(1, 9), [0, 5, 8, 10][mt_rand(0, 3)],
                    $d === 0 ? null : ($d === 1 ? new Discount('percent', mt_rand(0, 100)) : new Discount('amount', mt_rand(0, 60000))));
            }
            $order = mt_rand(0, 1) ? new Discount('percent', mt_rand(0, 100)) : new Discount('amount', mt_rand(0, 200000));
            $r = (new PriceCalculator)->calculate($lines, $order);

            $this->assertGreaterThanOrEqual(0, $r->total);
            $this->assertSame($r->orderDiscount, array_sum(array_map(fn ($l) => $l->orderDiscountShare, $r->lines)));
            $this->assertSame($r->total, array_sum(array_map(fn ($l) => $l->total, $r->lines)));
            foreach ($r->lines as $l) {
                $this->assertGreaterThanOrEqual(0, $l->total);
                $this->assertLessThanOrEqual($l->total, $l->vat);
            }
        }
    }
}
