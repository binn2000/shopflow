/// An order from the public shop, waiting for (or handled by) store staff.
class OnlineOrder {
  const OnlineOrder({
    required this.id,
    required this.code,
    required this.status,
    required this.delivery,
    required this.customerName,
    required this.phone,
    required this.amountDue,
    required this.deliveryFee,
    required this.bankTransfer,
    required this.createdAt,
    this.email,
    this.address,
    this.deliveryArea,
    this.note,
    this.paidAt,
    this.expiresAt,
    this.cancelReason,
    this.items = const [],
    this.overdue = false,
    this.refundDue = false,
    this.refundedAt,
  });

  final int id;
  final String code;

  /// pending, completed or cancelled.
  final String status;
  final bool delivery;
  final String customerName;
  final String phone;
  final String? email;
  final String? address;
  final String? deliveryArea;
  final String? note;
  final int amountDue;
  final int deliveryFee;
  final bool bankTransfer;
  final DateTime? paidAt;
  final DateTime? expiresAt;
  final DateTime createdAt;
  final String? cancelReason;
  final List<OnlineOrderLine> items;

  /// Paid and waiting longer than the hold time: staff must act.
  final bool overdue;

  /// Cancelled with the customer's money still held.
  final bool refundDue;
  final DateTime? refundedAt;

  bool get isPending => status == 'pending';
  bool get awaitsTransfer => isPending && bankTransfer && paidAt == null;

  factory OnlineOrder.fromJson(Map<String, dynamic> json) {
    DateTime? date(String key) =>
        DateTime.tryParse(json[key] as String? ?? '')?.toLocal();
    return OnlineOrder(
      id: json['id'] as int,
      code: json['code'] as String,
      status: json['status'] as String,
      delivery: json['fulfilment'] == 'delivery',
      customerName: json['customer_name'] as String,
      phone: json['phone'] as String,
      email: json['email'] as String?,
      address: json['address'] as String?,
      deliveryArea: json['delivery_area'] as String?,
      note: json['note'] as String?,
      amountDue: json['amount_due'] as int,
      deliveryFee: json['delivery_fee'] as int,
      bankTransfer: json['payment_method'] == 'bank_transfer',
      paidAt: date('paid_at'),
      expiresAt: date('expires_at'),
      createdAt: date('created_at') ?? DateTime.now(),
      cancelReason: json['cancel_reason'] as String?,
      overdue: json['overdue'] as bool? ?? false,
      refundDue: json['refund_due'] as bool? ?? false,
      refundedAt: date('refunded_at'),
      items: (json['items'] as List<dynamic>? ?? const [])
          .map((e) => OnlineOrderLine.fromJson(e as Map<String, dynamic>))
          .toList(),
    );
  }
}

class OnlineOrderLine {
  const OnlineOrderLine({
    required this.name,
    required this.quantity,
    required this.total,
  });

  final String name;
  final int quantity;
  final int total;

  factory OnlineOrderLine.fromJson(Map<String, dynamic> json) {
    final variant = json['variant_name'] as String?;
    final product = json['product_name'] as String;
    return OnlineOrderLine(
      name: variant == null || variant == 'Default'
          ? product
          : '$product · $variant',
      quantity: json['quantity'] as int,
      total: json['total'] as int,
    );
  }
}
