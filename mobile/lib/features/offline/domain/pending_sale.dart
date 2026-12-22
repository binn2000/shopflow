import '../../orders/domain/order.dart';

/// Where a queued sale stands. A sale the server refused stays visible as [failed] (it was paid for), so a person
/// can decide; a sale that only failed to *reach* the server stays [pending] and is simply retried.
enum PendingStatus { pending, failed }

/// A sale rung up while the server could not be reached (ADR-035), kept on the device until it syncs.
///
/// [body] is exactly what is sent to `POST /stores/{store}/orders` (with `offline`, `sold_at` and the prices the
/// customer saw); [saleKey] is its Idempotency-Key, so sending it twice can never create two orders.
class PendingSale {
  const PendingSale({
    required this.saleKey,
    required this.userId,
    required this.storeId,
    required this.soldAt,
    required this.body,
    required this.receipt,
    required this.total,
    this.status = PendingStatus.pending,
    this.error,
    this.attempts = 0,
  });

  final String saleKey;
  final int userId;
  final int storeId;

  /// The till's clock when the sale was rung up.
  final DateTime soldAt;
  final Map<String, dynamic> body;

  /// What the receipt and the pending list show (names, quantities, amounts) — never sent to the server.
  final Map<String, dynamic> receipt;
  final int total;
  final PendingStatus status;
  final String? error;
  final int attempts;

  /// Shown on the receipt until the server gives the sale its real number.
  String get provisionalCode =>
      'OFF-${saleKey.substring(0, saleKey.length < 8 ? saleKey.length : 8).toUpperCase()}';

  PendingSale copyWith({
    PendingStatus? status,
    String? error,
    bool clearError = false,
    int? attempts,
  }) => PendingSale(
    saleKey: saleKey,
    userId: userId,
    storeId: storeId,
    soldAt: soldAt,
    body: body,
    receipt: receipt,
    total: total,
    status: status ?? this.status,
    error: clearError ? null : (error ?? this.error),
    attempts: attempts ?? this.attempts,
  );

  Map<String, dynamic> toJson() => {
    'sale_key': saleKey,
    'user_id': userId,
    'store_id': storeId,
    'sold_at': soldAt.toUtc().toIso8601String(),
    'body': body,
    'receipt': receipt,
    'total': total,
    'status': status.name,
    'error': error,
    'attempts': attempts,
  };

  factory PendingSale.fromJson(Map<String, dynamic> j) => PendingSale(
    saleKey: j['sale_key'] as String,
    userId: j['user_id'] as int,
    storeId: j['store_id'] as int,
    soldAt: DateTime.parse(j['sold_at'] as String).toLocal(),
    body: Map<String, dynamic>.from(j['body'] as Map),
    receipt: Map<String, dynamic>.from(j['receipt'] as Map),
    total: j['total'] as int,
    status: j['status'] == 'failed'
        ? PendingStatus.failed
        : PendingStatus.pending,
    error: j['error'] as String?,
    attempts: j['attempts'] as int? ?? 0,
  );

  /// The receipt for the cashier: an [Order] built from what was rung up, numbered provisionally.
  Order toOrder() {
    final r = receipt;
    final items = <OrderItem>[
      for (final i in (r['items'] as List<dynamic>).cast<Map>())
        OrderItem(
          variantId: i['variant_id'] as int,
          productName: i['product_name'] as String,
          variantName: i['variant_name'] as String,
          sku: i['sku'] as String,
          unitPrice: i['unit_price'] as int,
          quantity: i['quantity'] as int,
          lineDiscount: i['line_discount'] as int,
          total: i['total'] as int,
          vatRate: i['vat_rate'] as int,
        ),
    ];
    final payments = <OrderPayment>[
      for (final p in (r['payments'] as List<dynamic>).cast<Map>())
        OrderPayment(
          method: PaymentMethod.parse(p['method'] as String),
          amount: p['amount'] as int,
          tendered: p['tendered'] as int,
          change: p['change'] as int,
          refunded: false,
          reference: p['reference'] as String?,
        ),
    ];
    return Order(
      id: 0,
      code: provisionalCode,
      status: OrderStatus.completed,
      storeId: storeId,
      storeName: r['store_name'] as String? ?? '',
      total: total,
      createdAt: soldAt,
      subtotal: r['subtotal'] as int,
      lineDiscountTotal: r['line_discount_total'] as int,
      orderDiscount: r['order_discount'] as int,
      vatTotal: r['vat_total'] as int,
      changeDue: r['change_due'] as int,
      customerName: r['customer_name'] as String?,
      cashierName: r['cashier_name'] as String?,
      itemsCount: items.length,
      items: items,
      payments: payments,
    );
  }
}

/// What the till may still do offline, from the limits the server published (72 h / 200 sales by default).
class OfflineLimits {
  const OfflineLimits({this.maxHours = 72, this.maxOrders = 200});
  final int maxHours;
  final int maxOrders;

  /// Null when another offline sale is allowed, otherwise why not.
  OfflineLimit? blocking(List<PendingSale> queue, DateTime now) {
    if (queue.length >= maxOrders) return OfflineLimit.tooManySales;
    if (queue.isEmpty) return null;
    final oldest = queue
        .map((s) => s.soldAt)
        .reduce((a, b) => a.isBefore(b) ? a : b);
    if (now.difference(oldest) >= Duration(hours: maxHours)) {
      return OfflineLimit.tooOld;
    }
    return null;
  }
}

enum OfflineLimit { tooManySales, tooOld }
