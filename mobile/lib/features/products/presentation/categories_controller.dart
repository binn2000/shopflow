import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../data/category_repository_impl.dart';
import '../domain/category.dart';
import '../domain/category_repository.dart';

final categoryRepositoryProvider = Provider<CategoryRepository>(
  (ref) => CategoryRepositoryImpl(ref.watch(dioProvider)),
);

final categoriesControllerProvider =
    AsyncNotifierProvider<CategoriesController, List<Category>>(
      CategoriesController.new,
    );

class CategoriesController extends AsyncNotifier<List<Category>> {
  CategoryRepository get _repo => ref.read(categoryRepositoryProvider);
  String? _query;

  @override
  Future<List<Category>> build() => _load();

  Future<List<Category>> _load() async =>
      (await _repo.list(query: _query)).items;

  Future<void> search(String query) async {
    _query = query;
    await refresh();
  }

  Future<void> refresh() async {
    state = const AsyncLoading<List<Category>>().copyWithPrevious(state);
    state = await AsyncValue.guard(_load);
  }

  /// Mutations throw ApiException so forms can show validation messages.
  Future<void> create(CategoryInput input) async {
    await _repo.create(input);
    await refresh();
  }

  Future<void> save(int id, CategoryInput input) async {
    await _repo.update(id, input);
    await refresh();
  }

  Future<void> delete(int id) async {
    await _repo.delete(id);
    await refresh();
  }
}
