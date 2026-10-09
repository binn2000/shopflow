import '../../../core/network/paginated.dart';
import 'purchase_order.dart';
import 'supplier.dart';

abstract class PurchasingRepository {
  Future<Paginated<Supplier>> suppliers({String? query, bool? active});
  Future<Supplier> createSupplier(SupplierInput input);
  Future<Supplier> updateSupplier(int id, SupplierInput input);
  Future<void> deleteSupplier(int id);

  /// [open] = ordered or partially received (waiting for goods).
  Future<Paginated<PurchaseOrder>> purchaseOrders(
    int storeId, {
    bool open,
    int page,
  });
  Future<PurchaseOrder> purchaseOrder(int storeId, int id);

  /// Creates a draft.
  Future<PurchaseOrder> createPurchaseOrder(
    int storeId, {
    required int supplierId,
    required List<PurchaseLineInput> lines,
    String? expectedAt,
    String? note,
  });

  /// Replaces the supplier, dates, note and every line of a draft (409 once it is placed).
  Future<PurchaseOrder> updatePurchaseOrder(
    int storeId,
    int id, {
    required int supplierId,
    required List<PurchaseLineInput> lines,
    String? expectedAt,
    String? note,
  });
  Future<PurchaseOrder> place(int storeId, int id);
  Future<PurchaseOrder> receive(
    int storeId,
    int id,
    List<ReceiveLineInput> lines, {
    String? note,
  });
  Future<PurchaseOrder> cancel(int storeId, int id, String reason);
  Future<PurchaseOrder> close(int storeId, int id, String reason);
}
