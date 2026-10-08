import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/orders/domain/order.dart';
import 'package:mobile/features/pos/domain/payment_plan.dart';

PaymentInput cash(int a) => PaymentInput(method: PaymentMethod.cash, amount: a);
PaymentInput card(int a) => PaymentInput(method: PaymentMethod.card, amount: a);
PaymentInput transfer(int a) =>
    PaymentInput(method: PaymentMethod.bankTransfer, amount: a);

void main() {
  group('PaymentPlan mirrors the server rules (ADR-020)', () {
    test('cash may be over-tendered; the excess is change', () {
      final p = PaymentPlan.of(80000, [cash(100000)]);
      expect(p.isValid, isTrue);
      expect(p.change, 20000);
      expect(p.remaining, 0);
    });

    test('split card + cash', () {
      final p = PaymentPlan.of(80000, [card(50000), cash(50000)]);
      expect(p.isValid, isTrue);
      expect(p.change, 20000);
    });

    test('exact non-cash payments', () {
      expect(
        PaymentPlan.of(80000, [card(30000), transfer(50000)]).isValid,
        isTrue,
      );
    });

    test('errors', () {
      expect(
        PaymentPlan.of(80000, [card(90000)]).error,
        'Card and bank transfer payments cannot exceed the total.',
      );
      expect(
        PaymentPlan.of(80000, [card(30000), cash(10000)]).error,
        'Payments do not cover the total.',
      );
      expect(
        PaymentPlan.of(80000, [card(30000), cash(10000)]).remaining,
        40000,
      );
      expect(
        PaymentPlan.of(80000, [cash(50000), cash(50000)]).error,
        'Use a single cash payment.',
      );
      expect(
        PaymentPlan.of(80000, [card(80000), cash(1000)]).error,
        'No cash is due: remove the cash payment.',
      );
      expect(PaymentPlan.of(80000, []).error, 'Add a payment.');
      expect(
        PaymentPlan.of(80000, [cash(0)]).error,
        'Enter an amount for every payment.',
      );
    });

    test('a zero total takes no payment', () {
      expect(PaymentPlan.of(0, []).isValid, isTrue);
      expect(PaymentPlan.of(0, [cash(1000)]).isValid, isFalse);
    });
  });

  test('cash suggestions: exact then round notes above', () {
    expect(cashSuggestions(32000), [32000, 40000, 50000, 100000, 200000]);
    expect(cashSuggestions(50000), [50000, 100000, 200000, 500000]);
    expect(cashSuggestions(0), isEmpty);
  });
}
