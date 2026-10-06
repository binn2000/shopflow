import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../data/catalog_api_repository.dart';
import '../domain/catalog.dart';
import '../domain/category.dart';
import 'catalog_controller.dart';

final categoryRepositoryProvider = Provider<CatalogRepository<Category>>(
  (ref) => CatalogApiRepository<Category>(
    ref.watch(dioProvider),
    '/categories',
    Category.fromJson,
  ),
);

final categoriesControllerProvider =
    AsyncNotifierProvider<CategoriesController, List<Category>>(
      CategoriesController.new,
    );

class CategoriesController extends CatalogController<Category> {
  @override
  CatalogRepository<Category> get repository =>
      ref.read(categoryRepositoryProvider);
}
