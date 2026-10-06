class Category {
  const Category({
    required this.id,
    required this.name,
    this.description,
    this.isActive = true,
    this.sortOrder = 0,
  });

  final int id;
  final String name;
  final String? description;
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

/// Fields sent on create/update. Null = leave unchanged on update.
class CategoryInput {
  const CategoryInput({
    this.name,
    this.description,
    this.isActive,
    this.sortOrder,
  });

  final String? name;
  final String? description;
  final bool? isActive;
  final int? sortOrder;

  Map<String, dynamic> toJson() => {
    if (name != null) 'name': name!.trim(),
    if (description != null)
      'description': description!.trim().isEmpty ? null : description!.trim(),
    if (isActive != null) 'is_active': isActive,
    if (sortOrder != null) 'sort_order': sortOrder,
  };
}
