import '../../../l10n/app_localizations.dart';

/// Stock of one variant in one store (`GET /stores/{id}/inventory`).
class StockLevel {
  const StockLevel({
    required this.variantId,
    required this.productId,
    required this.productName,
    required this.variantName,
    required this.sku,
    required this.quantity,
    this.barcode,
    this.lowStockThreshold,
    this.isLow = false,
    this.isActive = true,
  });

  final int variantId;
  final int productId;
  final String productName;
  final String variantName;
  final String sku;
  final String? barcode;
  final int quantity;
  final int? lowStockThreshold;
  final bool isLow;
  final bool isActive;

  /// "Coca-Cola · Can 330ml" — the variant name is omitted for "Default".
  String get displayName =>
      variantName == 'Default' ? productName : '$productName · $variantName';

  factory StockLevel.fromJson(Map<String, dynamic> json) => StockLevel(
    variantId: json['product_variant_id'] as int,
    productId: json['product_id'] as int,
    productName: json['product_name'] as String,
    variantName: json['variant_name'] as String,
    sku: json['sku'] as String,
    barcode: json['barcode'] as String?,
    quantity: json['quantity'] as int,
    lowStockThreshold: json['low_stock_threshold'] as int?,
    isLow: json['is_low'] as bool? ?? false,
    isActive: json['is_active'] as bool? ?? true,
  );
}

/// One append-only ledger row (`GET /stores/{id}/inventory-transactions`).
class StockMovement {
  const StockMovement({
    required this.id,
    required this.type,
    required this.quantityChange,
    required this.quantityBefore,
    required this.quantityAfter,
    required this.createdAt,
    this.userName,
    this.note,
  });

  final int id;
  final String type;
  final int quantityChange;
  final int quantityBefore;
  final int quantityAfter;
  final DateTime createdAt;
  final String? userName;
  final String? note;

  /// The movement type in the active language; unknown types fall back to [typeLabel].
  String localizedType(AppLocalizations l) => switch (type) {
    'purchase' => l.moveTypePurchase,
    'sale' => l.moveTypeSale,
    'sale_return' => l.moveTypeSaleReturn,
    'adjustment_in' => l.moveTypeAdjustmentIn,
    'adjustment_out' => l.moveTypeAdjustmentOut,
    'transfer_in' => l.moveTypeTransferIn,
    'transfer_out' => l.moveTypeTransferOut,
    'purchase_return' => l.moveTypePurchaseReturn,
    _ => typeLabel,
  };

  /// "adjustment_in" → "Adjustment in".
  String get typeLabel {
    final words = type.replaceAll('_', ' ');
    return words.isEmpty ? words : words[0].toUpperCase() + words.substring(1);
  }

  factory StockMovement.fromJson(Map<String, dynamic> json) => StockMovement(
    id: json['id'] as int,
    type: json['type'] as String,
    quantityChange: json['quantity_change'] as int,
    quantityBefore: json['quantity_before'] as int,
    quantityAfter: json['quantity_after'] as int,
    createdAt: DateTime.parse(json['created_at'] as String).toLocal(),
    userName: (json['user'] as Map<String, dynamic>?)?['name'] as String?,
    note: json['note'] as String?,
  );
}

class StockFilter {
  const StockFilter({required this.storeId, this.query, this.lowOnly = false});
  final int storeId;
  final String? query;
  final bool lowOnly;

  StockFilter copyWith({int? storeId, String? query, bool? lowOnly}) =>
      StockFilter(
        storeId: storeId ?? this.storeId,
        query: query ?? this.query,
        lowOnly: lowOnly ?? this.lowOnly,
      );
}
