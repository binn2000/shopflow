import 'dart:math' as math;

import '../../../core/utils/money.dart';

/// Line or order discount (ADR-019): whole percent 1–100 or fixed VND.
enum DiscountType { percent, amount }

class Discount {
  const Discount.percent(this.value) : type = DiscountType.percent;
  const Discount.amount(this.value) : type = DiscountType.amount;

  final DiscountType type;
  final int value;

  /// Amount taken off [base], never more than [base].
  int amountOf(int base) {
    final amount = type == DiscountType.percent
        ? roundHalfUp(base * value, 100)
        : value;
    return math.min(amount, base);
  }

  Map<String, dynamic> toJson() => {'type': type.name, 'value': value};

  static Discount? fromJson(Map<String, dynamic>? json) {
    if (json == null) return null;
    final v = json['value'] as int;
    return json['type'] == 'percent' ? Discount.percent(v) : Discount.amount(v);
  }
}

class PricingLine {
  const PricingLine({
    required this.unitPrice,
    required this.quantity,
    required this.vatRate,
    this.discount,
  });

  final int unitPrice; // VAT-inclusive VND
  final int quantity;
  final int vatRate; // whole percent
  final Discount? discount;
}

class PricedLine {
  const PricedLine({
    required this.gross,
    required this.lineDiscount,
    required this.net,
    required this.orderDiscountShare,
    required this.total,
    required this.vat,
  });

  final int gross;
  final int lineDiscount;
  final int net;
  final int orderDiscountShare;
  final int total;
  final int vat;

  Map<String, int> toJson() => {
    'gross': gross,
    'line_discount': lineDiscount,
    'net': net,
    'order_discount_share': orderDiscountShare,
    'total': total,
    'vat': vat,
  };
}

class PricingResult {
  const PricingResult({
    required this.lines,
    required this.grossTotal,
    required this.lineDiscountTotal,
    required this.subtotal,
    required this.orderDiscount,
    required this.total,
    required this.vatTotal,
    required this.vatByRate,
  });

  final List<PricedLine> lines;
  final int grossTotal;
  final int lineDiscountTotal;
  final int subtotal; // after line discounts
  final int orderDiscount;
  final int total;
  final int vatTotal; // included in total
  final Map<int, int> vatByRate;

  Map<String, dynamic> toJson() => {
    'lines': [for (final l in lines) l.toJson()],
    'gross_total': grossTotal,
    'line_discount_total': lineDiscountTotal,
    'subtotal': subtotal,
    'order_discount': orderDiscount,
    'total': total,
    'vat_total': vatTotal,
    'vat_by_rate': {for (final e in vatByRate.entries) '${e.key}': e.value},
  };
}

/// Mirror of App\Pricing\PriceCalculator (ADR-019). The server recalculates at
/// checkout; both implementations are tested against docs/pricing-test-vectors.json.
class PricingCalculator {
  const PricingCalculator();

  PricingResult calculate(List<PricingLine> lines, {Discount? orderDiscount}) {
    final gross = [for (final l in lines) l.unitPrice * l.quantity];
    final lineDiscounts = [
      for (var i = 0; i < lines.length; i++)
        lines[i].discount?.amountOf(gross[i]) ?? 0,
    ];
    final nets = [
      for (var i = 0; i < lines.length; i++) gross[i] - lineDiscounts[i],
    ];
    final subtotal = nets.fold(0, (a, b) => a + b);
    final orderAmount = orderDiscount?.amountOf(subtotal) ?? 0;
    final shares = _allocate(orderAmount, nets, subtotal);

    final priced = <PricedLine>[];
    final vatByRate = <int, int>{};
    for (var i = 0; i < lines.length; i++) {
      final total = nets[i] - shares[i];
      final rate = lines[i].vatRate;
      final vat = roundHalfUp(total * rate, 100 + rate);
      vatByRate[rate] = (vatByRate[rate] ?? 0) + vat;
      priced.add(
        PricedLine(
          gross: gross[i],
          lineDiscount: lineDiscounts[i],
          net: nets[i],
          orderDiscountShare: shares[i],
          total: total,
          vat: vat,
        ),
      );
    }
    final sortedVat = {
      for (final k in vatByRate.keys.toList()..sort()) k: vatByRate[k]!,
    };

    return PricingResult(
      lines: priced,
      grossTotal: gross.fold(0, (a, b) => a + b),
      lineDiscountTotal: lineDiscounts.fold(0, (a, b) => a + b),
      subtotal: subtotal,
      orderDiscount: orderAmount,
      total: subtotal - orderAmount,
      vatTotal: priced.fold(0, (a, l) => a + l.vat),
      vatByRate: sortedVat,
    );
  }

  /// Proportional split with largest remainders (ties → lower index).
  List<int> _allocate(int amount, List<int> weights, int sum) {
    final shares = List<int>.filled(weights.length, 0);
    if (amount == 0 || sum == 0) return shares;
    final remainders = <int>[];
    for (var i = 0; i < weights.length; i++) {
      shares[i] = (amount * weights[i]) ~/ sum;
      remainders.add((amount * weights[i]) % sum);
    }
    var left = amount - shares.fold(0, (a, b) => a + b);
    final order = List<int>.generate(weights.length, (i) => i)
      ..sort((a, b) {
        final byRemainder = remainders[b].compareTo(remainders[a]);
        return byRemainder != 0 ? byRemainder : a.compareTo(b);
      });
    for (final i in order) {
      if (left == 0) break;
      shares[i]++;
      left--;
    }
    return shares;
  }
}

/// Cashier limit (ADR-019): discount amount compared to its base as a percentage,
/// in integers. Same rule as App\Pricing\DiscountPolicy::exceedsLimit.
bool discountExceedsLimit(int discountAmount, int base, int maxPercent) {
  if (discountAmount <= 0) return false;
  if (base <= 0) return true;
  return discountAmount * 100 > base * maxPercent;
}
