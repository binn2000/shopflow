import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../domain/catalog.dart';

/// List state for one catalog resource. Subclasses only provide the repository.
abstract class CatalogController<T extends CatalogItem>
    extends AsyncNotifier<List<T>> {
  CatalogRepository<T> get repository;
  String? _query;

  @override
  Future<List<T>> build() => _load();

  Future<List<T>> _load() async => (await repository.list(query: _query)).items;

  Future<void> search(String query) async {
    _query = query;
    await refresh();
  }

  Future<void> refresh() async {
    state = AsyncLoading<List<T>>().copyWithPrevious(state);
    state = await AsyncValue.guard(_load);
  }

  /// Mutations throw ApiException so forms can show validation messages.
  Future<void> create(CatalogInput input) async {
    await repository.create(input);
    await refresh();
  }

  Future<void> save(int id, CatalogInput input) async {
    await repository.update(id, input);
    await refresh();
  }

  Future<void> delete(int id) async {
    await repository.delete(id);
    await refresh();
  }
}
