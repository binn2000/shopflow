/// {id, name} reference to a category / brand / unit.
class LookupRef {
  const LookupRef({required this.id, required this.name});
  final int id;
  final String name;

  static LookupRef? fromJson(Object? json) => json is Map<String, dynamic>
      ? LookupRef(id: json['id'] as int, name: json['name'] as String)
      : null;
}

/// Money fields are integer VND (ADR-013).
class Product {
  const Product({
    required this.id,
    required this.name,
    required this.sku,
    required this.price,
    this.description,
    this.costPrice,
    this.trackInventory = true,
    this.isActive = true,
    this.category,
    this.brand,
    this.unit,
  });

  final int id;
  final String name;
  final String sku;
  final String? description;
  final int price;
  final int? costPrice;
  final bool trackInventory;
  final bool isActive;
  final LookupRef? category;
  final LookupRef? brand;
  final LookupRef? unit;

  factory Product.fromJson(Map<String, dynamic> json) => Product(
    id: json['id'] as int,
    name: json['name'] as String,
    sku: json['sku'] as String,
    description: json['description'] as String?,
    price: json['price'] as int,
    costPrice: json['cost_price'] as int?,
    trackInventory: json['track_inventory'] as bool? ?? true,
    isActive: json['is_active'] as bool? ?? true,
    category: LookupRef.fromJson(json['category']),
    brand: LookupRef.fromJson(json['brand']),
    unit: LookupRef.fromJson(json['unit']),
  );
}

/// Full product payload (the form always sends every field; null clears a lookup).
class ProductInput {
  const ProductInput({
    required this.name,
    required this.sku,
    required this.price,
    this.description,
    this.costPrice,
    this.categoryId,
    this.brandId,
    this.unitId,
    this.trackInventory = true,
    this.isActive = true,
  });

  final String name;
  final String sku;
  final int price;
  final String? description;
  final int? costPrice;
  final int? categoryId;
  final int? brandId;
  final int? unitId;
  final bool trackInventory;
  final bool isActive;

  Map<String, dynamic> toJson() => {
    'name': name.trim(),
    'sku': sku.trim(),
    'price': price,
    'description': (description?.trim().isEmpty ?? true)
        ? null
        : description!.trim(),
    'cost_price': costPrice,
    'category_id': categoryId,
    'brand_id': brandId,
    'unit_id': unitId,
    'track_inventory': trackInventory,
    'is_active': isActive,
  };
}

class ProductFilter {
  const ProductFilter({this.query, this.categoryId});
  final String? query;
  final int? categoryId;
}
