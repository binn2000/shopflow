import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../data/catalog_api_repository.dart';
import '../domain/brand.dart';
import '../domain/catalog.dart';
import 'catalog_controller.dart';

final brandRepositoryProvider = Provider<CatalogRepository<Brand>>(
  (ref) => CatalogApiRepository<Brand>(
    ref.watch(dioProvider),
    '/brands',
    Brand.fromJson,
  ),
);

final brandsControllerProvider =
    AsyncNotifierProvider<BrandsController, List<Brand>>(BrandsController.new);

class BrandsController extends CatalogController<Brand> {
  @override
  CatalogRepository<Brand> get repository => ref.read(brandRepositoryProvider);
}
