import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../data/catalog_api_repository.dart';
import '../domain/catalog.dart';
import '../domain/unit.dart';
import 'catalog_controller.dart';

final unitRepositoryProvider = Provider<CatalogRepository<Unit>>(
  (ref) => CatalogApiRepository<Unit>(
    ref.watch(dioProvider),
    '/units',
    Unit.fromJson,
  ),
);

final unitsControllerProvider =
    AsyncNotifierProvider<UnitsController, List<Unit>>(UnitsController.new);

class UnitsController extends CatalogController<Unit> {
  @override
  CatalogRepository<Unit> get repository => ref.read(unitRepositoryProvider);
}
