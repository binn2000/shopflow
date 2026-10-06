import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../../auth/presentation/auth_controller.dart';
import '../data/inventory_remote_data_source.dart';
import '../data/inventory_repository_impl.dart';
import '../domain/inventory_repository.dart';
import '../domain/stock.dart';
import '../domain/stock_adjustment.dart';

final inventoryRepositoryProvider = Provider<InventoryRepository>(
  (ref) => InventoryRepositoryImpl(
    InventoryRemoteDataSource(ref.watch(dioProvider)),
  ),
);

class StockListState {
  const StockListState({
    required this.filter,
    required this.items,
    required this.page,
    required this.hasMore,
  });
  final StockFilter filter;
  final List<StockLevel> items;
  final int page;
  final bool hasMore;
}

/// Stock of the selected store. null data = the user has no store.
final stockControllerProvider =
    AsyncNotifierProvider<StockController, StockListState?>(
      StockController.new,
    );

class StockController extends AsyncNotifier<StockListState?> {
  InventoryRepository get _repo => ref.read(inventoryRepositoryProvider);
  StockFilter? _filter;
  bool _loadingMore = false;

  @override
  Future<StockListState?> build() async {
    // Wait for the session (and rebuild when the user changes).
    final user = await ref.watch(authControllerProvider.future);
    final stores = user?.stores ?? [];
    if (stores.isEmpty) return null;
    final current = _filter;
    // Keep the chosen store if the user can still access it.
    _filter = current != null && stores.any((s) => s.id == current.storeId)
        ? current
        : StockFilter(storeId: stores.first.id);
    return _load(_filter!);
  }

  Future<StockListState> _load(StockFilter filter, {int page = 1}) async {
    final result = await _repo.stock(filter, page: page);
    return StockListState(
      filter: filter,
      items: result.items,
      page: result.currentPage,
      hasMore: result.hasMore,
    );
  }

  Future<void> setFilter({int? storeId, String? query, bool? lowOnly}) async {
    final current = _filter;
    if (current == null) return;
    _filter = current.copyWith(
      storeId: storeId,
      query: query,
      lowOnly: lowOnly,
    );
    await refresh();
  }

  Future<void> refresh() async {
    final filter = _filter;
    if (filter == null) return;
    state = const AsyncLoading<StockListState?>().copyWithPrevious(state);
    state = await AsyncValue.guard(() => _load(filter));
  }

  Future<void> loadMore() async {
    final current = state.valueOrNull;
    if (current == null || !current.hasMore || _loadingMore) return;
    _loadingMore = true;
    try {
      final next = await _load(current.filter, page: current.page + 1);
      state = AsyncData(
        StockListState(
          filter: current.filter,
          items: [...current.items, ...next.items],
          page: next.page,
          hasMore: next.hasMore,
        ),
      );
    } finally {
      _loadingMore = false;
    }
  }
}

/// Ledger of one variant in one store (newest first, first page).
final stockLedgerProvider = FutureProvider.autoDispose
    .family<List<StockMovement>, ({int storeId, int variantId})>(
      (ref, key) async =>
          (await ref
                  .watch(inventoryRepositoryProvider)
                  .ledger(key.storeId, variantId: key.variantId))
              .items,
    );

/// Applies a stock adjustment, then refreshes the stock list and the affected ledgers.
final stockAdjusterProvider = Provider<StockAdjuster>(StockAdjuster.new);

class StockAdjuster {
  StockAdjuster(this._ref);
  final Ref _ref;

  /// Throws ApiException (422 / 409) for the dialog to display.
  Future<StockAdjustmentResult> adjust(
    int storeId,
    AdjustmentInput input,
  ) async {
    final result = await _ref
        .read(inventoryRepositoryProvider)
        .adjust(storeId, input);
    for (final line in input.lines) {
      _ref.invalidate(
        stockLedgerProvider((storeId: storeId, variantId: line.variantId)),
      );
    }
    await _ref.read(stockControllerProvider.notifier).refresh();
    return result;
  }
}
