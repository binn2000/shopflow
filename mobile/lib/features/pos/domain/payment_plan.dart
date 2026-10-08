import '../../orders/domain/order.dart';

/// Client-side check of the payments against the total, mirroring the server
/// rules (ADR-020) so the cashier sees problems before submitting:
/// card / transfer ≤ total, at most one cash payment, cash may exceed what is
/// left to pay (the excess is change). The server checks again.
class PaymentPlan {
  const PaymentPlan._({
    required this.total,
    required this.paid,
    required this.change,
    required this.error,
  });

  factory PaymentPlan.of(int total, List<PaymentInput> payments) {
    final cash = payments.where((p) => p.method == PaymentMethod.cash).toList();
    final nonCash = payments
        .where((p) => p.method != PaymentMethod.cash)
        .fold(0, (a, p) => a + p.amount);
    final cashTendered = cash.fold(0, (a, p) => a + p.amount);
    final paid = nonCash + cashTendered;
    final due = total - nonCash;

    String? error;
    if (total == 0) {
      if (payments.isNotEmpty) error = 'Nothing to pay: the total is 0.';
    } else if (payments.isEmpty) {
      error = 'Add a payment.';
    } else if (payments.any((p) => p.amount <= 0)) {
      error = 'Enter an amount for every payment.';
    } else if (cash.length > 1) {
      error = 'Use a single cash payment.';
    } else if (nonCash > total) {
      error = 'Card and bank transfer payments cannot exceed the total.';
    } else if (cashTendered < due) {
      error = 'Payments do not cover the total.';
    } else if (cash.isNotEmpty && due == 0) {
      error = 'No cash is due: remove the cash payment.';
    }

    return PaymentPlan._(
      total: total,
      paid: paid,
      change: error == null && cash.isNotEmpty ? cashTendered - due : 0,
      error: error,
    );
  }

  final int total;
  final int paid;
  final int change;
  final String? error;

  bool get isValid => error == null;
  int get remaining => paid >= total ? 0 : total - paid;
}

/// Quick cash amounts for [due]: exact, then the next round notes above it.
List<int> cashSuggestions(int due) {
  if (due <= 0) return const [];
  final out = <int>{due};
  for (final step in const [10000, 50000, 100000, 200000, 500000]) {
    final rounded = ((due + step - 1) ~/ step) * step;
    if (rounded > due) out.add(rounded);
  }
  return out.take(5).toList()..sort();
}
