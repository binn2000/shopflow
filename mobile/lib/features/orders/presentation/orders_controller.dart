import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../../auth/presentation/auth_controller.dart';
import '../data/order_repository_impl.dart';
import '../domain/order.dart';
import '../domain/order_repository.dart';

typedef OrderListKey = ({int storeId, String query, OrderStatus? status});
typedef OrderKey = ({int storeId, int id});

final orderRepositoryProvider = Provider<OrderRepository>(
  (ref) => OrderRepositoryImpl(ref.watch(dioProvider)),
);

/// The store whose orders are shown (defaults to the user's first store).
final orderStoreProvider = StateProvider<int?>((ref) {
  final stores = ref.watch(authControllerProvider).valueOrNull?.stores ?? [];
  return stores.isEmpty ? null : stores.first.id;
});

/// First page (newest first, 20 per page) — enough for the till's recent sales.
final orderListProvider = FutureProvider.autoDispose
    .family<List<Order>, OrderListKey>(
      (ref, key) async =>
          (await ref
                  .watch(orderRepositoryProvider)
                  .list(key.storeId, query: key.query, status: key.status))
              .items,
    );

final orderDetailProvider = FutureProvider.autoDispose.family<Order, OrderKey>(
  (ref, key) => ref.watch(orderRepositoryProvider).get(key.storeId, key.id),
);

/// Cancels and refreshes lists/details.
final orderActionsProvider = Provider<OrderActions>(OrderActions.new);

class OrderActions {
  OrderActions(this._ref);
  final Ref _ref;

  Future<Order> cancel(int storeId, int id, String reason) async {
    final order = await _ref
        .read(orderRepositoryProvider)
        .cancel(storeId, id, reason);
    _ref.invalidate(orderListProvider);
    _ref.invalidate(orderDetailProvider);
    return order;
  }
}
