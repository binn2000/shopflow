import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../auth/presentation/auth_controller.dart';
import '../domain/stock_transfer.dart';
import 'inventory_controller.dart';

typedef TransferListKey = ({int storeId, TransferDirection direction});
typedef TransferKey = ({int storeId, int id});

/// The store the transfers screen acts for (defaults to the user's first store).
final transferStoreProvider = StateProvider<int?>((ref) {
  final stores = ref.watch(authControllerProvider).valueOrNull?.stores ?? [];
  return stores.isEmpty ? null : stores.first.id;
});

final transferListProvider = FutureProvider.autoDispose
    .family<List<StockTransfer>, TransferListKey>(
      (ref, key) async =>
          (await ref
                  .watch(inventoryRepositoryProvider)
                  .transfers(key.storeId, direction: key.direction))
              .items,
    );

final transferDetailProvider = FutureProvider.autoDispose
    .family<StockTransfer, TransferKey>(
      (ref, key) =>
          ref.watch(inventoryRepositoryProvider).transfer(key.storeId, key.id),
    );

final transferDestinationsProvider = FutureProvider.autoDispose
    .family<List<StoreRef>, int>(
      (ref, storeId) =>
          ref.watch(inventoryRepositoryProvider).destinations(storeId),
    );

/// Mutations; afterwards lists, details and stock are refreshed.
final transferActionsProvider = Provider<TransferActions>(TransferActions.new);

class TransferActions {
  TransferActions(this._ref);
  final Ref _ref;

  Future<StockTransfer> send(
    int fromStoreId,
    int toStoreId,
    List<TransferLine> lines, {
    String? note,
  }) => _after(
    _ref
        .read(inventoryRepositoryProvider)
        .sendTransfer(fromStoreId, toStoreId, lines, note: note),
  );

  Future<StockTransfer> receive(
    int storeId,
    int id, {
    Map<int, int>? received,
    String? note,
  }) => _after(
    _ref
        .read(inventoryRepositoryProvider)
        .receiveTransfer(storeId, id, received: received, note: note),
  );

  Future<StockTransfer> cancel(int storeId, int id, {String? note}) => _after(
    _ref
        .read(inventoryRepositoryProvider)
        .cancelTransfer(storeId, id, note: note),
  );

  Future<StockTransfer> _after(Future<StockTransfer> op) async {
    final t = await op;
    _ref.invalidate(transferListProvider);
    _ref.invalidate(transferDetailProvider);
    _ref.invalidate(stockLedgerProvider);
    await _ref.read(stockControllerProvider.notifier).refresh();
    return t;
  }
}
