import 'catalog.dart';

class Category implements CatalogItem {
  const Category({
    required this.id,
    required this.name,
    this.description,
    this.isActive = true,
    this.sortOrder = 0,
  });

  @override
  final int id;
  @override
  final String name;
  @override
  final String? description;
  @override
  final bool isActive;
  final int sortOrder;

  factory Category.fromJson(Map<String, dynamic> json) => Category(
    id: json['id'] as int,
    name: json['name'] as String,
    description: json['description'] as String?,
    isActive: json['is_active'] as bool? ?? true,
    sortOrder: json['sort_order'] as int? ?? 0,
  );
}
