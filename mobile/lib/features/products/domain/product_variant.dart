/// Sellable unit of a product (ADR-014). Money is integer VND (ADR-013).
class ProductVariant {
  const ProductVariant({
    required this.id,
    required this.name,
    required this.sku,
    required this.price,
    this.costPrice,
    this.isDefault = false,
    this.isActive = true,
    this.sortOrder = 0,
  });

  final int id;
  final String name;
  final String sku;
  final int price;
  final int? costPrice;
  final bool isDefault;
  final bool isActive;
  final int sortOrder;

  factory ProductVariant.fromJson(Map<String, dynamic> json) => ProductVariant(
    id: json['id'] as int,
    name: json['name'] as String,
    sku: json['sku'] as String,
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
    this.price,
    this.costPrice,
    this.clearCostPrice = false,
    this.isDefault,
    this.isActive,
  });

  final String? name;
  final String? sku;
  final int? price;
  final int? costPrice;
  final bool clearCostPrice;
  final bool? isDefault;
  final bool? isActive;

  Map<String, dynamic> toJson() => {
    if (name != null) 'name': name!.trim(),
    if (sku != null) 'sku': sku!.trim(),
    if (price != null) 'price': price,
    if (costPrice != null || clearCostPrice) 'cost_price': costPrice,
    if (isDefault != null) 'is_default': isDefault,
    if (isActive != null) 'is_active': isActive,
  };
}
