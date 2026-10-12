/// Totals over a customer's orders in the stores the signed-in user can see (ADR-027).
/// Spending is net of refunds for returned items; cancelled orders are not spending.
class CustomerSummary {
  const CustomerSummary({
    required this.ordersCount,
    required this.cancelledCount,
    required this.totalSpent,
    required this.returnedTotal,
    required this.averageOrderValue,
    this.firstOrderAt,
    this.lastOrderAt,
  });

  final int ordersCount;
  final int cancelledCount;
  final int totalSpent;
  final int returnedTotal;
  final int averageOrderValue;
  final DateTime? firstOrderAt;
  final DateTime? lastOrderAt;

  factory CustomerSummary.fromJson(Map<String, dynamic> j) {
    DateTime? date(Object? v) =>
        v == null ? null : DateTime.parse(v as String).toLocal();
    return CustomerSummary(
      ordersCount: j['orders_count'] as int,
      cancelledCount: j['cancelled_count'] as int,
      totalSpent: j['total_spent'] as int,
      returnedTotal: j['returned_total'] as int,
      averageOrderValue: j['average_order_value'] as int,
      firstOrderAt: date(j['first_order_at']),
      lastOrderAt: date(j['last_order_at']),
    );
  }
}
