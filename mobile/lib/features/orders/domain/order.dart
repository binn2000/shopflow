/// A completed (or cancelled) POS sale as returned by the API (ADR-020).
/// Money is integer VND; totals are the server's, never recomputed here.
enum OrderStatus {
  completed('Completed'),
  cancelled('Cancelled');

  const OrderStatus(this.label);
  final String label;

  static OrderStatus parse(String v) =>
      v == 'cancelled' ? OrderStatus.cancelled : OrderStatus.completed;
}

enum PaymentMethod {
  cash('cash', 'Cash'),
  bankTransfer('bank_transfer', 'Bank transfer'),
  card('card', 'Card');

  const PaymentMethod(this.value, this.label);
  final String value;
  final String label;

  static PaymentMethod parse(String v) =>
      values.firstWhere((m) => m.value == v, orElse: () => PaymentMethod.cash);
}

/// One payment row the cashier enters. For cash, [amount] is what the
/// customer handed over (the server computes the change).
class PaymentInput {
  const PaymentInput({
    required this.method,
    required this.amount,
    this.reference,
  });

  final PaymentMethod method;
  final int amount;
  final String? reference;

  Map<String, dynamic> toJson() => {
    'method': method.value,
    'amount': amount,
    if (reference != null && reference!.trim().isNotEmpty)
      'reference': reference!.trim(),
  };
}

class OrderItem {
  const OrderItem({
    required this.variantId,
    required this.productName,
    required this.variantName,
    required this.sku,
    required this.unitPrice,
    required this.quantity,
    required this.lineDiscount,
    required this.total,
    required this.vatRate,
  });

  final int variantId;
  final String productName;
  final String variantName;
  final String sku;
  final int unitPrice;
  final int quantity;
  final int lineDiscount;
  final int total;
  final int vatRate;

  String get displayName =>
      variantName == 'Default' ? productName : '$productName · $variantName';

  factory OrderItem.fromJson(Map<String, dynamic> j) => OrderItem(
    variantId: j['product_variant_id'] as int,
    productName: j['product_name'] as String,
    variantName: j['variant_name'] as String,
    sku: j['sku'] as String,
    unitPrice: j['unit_price'] as int,
    quantity: j['quantity'] as int,
    lineDiscount: j['line_discount'] as int,
    total: j['total'] as int,
    vatRate: j['vat_rate'] as int,
  );
}

class OrderPayment {
  const OrderPayment({
    required this.method,
    required this.amount,
    required this.tendered,
    required this.change,
    required this.refunded,
    this.reference,
  });

  final PaymentMethod method;
  final int amount;
  final int tendered;
  final int change;
  final bool refunded;
  final String? reference;

  factory OrderPayment.fromJson(Map<String, dynamic> j) => OrderPayment(
    method: PaymentMethod.parse(j['method'] as String),
    amount: j['amount'] as int,
    tendered: j['tendered'] as int,
    change: j['change'] as int,
    refunded: j['status'] == 'refunded',
    reference: j['reference'] as String?,
  );
}

class Order {
  const Order({
    required this.id,
    required this.code,
    required this.status,
    required this.storeId,
    required this.total,
    required this.createdAt,
    this.subtotal = 0,
    this.lineDiscountTotal = 0,
    this.orderDiscount = 0,
    this.vatTotal = 0,
    this.changeDue = 0,
    this.customerName,
    this.cashierName,
    this.itemsCount,
    this.items = const [],
    this.payments = const [],
    this.cancelReason,
    this.cancelledBy,
  });

  final int id;
  final String code;
  final OrderStatus status;
  final int storeId;
  final int total;
  final int subtotal;
  final int lineDiscountTotal;
  final int orderDiscount;
  final int vatTotal;
  final int changeDue;
  final DateTime createdAt;
  final String? customerName;
  final String? cashierName;
  final int? itemsCount;
  final List<OrderItem> items;
  final List<OrderPayment> payments;
  final String? cancelReason;
  final String? cancelledBy;

  factory Order.fromJson(Map<String, dynamic> j) {
    String? name(Object? o) => (o as Map<String, dynamic>?)?['name'] as String?;
    return Order(
      id: j['id'] as int,
      code: j['code'] as String,
      status: OrderStatus.parse(j['status'] as String),
      storeId: (j['store'] as Map<String, dynamic>)['id'] as int,
      total: j['total'] as int,
      subtotal: j['subtotal'] as int? ?? 0,
      lineDiscountTotal: j['line_discount_total'] as int? ?? 0,
      orderDiscount: j['order_discount'] as int? ?? 0,
      vatTotal: j['vat_total'] as int? ?? 0,
      changeDue: j['change_due'] as int? ?? 0,
      createdAt: DateTime.parse(j['created_at'] as String).toLocal(),
      customerName: name(j['customer']),
      cashierName: name(j['cashier']),
      itemsCount: j['items_count'] as int?,
      items: [
        for (final i in (j['items'] as List<dynamic>? ?? const []))
          OrderItem.fromJson(i as Map<String, dynamic>),
      ],
      payments: [
        for (final p in (j['payments'] as List<dynamic>? ?? const []))
          OrderPayment.fromJson(p as Map<String, dynamic>),
      ],
      cancelReason: j['cancel_reason'] as String?,
      cancelledBy: name(j['cancelled_by']),
    );
  }
}
