import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/inventory/domain/inventory_repository.dart';
import 'package:mobile/features/inventory/domain/stock.dart';
import 'package:mobile/features/inventory/domain/stock_adjustment.dart';
import 'package:mobile/features/inventory/domain/stock_transfer.dart';

class FakeInventoryRepository implements InventoryRepository {
  /// storeId -> levels
  Map<int, List<StockLevel>> levels = {};
  List<StockMovement> movements = [];
  StockFilter? lastFilter;
  ApiException? error;
  int stockCalls = 0;

  @override
  Future<Paginated<StockLevel>> stock(
    StockFilter filter, {
    int page = 1,
  }) async {
    lastFilter = filter;
    stockCalls++;
    if (error != null) throw error!;
    final q = filter.query?.toLowerCase() ?? '';
    final items = (levels[filter.storeId] ?? [])
        .where((l) => l.displayName.toLowerCase().contains(q))
        .where((l) => !filter.lowOnly || l.isLow)
        .toList();
    return Paginated(
      items: items,
      currentPage: 1,
      perPage: 50,
      total: items.length,
      lastPage: 1,
    );
  }

  AdjustmentInput? lastAdjustment;

  @override
  Future<StockAdjustmentResult> adjust(
    int storeId,
    AdjustmentInput input,
  ) async {
    lastAdjustment = input;
    final line = input.lines.single;
    final list = levels[storeId]!;
    final i = list.indexWhere((l) => l.variantId == line.variantId);
    final current = list[i].quantity;
    final after = line.countedQuantity ?? current + line.quantityChange!;
    if (after < 0) {
      throw ApiException(
        message: 'Insufficient stock.',
        statusCode: 409,
        errors: {
          'stock': [
            {
              'product_variant_id': line.variantId,
              'sku': list[i].sku,
              'available': current,
              'requested': -line.quantityChange!,
            },
          ],
        },
      );
    }
    final old = list[i];
    list[i] = StockLevel(
      variantId: old.variantId,
      productId: old.productId,
      productName: old.productName,
      variantName: old.variantName,
      sku: old.sku,
      quantity: after,
    );
    movements = [
      StockMovement(
        id: 99,
        type: after >= current ? 'adjustment_in' : 'adjustment_out',
        quantityChange: after - current,
        quantityBefore: current,
        quantityAfter: after,
        createdAt: DateTime(2026, 10, 6, 10),
      ),
      ...movements,
    ];
    return const StockAdjustmentResult(id: 1, code: 'ADJ-000001');
  }

  @override
  Future<Paginated<StockMovement>> ledger(
    int storeId, {
    int? variantId,
    int page = 1,
  }) async => Paginated(
    items: movements,
    currentPage: 1,
    perPage: 50,
    total: movements.length,
    lastPage: 1,
  );

  // ---- transfers (in-memory, mirrors the API rules used by the UI) ----
  List<StockTransfer> transfersList = [];
  List<StoreRef> destinationStores = const [];
  ({int from, int to, List<TransferLine> lines, String? note})? lastSend;
  Map<int, int>? lastReceived;
  int cancelCalls = 0;

  @override
  Future<Paginated<StockTransfer>> transfers(
    int storeId, {
    TransferDirection direction = TransferDirection.all,
    int page = 1,
  }) async {
    final items = transfersList.where((t) {
      return switch (direction) {
        TransferDirection.incoming => t.to.id == storeId,
        TransferDirection.outgoing => t.from.id == storeId,
        TransferDirection.all => t.to.id == storeId || t.from.id == storeId,
      };
    }).toList();
    return Paginated(
      items: items,
      currentPage: 1,
      perPage: 50,
      total: items.length,
      lastPage: 1,
    );
  }

  @override
  Future<StockTransfer> transfer(int storeId, int id) async =>
      transfersList.firstWhere((t) => t.id == id);

  @override
  Future<List<StoreRef>> destinations(int storeId) async => destinationStores;

  @override
  Future<StockTransfer> sendTransfer(
    int fromStoreId,
    int toStoreId,
    List<TransferLine> lines, {
    String? note,
  }) async {
    lastSend = (from: fromStoreId, to: toStoreId, lines: lines, note: note);
    if (lines.any((l) => l.quantity > 100)) {
      throw const ApiException(
        message: 'Insufficient stock.',
        statusCode: 409,
        errors: {
          'stock': [
            {
              'product_variant_id': 1,
              'sku': 'COKE',
              'available': 100,
              'requested': 101,
            },
          ],
        },
      );
    }
    final t = StockTransfer(
      id: 50 + transfersList.length,
      code: 'TRF-0000${50 + transfersList.length}',
      status: TransferStatus.inTransit,
      from: StoreRef(id: fromStoreId, name: 'From', code: 'F'),
      to: destinationStores.firstWhere((s) => s.id == toStoreId),
      items: [
        for (final l in lines)
          TransferItem(
            variantId: l.variantId,
            sku: 'SKU-${l.variantId}',
            name: 'Item ${l.variantId}',
            quantitySent: l.quantity,
          ),
      ],
    );
    transfersList = [...transfersList, t];
    return t;
  }

  StockTransfer _replace(int id, StockTransfer Function(StockTransfer) f) {
    final i = transfersList.indexWhere((t) => t.id == id);
    final updated = f(transfersList[i]);
    transfersList = [...transfersList]..[i] = updated;
    return updated;
  }

  @override
  Future<StockTransfer> receiveTransfer(
    int storeId,
    int id, {
    Map<int, int>? received,
    String? note,
  }) async {
    lastReceived = received;
    return _replace(
      id,
      (t) => StockTransfer(
        id: t.id,
        code: t.code,
        status: TransferStatus.received,
        from: t.from,
        to: t.to,
        receiveNote: note,
        items: [
          for (final i in t.items)
            TransferItem(
              variantId: i.variantId,
              sku: i.sku,
              name: i.name,
              quantitySent: i.quantitySent,
              quantityReceived: received?[i.variantId] ?? i.quantitySent,
            ),
        ],
      ),
    );
  }

  @override
  Future<StockTransfer> cancelTransfer(
    int storeId,
    int id, {
    String? note,
  }) async {
    cancelCalls++;
    return _replace(
      id,
      (t) => StockTransfer(
        id: t.id,
        code: t.code,
        status: TransferStatus.cancelled,
        from: t.from,
        to: t.to,
        items: t.items,
      ),
    );
  }
}
