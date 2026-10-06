import 'catalog.dart';

class Brand implements CatalogItem {
  const Brand({
    required this.id,
    required this.name,
    this.description,
    this.isActive = true,
  });

  @override
  final int id;
  @override
  final String name;
  @override
  final String? description;
  @override
  final bool isActive;

  factory Brand.fromJson(Map<String, dynamic> json) => Brand(
    id: json['id'] as int,
    name: json['name'] as String,
    description: json['description'] as String?,
    isActive: json['is_active'] as bool? ?? true,
  );
}
