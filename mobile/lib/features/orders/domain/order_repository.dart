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

  /// Partial return (ADR-027). [key] makes a retried request safe (same key → same return).
  Future<OrderReturn> returnItems(
    int storeId,
    int orderId, {
    required List<ReturnLineInput> lines,
    required String reason,
    required PaymentMethod refundMethod,
    required bool restock,
    required String key,
  });
}
