import 'dart:convert';
import 'dart:io';
import 'dart:math';

import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/utils/money.dart';
import 'package:mobile/features/pos/domain/pricing.dart';

/// Same vectors as backend/tests/Unit/PriceCalculatorTest.php (ADR-019).
void main() {
  final data =
      jsonDecode(File('../docs/pricing-test-vectors.json').readAsStringSync())
          as Map<String, dynamic>;

  group('shared pricing vectors', () {
    for (final c in (data['cases'] as List).cast<Map<String, dynamic>>()) {
      test(c['name'] as String, () {
        final lines = [
          for (final l in (c['lines'] as List).cast<Map<String, dynamic>>())
            PricingLine(
              unitPrice: l['unit_price'] as int,
              quantity: l['quantity'] as int,
              vatRate: l['vat_rate'] as int,
              discount: Discount.fromJson(
                l['discount'] as Map<String, dynamic>?,
              ),
            ),
        ];
        final result = const PricingCalculator().calculate(
          lines,
          orderDiscount: Discount.fromJson(
            c['order_discount'] as Map<String, dynamic>?,
          ),
        );
        expect(result.toJson(), c['expected']);
      });
    }
  });

  test('roundHalfUp', () {
    expect(roundHalfUp(125, 10), 13);
    expect(roundHalfUp(124, 10), 12);
    expect(roundHalfUp(3, 2), 2);
  });

  test('random carts keep invariants', () {
    for (var seed = 1; seed <= 200; seed++) {
      final r = Random(seed);
      final lines = [
        for (var i = 0; i < r.nextInt(6) + 1; i++)
          PricingLine(
            unitPrice: r.nextInt(501) * 100,
            quantity: r.nextInt(9) + 1,
            vatRate: const [0, 5, 8, 10][r.nextInt(4)],
            discount: switch (r.nextInt(3)) {
              0 => null,
              1 => Discount.percent(r.nextInt(101)),
              _ => Discount.amount(r.nextInt(60001)),
            },
          ),
      ];
      final res = const PricingCalculator().calculate(
        lines,
        orderDiscount: r.nextBool()
            ? Discount.percent(r.nextInt(101))
            : Discount.amount(r.nextInt(200001)),
      );
      expect(res.total, greaterThanOrEqualTo(0));
      expect(
        res.lines.fold(0, (a, l) => a + l.orderDiscountShare),
        res.orderDiscount,
      );
      expect(res.lines.fold(0, (a, l) => a + l.total), res.total);
      for (final l in res.lines) {
        expect(l.vat, lessThanOrEqualTo(l.total));
      }
    }
  });

  test('cashier limit compares fixed amounts as a percentage', () {
    expect(discountExceedsLimit(1000, 10000, 10), isFalse);
    expect(discountExceedsLimit(1001, 10000, 10), isTrue);
    expect(discountExceedsLimit(0, 0, 10), isFalse);
    expect(discountExceedsLimit(1, 0, 10), isTrue);
  });
}
