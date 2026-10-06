import '../../../core/network/paginated.dart';
import 'stock.dart';
import 'stock_adjustment.dart';
import 'stock_transfer.dart';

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

  Future<Paginated<StockTransfer>> transfers(
    int storeId, {
    TransferDirection direction = TransferDirection.all,
    int page = 1,
  });
  Future<StockTransfer> transfer(int storeId, int id);

  /// Other active stores of the company (send targets).
  Future<List<StoreRef>> destinations(int storeId);

  /// Throws ApiException: 422, 409 insufficient stock.
  Future<StockTransfer> sendTransfer(
    int fromStoreId,
    int toStoreId,
    List<TransferLine> lines, {
    String? note,
  });

  /// [received]: variant id → quantity received (null = everything as sent).
  Future<StockTransfer> receiveTransfer(
    int storeId,
    int id, {
    Map<int, int>? received,
    String? note,
  });
  Future<StockTransfer> cancelTransfer(int storeId, int id, {String? note});
}
