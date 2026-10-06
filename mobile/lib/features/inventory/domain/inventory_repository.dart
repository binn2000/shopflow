import '../../../core/network/paginated.dart';
import 'stock.dart';

/// Read-only stock access. Quantities change only on the server (InventoryService).
abstract class InventoryRepository {
  Future<Paginated<StockLevel>> stock(StockFilter filter, {int page = 1});
  Future<Paginated<StockMovement>> ledger(
    int storeId, {
    int? variantId,
    int page = 1,
  });
}
