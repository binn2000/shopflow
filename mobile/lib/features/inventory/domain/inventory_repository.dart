import '../../../core/network/paginated.dart';
import 'stock.dart';
import 'stock_adjustment.dart';

/// Read-only stock access. Quantities change only on the server (InventoryService).
abstract class InventoryRepository {
  Future<Paginated<StockLevel>> stock(StockFilter filter, {int page = 1});
  Future<Paginated<StockMovement>> ledger(
    int storeId, {
    int? variantId,
    int page = 1,
  });

  /// Applies immediately. Throws ApiException: 422 validation, 409 insufficient stock.
  Future<StockAdjustmentResult> adjust(int storeId, AdjustmentInput input);
}
