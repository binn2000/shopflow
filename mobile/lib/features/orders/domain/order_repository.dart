import '../../../core/network/paginated.dart';
import 'order.dart';

abstract class OrderRepository {
  Future<Paginated<Order>> list(
    int storeId, {
    String? query,
    OrderStatus? status,
    int page = 1,
  });

  Future<Order> get(int storeId, int id);

  /// Whole-order cancel (Manager/Owner): stock returned, payments refunded.
  Future<Order> cancel(int storeId, int id, String reason);
}
