import '../../../core/network/paginated.dart';
import '../domain/inventory_repository.dart';
import '../domain/stock.dart';
import '../domain/stock_adjustment.dart';
import '../domain/stock_transfer.dart';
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

  @override
  Future<Paginated<StockTransfer>> transfers(
    int storeId, {
    TransferDirection direction = TransferDirection.all,
    int page = 1,
  }) async => Paginated.fromJson(
    await _remote.transfers(storeId, {
      'page': page,
      'per_page': 50,
      'direction': direction.name,
    }),
    StockTransfer.fromJson,
  );

  @override
  Future<StockTransfer> transfer(int storeId, int id) async =>
      StockTransfer.fromJson(await _remote.transfer(storeId, id));

  @override
  Future<List<StoreRef>> destinations(int storeId) async =>
      (await _remote.destinations(
        storeId,
      )).map((e) => StoreRef.fromJson(e as Map<String, dynamic>)).toList();

  @override
  Future<StockTransfer> sendTransfer(
    int fromStoreId,
    int toStoreId,
    List<TransferLine> lines, {
    String? note,
  }) async => StockTransfer.fromJson(
    await _remote.send(fromStoreId, {
      'to_store_id': toStoreId,
      if (note != null && note.trim().isNotEmpty) 'note': note.trim(),
      'items': [
        for (final l in lines)
          {'product_variant_id': l.variantId, 'quantity': l.quantity},
      ],
    }),
  );

  @override
  Future<StockTransfer> receiveTransfer(
    int storeId,
    int id, {
    Map<int, int>? received,
    String? note,
  }) async => StockTransfer.fromJson(
    await _remote.receive(storeId, id, {
      if (note != null && note.trim().isNotEmpty) 'note': note.trim(),
      if (received != null)
        'items': [
          for (final e in received.entries)
            {'product_variant_id': e.key, 'quantity_received': e.value},
        ],
    }),
  );

  @override
  Future<StockTransfer> cancelTransfer(
    int storeId,
    int id, {
    String? note,
  }) async => StockTransfer.fromJson(
    await _remote.cancel(storeId, id, {
      if (note != null && note.trim().isNotEmpty) 'note': note.trim(),
    }),
  );
}
