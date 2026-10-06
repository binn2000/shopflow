import '../../../core/network/paginated.dart';
import '../domain/inventory_repository.dart';
import '../domain/stock.dart';
import '../domain/stock_adjustment.dart';
import 'inventory_remote_data_source.dart';

class InventoryRepositoryImpl implements InventoryRepository {
  const InventoryRepositoryImpl(this._remote);
  final InventoryRemoteDataSource _remote;

  @override
  Future<Paginated<StockLevel>> stock(
    StockFilter filter, {
    int page = 1,
  }) async {
    final q = filter.query?.trim();
    final data = await _remote.stock(filter.storeId, {
      'page': page,
      'per_page': 50,
      if (q != null && q.isNotEmpty) 'q': q,
      if (filter.lowOnly) 'low_stock': 1,
    });
    return Paginated.fromJson(data, StockLevel.fromJson);
  }

  @override
  Future<Paginated<StockMovement>> ledger(
    int storeId, {
    int? variantId,
    int page = 1,
  }) async {
    final data = await _remote.ledger(storeId, {
      'page': page,
      'per_page': 50,
      'product_variant_id': ?variantId,
    });
    return Paginated.fromJson(data, StockMovement.fromJson);
  }

  @override
  Future<StockAdjustmentResult> adjust(
    int storeId,
    AdjustmentInput input,
  ) async => StockAdjustmentResult.fromJson(
    await _remote.adjust(storeId, input.toJson()),
  );
}
