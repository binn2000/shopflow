/// Goods promised or sold that the shelf does not cover.
class StockConflict {
  const StockConflict({
    required this.id,
    required this.type,
    required this.name,
    required this.sku,
    required this.shortageNow,
    this.orderCode,
    this.onlineOrderCode,
  });

  final int id;

  /// offline_oversold, offline_took_held or late_payment_short.
  final String type;
  final String name;
  final String sku;
  final int shortageNow;
  final String? orderCode;
  final String? onlineOrderCode;

  factory StockConflict.fromJson(Map<String, dynamic> json) => StockConflict(
    id: json['id'] as int,
    type: json['type'] as String,
    name: json['product_name'] as String? ?? '',
    sku: json['sku'] as String? ?? '',
    shortageNow: json['shortage_now'] as int,
    orderCode: json['order_code'] as String?,
    onlineOrderCode: json['online_order_code'] as String?,
  );
}
