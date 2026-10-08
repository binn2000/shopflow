/// Sellable unit of a product (ADR-014). Money is integer VND (ADR-013).
class ProductVariant {
  const ProductVariant({
    required this.id,
    required this.name,
    required this.sku,
    required this.price,
    this.barcode,
    this.costPrice,
    this.isDefault = false,
    this.isActive = true,
    this.sortOrder = 0,
  });

  final int id;
  final String name;
  final String sku;
  final String? barcode;
  final int price;
  final int? costPrice;
  final bool isDefault;
  final bool isActive;
  final int sortOrder;

  factory ProductVariant.fromJson(Map<String, dynamic> json) => ProductVariant(
    id: json['id'] as int,
    name: json['name'] as String,
    sku: json['sku'] as String,
    barcode: json['barcode'] as String?,
    price: json['price'] as int,
    costPrice: json['cost_price'] as int?,
    isDefault: json['is_default'] as bool? ?? false,
    isActive: json['is_active'] as bool? ?? true,
    sortOrder: json['sort_order'] as int? ?? 0,
  );
}

/// Variant create/update payload. Null = unchanged on update.
class VariantInput {
  const VariantInput({
    this.name,
    this.sku,
    this.barcode,
    this.price,
    this.costPrice,
    this.clearCostPrice = false,
    this.isDefault,
    this.isActive,
  });

  final String? name;
  final String? sku;

  /// Empty string clears the barcode.
  final String? barcode;
  final int? price;
  final int? costPrice;
  final bool clearCostPrice;
  final bool? isDefault;
  final bool? isActive;

  Map<String, dynamic> toJson() => {
    if (name != null) 'name': name!.trim(),
    if (sku != null) 'sku': sku!.trim(),
    if (barcode != null)
      'barcode': barcode!.trim().isEmpty ? null : barcode!.trim(),
    if (price != null) 'price': price,
    if (costPrice != null || clearCostPrice) 'cost_price': costPrice,
    if (isDefault != null) 'is_default': isDefault,
    if (isActive != null) 'is_active': isActive,
  };
}

/// Result of `GET /variants/lookup?code=` — what a POS line needs.
class VariantLookup {
  const VariantLookup({
    required this.variant,
    required this.productId,
    required this.productName,
    this.unitName,
    this.trackInventory = true,
    this.vatRate = 10,
  });

  final ProductVariant variant;
  final int productId;
  final String productName;
  final String? unitName;
  final bool trackInventory;

  /// Whole percent, included in the price (ADR-019).
  final int vatRate;

  factory VariantLookup.fromJson(Map<String, dynamic> json) {
    final product = json['product'] as Map<String, dynamic>;
    final unit = product['unit'] as Map<String, dynamic>?;
    return VariantLookup(
      variant: ProductVariant.fromJson(json),
      productId: product['id'] as int,
      productName: product['name'] as String,
      unitName: unit?['name'] as String?,
      trackInventory: product['track_inventory'] as bool? ?? true,
      vatRate: product['vat_rate'] as int? ?? 10,
    );
  }
}
