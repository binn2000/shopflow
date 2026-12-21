import '../../../l10n/app_localizations.dart';
import '../../orders/domain/order.dart';

/// Why a set of payments cannot be submitted. The screen turns it into text in the active language.
enum PaymentIssue {
  nothingToPay('Nothing to pay: the total is 0.'),
  addPayment('Add a payment.'),
  enterAmount('Enter an amount for every payment.'),
  singleCash('Use a single cash payment.'),
  nonCashTooHigh('Card and bank transfer payments cannot exceed the total.'),
  notCovered('Payments do not cover the total.'),
  noCashDue('No cash is due: remove the cash payment.');

  const PaymentIssue(this.english);

  /// The English wording, kept for logs and tests.
  final String english;

  String message(AppLocalizations l) => switch (this) {
    nothingToPay => l.paymentIssueNothingToPay,
    addPayment => l.paymentIssueAddPayment,
    enterAmount => l.paymentIssueEnterAmount,
    singleCash => l.paymentIssueSingleCash,
    nonCashTooHigh => l.paymentIssueNonCashTooHigh,
    notCovered => l.paymentIssueNotCovered,
    noCashDue => l.paymentIssueNoCashDue,
  };
}

/// Client-side check of the payments against the total, mirroring the server
/// rules (ADR-020) so the cashier sees problems before submitting:
/// card / transfer ≤ total, at most one cash payment, cash may exceed what is
/// left to pay (the excess is change). The server checks again.
class PaymentPlan {
  const PaymentPlan._({
    required this.total,
    required this.paid,
    required this.change,
    required this.issue,
  });

  factory PaymentPlan.of(int total, List<PaymentInput> payments) {
    final cash = payments.where((p) => p.method == PaymentMethod.cash).toList();
    final nonCash = payments
        .where((p) => p.method != PaymentMethod.cash)
        .fold(0, (a, p) => a + p.amount);
    final cashTendered = cash.fold(0, (a, p) => a + p.amount);
    final paid = nonCash + cashTendered;
    final due = total - nonCash;

    PaymentIssue? error;
    if (total == 0) {
      if (payments.isNotEmpty) error = PaymentIssue.nothingToPay;
    } else if (payments.isEmpty) {
      error = PaymentIssue.addPayment;
    } else if (payments.any((p) => p.amount <= 0)) {
      error = PaymentIssue.enterAmount;
    } else if (cash.length > 1) {
      error = PaymentIssue.singleCash;
    } else if (nonCash > total) {
      error = PaymentIssue.nonCashTooHigh;
    } else if (cashTendered < due) {
      error = PaymentIssue.notCovered;
    } else if (cash.isNotEmpty && due == 0) {
      error = PaymentIssue.noCashDue;
    }

    return PaymentPlan._(
      total: total,
      paid: paid,
      change: error == null && cash.isNotEmpty ? cashTendered - due : 0,
      issue: error,
    );
  }

  final int total;
  final int paid;
  final int change;
  final PaymentIssue? issue;

  /// English text of the issue (tests, logs). The UI uses [issue] with the active language.
  String? get error => issue?.english;

  bool get isValid => issue == null;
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
