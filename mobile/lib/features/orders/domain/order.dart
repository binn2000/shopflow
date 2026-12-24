import '../../../l10n/app_localizations.dart';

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

  /// The name in the active language ([label] is the English one).
  String localized(AppLocalizations l) => switch (this) {
    cash => l.methodCash,
    bankTransfer => l.methodBankTransfer,
    card => l.methodCard,
  };
}

extension OrderStatusL10n on OrderStatus {
  String localized(AppLocalizations l) => switch (this) {
    OrderStatus.completed => l.statusCompleted,
    OrderStatus.cancelled => l.statusCancelled,
  };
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
    this.id = 0,
    required this.variantId,
    required this.productName,
    required this.variantName,
    required this.sku,
    required this.unitPrice,
    required this.quantity,
    required this.lineDiscount,
    required this.total,
    required this.vatRate,
    this.returnedQuantity = 0,
  });

  /// The order line id, used to say what is being returned.
  final int id;
  final int returnedQuantity;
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

  /// How many units can still be brought back.
  int get returnable => quantity - returnedQuantity;

  factory OrderItem.fromJson(Map<String, dynamic> j) => OrderItem(
    id: j['id'] as int? ?? 0,
    returnedQuantity: j['returned_quantity'] as int? ?? 0,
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

/// One unit count of an order line the customer brings back.
class ReturnLineInput {
  const ReturnLineInput({required this.orderItemId, required this.quantity});
  final int orderItemId;
  final int quantity;

  Map<String, dynamic> toJson() => {
    'order_item_id': orderItemId,
    'quantity': quantity,
  };
}

/// A partial return of an order and the refund given (ADR-027).
class OrderReturn {
  const OrderReturn({
    required this.id,
    required this.code,
    required this.refundAmount,
    required this.refundMethod,
    required this.restock,
    required this.reason,
    required this.createdAt,
    this.createdBy,
  });

  final int id;
  final String code;
  final int refundAmount;
  final PaymentMethod refundMethod;
  final bool restock;
  final String reason;
  final DateTime createdAt;
  final String? createdBy;

  factory OrderReturn.fromJson(Map<String, dynamic> j) => OrderReturn(
    id: j['id'] as int,
    code: j['code'] as String,
    refundAmount: j['refund_amount'] as int,
    refundMethod: PaymentMethod.parse(j['refund_method'] as String),
    restock: j['restock'] as bool? ?? true,
    reason: j['reason'] as String? ?? '',
    createdAt: DateTime.parse(j['created_at'] as String).toLocal(),
    createdBy: (j['created_by'] as Map<String, dynamic>?)?['name'] as String?,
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
    this.deliveryFee = 0,
    this.vatTotal = 0,
    this.changeDue = 0,
    this.customerName,
    this.cashierName,
    this.itemsCount,
    this.items = const [],
    this.payments = const [],
    this.cancelReason,
    this.cancelledBy,
    this.storeName = '',
    this.storeAddress,
    this.storePhone,
    this.returnedTotal = 0,
    this.returns = const [],
    this.isOffline = false,
    this.needsReview = false,
    this.reviewFlags = const [],
    this.deviceSoldAt,
    this.syncedAt,
    this.reviewedAt,
    this.reviewedBy,
    this.reviewNote,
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

  /// Paid on top of the sale by a web order for home delivery.
  final int deliveryFee;
  final int changeDue;
  final DateTime createdAt;
  final String? customerName;
  final String? cashierName;
  final int? itemsCount;
  final List<OrderItem> items;
  final List<OrderPayment> payments;
  final String? cancelReason;
  final String? cancelledBy;
  final String storeName;
  final String? storeAddress;
  final String? storePhone;

  /// Refunds given for partial returns (VND); the order itself stays completed.
  final int returnedTotal;
  final List<OrderReturn> returns;

  /// Offline sale details (ADR-035).
  final bool isOffline;
  final bool needsReview;
  final List<String> reviewFlags;
  final DateTime? deviceSoldAt;
  final DateTime? syncedAt;
  final DateTime? reviewedAt;
  final String? reviewedBy;
  final String? reviewNote;

  /// Whether at least one unit can still be returned.
  bool get hasReturnableItems =>
      status == OrderStatus.completed && items.any((i) => i.returnable > 0);

  factory Order.fromJson(Map<String, dynamic> j) {
    String? name(Object? o) => (o as Map<String, dynamic>?)?['name'] as String?;
    DateTime? time(Object? v) =>
        v == null ? null : DateTime.parse(v as String).toLocal();
    final store = j['store'] as Map<String, dynamic>;
    return Order(
      id: j['id'] as int,
      code: j['code'] as String,
      status: OrderStatus.parse(j['status'] as String),
      storeId: store['id'] as int,
      storeName: store['name'] as String? ?? '',
      storeAddress: store['address'] as String?,
      storePhone: store['phone'] as String?,
      returnedTotal: j['returned_total'] as int? ?? 0,
      deliveryFee: j['delivery_fee'] as int? ?? 0,
      returns: [
        for (final r in (j['returns'] as List<dynamic>? ?? const []))
          OrderReturn.fromJson(r as Map<String, dynamic>),
      ],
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
      isOffline: j['is_offline'] as bool? ?? false,
      needsReview: j['needs_review'] as bool? ?? false,
      reviewFlags: (j['review_flags'] as List<dynamic>? ?? const [])
          .cast<String>(),
      deviceSoldAt: time(j['device_sold_at']),
      syncedAt: time(j['synced_at']),
      reviewedAt: time(j['reviewed_at']),
      reviewedBy: name(j['reviewed_by']),
      reviewNote: j['review_note'] as String?,
    );
  }
}
