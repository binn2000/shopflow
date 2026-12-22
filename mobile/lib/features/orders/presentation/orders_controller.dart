import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../../../core/network/paged_list.dart';
import '../../../core/network/paginated.dart';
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

/// Orders of a store, newest first, 20 per page; the next page loads when the end of the list is reached.
final orderListProvider = AsyncNotifierProvider.autoDispose
    .family<OrderListNotifier, PagedList<Order>, OrderListKey>(
      OrderListNotifier.new,
    );

class OrderListNotifier
    extends AutoDisposeFamilyAsyncNotifier<PagedList<Order>, OrderListKey>
    with PagedLoading<Order> {
  @override
  Future<PagedList<Order>> build(OrderListKey arg) => loadFirstPage();

  @override
  Future<Paginated<Order>> fetchPage(int page) => ref
      .read(orderRepositoryProvider)
      .list(arg.storeId, query: arg.query, status: arg.status, page: page);
}

/// Flagged offline sales of a store waiting for a manager, newest first.
final reviewQueueProvider = AsyncNotifierProvider.autoDispose
    .family<ReviewQueueNotifier, PagedList<Order>, int>(
      ReviewQueueNotifier.new,
    );

class ReviewQueueNotifier
    extends AutoDisposeFamilyAsyncNotifier<PagedList<Order>, int>
    with PagedLoading<Order> {
  @override
  Future<PagedList<Order>> build(int arg) => loadFirstPage();

  @override
  Future<Paginated<Order>> fetchPage(int page) => ref
      .read(orderRepositoryProvider)
      .list(arg, needsReview: true, page: page);
}

final orderDetailProvider = FutureProvider.autoDispose.family<Order, OrderKey>(
  (ref, key) => ref.watch(orderRepositoryProvider).get(key.storeId, key.id),
);

/// Cancels and refreshes lists/details.
final orderActionsProvider = Provider<OrderActions>(OrderActions.new);

class OrderActions {
  OrderActions(this._ref);
  final Ref _ref;

  Future<OrderReturn> returnItems(
    int storeId,
    int orderId, {
    required List<ReturnLineInput> lines,
    required String reason,
    required PaymentMethod refundMethod,
    required bool restock,
    required String key,
  }) async {
    final result = await _ref
        .read(orderRepositoryProvider)
        .returnItems(
          storeId,
          orderId,
          lines: lines,
          reason: reason,
          refundMethod: refundMethod,
          restock: restock,
          key: key,
        );
    _ref.invalidate(orderListProvider);
    _ref.invalidate(orderDetailProvider);
    return result;
  }

  Future<Order> review(int storeId, int id, String? note) async {
    final order = await _ref
        .read(orderRepositoryProvider)
        .review(storeId, id, note);
    _ref.invalidate(reviewQueueProvider);
    _ref.invalidate(orderDetailProvider);
    return order;
  }

  Future<Order> cancel(int storeId, int id, String reason) async {
    final order = await _ref
        .read(orderRepositoryProvider)
        .cancel(storeId, id, reason);
    _ref.invalidate(orderListProvider);
    _ref.invalidate(orderDetailProvider);
    return order;
  }
}
