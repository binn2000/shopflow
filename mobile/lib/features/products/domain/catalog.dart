import '../../../core/network/paginated.dart';

/// Common shape of simple catalog entities (categories, brands).
abstract class CatalogItem {
  int get id;
  String get name;
  String? get description;
  bool get isActive;
}

/// Fields sent on create/update. Null = leave unchanged on update.
class CatalogInput {
  const CatalogInput({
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

abstract class CatalogRepository<T extends CatalogItem> {
  Future<Paginated<T>> list({String? query, int page = 1});
  Future<T> create(CatalogInput input);
  Future<T> update(int id, CatalogInput input);
  Future<void> delete(int id);
}
