import 'product_variant.dart';

/// {id, name} reference to a category / brand / unit.
class LookupRef {
  const LookupRef({required this.id, required this.name});
  final int id;
  final String name;

  static LookupRef? fromJson(Object? json) => json is Map<String, dynamic>
      ? LookupRef(id: json['id'] as int, name: json['name'] as String)
      : null;
}

/// Money fields are integer VND (ADR-013). [sku]/[price]/[costPrice] are the
/// default variant's values (API shortcut, ADR-014); [variants] is only filled
/// by the detail endpoint.
class Product {
  const Product({
    required this.id,
    required this.name,
    required this.sku,
    required this.price,
    this.barcode,
    this.description,
    this.costPrice,
    this.vatRate = 10,
    this.trackInventory = true,
    this.isActive = true,
    this.category,
    this.brand,
    this.unit,
    this.defaultVariantId,
    this.variantsCount = 1,
    this.variants = const [],
  });

  final int id;
  final String name;
  final String sku;
  final String? barcode;
  final String? description;
  final int price;
  final int? costPrice;

  /// Whole percent, included in the price (ADR-019).
  final int vatRate;
  final bool trackInventory;
  final bool isActive;
  final LookupRef? category;
  final LookupRef? brand;
  final LookupRef? unit;
  final int? defaultVariantId;
  final int variantsCount;
  final List<ProductVariant> variants;

  factory Product.fromJson(Map<String, dynamic> json) => Product(
    id: json['id'] as int,
    name: json['name'] as String,
    sku: json['sku'] as String,
    barcode: json['barcode'] as String?,
    description: json['description'] as String?,
    price: json['price'] as int,
    costPrice: json['cost_price'] as int?,
    vatRate: json['vat_rate'] as int? ?? 10,
    trackInventory: json['track_inventory'] as bool? ?? true,
    isActive: json['is_active'] as bool? ?? true,
    category: LookupRef.fromJson(json['category']),
    brand: LookupRef.fromJson(json['brand']),
    unit: LookupRef.fromJson(json['unit']),
    defaultVariantId: json['default_variant_id'] as int?,
    variantsCount:
        json['variants_count'] as int? ??
        (json['variants'] as List<dynamic>?)?.length ??
        1,
    variants: (json['variants'] as List<dynamic>? ?? const [])
        .map((v) => ProductVariant.fromJson(v as Map<String, dynamic>))
        .toList(),
  );
}

/// Full product payload (the form always sends every field; null clears a lookup).
class ProductInput {
  const ProductInput({
    required this.name,
    required this.sku,
    required this.price,
    this.barcode,
    this.description,
    this.costPrice,
    this.categoryId,
    this.brandId,
    this.unitId,
    this.vatRate = 10,
    this.trackInventory = true,
    this.isActive = true,
  });

  final String name;
  final String sku;
  final int price;
  final String? barcode;
  final String? description;
  final int? costPrice;
  final int? categoryId;
  final int? brandId;
  final int? unitId;
  final int vatRate;
  final bool trackInventory;
  final bool isActive;

  Map<String, dynamic> toJson() => {
    'name': name.trim(),
    'sku': sku.trim(),
    'price': price,
    'barcode': (barcode?.trim().isEmpty ?? true) ? null : barcode!.trim(),
    'description': (description?.trim().isEmpty ?? true)
        ? null
        : description!.trim(),
    'cost_price': costPrice,
    'category_id': categoryId,
    'brand_id': brandId,
    'unit_id': unitId,
    'vat_rate': vatRate,
    'track_inventory': trackInventory,
    'is_active': isActive,
  };
}

class ProductFilter {
  const ProductFilter({this.query, this.categoryId});
  final String? query;
  final int? categoryId;
}
